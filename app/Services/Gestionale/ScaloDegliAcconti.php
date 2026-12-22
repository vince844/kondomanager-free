<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lo scalo dell'acconto dalle rate che nascono (decisione 1311, Coda 1042): chi ha versato prima che la gestione avesse una rata, quando la rata è emessa si
 * propone di scalare l'acconto, e l'amministratore conferma con una casella già spuntata.
 *
 * **La proposta** ({@see proposte()}): per le rate scelte di un piano, una riga per persona che ha un acconto in quella gestione: l'acconto, la data del
 * versamento, quanto chiedono le sue rate e quanto resta da pagare dopo lo scalo. L'acconto va prima sulla rata col numero più basso.
 *
 * **Lo scalo** ({@see scala()}): dentro la transazione dell'emissione, una scrittura di compensazione datata come l'emissione: DARE «Anticipi da condomini» con
 * la persona (l'acconto si consuma), AVERE «Crediti verso condomini» con persona, rata e unità (la quota si chiude), e la riga in `quota_scrittura` per quanto
 * viene scalato, `min(acconto, quanto la quota chiede)`. Quel che avanza resta acconto, per la rata dopo. La quota ricalcola il suo stato dalla pivot.
 *
 * Lo scalo non è un incasso: non è figlio di una scrittura, e non è contante (le letture del versato escludono `storno_credito`). Si riconosce dal DARE sul
 * conto degli anticipi; l'annullamento dell'emissione della rata lo toglie e l'acconto torna alla persona ({@see toglieDallaRata()}).
 */
final class ScaloDegliAcconti
{
    public function __construct(private readonly AccontiDellePersone $acconti) {}

    /** L'esercizio del piano, anche quando `esercizio_id` non è scritto (si ricava come fa il motore); 0 se non si trova. */
    private function esercizioDelPiano(PianoRate $piano): int
    {
        return (int) (app(\App\Services\Riparto\CompetenzaDelPiano::class)->esercizioDelPiano($piano)?->id ?? 0);
    }

    /**
     * Le persone della gestione del piano che hanno un acconto, con quanto lo scalo coprirebbe sulle rate scelte.
     *
     * Per la frase sotto la casella tolta (Coda 1193, decisione 1603 (2)) ogni riga dice anche i numeri delle rate scelte che chiedono qualcosa alla persona
     * (`rate`), quanto di quelle rate è già pagato (`pagato`) e se l'acconto, non scalato, andrebbe ancora a una rata da emettere (`rata_dopo`, letto come la
     * stampa «Solo quanto resta»: {@see QuantoRestaDaPagare::personeConUnaRataDopo()}). Il caso: Rossi ha € 100,00 di acconto e la 3ª chiede € 250,00;
     * se la casella si toglie la 3ª resta € 250,00, e l'acconto resta per la 4ª.
     *
     * @param  list<int>  $rateIds
     * @return list<array{anagrafica_id:int, nome:string, acconto:int, acconto_formattato:string, data:?string, data_formattata:?string, chiede:int, chiede_formattato:string, scalato:int, resta:int, resta_formattato:string, rate:list<int>, pagato:int, rata_dopo:bool}>
     */
    public function proposte(PianoRate $piano, array $rateIds): array
    {
        // Gli acconti «per l'esercizio dopo» solo se il piano è di un esercizio seguente a quello in cui sono stati registrati (decisione 1352 (2)).
        $acconti = $this->acconti->saldiPerLEmissione((int) $piano->condominio_id, $this->esercizioDelPiano($piano), (int) $piano->gestione_id);
        if ($acconti === []) {
            return [];
        }
        $persone = array_keys($acconti);
        // Nell'ordine in cui le prende l'emissione: il numero della rata, poi la quota (`EmissioneRateController::store`, poi `scala()`).
        $quote = RataQuote::query()->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->where('rate.piano_rate_id', $piano->id)->whereIn('rate.id', $rateIds)->whereIn('rate_quote.anagrafica_id', $persone)
            ->whereNull('rate_quote.scrittura_contabile_id')->where('rate_quote.importo', '>', 0)
            ->orderBy('rate.numero_rata')->orderBy('rate_quote.id')
            ->get(['rate_quote.id', 'rate_quote.anagrafica_id', 'rate_quote.importo', 'rate_quote.importo_pagato', 'rate.numero_rata'])
            ->groupBy('anagrafica_id');
        $nomi = DB::table('anagrafiche')->whereIn('id', $persone)->pluck('nome', 'id');
        $conRataDopo = app(QuantoRestaDaPagare::class)->personeConUnaRataDopo($piano, array_map('intval', $rateIds));
        // I numeri delle rate delle quote date, senza doppioni (una persona con due unità ha due quote nella stessa rata), nell'ordine dato.
        $numeri = fn (iterable $qq) => array_values(array_unique(array_map(fn ($q) => (int) $q->numero_rata, [...$qq])));

        $righe = [];
        foreach ($acconti as $persona => $perGestione) {
            $l = $perGestione[(int) $piano->gestione_id] ?? null;
            $sue = $quote[$persona] ?? collect();
            $chiede = (int) $sue->sum(fn ($q) => max(0, (int) $q->importo - (int) $q->importo_pagato));
            if ($l === null || $chiede <= 0) {
                continue;
            }
            $scalato = min($l['saldo'], $chiede);
            $righe[] = [
                'anagrafica_id' => (int) $persona, 'nome' => (string) ($nomi[$persona] ?? ''),
                'acconto' => $l['saldo'], 'acconto_formattato' => MoneyHelper::format($l['saldo']),
                'data' => $l['data'], 'data_formattata' => $l['data'] === null ? null : \Carbon\CarbonImmutable::parse($l['data'])->format('d/m/Y'),
                'chiede' => $chiede, 'chiede_formattato' => MoneyHelper::format($chiede),
                'scalato' => $scalato, 'resta' => $chiede - $scalato, 'resta_formattato' => MoneyHelper::format($chiede - $scalato),
                'rate' => $numeri($sue->filter(fn ($q) => (int) $q->importo - (int) $q->importo_pagato > 0)),
                'pagato' => (int) $sue->filter(fn ($q) => (int) $q->importo - (int) $q->importo_pagato > 0)->sum(fn ($q) => (int) $q->importo_pagato),
                'rata_dopo' => in_array((int) $persona, $conRataDopo, true),
            ];
        }
        usort($righe, fn ($a, $b) => strcmp($a['nome'], $b['nome']));

        return $righe;
    }

    /**
     * Scala l'acconto delle persone scelte dalle quote appena emesse di una rata. Va chiamata dopo l'emissione della rata, nella stessa transazione.
     * Restituisce quanto è stato scalato, in centesimi.
     *
     * @param Collection<int, RataQuote> $quoteEmesse le quote della rata che sono andate a giornale
     * @param list<int> $persone le persone la cui casella è spuntata
     */
    public function scala(PianoRate $piano, Rata $rata, Collection $quoteEmesse, array $persone, int $esercizioId, string $dataCompetenza,
        ContoContabile $contoCrediti, ?int $utenteId): int
    {
        if ($persone === []) {
            return 0;
        }
        $conto = ContoContabile::where('condominio_id', $piano->condominio_id)->where('ruolo', AccontiDellePersone::RUOLO)->whereNull('deleted_at')->first();
        if ($conto === null) {
            return 0;
        }

        $scrittura = null;
        $totale = 0;
        foreach ($persone as $persona) {
            $rimasto = $this->acconti->saldoUtilePerLEmissione((int) $piano->condominio_id, (int) $persona, (int) $piano->gestione_id, $this->esercizioDelPiano($piano));
            if ($rimasto <= 0) {
                continue;
            }
            foreach (self::passiDelloScalo($rimasto, $quoteEmesse->where('anagrafica_id', $persona)->sortBy('id')) as ['quota' => $quota, 'importo' => $x]) {
                $scrittura ??= ScritturaContabile::create([
                    'condominio_id'      => $piano->condominio_id,
                    'esercizio_id'       => $esercizioId,
                    'gestione_id'        => $piano->gestione_id,
                    'data_registrazione' => DateHelper::oggiUtente(),
                    'data_competenza'    => $dataCompetenza,
                    'causale'            => 'Acconto scalato dalla rata n. ' . $rata->numero_rata,
                    'tipo_movimento'     => 'storno_credito',
                    'stato'              => 'registrata',
                    'created_by'         => $utenteId,
                ]);
                $scrittura->righe()->create([
                    'conto_contabile_id' => $conto->id, 'anagrafica_id' => $persona, 'immobile_id' => $quota->immobile_id, 'tipo_riga' => 'dare', 'importo' => $x,
                    'note' => 'Acconto scalato dalla rata n. ' . $rata->numero_rata,
                ]);
                $this->scriviLaQuota($scrittura, $contoCrediti, $quota, $rata, $x, $persona, $dataCompetenza, 'Acconto scalato sulla rata n. ' . $rata->numero_rata);
                $totale += $x;
            }
        }

        return $totale;
    }

    /**
     * La regola dello scalo, una sola per chi scala ({@see scala()}) e per chi dice prima dove lo scalo andrà (la stampa «Solo quanto resta» dello
     * scadenziario, {@see QuantoRestaDaPagare}): l'acconto va sulle quote nell'ordine dato, solo su quelle sopra zero, per `min(rimasto, importo −
     * importo_pagato)`; quel che avanza aspetta la rata dopo. Non scrive niente: dice i passi.
     *
     * @param  iterable<RataQuote>  $quote  le quote della persona, nell'ordine in cui lo scalo le prende
     * @return list<array{quota: RataQuote, importo: int}>
     */
    public static function passiDelloScalo(int $acconto, iterable $quote): array
    {
        $passi = [];
        $rimasto = $acconto;
        foreach ($quote as $quota) {
            if ($rimasto <= 0) {
                break;
            }
            if ((int) $quota->importo <= 0) {
                continue;
            }
            $x = min($rimasto, (int) $quota->importo - (int) $quota->importo_pagato);
            if ($x <= 0) {
                continue;
            }
            $passi[] = ['quota' => $quota, 'importo' => $x];
            $rimasto -= $x;
        }

        return $passi;
    }

    /**
     * Gli acconti che lo scalo userebbe per le rate del piano, persona per persona: il saldo per l'esercizio del piano nella sua gestione, lo stesso di
     * {@see scala()} e di {@see proposte()} (gli acconti «per l'esercizio dopo» solo per un piano di un esercizio seguente, decisione 1352 (2)).
     *
     * @return array<int, array{saldo:int, data:?string, quanti:int}>  persona => lettura di {@see AccontiDellePersone::saldi()}
     */
    public function accontiDelPiano(PianoRate $piano): array
    {
        if ($piano->gestione_id === null) {
            return [];
        }
        $gestione = (int) $piano->gestione_id;
        $esito = [];
        foreach ($this->acconti->saldiPerLEmissione((int) $piano->condominio_id, $this->esercizioDelPiano($piano), $gestione) as $persona => $perGestione) {
            if (isset($perGestione[$gestione]) && (int) $perGestione[$gestione]['saldo'] > 0) {
                $esito[(int) $persona] = $perGestione[$gestione];
            }
        }

        return $esito;
    }

    /**
     * La metà dello scalo che porta l'acconto sulla quota: la riga AVERE «Crediti verso condomini» con la persona, la rata e l'unità della quota, il
     * pagamento nella pivot `quota_scrittura` e il nuovo stato della quota. La riga DARE sul conto degli anticipi la scrive chi chiama: lo scalo ne scrive
     * una per quota, lo spostamento di un acconto su più rate (Coda 1078, {@see \App\Actions\Gestionale\Movimenti\SpostaAccontoAction}) una sola.
     */
    public function scriviLaQuota(ScritturaContabile $scrittura, ContoContabile $contoCrediti, RataQuote $quota, Rata $rata, int $importo, int $personaId,
        string $dataPagamento, string $nota): void
    {
        $scrittura->righe()->create([
            'conto_contabile_id' => $contoCrediti->id, 'anagrafica_id' => $personaId, 'rata_id' => $rata->id, 'immobile_id' => $quota->immobile_id, 'tipo_riga' => 'avere',
            'importo' => $importo, 'note' => $nota,
        ]);
        $quota->pagamenti()->attach($scrittura->id, ['importo_pagato' => $importo, 'data_pagamento' => $dataPagamento]);
        $quota->ricalcolaStato();
    }

    /**
     * Toglie gli scali di acconto di una rata: l'acconto torna alla persona. Per l'annullamento dell'emissione, che altrimenti si rifiuterebbe per i
     * «crediti già usati». Restituisce i centesimi di acconto tornati.
     */
    public function toglieDallaRata(Rata $rata): int
    {
        $conti = AccontiDellePersone::contiDegliAnticipi((int) $rata->pianoRate->condominio_id);
        $scritture = ScritturaContabile::query()->where('tipo_movimento', 'storno_credito')->whereNull('scrittura_padre_id')
            ->whereHas('righe', fn ($q) => $q->where('tipo_riga', 'dare')->whereIn('conto_contabile_id', $conti ?: [0]))
            ->whereHas('righe', fn ($q) => $q->where('rata_id', $rata->id))
            ->get();
        // Le righe si cancellano in blocco, senza gli eventi dei modelli: la guardia degli esercizi si chiede qui (1.13.0-beta.2, A4).
        \App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi::controllaLeScritture($scritture->pluck('id'), 'gli scali di acconto della rata');
        $tornato = 0;
        foreach ($scritture as $s) {
            $quote = RataQuote::whereIn('id', DB::table('quota_scrittura')->where('scrittura_contabile_id', $s->id)->pluck('rate_quota_id'))->get();
            $tornato += (int) DB::table('quota_scrittura')->where('scrittura_contabile_id', $s->id)->sum('importo_pagato');
            DB::table('quota_scrittura')->where('scrittura_contabile_id', $s->id)->delete();
            $s->righe()->delete();
            $s->forceDelete();
            foreach ($quote as $q) {
                $q->ricalcolaStato();
            }
        }

        return $tornato;
    }

    /**
     * Toglie lo scalo di una persona, per quanto serve: i centesimi dati, dagli scali più recenti della sua gestione. Per lo storno dell'incasso di un
     * acconto già scalato: il denaro non c'è più, e la rata torna da pagare per quella cifra. Lo scalo si riduce riga per riga (la riga del conto degli
     * anticipi, quella della rata e la pivot della quota), così gli scali di altre persone sulla stessa scrittura non si toccano.
     *
     * @return list<array{persona_id:int, rata_id:int, numero_rata:int, data:string, importo:int}> dove era stato scalato e quanto si è tolto
     *
     * @throws \DomainException se la quota è stata portata nel nuovo da una chiusura dell'esercizio
     */
    public function toglieDellaPersona(int $condominioId, int $personaId, int $gestioneId, int $centesimi): array
    {
        $tolti = [];
        foreach ($this->scaliDaTogliere($condominioId, $personaId, $gestioneId, $centesimi) as $p) {
            $d = $p['dare'];
            $avere = $p['avere'];
            $quota = $p['quota'];
            \App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi::controllaLeScritture([(int) $d->scrittura_id], 'lo scalo dell\'acconto');

            $x = $p['importo'];
            if ($x === (int) $d->importo) {
                DB::table('righe_scritture')->whereIn('id', [$d->id, $avere->id])->delete();
                DB::table('quota_scrittura')->where('scrittura_contabile_id', $d->scrittura_id)->where('rate_quota_id', $quota->id)->delete();
            } else {
                DB::table('righe_scritture')->whereIn('id', [$d->id, $avere->id])->decrement('importo', $x);
                DB::table('quota_scrittura')->where('scrittura_contabile_id', $d->scrittura_id)->where('rate_quota_id', $quota->id)->decrement('importo_pagato', $x);
            }
            if (! DB::table('righe_scritture')->where('scrittura_id', $d->scrittura_id)->exists()) {
                ScritturaContabile::whereKey($d->scrittura_id)->forceDelete();
            }
            $quota->refresh()->ricalcolaStato();
            $tolti[] = $p['voce'];
        }

        return $tolti;
    }

    /**
     * Che cosa lo storno di questo incasso toglierebbe dagli scali, senza scrivere niente: lo stesso conto di {@see toglieDellaPersona()}, che usa
     * la stessa lettura. Per la conferma dello storno, che lo dice prima del clic. Il conto degli anticipi della persona, dopo lo storno, è quello di oggi
     * meno ciò che l'incasso (e le sue figlie) le aveva dato; se va sotto zero, la differenza si toglie dagli scali.
     *
     * @return array{tolti: list<array{persona_id:int, persona:string, rata_id:int, numero_rata:int, data:string, importo:int}>, rifiuto: ?string}
     */
    public function cheCosaTogliereLoStorno(ScritturaContabile $incasso): array
    {
        $condominioId = (int) $incasso->condominio_id;
        $conti = AccontiDellePersone::contiDegliAnticipi($condominioId);
        $famiglia = collect([$incasso])->merge($incasso->figlie)->filter(fn (ScritturaContabile $s) => $s->stato !== 'annullata');
        $dati = DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->whereIn('rs.scrittura_id', $famiglia->pluck('id')->all() ?: [0])->where('rs.tipo_riga', 'avere')->whereNotNull('rs.anagrafica_id')
            ->whereIn('rs.conto_contabile_id', $conti ?: [0])
            ->selectRaw('rs.anagrafica_id as persona_id, sc.gestione_id, SUM(rs.importo) as dato')->groupBy('rs.anagrafica_id', 'sc.gestione_id')->get();

        $acconti = app(AccontiDellePersone::class);
        $tolti = [];
        foreach ($dati as $r) {
            $netto = $acconti->nettoDi($condominioId, (int) $r->persona_id, (int) $r->gestione_id) - (int) $r->dato;
            if ($netto >= 0) {
                continue;
            }
            try {
                foreach ($this->scaliDaTogliere($condominioId, (int) $r->persona_id, (int) $r->gestione_id, -$netto) as $p) {
                    $tolti[] = $p['voce'] + ['persona' => (string) \App\Models\Anagrafica::whereKey($r->persona_id)->value('nome')];
                }
            } catch (\DomainException $e) {
                return ['tolti' => [], 'rifiuto' => $e->getMessage()];
            }
        }

        return ['tolti' => $tolti, 'rifiuto' => null];
    }

    /**
     * Gli scali di una persona che si toglierebbero per quella cifra, dai più recenti: sola lettura. Ogni passo porta le righe lette, la quota e la voce
     * che lo dice a chi legge.
     *
     * @return list<array{dare: object, avere: object, quota: RataQuote, importo: int, voce: array{persona_id:int, rata_id:int, numero_rata:int, data:string, importo:int}}>
     *
     * @throws \DomainException se la quota è stata portata nel nuovo da una chiusura dell'esercizio, o se l'acconto non c'è più (spostato o rimborsato)
     */
    private function scaliDaTogliere(int $condominioId, int $personaId, int $gestioneId, int $centesimi): array
    {
        $conti = AccontiDellePersone::contiDegliAnticipi($condominioId);
        $dare = DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->where('sc.condominio_id', $condominioId)->where('sc.gestione_id', $gestioneId)
            ->where('sc.tipo_movimento', 'storno_credito')->whereNull('sc.scrittura_padre_id')->whereNull('sc.deleted_at')
            ->where('rs.tipo_riga', 'dare')->where('rs.anagrafica_id', $personaId)->whereIn('rs.conto_contabile_id', $conti ?: [0])
            ->orderByDesc('sc.data_competenza')->orderByDesc('sc.id')->orderByDesc('rs.id')
            ->get(['rs.id', 'rs.scrittura_id', 'rs.importo', 'rs.immobile_id', 'sc.data_competenza']);

        $passi = [];
        $daTogliere = $centesimi;
        foreach ($dare as $d) {
            if ($daTogliere <= 0) {
                break;
            }
            $avere = DB::table('righe_scritture')->where('scrittura_id', $d->scrittura_id)->where('tipo_riga', 'avere')->where('anagrafica_id', $personaId)
                ->whereNotNull('rata_id')->where('id', '>', $d->id)->orderBy('id')->first();
            if ($avere === null) {
                continue;
            }
            $quota = RataQuote::where('rata_id', $avere->rata_id)->where('anagrafica_id', $personaId)
                ->when($d->immobile_id === null, fn ($q) => $q->whereNull('immobile_id'), fn ($q) => $q->where('immobile_id', $d->immobile_id))
                ->whereIn('id', DB::table('quota_scrittura')->where('scrittura_contabile_id', $d->scrittura_id)->select('rate_quota_id'))
                ->first();
            if ($quota === null) {
                continue;
            }
            $rata = Rata::find($avere->rata_id);
            if ($quota->chiusura_id !== null) {
                throw new \DomainException("L'acconto è già scalato dalla rata {$rata->numero_rata} del " . \Carbon\CarbonImmutable::parse($d->data_competenza)->format('d/m/Y')
                    . ', e la chiusura dell\'esercizio l\'ha portata nel nuovo: per stornare l\'acconto si annulla prima l\'approvazione dell\'esercizio.');
            }

            $x = min((int) $d->importo, $daTogliere);
            $passi[] = ['dare' => $d, 'avere' => $avere, 'quota' => $quota, 'importo' => $x,
                'voce' => ['persona_id' => $personaId, 'rata_id' => (int) $rata->id, 'numero_rata' => (int) $rata->numero_rata, 'data' => substr((string) $d->data_competenza, 0, 10), 'importo' => $x]];
            $daTogliere -= $x;
        }

        // Coda 1078: se, tolti gli scali che ci sono, resta da togliere qualcosa, l'acconto non è più lì: l'hanno spostato o rimborsato. Lo storno
        // dell'incasso si rifiuta, invece di lasciare il conto degli anticipi sotto zero.
        // Se l'ha portato via una chiusura dell'esercizio («Nel conguaglio» o «Resta un acconto»), non c'è uno spostamento né un rimborso da annullare: la
        // strada è annullare l'approvazione (scettico della Coda 1078, 1).
        if ($daTogliere > 0) {
            $nome = (string) \App\Models\Anagrafica::whereKey($personaId)->value('nome');
            $gestione = \App\Services\Subentro\FrasiObbligati::gestione((string) DB::table('gestioni')->where('id', $gestioneId)->value('nome'));
            $dallaChiusura = DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
                ->where('sc.condominio_id', $condominioId)->where('sc.gestione_id', $gestioneId)->where('sc.tipo_movimento', 'chiusura')->whereNotNull('sc.chiusura_id')
                ->whereNull('sc.deleted_at')->where('rs.tipo_riga', 'dare')->where('rs.anagrafica_id', $personaId)->whereIn('rs.conto_contabile_id', $conti ?: [0])->exists();
            throw new \DomainException($dallaChiusura
                ? "L'acconto di {$nome} nella {$gestione} è passato nel nuovo esercizio con la chiusura: per stornare l'incasso si annulla prima l'approvazione dell'esercizio."
                : "L'acconto di {$nome} nella {$gestione} è già stato spostato o rimborsato: annulla prima lo spostamento o il rimborso dall'estratto conto, poi storna l'incasso.");
        }

        return $passi;
    }

    /** Se tutto il pagato delle quote della rata è lo scalo di un acconto: nessun incasso, nessun credito usato o rimborsato. */
    public function soloScali(Rata $rata): bool
    {
        $conti = AccontiDellePersone::contiDegliAnticipi((int) $rata->pianoRate->condominio_id);
        $scali = DB::table('quota_scrittura as qs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'qs.scrittura_contabile_id')
            ->where('sc.tipo_movimento', 'storno_credito')->whereNull('sc.scrittura_padre_id')->whereNull('sc.deleted_at')
            ->whereExists(fn ($e) => $e->selectRaw('1')->from('righe_scritture as rs')->whereColumn('rs.scrittura_id', 'sc.id')->where('rs.tipo_riga', 'dare')->whereIn('rs.conto_contabile_id', $conti ?: [0]))
            ->whereIn('qs.rate_quota_id', DB::table('rate_quote')->where('rata_id', $rata->id)->select('id'))
            ->groupBy('qs.rate_quota_id')->selectRaw('qs.rate_quota_id, SUM(qs.importo_pagato) as importo')->pluck('importo', 'rate_quota_id');

        foreach (DB::table('rate_quote')->where('rata_id', $rata->id)->where('importo_pagato', '!=', 0)->get(['id', 'importo_pagato']) as $q) {
            if ((int) ($scali[$q->id] ?? 0) !== (int) $q->importo_pagato) {
                return false;
            }
        }

        return true;
    }

    /**
     * Gli scali di acconto di una rata, in centesimi: la parte di `importo_pagato` che non è un incasso né un credito usato, per sapere se l'annullamento
     * dell'emissione ha davvero degli incassi davanti.
     */
    public function scaliDellaRata(Rata $rata): int
    {
        $conti = AccontiDellePersone::contiDegliAnticipi((int) $rata->pianoRate->condominio_id);

        return (int) DB::table('quota_scrittura as qs')
            ->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'qs.scrittura_contabile_id')
            ->where('q.rata_id', $rata->id)->where('sc.tipo_movimento', 'storno_credito')->whereNull('sc.scrittura_padre_id')->whereNull('sc.deleted_at')
            ->whereExists(fn ($e) => $e->selectRaw('1')->from('righe_scritture as rs')->whereColumn('rs.scrittura_id', 'sc.id')->where('rs.tipo_riga', 'dare')->whereIn('rs.conto_contabile_id', $conti ?: [0]))
            ->sum('qs.importo_pagato');
    }
}
