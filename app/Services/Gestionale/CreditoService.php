<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\EventoTipo;
use App\Helpers\MoneyHelper;
use Carbon\Carbon;
use App\Models\Evento;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\RataQuote;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CreditoService
{
    /**
     * Memoria della richiesta per `creditoRataZeroSpendibile()`, indicizzata «piano:anagrafica».
     *
     * È una proprietà e non una chiave del contenitore perché il servizio è registrato
     * `scoped` (vedi `AppServiceProvider`): `app()->instance()` sopravvive al **processo**, non
     * alla richiesta, e sotto un runtime persistente il valore si congelerebbe — cioè tornerebbe
     * esattamente lo snapshot che questo metodo esiste per evitare.
     *
     * @var array<string,int>
     */
    private array $memoRataZero = [];

    /** Memoria della richiesta per `creditoGiaDichiarato()` («piano:anagrafica») e `creditoGiaDichiaratoNellaGestione()` («g» gestione «:anagrafica») => le segnalazioni con il credito. @var array<string,array{aperte: array<int,array{chiesto:int, dal:?string}>, rate: list<int>}> */
    private array $memoDichiarato = [];

    /** Memoria della richiesta per `creditoUsatoAltrove()`. @var array<string,int> */
    private array $memoUsatoAltrove = [];

    /**
     * Credito disponibile di una singola anagrafica in un condominio,
     * raggruppato per gestione. Copre entrambe le forme di credito: saldo
     * iniziale a importo negativo e quote strapagate.
     *
     * @param  array<int, true>  $rateNascoste  {@see nettoDellaPersona()}
     * @return array{totale_cents:int, totale_formatted:string, per_gestione:array<int,array{gestione_id:int|null,gestione_nome:string,importo_cents:int,importo_formatted:string}>}
     */
    public function perAnagrafica(int $condominioId, int $anagraficaId, array $rateNascoste = []): array
    {
        $quote = $this->queryCreditoBase($condominioId)
            ->where('anagrafica_id', $anagraficaId)
            ->get();

        $perGestione = $quote
            ->groupBy(fn($q) => $q->rata->pianoRate->gestione_id ?? 0)
            ->map(function ($gruppo) {
                $primo = $gruppo->first();
                $importoCents = $gruppo->sum(fn($q) => $q->credito_disponibile);

                return [
                    'gestione_id'       => $primo->rata->pianoRate->gestione_id ?? null,
                    'gestione_nome'     => $primo->rata->pianoRate->gestione->nome ?? 'Generica',
                    'importo_cents'     => $importoCents,
                    'importo_formatted' => MoneyHelper::format($importoCents),
                ];
            })
            ->filter(fn($g) => $g['importo_cents'] > 0)
            ->values()
            ->toArray();

        $totaleCents = array_sum(array_column($perGestione, 'importo_cents'));

        return [
            'totale_cents'     => $totaleCents,
            'totale_formatted' => MoneyHelper::format($totaleCents),
            'per_gestione'     => $perGestione,
            'compensabile'     => $this->compensabile(
                $quote,
                $this->debitiDellaPersona($condominioId, $anagraficaId, $rateNascoste),
                $totaleCents,
            ),
        ];
    }



    /**
     * Il credito della persona come lo dice il suo estratto conto: il **netto** sulle rate emesse, con il lordo accanto.
     *
     * `perAnagrafica()` somma il credito di tutte le quote a credito, anche delle rate in bozza, e non toglie il debito delle altre quote: è la
     * fotografia di dove il credito sta, e la usano il «compensabile» e lo spaccato per gestione. Accanto a un saldo da versare però diceva
     * «Credito disponibile € 120,00» a chi doveva ancora € 60,00. Qui il credito delle quote delle rate emesse meno il debito aperto delle
     * rate emesse della stessa persona, in tutte le sue unità, **gestione per gestione**: il credito di una gestione copre da sé solo le rate della
     * sua, quindi € 120,00 di credito sull'ordinaria e € 200,00 da pagare sui lavori restano «€ 120,00 di credito» e «€ 200,00 da versare», non
     * «€ 80,00 da versare». Il «Credito disponibile» è la somma dei crediti che restano nelle gestioni, il «da versare» la somma dei debiti.
     * Il credito di un'altra persona non entra mai: le quote sono tutte di questa anagrafica. Di una rata in bozza, che non è ancora a giornale,
     * conta la sola parte già nei conti: a credito quello che «Rimborsa» offre (il riporto da un esercizio passato o il versato oltre la quota), a
     * debito quello che resta del riporto; il resto del suo credito resta nel lordo. La rata 0 conta intera anche in bozza: porta il pregresso
     * degli esercizi passati, debito o credito che c'è già.
     *
     * Con `$rateNascoste` è il netto che legge il condòmino: una rata emessa «senza avvisi» non si vede nel portale finché lo studio non la pubblica (Coda
     * 1218, decisione 1665), e conta come se non fosse ancora emessa. Sala ha tre rate nascoste da € 427,25: per lo studio deve € 1.281,75, nel portale
     * niente. Il debito degli anni prima che una rata nascosta porta con sé resta, perché il condòmino lo vedeva già.
     *
     * @param  array<int, true>  $rateNascoste  le rate emesse che il condòmino non vede, per `rate.id`; vuoto per lo studio
     * @return array<string,mixed> le chiavi di `perAnagrafica()`, più `lordo_cents`, `netto_cents` (il credito netto, mai negativo),
     *                             `da_versare_cents` (il debito netto, mai negativo), in centesimi, e `netto_per_gestione` (una riga per gestione
     *                             con `credito_cents`, `da_versare_cents` e la `frase`), e `conguaglio_cents`, la parte che viene dai saldi non
     *                             ancora in un piano rate (con il segno dei saldi), dei passaggi, del riporto di «Approva il …» o scritti a mano;
     *                             `parti_per_gestione` (il credito, il debito e la parte del debito su rate non emesse, prima del netto) e
     *                             `conguaglio_righe` (le righe di quei saldi)
     */
    public function nettoDellaPersona(int $condominioId, int $anagraficaId, array $rateNascoste = []): array
    {
        $credito = $this->perAnagrafica($condominioId, $anagraficaId, $rateNascoste);

        // Il netto per gestione: il credito di una gestione copre da sé solo le rate della sua (decide l'amministratore se usarlo su un'altra),
        // quindi il credito dell'ordinaria non toglie dal debito dei lavori. La chiave 0 raccoglie una quota di un piano senza gestione.
        $gestioni = [];
        $quoteACredito = $this->queryCreditoBase($condominioId)
            ->where('anagrafica_id', $anagraficaId)
            ->whereHas('rata', fn ($r) => $r->where(fn ($w) => $w->where('stato', '!=', 'bozza')->orWhere('numero_rata', 0)))
            ->get()
            ->reject(fn (RataQuote $q) => isset($rateNascoste[(int) $q->rata_id]) && (int) $q->rata->numero_rata !== 0);
        foreach ($quoteACredito as $q) {
            $id = (int) ($q->rata->pianoRate->gestione_id ?? 0);
            $gestioni[$id] ??= ['nome' => $q->rata->pianoRate->gestione->nome ?? null, 'credito' => 0, 'debito' => 0];
            $gestioni[$id]['credito'] += (int) $q->credito_disponibile;
        }
        $debiti = $this->debitiDellaPersona($condominioId, $anagraficaId, $rateNascoste)
            ->filter(fn (array $d) => $d['emessa'] || (int) $d['numero_rata'] === 0);
        // Il debito su rate non ancora emesse (la rata 0 in bozza qui, il riporto delle altre rate in bozza sotto): il portale lo mostra a parte.
        $nonEmesso = [];
        foreach ($debiti as $d) {
            $id = (int) ($d['gestione_id'] ?? 0);
            $gestioni[$id] ??= ['nome' => $d['gestione_id'] === null ? null : $d['gestione_nome'], 'credito' => 0, 'debito' => 0];
            $gestioni[$id]['debito'] += (int) $d['residuo_cents'];
            if (! $d['emessa']) {
                $nonEmesso[$id] = ($nonEmesso[$id] ?? 0) + (int) $d['residuo_cents'];
            }
        }
        // Delle altre rate in bozza conta la sola parte già nei conti (Coda 848): a credito è quello che «Rimborsa» offre
        // (`RataQuote::creditoRimborsabile`: il riporto a credito non ancora usato, o il versato oltre la quota), a debito quello che resta del
        // riporto da un esercizio passato, che il saldo dell'estratto conta già, qualunque sia il segno della quota: anche se le entrate dell'anno la
        // portano a zero o sotto. La spesa dell'anno e le entrate dell'anno aspettano l'emissione. Il riporto a credito che una quota ha già scontato
        // (quello che «Rimborsa» non offre) non è credito disponibile, ma toglie dal riporto a debito delle altre rate in bozza della stessa gestione:
        // si compensano rata per rata, e il saldo li conta insieme.
        $contoPassate = ContoContabile::where('condominio_id', $condominioId)->where('ruolo', 'passate_gestioni')->whereNull('deleted_at')->value('id');
        $contoPassate = $contoPassate === null ? null : (int) $contoPassate;
        $quoteInBozza = RataQuote::whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominioId))
            ->whereHas('rata', fn ($r) => $r->where('numero_rata', '!=', 0)
                ->where(fn ($w) => $w->where('stato', 'bozza')->orWhereIn('rate.id', array_keys($rateNascoste))))
            ->where('anagrafica_id', $anagraficaId)
            ->with(['rata.pianoRate.gestione:id,nome'])
            ->get()
            // Una quota nascosta si legge come il giorno prima dell'emissione: senza la sua scrittura (solo in memoria, non si salva).
            ->each(fn (RataQuote $q) => isset($rateNascoste[(int) $q->rata_id]) ? $q->setAttribute('scrittura_contabile_id', null) : null);
        $riportoInBozza = [];
        $totaleScontato = 0;
        foreach ($quoteInBozza as $q) {
            $aCredito = $q->creditoRimborsabile($contoPassate);
            $riporto = $q->componenti()['riporto'];
            // Un versato negativo su una quota di spesa è denaro uscito (un rimborso scritto su una rata non emessa): il saldo lo conta, e conta anche qui.
            $aDebito = $riporto > 0 || (int) $q->importo > 0 ? max(0, $riporto - (int) $q->importo_pagato) : 0;
            $scontato = 0;
            if ($riporto < 0 && $q->scrittura_contabile_id === null) {
                $uscito = $contoPassate === null ? 0 : $q->creditoUscitoDaPassate($contoPassate);
                $scontato = max(0, -$riporto - $uscito - $q->creditoSuPassate($contoPassate));
            }
            if ($aCredito === 0 && $aDebito === 0 && $scontato === 0) {
                continue;
            }
            $id = (int) ($q->rata->pianoRate->gestione_id ?? 0);
            $gestioni[$id] ??= ['nome' => $q->rata->pianoRate->gestione->nome ?? null, 'credito' => 0, 'debito' => 0];
            $gestioni[$id]['credito'] += $aCredito;
            $riportoInBozza[$id] ??= ['debito' => 0, 'scontato' => 0];
            $riportoInBozza[$id]['debito'] += $aDebito;
            $riportoInBozza[$id]['scontato'] += $scontato;
            $totaleScontato += $scontato;
        }
        // Il credito scontato oltre il debito non si aggiunge al «Credito disponibile»: non si può né rimborsare né compensare.
        foreach ($riportoInBozza as $id => $r) {
            $gestioni[$id]['debito'] += max(0, $r['debito'] - $r['scontato']);
            $nonEmesso[$id] = ($nonEmesso[$id] ?? 0) + max(0, $r['debito'] - $r['scontato']);
        }
        // I saldi che nessun piano rate ha ancora preso ({@see saldiNonInUnPiano()}): il conguaglio di un passaggio di proprietà, il riporto di «Approva il …» e
        // i saldi scritti a mano (Coda 903, decisione 1662). Stanno nei saldi della gestione, e il saldo dell'estratto li conta già. Senza, la scheda diceva
        // «€ 60,00 da versare» a chi, con il conguaglio, è a credito, e «€ 255,62» a Conti, che con i € 308,40 riportati dal 2026 ne deve € 564,02. Con il
        // loro segno: positivo è un debito, negativo un credito. Dei passaggi tutte le righe, anche quelle dell'arretrato di una successione: pareggiano la
        // quota che il piano calcola ancora per il defunto, come nel saldo.
        $conguaglio = 0;
        $nettoDeiSaldi = [];
        $saldiLiberi = $this->saldiNonInUnPiano($condominioId, $anagraficaId);
        foreach ($saldiLiberi as $saldo) {
            $id = (int) ($saldo->gestione_id ?? 0);
            $gestioni[$id] ??= ['nome' => $saldo->gestione?->nome, 'credito' => 0, 'debito' => 0];
            $importo = (int) $saldo->saldo_iniziale;
            $gestioni[$id][$importo > 0 ? 'debito' : 'credito'] += abs($importo);
            $nettoDeiSaldi[$id] = ($nettoDeiSaldi[$id] ?? 0) + $importo;
            $conguaglio += $importo;
        }
        // Nel portale, la parte del conguaglio a credito che paga le rate che la persona non vede ancora: non è un credito suo.
        $sulleNascoste = $this->conguaglioSulleNascoste($condominioId, $anagraficaId, $rateNascoste);
        foreach ($sulleNascoste as $x) {
            $gestioni[$x['gestione_id']]['credito'] -= $x['importo'];
        }
        // L'acconto già versato nella gestione copre il debito che nessuna rata emessa chiede ancora, i saldi e il riporto su una rata in bozza: si scala dalle
        // rate quando si emettono, e intanto la persona non deve sentirsi chiedere due volte la stessa cifra. È la regola dei solleciti (decisione 1311,
        // `ElencoRateScadute::nonEmesse()`), senza la parte versata «per l'esercizio dopo» (1352 (2)) e mai oltre quel debito. Il caso: Conti deve € 308,40
        // riportati dal 2026 e ne ha versati € 100,00 prima che ci sia un piano: da versare € 208,40.
        $copertoDagliAcconti = [];
        $nonInRata = array_filter(array_unique([...array_keys($nettoDeiSaldi), ...array_keys($nonEmesso)]),
            fn (int $id) => max(0, $nettoDeiSaldi[$id] ?? 0) + ($nonEmesso[$id] ?? 0) > 0);
        if ($nonInRata !== []) {
            $acconti = app(AccontiDellePersone::class)->saldi($condominioId, [$anagraficaId])[$anagraficaId] ?? [];
            foreach ($nonInRata as $id) {
                $utile = (int) ($acconti[$id]['utile'] ?? 0);
                $suiSaldi = min($utile, max(0, $nettoDeiSaldi[$id] ?? 0));
                $sulleBozze = min($utile - $suiSaldi, $nonEmesso[$id] ?? 0);
                if ($suiSaldi + $sulleBozze > 0) {
                    $gestioni[$id]['debito'] -= $suiSaldi + $sulleBozze;
                    $nonEmesso[$id] = ($nonEmesso[$id] ?? 0) - $sulleBozze;
                    $copertoDagliAcconti[$id] = $suiSaldi;
                }
            }
        }

        $perGestione = [];
        foreach ($gestioni as $id => $g) {
            $netto = $g['credito'] - $g['debito'];
            if ($netto === 0) {
                continue;
            }
            $perGestione[] = [
                'gestione_id'      => $id === 0 ? null : $id,
                'gestione_nome'    => $g['nome'] ?? 'Senza gestione',
                'credito_cents'    => max(0, $netto),
                'da_versare_cents' => max(0, -$netto),
                // Compatibile con lo spaccato di `perAnagrafica()`: l'importo è il credito della gestione, zero se lì resta da versare.
                'importo_cents'    => max(0, $netto),
                'importo_formatted' => MoneyHelper::format(max(0, $netto)),
                'frase'            => $netto > 0 ? MoneyHelper::format($netto) . ' di credito' : MoneyHelper::format(-$netto) . ' da versare',
            ];
        }
        // Prima le gestioni con qualcosa da versare, poi quelle a credito; dentro, per nome.
        usort($perGestione, fn (array $a, array $b) => [$a['da_versare_cents'] === 0, $a['gestione_nome']] <=> [$b['da_versare_cents'] === 0, $b['gestione_nome']]);
        $parti = [];
        foreach ($gestioni as $id => $g) {
            $parti[(int) $id] = ['credito' => (int) $g['credito'], 'debito' => (int) $g['debito'], 'non_emesso' => (int) ($nonEmesso[$id] ?? 0)];
        }

        return $credito + [
            'lordo_cents'        => (int) $credito['totale_cents'],
            // Il credito che le rate non emesse hanno già scontato: non è disponibile, ma la scheda lo dice (decisione 870).
            'scontato_cents'     => $totaleScontato,
            'netto_cents'        => (int) array_sum(array_column($perGestione, 'credito_cents')),
            'da_versare_cents'   => (int) array_sum(array_column($perGestione, 'da_versare_cents')),
            'netto_per_gestione' => $perGestione,
            // Quanto del netto viene dai saldi non ancora in un piano rate, con il segno dei saldi (negativo: a credito della persona), da dove viene, e se
            // sono tutti conguagli di passaggi: le parole della scheda e della stampa cambiano.
            'conguaglio_cents'   => $conguaglio,
            // Quanto di quel conguaglio paga le rate che la persona non vede ancora, già tolto dal netto (solo nel portale).
            'conguaglio_sulle_nascoste_cents' => (int) array_sum(array_column($sulleNascoste, 'importo')),
            'conguaglio_origine' => $conguaglio === 0 ? null : $this->origineDeiSaldi($saldiLiberi),
            'conguaglio_dei_passaggi' => $saldiLiberi->every(fn (\App\Models\Saldo $s) => self::diUnPassaggio($s)),
            // Le parti del netto, gestione per gestione e prima di nettarle (anche quelle che si pareggiano): il credito, il debito e, del debito, la
            // parte su rate non ancora emesse. «La mia posizione» del portale le mette accanto alle sue righe (1.13.0-beta.5): da pagare meno credito
            // fa il netto di qui. La chiave 0 è la quota di un piano senza gestione.
            'parti_per_gestione' => $parti,
            // Le righe dei saldi non ancora in un piano rate, una per saldo, con il segno dei saldi: la gestione, l'unità e l'origine (il passaggio, l'esercizio
            // approvato da cui vengono, o nessuno dei due se sono scritte a mano).
            'conguaglio_righe'   => $saldiLiberi->map(fn (\App\Models\Saldo $s) => [
                'gestione_id' => $s->gestione_id === null ? null : (int) $s->gestione_id,
                'immobile_id' => $s->immobile_id === null ? null : (int) $s->immobile_id,
                'passaggio_id' => self::diUnPassaggio($s) ? (int) ($s->subentro_id ?? $s->passaggio_id) : null,
                'dal_esercizio_id' => self::diUnPassaggio($s) || $s->chiusura_id === null || $s->esercizio_origine_id === null ? null : (int) $s->esercizio_origine_id,
                'importo' => (int) $s->saldo_iniziale,
            ])->values()->all(),
            // Quanto di quei saldi, gestione per gestione, copre l'acconto già versato: il portale lo scrive come versato sulla riga.
            'saldi_coperti_dagli_acconti' => array_filter($copertoDagliAcconti),
        ];
    }

    /**
     * Quanto si può rimborsare al più, gestione per gestione: il credito netto della persona in quella gestione ({@see nettoDellaPersona()}), cioè il
     * credito delle quote meno quello che ha ancora da versare lì, rate non pagate o saldi non ancora in un piano rate. Il credito di una quota che il debito
     * della stessa gestione copre non esce dalla cassa. Una gestione che non c'è nell'elenco vale zero; la chiave 0 è la quota di un piano senza gestione.
     *
     * @return array<int,int>  [gestione_id => centesimi]
     */
    public function tettoDelRimborso(int $condominioId, int $anagraficaId): array
    {
        return collect($this->nettoDellaPersona($condominioId, $anagraficaId)['netto_per_gestione'])
            ->mapWithKeys(fn (array $g) => [(int) ($g['gestione_id'] ?? 0) => (int) $g['credito_cents']])
            ->all();
    }

    /**
     * Le gestioni in cui la persona ha da versare anche un conguaglio di passaggio non ancora assorbito (le sue righe, sommate, sono un debito): le frasi
     * del rimborso citano il conguaglio solo lì. La chiave 0 è un saldo senza gestione, come in {@see tettoDelRimborso()}.
     *
     * @return list<int>
     */
    public function gestioniConConguaglioDaVersare(int $condominioId, int $anagraficaId): array
    {
        return $this->saldiDelPassaggio($condominioId, $anagraficaId)
            ->groupBy(fn (\App\Models\Saldo $s) => (int) ($s->gestione_id ?? 0))
            ->filter(fn (Collection $righe) => (int) $righe->sum('saldo_iniziale') > 0)
            ->keys()->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Che cosa la persona ha ancora da versare nelle gestioni date, oltre alle rate, per le frasi del rimborso: «conguaglio di un passaggio» e «un saldo non
     * ancora in un piano rate», ognuna solo dove c'è davvero.
     *
     * @param  list<int>  $gestioni  la chiave 0 è un saldo senza gestione
     * @return list<string>
     */
    public function dovutoOltreLeRate(int $condominioId, int $anagraficaId, array $gestioni): array
    {
        $altri = $this->saldiNonInUnPiano($condominioId, $anagraficaId)->reject(fn (\App\Models\Saldo $s) => self::diUnPassaggio($s))
            ->groupBy(fn (\App\Models\Saldo $s) => (int) ($s->gestione_id ?? 0))->filter(fn (Collection $righe) => (int) $righe->sum('saldo_iniziale') > 0)->keys()->all();

        return array_values(array_filter([
            array_intersect($gestioni, $this->gestioniConConguaglioDaVersare($condominioId, $anagraficaId)) !== [] ? 'conguaglio di un passaggio' : null,
            array_intersect($gestioni, $altri) !== [] ? 'un saldo non ancora in un piano rate' : null,
        ]));
    }

    /**
     * I saldi non ancora in un piano rate che stanno in un esercizio diverso da quello dato, sommati con il loro segno: la scheda del credito li conta, il
     * saldo di quell'esercizio no (decisione 1222 (1) per il conguaglio dei passaggi, Coda 903 per gli altri).
     */
    public function saldiFuoriDallEsercizio(int $condominioId, int $anagraficaId, int $esercizioId): int
    {
        return (int) $this->saldiNonInUnPiano($condominioId, $anagraficaId)
            ->filter(fn (\App\Models\Saldo $s) => $s->esercizio_id !== null && (int) $s->esercizio_id !== $esercizioId)->sum('saldo_iniziale');
    }

    /** Le righe dei passaggi di proprietà che nessun piano ha ancora assorbito: la coppia (`subentro_id`) e quelle legate a un passaggio (`passaggio_id`). */
    private function saldiDelPassaggio(int $condominioId, int $anagraficaId): Collection
    {
        return $this->righeLibere($condominioId, $anagraficaId)->filter(fn (\App\Models\Saldo $s) => self::diUnPassaggio($s))->values();
    }

    /**
     * Tutti i saldi della persona che nessun piano rate ha ancora preso, di ogni esercizio, come li conta il nuovo piano rate: il conguaglio dei passaggi, il
     * riporto di «Approva il …» e i saldi scritti in «Saldi iniziali» (Coda 903, decisione 1662). Senza i debiti verso i fornitori, e senza i saldi dell'unità
     * che non hanno una persona: di chi sono lo dice il piano quando li divide. I saldi della 1.7.x e della 1.8.x, che un piano ha preso senza scriverlo, si
     * riconoscono come nel saldo dell'estratto conto ({@see EstrattoContoDellaPersona::saldiLiberi()}).
     *
     * @return Collection<int, \App\Models\Saldo>
     */
    private function saldiNonInUnPiano(int $condominioId, int $anagraficaId): Collection
    {
        $righe = $this->righeLibere($condominioId, $anagraficaId);
        $altri = $righe->filter(fn (\App\Models\Saldo $s) => ! self::diUnPassaggio($s) && $s->fornitore_id === null && (int) $s->saldo_iniziale !== 0);
        if ($altri->isEmpty()) {
            return $righe->filter(fn (\App\Models\Saldo $s) => self::diUnPassaggio($s))->values();
        }
        $condominio = \App\Models\Condominio::find($condominioId);
        $persona = \App\Models\Anagrafica::find($anagraficaId);
        $liberi = [];
        foreach (\App\Models\Esercizio::whereIn('id', $altri->pluck('esercizio_id')->unique()->all())->get() as $esercizio) {
            $liberi += array_fill_keys(app(EstrattoContoDellaPersona::class)->saldiLiberi($condominio, $esercizio, $persona)->pluck('id')->all(), true);
        }

        return $righe->filter(fn (\App\Models\Saldo $s) => self::diUnPassaggio($s) || ($altri->contains('id', $s->id) && isset($liberi[$s->id])))->values();
    }

    /**
     * Quanto del conguaglio a credito di un passaggio paga le rate emesse «senza avvisi» che la persona non vede ancora nel portale. Il caso: Sarti ha pagato le
     * rate 1 e 2 del 2026, la 3 e la 4 (€ 337,64) sono emesse e non pubblicate, e vende dal 10/05. Il conguaglio a suo credito, € 436,63, comprende i mesi delle
     * rate 3 e 4: senza toglierle il portale diceva € 436,63 di credito, e dopo «Pubblica nascoste» € 98,99. Adesso € 98,99 subito, come lo studio.
     *
     * Una riga per gestione, unità ed esercizio del conguaglio: l'estratto del condòmino toglie le sole righe del suo esercizio dal saldo iniziale.
     *
     * @param  array<int, true>  $rateNascoste
     * @return list<array{gestione_id: int, esercizio_id: ?int, importo: int}>
     */
    public function conguaglioSulleNascoste(int $condominioId, int $anagraficaId, array $rateNascoste): array
    {
        if ($rateNascoste === []) {
            return [];
        }
        $crediti = $this->righeLibere($condominioId, $anagraficaId)->filter(fn (\App\Models\Saldo $s) => self::diUnPassaggio($s))
            ->groupBy(fn (\App\Models\Saldo $s) => (int) $s->gestione_id . '|' . (int) $s->immobile_id . '|' . (int) $s->esercizio_id)
            ->map(fn (Collection $righe) => -(int) $righe->sum('saldo_iniziale'))->filter(fn (int $c) => $c > 0);
        if ($crediti->isEmpty()) {
            return [];
        }
        // Ciò che resta di ogni rata nascosta, senza il debito degli anni prima, che la persona vede già.
        $restano = [];
        foreach (RataQuote::whereIn('rata_id', array_keys($rateNascoste))->where('anagrafica_id', $anagraficaId)->where('importo', '>', 0)->with('rata.pianoRate')->get() as $q) {
            $k = (int) ($q->rata?->pianoRate?->gestione_id ?? 0) . '|' . (int) $q->immobile_id;
            $debitoDiPrima = max(0, $q->componenti()['riporto'] - (int) $q->importo_pagato);
            $restano[$k] = ($restano[$k] ?? 0) + max(0, (int) $q->importo - (int) $q->importo_pagato - $debitoDiPrima);
        }
        $esito = [];
        foreach ($crediti as $chiave => $credito) {
            [$gestione, $unita, $esercizio] = array_map('intval', explode('|', (string) $chiave));
            $parte = min($credito, $restano[$gestione . '|' . $unita] ?? 0);
            if ($parte > 0) {
                $restano[$gestione . '|' . $unita] -= $parte;
                $esito[] = ['gestione_id' => $gestione, 'esercizio_id' => $esercizio === 0 ? null : $esercizio, 'importo' => $parte];
            }
        }

        return $esito;
    }

    /** I saldi della persona con `is_applicato` falso, nell'ordine in cui sono nati. */
    private function righeLibere(int $condominioId, int $anagraficaId): Collection
    {
        return \App\Models\Saldo::where('condominio_id', $condominioId)->where('anagrafica_id', $anagraficaId)->where('is_applicato', false)
            ->with('gestione:id,nome')->orderBy('id')
            ->get(['id', 'gestione_id', 'immobile_id', 'saldo_iniziale', 'subentro_id', 'passaggio_id', 'esercizio_id', 'fornitore_id', 'chiusura_id', 'esercizio_origine_id']);
    }

    private static function diUnPassaggio(\App\Models\Saldo $s): bool
    {
        return $s->subentro_id !== null || $s->passaggio_id !== null;
    }

    /**
     * Da dove vengono i saldi non ancora in un piano rate, per la scheda dell'estratto conto: il conguaglio dei passaggi ({@see origineDelConguaglio()}), «Saldo
     * del 2026» per il riporto di «Approva il 2026», «Saldo iniziale del 2027» per quelli scritti a mano; di più provenienze, quanti sono.
     *
     * @return array{frase: string, nei_saldi: ?string}
     */
    private function origineDeiSaldi(Collection $saldi): array
    {
        $altri = $saldi->reject(fn (\App\Models\Saldo $s) => self::diUnPassaggio($s))->values();
        if ($altri->isEmpty()) {
            return $this->origineDelConguaglio($saldi);
        }
        $esercizi = \App\Models\Esercizio::whereIn('id', $saldi->pluck('esercizio_id')->merge($altri->pluck('esercizio_origine_id'))->filter()->unique()->all())->get()->keyBy('id');
        $dove = $saldi->pluck('esercizio_id')->filter()->unique();
        $detto = fn (?int $id) => $id === null || ! isset($esercizi[$id]) ? null : \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::detto($esercizi[$id], 'del');
        $frasi = $altri->map(fn (\App\Models\Saldo $s) => $s->chiusura_id !== null && $s->esercizio_origine_id !== null
            ? 'Saldo ' . $detto((int) $s->esercizio_origine_id) : 'Saldo iniziale ' . $detto((int) $s->esercizio_id))->unique()->values();

        return ['frase' => $frasi->count() === 1 && $altri->count() === $saldi->count() ? (string) $frasi->first() : $saldi->count() . ' saldi non ancora in un piano rate',
            'nei_saldi' => $dove->count() === 1 ? $detto((int) $dove->first()) : null];
    }

    /**
     * Da dove viene il conguaglio, per la scheda dell'estratto conto (1.13.0-beta.2, decisione 1232 (1)): «Conguaglio della vendita del 15/06/2025» con un
     * passaggio solo, «Conguaglio di 2 passaggi» con più; e l'esercizio dei saldi in cui sta, «del 2025», quando è uno.
     *
     * @return array{frase: string, nei_saldi: ?string}
     */
    private function origineDelConguaglio(Collection $saldi): array
    {
        $ids = $saldi->map(fn ($s) => $s->subentro_id ?? $s->passaggio_id)->filter()->unique()->values();
        $passaggi = \App\Models\Gestionale\Subentro::whereIn('id', $ids)->get(['id', 'tipo_passaggio', 'data_atto', 'decorrenza']);
        $nome = [
            'vendita' => 'della vendita', 'successione' => 'della successione', 'usufrutto' => 'dell\'usufrutto',
            'inizio_locazione' => 'dell\'inizio della locazione', 'fine_locazione' => 'della fine della locazione',
        ];
        if ($passaggi->count() === 1) {
            $p = $passaggi->first();
            $tipo = $p->tipo_passaggio instanceof \BackedEnum ? $p->tipo_passaggio->value : (string) $p->tipo_passaggio;
            $data = $p->data_atto ?? $p->decorrenza;
            $frase = 'Conguaglio ' . ($nome[$tipo] ?? 'del passaggio') . ($data ? ' del ' . Carbon::parse($data)->format('d/m/Y') : '');
        } else {
            $frase = 'Conguaglio di ' . max(2, $passaggi->count()) . ' passaggi';
        }
        $esercizi = $saldi->pluck('esercizio_id')->filter()->unique();
        $esercizio = $esercizi->count() === 1 ? \App\Models\Esercizio::find($esercizi->first()) : null;

        return ['frase' => $frase, 'nei_saldi' => $esercizio ? \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::detto($esercizio, 'del') : null];
    }

    /**
     * L'aritmetica del credito spendibile di un insieme di quote, in centesimi.
     *
     * Sta qui, statica e minuscola, perché ha **due** chiamanti che partono da collezioni
     * diverse: questa classe, che le carica per una singola anagrafica, e
     * `SyncScadenziarioWithPianoRate`, che le ha già in mano per tutte insieme e non deve
     * rifare una query a testa. La formula però dev'essere una sola: due copie della stessa
     * regola divergono alla prima modifica.
     *
     * @param  \Illuminate\Support\Collection<int,RataQuote>  $quote
     */
    public static function nettoSpendibile(Collection $quote): int
    {
        return max(0,
            (int) $quote->sum(fn (RataQuote $q) => $q->credito_disponibile)
            - (int) $quote->sum(fn (RataQuote $q) => $q->importo_residuo)
        );
    }

    /**
     * Il credito della Rata 0 di un piano ancora spendibile da un'anagrafica, in centesimi.
     *
     * È il numero che il condòmino legge nel «Salvadanaio» del portale. Vive qui e non nel
     * listener che scrive l'evento perché **quello scrive uno snapshot**: il listener gira solo
     * all'approvazione del piano e una guardia gli impedisce di riscrivere un evento già
     * creato, quindi il credito consumato dopo non lo aggiorna nessuno. Chi mostra il numero
     * deve calcolarlo al momento — vedi `EventoResource`.
     *
     * Al netto del debito che sta sulla stessa Rata 0: `credito_disponibile` è clampato a zero
     * sulle quote a debito, quindi sommarlo da solo farebbe crescere il numero su una Rata 0
     * mista. Il Salvadanaio è una dichiarazione di posizione, non l'elenco di ciò che il motore
     * riesce a prelevare.
     *
     * Memoizzato nel contenitore, che vive quanto la richiesta: la Resource gira per ogni
     * evento e un cruscotto ne mostra parecchi.
     */
    public function creditoRataZeroSpendibile(int $pianoRateId, int $anagraficaId): int
    {
        $chiave = "{$pianoRateId}:{$anagraficaId}";

        if (array_key_exists($chiave, $this->memoRataZero)) {
            return $this->memoRataZero[$chiave];
        }

        $quote = RataQuote::whereHas('rata', fn ($r) => $r
                ->where('piano_rate_id', $pianoRateId)
                ->where('numero_rata', 0))
            ->where('anagrafica_id', $anagraficaId)
            ->get();

        $valore = self::nettoSpendibile($quote);

        return $this->memoRataZero[$chiave] = $valore;
    }

    /**
     * Il credito di un piano che una persona ha chiesto di usare in segnalazioni ancora in verifica (né registrate né rifiutate) e che sta ancora sulla Rata 0,
     * in centesimi: senza toglierlo si dichiarerebbe una volta per rata. Una segnalazione di una rata con l'emissione annullata non conta finché la rata non è
     * riemessa. Se dopo la segnalazione il credito è stato usato (o restituito) senza toccare la rata segnalata, che per questo resta in verifica, quella parte
     * non si toglie una seconda volta ({@see creditoUsatoAltrove()}). `$tranneEvento` è il promemoria che si sta guardando o segnalando. Con `$conBlocco` le
     * righe si rileggono sotto lock, senza la memoria della richiesta: è la lettura di chi scrive.
     */
    public function creditoGiaDichiarato(int $pianoRateId, int $anagraficaId, ?int $tranneEvento = null, bool $conBlocco = false): int
    {
        return $this->dichiaratoSuiPiani([$pianoRateId], "{$pianoRateId}:{$anagraficaId}", $anagraficaId, $tranneEvento, $conBlocco);
    }

    /**
     * Come {@see creditoGiaDichiarato()}, ma per tutta una gestione (1.13.0-beta.6, cifra unica, decisione 1611 (2)): le richieste di credito ancora in
     * verifica sui promemoria di tutti i piani della gestione, e il credito usato dopo la richiesta senza toccare le rate segnalate letto sulle Rate 0 di
     * tutti quei piani. La cifra unica toglie il credito gestione per gestione, e la richiesta della rata A1 degli addebiti usa il credito della Rata 0
     * del preventivo: contato piano per piano, l'incasso di quella richiesta sembrava credito usato altrove, e liberava la richiesta ancora aperta sulla
     * rata 1 del preventivo, che si offriva di nuovo.
     */
    public function creditoGiaDichiaratoNellaGestione(int $gestioneId, int $anagraficaId, ?int $tranneEvento = null, bool $conBlocco = false): int
    {
        $piani = \App\Models\Gestionale\PianoRate::query()->where('gestione_id', $gestioneId)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $piani === [] ? 0 : $this->dichiaratoSuiPiani($piani, "g{$gestioneId}:{$anagraficaId}", $anagraficaId, $tranneEvento, $conBlocco);
    }

    /**
     * Il credito già chiesto e ancora in verifica sui promemoria dei piani dati ({@see creditoGiaDichiarato()}), con la memoria della richiesta sotto
     * `$chiave`.
     *
     * @param  list<int>  $pianoRateIds
     */
    private function dichiaratoSuiPiani(array $pianoRateIds, string $chiave, int $anagraficaId, ?int $tranneEvento, bool $conBlocco): int
    {
        $letto = $conBlocco ? null : ($this->memoDichiarato[$chiave] ?? null);

        if ($letto === null) {
            // Solo gli eventi della persona, e il resto si filtra qui: una condizione sul `meta` sotto lock leggerebbe, e bloccherebbe, tutti gli eventi.
            // Con il lock gli id si leggono prima, così le righe si prendono per chiave; senza, è una lettura sola (la pagina ne serve molte).
            $suoi = DB::table('anagrafica_evento')->where('anagrafica_id', $anagraficaId)->select('evento_id');
            $conCredito = Evento::whereIn('id', $conBlocco ? $suoi->pluck('evento_id')->all() : $suoi)
                ->when($conBlocco, fn ($q) => $q->lockForUpdate())
                ->get(['id', 'meta'])
                ->filter(fn (Evento $e) => ($e->meta['type'] ?? null) === EventoTipo::SCADENZA_RATA_CONDOMINO->value
                    && isset($e->meta['credito_richiesto']) && in_array((int) ($e->meta['context']['piano_rate_id'] ?? 0), $pianoRateIds, true));
            $letto = [
                'aperte' => $conCredito->filter(fn (Evento $e) => ($e->meta['status'] ?? null) === 'reported' && ! empty($e->meta['intent_usa_credito'])
                        && ($e->meta['is_emitted'] ?? null) !== false)
                    ->mapWithKeys(fn (Evento $e) => [(int) $e->id => ['chiesto' => max(0, (int) $e->meta['credito_richiesto']), 'dal' => $e->meta['reported_at'] ?? null]])
                    ->all(),
                // Le rate con una richiesta di credito non rifiutata: il credito arrivato su di loro è di quella richiesta.
                'rate' => $conCredito->reject(fn (Evento $e) => ($e->meta['status'] ?? null) === 'rejected')
                    ->map(fn (Evento $e) => (int) ($e->meta['context']['rata_id'] ?? 0))->filter()->unique()->values()->all(),
            ];
            if (! $conBlocco) {
                $this->memoDichiarato[$chiave] = $letto;
            }
        }

        $aperte = collect($letto['aperte'])->except([(int) $tranneEvento]);
        $chiesto = (int) $aperte->sum('chiesto');
        $dal = $aperte->pluck('dal')->filter()->map(fn ($d) => Carbon::parse((string) $d)->utc()->format('Y-m-d H:i:s'))->min();
        if ($chiesto === 0 || $dal === null) {
            return $chiesto;
        }

        $memo = "{$chiave}:{$dal}";
        $altrove = $conBlocco ? null : ($this->memoUsatoAltrove[$memo] ?? null);
        if ($altrove === null) {
            $altrove = $this->creditoUsatoAltrove($pianoRateIds, $anagraficaId, $dal, $letto['rate']);
            if (! $conBlocco) {
                $this->memoUsatoAltrove[$memo] = $altrove;
            }
        }

        return max(0, $chiesto - $altrove);
    }

    /**
     * Il credito uscito dalla Rata 0 della persona con le scritture di `$dal` in poi ancora registrate (una stornata non conta), meno quello arrivato sulle rate
     * con una richiesta di credito: ciò che resta è stato usato su altre rate, o restituito.
     *
     * @param list<int> $pianoRateIds
     * @param list<int> $rateSegnalate
     */
    private function creditoUsatoAltrove(array $pianoRateIds, int $anagraficaId, string $dal, array $rateSegnalate): int
    {
        return (int) DB::table('quota_scrittura as qs')
            ->join('scritture_contabili as s', 's.id', '=', 'qs.scrittura_contabile_id')
            ->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')
            ->join('rate as r', 'r.id', '=', 'q.rata_id')
            ->where('q.anagrafica_id', $anagraficaId)
            ->whereIn('r.piano_rate_id', $pianoRateIds)
            ->where('s.stato', 'registrata')
            ->where('s.created_at', '>=', $dal)
            ->get(['s.id as scrittura', 'r.id as rata', 'r.numero_rata', 'qs.importo_pagato'])
            ->groupBy('scrittura')
            ->sum(function (Collection $righe) use ($rateSegnalate) {
                $uscito = -(int) $righe->filter(fn ($x) => (int) $x->numero_rata === 0 && (int) $x->importo_pagato < 0)->sum('importo_pagato');
                $suSegnalate = (int) $righe->filter(fn ($x) => (int) $x->importo_pagato > 0 && in_array((int) $x->rata, $rateSegnalate, true))->sum('importo_pagato');

                return max(0, $uscito - $suSegnalate);
            });
    }

    /**
     * Quale debito quel credito copre davvero — non quanto credito c'è.
     *
     * Serve perché il credito, da solo, non è azionabile. Il motore lo preleva dalle quote di
     * UNA rata alla volta e verifica la capienza su quella rata (`StoreIncassoRateAction`,
     * SCRITTURA 2, col tetto per riga di `PianoCreditoIncasso`): un totale per persona non basta a
     * costruire un salvataggio che vada a buon fine. Qui il totale viene quindi spezzato in
     * `origini` — da dove si preleva — e `rate_coperte` — cosa si paga.
     *
     * ⚠️ **`origini[]['rata_id']` è una chiave di `rate`, non di `rate_quote`.** Il campo
     * omonimo dentro `dettaglio_pagamenti` del salvataggio è invece un id di **quota**
     * (`StoreIncassoRateAction:263` fa `RataQuote::findOrFail`). Due chiavi con lo stesso
     * nome su due tabelle diverse: passare l'una dove serve l'altra o solleva
     * `ModelNotFoundException`, o — peggio — trova per caso una quota esistente che
     * appartiene a un'altra rata e magari a un'altra persona, e preleva credito da lì.
     * `origini` serve a **dire** da dove viene il credito, non a costruire il payload: il
     * payload lo compone la pagina di incasso dalle righe che ha in mano.
     *
     * Due regole di perimetro, decise e non dedotte dal codice:
     *
     * - **Solo rate emesse come BERSAGLIO.** Suggerire di compensare una rata ancora in bozza
     *   proporrebbe all'amministratore un debito che per il condòmino non esiste ancora. Le
     *   bozze però entrano lo stesso nel calcolo del **netto** della loro rata: scartarle del
     *   tutto faceva uscire una rata in bozza come «solo credito», perché il suo debito
     *   spariva per strada — e la Rata 0, dove il credito da saldi iniziali vive quasi sempre,
     *   nasce proprio in bozza. Il vincolo riguarda cosa si propone di pagare, non come si
     *   misura ciò che una rata offre.
     * - **Nessun attraversamento fra gestioni.** Il motore lo consente e lo traccia, ma
     *   pretende la scelta dell'amministratore (`credito_fra_gestioni`, decisione 30.11): un
     *   suggerimento automatico non può darla per acquisita. Il credito sull'altra gestione
     *   resta nel totale e semplicemente non entra nel consiglio.
     *
     * I debiti arrivano già caricati e non vengono cercati qui: il widget di dashboard chiama
     * questo calcolo per ogni condòmino a credito, e una query per persona sarebbe un N+1 su
     * una pagina che si apre a ogni accesso.
     *
     * @param  \Illuminate\Support\Collection<int,RataQuote>  $quoteCredito
     * @param  \Illuminate\Support\Collection<int,array<string,mixed>>  $debitoPerRata
     * @return array{importo_cents:int,importo_formatted:string,residuo_credito_cents:int,residuo_credito_formatted:string,rate_coperte:array<int,array<string,mixed>>,origini:array<int,array<string,mixed>>}
     */
    private function compensabile(
        Collection $quoteCredito,
        Collection $debitoPerRata,
        int $totaleCreditoCents,
    ): array {
        // Credito e debito vanno guardati INSIEME, rata per rata, perché è così che la
        // pagina di incasso li mostra: il server aggrega le quote per rata ed espone il
        // residuo NETTO. Da quel netto discende cosa lo schermo offre davvero, e il consiglio
        // non può promettere niente di più:
        //
        //   netto < 0  → riga a credito: si può usare |netto|
        //   netto = 0  → riga «saldo misto»: il pulsante offre tutto il credito interno
        //   netto > 0  → riga a debito: il credito interno non è offerto da nessuna parte
        //
        // E il credito di una rata non può mai coprire il debito di QUELLA STESSA rata: per
        // farlo servirebbe una riga di payload positiva su di lei, e la casella dell'importo
        // compare solo dove il netto è positivo — cioè mai, nel caso che conta. Un consiglio
        // che la nominasse come bersaglio sarebbe ineseguibile.
        $perRata = [];

        foreach ($quoteCredito->groupBy('rata_id') as $rataId => $gruppo) {
            $perRata[(int) $rataId] = [
                'rata_id'       => (int) $rataId,
                'gestione_id'   => $gruppo->first()->rata->pianoRate->gestione_id ?? null,
                'data_scadenza' => optional($gruppo->first()->rata)->data_scadenza,
                'credito_cents' => (int) $gruppo->sum(fn (RataQuote $q) => $q->credito_disponibile),
                'debito_cents'  => 0,
                'debito'        => null,
            ];
        }

        foreach ($debitoPerRata as $debito) {
            $id = $debito['rata_id'];
            $perRata[$id] ??= [
                'rata_id'       => $id,
                'gestione_id'   => $debito['gestione_id'],
                'data_scadenza' => $debito['data_scadenza'],
                'credito_cents' => 0,
                'debito_cents'  => 0,
                'debito'        => null,
            ];
            $perRata[$id]['debito_cents'] = $debito['residuo_cents'];
            $perRata[$id]['debito'] = $debito;
        }

        $fonti = [];
        $bersagli = [];

        foreach ($perRata as $r) {
            $netto = $r['debito_cents'] - $r['credito_cents'];

            $offerto = $netto < 0 ? -$netto : ($netto === 0 ? $r['credito_cents'] : 0);
            if ($offerto > 0) {
                $fonti[] = [
                    'rata_id'       => $r['rata_id'],
                    'gestione_id'   => $r['gestione_id'],
                    'data_scadenza' => $r['data_scadenza'],
                    'credito_cents' => $offerto,
                ];
            }

            // Bersaglio solo se la rata è stata emessa: proporre di compensare una rata che
            // il condòmino non ha mai ricevuto sarebbe un consiglio su un debito che per lui
            // non esiste ancora.
            if ($netto > 0 && $r['debito'] !== null && ($r['debito']['emessa'] ?? true)) {
                $bersagli[] = ['residuo_netto' => $netto] + $r['debito'];
            }
        }

        $creditoPerRata = collect($fonti)->sortBy('data_scadenza')->values();
        $debitoPerRata  = collect($bersagli)->sortBy('data_scadenza')->values();

        $rateCoperte = [];
        $origini     = [];
        $totaleCompensabile = 0;

        foreach ($creditoPerRata->groupBy('gestione_id') as $gestioneId => $origineGestione) {
            $debiti = $debitoPerRata->where('gestione_id', $gestioneId)->values();
            if ($debiti->isEmpty()) {
                continue;
            }

            // Le rate più vicine a scadere si coprono per prime: è l'ordine che
            // l'amministratore si aspetta e l'unico difendibile senza chiederglielo.
            $residuiCredito = $origineGestione->map(fn ($o) => $o)->values()->all();
            $indiceOrigine  = 0;

            foreach ($debiti as $debito) {
                $daCoprire = $debito['residuo_netto'];

                $saltate = [];

                while ($daCoprire > 0 && $indiceOrigine < count($residuiCredito)) {
                    $disponibile = $residuiCredito[$indiceOrigine]['credito_cents'];

                    if ($disponibile <= 0) {
                        $indiceOrigine++;
                        continue;
                    }

                    // Mai la propria rata: vedi la nota sopra.
                    if ($residuiCredito[$indiceOrigine]['rata_id'] === $debito['rata_id']) {
                        $saltate[] = $indiceOrigine;
                        $indiceOrigine++;
                        continue;
                    }

                    $preso = min($disponibile, $daCoprire);
                    $residuiCredito[$indiceOrigine]['credito_cents'] -= $preso;
                    $daCoprire -= $preso;
                    $totaleCompensabile += $preso;

                    $rataOrigine = $residuiCredito[$indiceOrigine]['rata_id'];
                    $origini[$rataOrigine] = [
                        'rata_id'       => $rataOrigine,
                        'credito_cents' => ($origini[$rataOrigine]['credito_cents'] ?? 0) + $preso,
                    ];
                }

                // Le origini saltate perché coincidevano con questo bersaglio tornano
                // disponibili per i bersagli successivi.
                foreach ($saltate as $i) {
                    $indiceOrigine = min($indiceOrigine, $i);
                }

                $coperto = $debito['residuo_netto'] - $daCoprire;
                if ($coperto > 0) {
                    $rateCoperte[] = [
                        'rata_id'           => $debito['rata_id'],
                        'numero_rata'       => $debito['numero_rata'],
                        'descrizione'       => $debito['descrizione'],
                        'data_scadenza'     => $debito['data_scadenza']?->format('Y-m-d'),
                        'gestione_id'       => $debito['gestione_id'],
                        'gestione_nome'     => $debito['gestione_nome'],
                        'residuo_cents'     => $debito['residuo_netto'],
                        'coperto_cents'     => $coperto,
                        'coperto_formatted' => MoneyHelper::format($coperto),
                        'copre_tutto'       => $coperto === $debito['residuo_netto'],
                    ];
                }
            }
        }

        usort($rateCoperte, fn ($a, $b) => ($a['data_scadenza'] ?? '') <=> ($b['data_scadenza'] ?? ''));

        foreach ($origini as &$origine) {
            $origine['credito_formatted'] = MoneyHelper::format($origine['credito_cents']);
        }
        unset($origine);

        // La base è il credito che le schermate mettono davvero a disposizione, non il totale
        // lordo: su una rata con credito 100 e debito 40 il lordo annuncerebbe 40 € di avanzo
        // che sono già assorbiti dal debito della stessa rata, e che nessuna riga offre.
        $creditoOfferto = (int) $creditoPerRata->sum('credito_cents');
        $residuoCredito = $creditoOfferto - $totaleCompensabile;

        $esito = [
            'importo_cents'             => $totaleCompensabile,
            'importo_formatted'         => MoneyHelper::format($totaleCompensabile),
            'residuo_credito_cents'     => $residuoCredito,
            'residuo_credito_formatted' => MoneyHelper::format($residuoCredito),
            'rate_coperte'              => $rateCoperte,
            'origini'                   => array_values($origini),
        ];

        // Serve a `frase()` per distinguere «non c'è niente da coprire» da «c'è, ma su
        // un'altra gestione»: due situazioni opposte che collassavano nella stessa riga, e la
        // seconda faceva chiudere la pagina a chi invece poteva compensare.
        // Il debito che una gestione DIVERSA da quella del credito potrebbe assorbire. Va
        // confrontato con le gestioni che offrono credito, ma **solo se ce ne sono**: quando
        // nessuna rata offre credito quella lista è vuota, `in_array` è sempre falso e ogni
        // debito finiva contato come «altrove» — su un condominio con una gestione sola la
        // frase parlava di un attraversamento che non esiste.
        $gestioniConCredito = $creditoPerRata->pluck('gestione_id')->unique()->all();

        $esito['debito_altrove_cents'] = $gestioniConCredito === []
            ? 0
            : $debitoPerRata
                ->reject(fn ($d) => in_array($d['gestione_id'], $gestioniConCredito, true))
                ->sum('residuo_netto');

        $esito['frase'] = $this->frase($esito);

        return $esito;
    }

    /**
     * La frase che trasforma un importo in un'indicazione: non «ha 200 € di credito» ma
     * «copre la Rata 1 in scadenza il 31/03/2025». Dice anche quando **non** c'è niente da
     * coprire, perché un credito fermo è un'informazione, non un silenzio.
     *
     * Vive qui e non nelle singole superfici perché le superfici sono tre — widget di
     * dashboard, Estratto Conto, emissione — e la stessa frase scritta in tre posti diverge
     * alla prima modifica. È la lezione della beta.35 applicata a un testo invece che a un
     * importo.
     *
     * @param  array<string,mixed>  $comp
     */
    private function frase(array $comp): string
    {
        if ($comp['rate_coperte'] === []) {
            // La rata aperta può esserci eccome, solo su un'altra gestione: il motore la
            // coprirebbe, chiede però la scelta dell'amministratore (decisione 30.11) che il
            // consiglio non può dare per acquisita. Dirgli «niente da coprire» lo manderebbe
            // a chiudere la pagina.
            if (($comp['debito_altrove_cents'] ?? 0) > 0) {
                return 'Le rate aperte sono su un\'altra gestione: la compensazione è possibile, '
                    .'ma va confermata da te perché attraversa ordinaria e straordinaria.';
            }

            return 'Nessuna rata aperta da coprire con questo credito.';
        }

        $prima = $comp['rate_coperte'][0];
        $nome = $prima['descrizione'] ?: 'Rata '.$prima['numero_rata'];
        $scadenza = $prima['data_scadenza']
            ? ' in scadenza il '.Carbon::parse($prima['data_scadenza'])->format('d/m/Y')
            : '';

        $testo = ($prima['copre_tutto'] ? 'Copre ' : 'Copre in parte ').$nome.$scadenza;

        $altre = count($comp['rate_coperte']) - 1;
        if ($altre > 0) {
            $testo .= $altre === 1 ? ' e un\'altra rata' : ' e altre '.$altre.' rate';
        }

        if ($comp['residuo_credito_cents'] > 0) {
            $testo .= '. Avanzano '.$comp['residuo_credito_formatted'];
        }

        return $testo.'.';
    }

    /**
     * I debiti ancora aperti, aggregati per rata e raggruppati per anagrafica.
     *
     * Una query sola per l'intero insieme di anagrafiche richiesto: è la ragione per cui la
     * firma prende una lista e non un id. `importo > importo_pagato` è la forma SQL di
     * `importo_residuo`, che è un accessor PHP e quindi non filtrabile in query; la coppia con
     * `importo > 0` esclude le quote a credito — che per costruzione non soddisfano il
     * confronto, ma è meglio dire esplicitamente da che parte si sta guardando.
     *
     * @param  array<int>  $anagraficheIds
     * @return Collection<int,Collection<int,array<string,mixed>>>  indicizzata per anagrafica_id
     */
    private function debitiAperti(int $condominioId, array $anagraficheIds): Collection
    {
        if ($anagraficheIds === []) {
            return collect();
        }

        return RataQuote::whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominioId))
            ->whereIn('anagrafica_id', $anagraficheIds)
            ->where('importo', '>', 0)
            ->whereRaw('importo > importo_pagato')
            ->with(['rata.pianoRate.gestione:id,nome'])
            ->get()
            ->groupBy('anagrafica_id')
            ->map(fn ($quoteAnagrafica) => $quoteAnagrafica
                ->groupBy('rata_id')
                ->map(function ($gruppo) {
                    $rata = $gruppo->first()->rata;

                    return [
                        'rata_id'       => (int) $gruppo->first()->rata_id,
                        // Le bozze restano nell'elenco ma non possono essere BERSAGLIO: servono
                        // a calcolare il netto della loro rata, che altrimenti uscirebbe come
                        // «solo credito» — e la Rata 0, dove il credito da saldi iniziali vive
                        // quasi sempre, nasce proprio in bozza.
                        'emessa'        => ($rata->stato ?? null) !== 'bozza',
                        'numero_rata'   => $rata->numero_rata ?? null,
                        'descrizione'   => $rata->descrizione ?? null,
                        'data_scadenza' => $rata->data_scadenza ?? null,
                        'gestione_id'   => $rata->pianoRate->gestione_id ?? null,
                        'gestione_nome' => $rata->pianoRate->gestione->nome ?? 'Generica',
                        'residuo_cents' => (int) $gruppo->sum(fn (RataQuote $q) => $q->importo_residuo),
                    ];
                })
                ->filter(fn ($d) => $d['residuo_cents'] > 0)
                ->sortBy('data_scadenza')
                ->values()
            );
    }

    /**
     * I debiti aperti di una persona; quelli su una rata che il condòmino non vede ({@see nettoDellaPersona()}) come su una rata non ancora emessa.
     *
     * @param  array<int, true>  $rateNascoste
     * @return Collection<int, array<string, mixed>>
     */
    private function debitiDellaPersona(int $condominioId, int $anagraficaId, array $rateNascoste): Collection
    {
        return $this->debitiAperti($condominioId, [$anagraficaId])->get($anagraficaId, collect())
            ->map(fn (array $d) => ['emessa' => $d['emessa'] && ! isset($rateNascoste[$d['rata_id']])] + $d);
    }

    /**
     * Elenco delle anagrafiche con credito disponibile in un condominio,
     * opzionalmente ristretto a un sottoinsieme di anagrafiche. Usato dal
     * widget dashboard (nessun filtro) e dal suggerimento di compensazione
     * all'emissione (filtrato alle anagrafiche delle rate appena emesse).
     *
     * @param  array<int>|null  $anagraficheIds
     * @return Collection<int,array{anagrafica_id:int,nome:string,totale_cents:int,totale_formatted:string}>
     */
    public function perCondominio(int $condominioId, ?array $anagraficheIds = null): Collection
    {
        $query = $this->queryCreditoBase($condominioId)
            ->whereNotNull('anagrafica_id')
            ->with('anagrafica:id,nome');

        if ($anagraficheIds !== null) {
            $query->whereIn('anagrafica_id', $anagraficheIds);
        }

        $perAnagrafica = $query->get()->groupBy('anagrafica_id');

        // I debiti di TUTTE le anagrafiche a credito in una query sola: questo elenco alimenta
        // il widget di dashboard, che si apre a ogni accesso al gestionale.
        $debiti = $this->debitiAperti($condominioId, $perAnagrafica->keys()->all());

        return $perAnagrafica
            ->map(function ($quote, $anagraficaId) use ($debiti) {
                $totaleCents = $quote->sum(fn($q) => $q->credito_disponibile);

                return [
                    'anagrafica_id'    => $quote->first()->anagrafica_id,
                    'nome'             => $quote->first()->anagrafica->nome ?? 'Condomino',
                    'totale_cents'     => $totaleCents,
                    'totale_formatted' => MoneyHelper::format($totaleCents),
                    'compensabile'     => $this->compensabile(
                        $quote,
                        $debiti->get($anagraficaId, collect()),
                        $totaleCents,
                    ),
                ];
            })
            ->filter(fn($c) => $c['totale_cents'] > 0)
            ->values();
    }

    /**
     * Il credito disponibile di oggi di più persone, per gestione, in una query sola: [anagrafica_id => [gestione_id => centesimi]].
     * La stessa regola di {@see perAnagrafica()} (le stesse quote, `credito_disponibile`), senza il consiglio del «compensabile»:
     * serve alla lettura comune dei debiti, che lo mostra accanto alla persona, e alla previsione di cassa, che toglie dal denaro
     * atteso da una persona il suo credito nella stessa gestione, mai quello di un altro.
     *
     * Con `$soloFuoriGiornale` solo le quote senza la scrittura di emissione (la rata 0 in bozza a credito e simili): il credito di una
     * quota a giornale è già nel giornale, come credito della sua (persona, unità, rata) o nettato nel residuo di una gemella a debito
     * sulla stessa chiave (una vendita seguita da una ricompra, decisione 25). La previsione di cassa somma i due e non lo conta due volte.
     *
     * @param  list<int>|null  $anagraficheIds  null = tutte
     * @return array<int, array<int, int>>
     */
    public function disponibilePerGestione(int $condominioId, ?array $anagraficheIds = null, bool $soloFuoriGiornale = false): array
    {
        $esito = [];
        $quote = $this->queryCreditoBase($condominioId)
            ->whereNotNull('anagrafica_id')
            ->when($anagraficheIds !== null, fn ($q) => $q->whereIn('anagrafica_id', $anagraficheIds))
            ->when($soloFuoriGiornale, fn ($q) => $q->whereNull('scrittura_contabile_id'))
            ->get();
        foreach ($quote as $q) {
            $gestione = (int) ($q->rata->pianoRate->gestione_id ?? 0);
            $esito[(int) $q->anagrafica_id][$gestione] = ($esito[(int) $q->anagrafica_id][$gestione] ?? 0) + (int) $q->credito_disponibile;
        }

        return $esito;
    }

    /**
     * Query di base: tutte le quote che portano credito (strapagamento o
     * saldo iniziale/anticipo negativo) in un condominio, con le relazioni
     * verso gestione già caricate per evitare N+1 nei consumer.
     */
    private function queryCreditoBase(int $condominioId)
    {
        return RataQuote::whereHas('rata.pianoRate', fn($p) => $p->where('condominio_id', $condominioId))
            ->where(function ($q) {
                $q->whereRaw('importo_pagato > importo')
                  ->orWhere('importo', '<', 0);
            })
            ->with(['rata.pianoRate.gestione:id,nome']);
    }
}
