<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Services\CalcoloQuoteService;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\Esercizi\PianiDelNuovoPeriodo;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Support\Facades\DB;

/**
 * «Ridividi con il preventivo del nuovo anno» (tappa 7, Coda 1009, decisioni 1233 (4), 1214 e 1352 (4)): il piano fatto nell'esercizio vecchio con tutte le rate nel
 * nuovo, rimasto nel vecchio all'apertura perché la divisione di un capitolo senza tabelle cambiava (`PianiDelNuovoPeriodo`, motivo `quote`). Il capitolo
 * «Manutenzione» € 1.000,00 si divide fra Ascensorino e Cancello in proporzione ai loro importi (`CalcoloQuoteService::ripartoFraIFigli`), e gli importi sono quelli
 * dell'esercizio del piano (decisione 1214): € 600,00 e € 400,00 nel 2025, € 500,00 e € 500,00 nel preventivo 2026. Rossi (Proprietà 600/400) passa da € 440,00 a
 * € 400,00, Verdi da € 560,00 a € 600,00.
 *
 * **Quando.** Il piano è ordinario (non degli addebiti); ha le rate, tutte con la scadenza dentro il periodo di un esercizio dopo quello del piano, che esiste ed è
 * in corso, nelle gestioni del piano; nessuna rata è emessa e non ci sono incassi; l'esercizio del piano e il piano stesso si possono ancora cambiare (come
 * «Cambia esercizio»); e la divisione di almeno un capitolo cambia, e con lei le quote di almeno una persona.
 *
 * **Come si legge.** Sola lettura, il motore due volte come il ricalcolo in prova dell'apertura (`CompetenzaDelPiano::comeSeFosseIn`): con l'esercizio del piano e
 * come se il piano fosse del nuovo.
 */
final class RidivisioneDelPiano
{
    public function __construct(private readonly PianiDelNuovoPeriodo $piani)
    {
    }

    /**
     * Dove andrebbe il piano e perché no: `nuovo` è l'esercizio che contiene tutte le rate, `attuale` quello del piano, `motivo` la frase se il piano non si ridivide
     * (con la strada), null se si può.
     *
     * @return array{attuale: ?Esercizio, nuovo: ?Esercizio, motivo: ?string, rate: int, importi_uguali: bool}
     */
    public function dove(PianoRate $piano): array
    {
        $esito = fn (?string $motivo, ?Esercizio $attuale = null, ?Esercizio $nuovo = null, int $rate = 0, bool $uguali = false) => [
            'attuale' => $attuale, 'nuovo' => $nuovo, 'motivo' => $motivo, 'rate' => $rate, 'importi_uguali' => $uguali];

        if ($piano->eDegliAddebiti()) {
            return $esito('Il piano degli addebiti resta nel suo esercizio: ogni addebito è di quell\'anno.');
        }
        if ($piano->tipo !== 'ordinario') {
            return $esito('Si ridivide il piano ordinario: quello straordinario si calcola dalle fatture.');
        }
        $attuale = app(CompetenzaDelPiano::class)->esercizioDelPiano($piano);
        if ($attuale === null || ! $attuale->scrivibile()) {
            return $esito('Il piano è di un esercizio chiuso: resta lì.');
        }
        $rate = DB::table('rate')->where('piano_rate_id', $piano->id)->selectRaw('COUNT(*) as numero, MIN(data_scadenza) as dal, MAX(data_scadenza) as al, COUNT(DISTINCT importo_totale) as importi')->first();
        if ($rate === null || (int) $rate->numero === 0) {
            return $esito('Il piano non ha ancora le rate.', $attuale);
        }
        $dal = substr((string) $rate->dal, 0, 10);
        $al = substr((string) $rate->al, 0, 10);
        $nuovo = Esercizio::query()->where('condominio_id', $piano->condominio_id)->where('data_inizio', '<=', $dal)->where('data_fine', '>=', $al)
            ->where('data_inizio', '>', $attuale->data_inizio->toDateString())->orderBy('data_inizio')->first();
        if ($nuovo === null) {
            return $esito('Le rate non stanno tutte dentro un esercizio dopo quello del piano.', $attuale);
        }
        $uguali = (int) $rate->importi === 1;
        if (! $nuovo->inCorso() || $piano->gestione === null || ! $piano->gestione->esercizi()->where('esercizi.id', $nuovo->id)->exists()) {
            return $esito('Il piano passa solo nell\'esercizio in corso della sua gestione: «' . $nuovo->nome . '» non lo è.', $attuale, null, (int) $rate->numero, $uguali);
        }
        if ($piano->haRateEmesse()) {
            return $esito('Il piano ha rate emesse: si ridivide finché nessuna rata è emessa. Annulla prima le emissioni.', $attuale, $nuovo, (int) $rate->numero, $uguali);
        }
        if ($piano->haIncassiRegistrati()) {
            return $esito('Il piano ha incassi registrati: si ridivide finché non ci sono incassi. Annulla prima quei movimenti.', $attuale, $nuovo, (int) $rate->numero, $uguali);
        }
        if (($frase = $piano->fraseConguagliato('Ridividerlo', 'ricalcola il piano')) !== null) {
            return $esito($frase, $attuale, $nuovo, (int) $rate->numero, $uguali);
        }
        if (($frase = $piano->fraseDelConguaglioPortato()) !== null) {
            return $esito($frase, $attuale, $nuovo, (int) $rate->numero, $uguali);
        }
        if (($frase = $piano->fraseDaRifare('Impossibile ridividere')) !== null) {
            return $esito($frase, $attuale, $nuovo, (int) $rate->numero, $uguali);
        }
        // Le fermate fisse dell'apertura (`PianiDelNuovoPeriodo::candidati`, motivo `prima`): un passaggio che ha preso il piano, saldi che non portano il suo
        // nome, crediti residui, voci tecniche, un altro piano senza le voci, la stagione che continua. Spostato, il piano perderebbe i saldi che ha assorbito
        // (coda 1009, scettico): le stesse regole, non una copia.
        $candidato = $this->piani->candidati($piano->condominio, $attuale, $nuovo)[(int) $piano->id] ?? null;
        if ($candidato === null) {
            return $esito('Il piano non si porta ' . AperturaDellEsercizio::detto($nuovo, 'nel') . ': come all\'apertura, non è un piano che passa.', $attuale, $nuovo, (int) $rate->numero, $uguali);
        }
        if (($candidato['prima'] ?? null) !== null) {
            return $esito('Il piano non si ridivide: ' . $this->piani->fraseDelMotivo((string) $candidato['prima'], $candidato, $attuale, $nuovo, []) . '.', $attuale, $nuovo, (int) $rate->numero, $uguali);
        }

        return $esito(null, $attuale, $nuovo, (int) $rate->numero, $uguali);
    }

    /**
     * Ciò che cambierebbe, per la pagina e per la finestra: i capitoli divisi in modo diverso con le loro sottovoci, le persone che cambiano e il totale, con
     * l'`impronta` di queste cifre che il clic rimanda. Null se il piano non si ridivide o se non cambia niente. Sola lettura.
     *
     * @return array<string,mixed>|null
     */
    public function lettura(PianoRate $piano): ?array
    {
        $dove = $this->dove($piano);
        if ($dove['motivo'] !== null || $dove['nuovo'] === null || $dove['attuale'] === null) {
            return null;
        }
        /** @var Esercizio $attuale */
        $attuale = $dove['attuale'];
        /** @var Esercizio $nuovo */
        $nuovo = $dove['nuovo'];

        try {
            $capitoli = $this->capitoli($piano, $attuale, $nuovo);
            if ($capitoli === []) {
                return null;
            }
            $prima = CompetenzaDelPiano::comeSeFosseIn($piano, $attuale, fn () => $this->piani->quote($piano, $attuale));
            $dopo = CompetenzaDelPiano::comeSeFosseIn($piano, $nuovo, fn () => $this->piani->quote($piano, $nuovo));
        } catch (\Throwable) {
            // Nel dubbio il piano non offre il gesto: il ricalcolo in prova non riesce.
            return null;
        }
        $perPersona = fn (array $quote) => array_map('array_sum', $quote);
        $da = $perPersona($prima);
        $a = $perPersona($dopo);
        $cambiano = array_values(array_filter(array_unique([...array_keys($da), ...array_keys($a)]), fn ($id) => ($da[$id] ?? 0) !== ($a[$id] ?? 0)));
        if ($cambiano === []) {
            return null;
        }
        // «Oggi» è quello che il piano chiede adesso a ogni persona (`rate_quote`, saldi e pregresso compresi); «dopo» è quello più la differenza del motore, che
        // legge le voci senza i saldi: la finestra dice le cifre che poi si vedono nel piano (coda 1009, scettico).
        $inPiano = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)->whereNotNull('rate_quote.anagrafica_id')
            ->groupBy('rate_quote.anagrafica_id')->selectRaw('rate_quote.anagrafica_id as persona, SUM(rate_quote.importo) as totale')->pluck('totale', 'persona')->map(fn ($v) => (int) $v)->all();
        $nomi = Anagrafica::query()->whereIn('id', $cambiano)->pluck('nome', 'id');
        $persone = [];
        $differenza = 0;
        foreach ($cambiano as $id) {
            $oggi = (int) ($inPiano[$id] ?? 0);
            $diff = (int) ($a[$id] ?? 0) - (int) ($da[$id] ?? 0);
            $differenza += $diff;
            $persone[] = ['id' => (int) $id, 'nome' => trim((string) ($nomi[$id] ?? '')) ?: 'Un condòmino senza nome', 'oggi' => $oggi, 'dopo' => $oggi + $diff,
                'per_rata' => $dove['importi_uguali'] && $dove['rate'] > 0 ? (int) round(($oggi + $diff) / $dove['rate']) : null];
        }
        usort($persone, fn (array $x, array $y) => [mb_strtolower($x['nome']), $x['id']] <=> [mb_strtolower($y['nome']), $y['id']]);

        $totaleOggi = (int) array_sum($inPiano);
        $totaleDopo = $totaleOggi + $differenza;

        $lettura = [
            'piano_id' => (int) $piano->id,
            'piano' => (string) $piano->nome,
            'attuale' => ['id' => (int) $attuale->id, 'nome' => (string) $attuale->nome, 'anno' => self::anno($attuale), 'terminato' => $attuale->terminato()],
            'nuovo' => ['id' => (int) $nuovo->id, 'nome' => (string) $nuovo->nome, 'anno' => self::anno($nuovo)],
            'rate' => $dove['rate'],
            'capitoli' => $capitoli,
            'persone' => $persone,
            'totale_oggi' => $totaleOggi,
            'totale_dopo' => $totaleDopo,
            'totale_uguale' => $totaleOggi === $totaleDopo,
        ];
        $lettura['impronta'] = self::impronta($lettura);

        return $lettura;
    }

    /**
     * L'impronta delle cifre che la finestra mostra (decisione 1365 (1)): il piano, l'esercizio di partenza e quello di arrivo, le rate, le sottovoci di ogni
     * capitolo e le quote di ogni persona prima e dopo, in centesimi. La finestra la rimanda con il clic e il gesto la rifà: se non è la stessa, le cifre sono
     * cambiate dopo che la finestra si è aperta (il preventivo, un titolare, i millesimi) e il gesto non scrive.
     *
     * @param  array<string,mixed>  $lettura
     */
    public static function impronta(array $lettura): string
    {
        return sha1(json_encode([
            $lettura['piano_id'], $lettura['attuale']['id'], $lettura['nuovo']['id'], $lettura['rate'],
            array_map(fn (array $c) => [$c['id'], $c['importo'], array_map(fn (array $s) => [$s['id'], $s['oggi'], $s['dopo']], $c['sottovoci'])], $lettura['capitoli']),
            array_map(fn (array $p) => [$p['id'], $p['oggi'], $p['dopo'], $p['per_rata']], $lettura['persone']),
            $lettura['totale_oggi'], $lettura['totale_dopo'],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * I capitoli del piano la cui divisione fra le sottovoci cambia, con le sottovoci come sono oggi e come sarebbero ridivise.
     *
     * @return list<array{id:int, nome:string, importo:int, sottovoci: list<array{id:int, nome:string, tabelle:string, oggi:int, dopo:int}>}>
     */
    private function capitoli(PianoRate $piano, Esercizio $attuale, Esercizio $nuovo): array
    {
        $righe = DB::table('piano_rate_capitoli as pc')->join('conti', 'conti.id', '=', 'pc.conto_id')->where('pc.piano_rate_id', $piano->id)->orderBy('pc.id')->get(['conti.id', 'conti.nome', 'pc.importo']);
        $esito = [];
        foreach ($righe as $r) {
            $importo = (int) $r->importo;
            if ($importo === 0) {
                continue;
            }
            $oggi = CompetenzaDelPiano::comeSeFosseIn($piano, $attuale, fn () => (new CalcoloQuoteService())->comeLaDivideIlMotore($piano, (int) $r->id, $importo));
            $dopo = CompetenzaDelPiano::comeSeFosseIn($piano, $nuovo, fn () => (new CalcoloQuoteService())->comeLaDivideIlMotore($piano, (int) $r->id, $importo));
            ksort($oggi);
            ksort($dopo);
            if ($oggi === $dopo || count($oggi) < 2) {
                continue;
            }
            $ids = array_values(array_unique([...array_keys($oggi), ...array_keys($dopo)]));
            $nomi = DB::table('conti')->whereIn('id', $ids)->pluck('nome', 'id');
            $tabelle = DB::table('conto_tabella_millesimale as ct')->join('tabelle as t', 't.id', '=', 'ct.tabella_id')->whereIn('ct.conto_id', $ids)
                ->orderBy('t.nome')->get(['ct.conto_id', 't.nome'])->groupBy('conto_id')->map(fn ($g) => $g->pluck('nome')->unique()->implode(', '));
            $sottovoci = [];
            foreach ($ids as $id) {
                $sottovoci[] = ['id' => (int) $id, 'nome' => (string) ($nomi[$id] ?? ''), 'tabelle' => (string) ($tabelle[$id] ?? ''), 'oggi' => (int) ($oggi[$id] ?? 0), 'dopo' => (int) ($dopo[$id] ?? 0)];
            }
            $esito[] = ['id' => (int) $r->id, 'nome' => (string) $r->nome, 'importo' => $importo, 'sottovoci' => $sottovoci];
        }

        return $esito;
    }

    /** «2026» per un esercizio dentro un anno, il nome per gli altri: per le frasi della pagina. */
    public static function anno(Esercizio $e): string
    {
        return $e->data_inizio->format('Y') === $e->data_fine->format('Y') ? $e->data_inizio->format('Y') : (string) $e->nome;
    }

    /** Le cifre di un gesto per il registro: «€ 440,00». */
    public static function euro(int $centesimi): string
    {
        return MoneyHelper::format($centesimi);
    }
}
