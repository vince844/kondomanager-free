<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\NaturaGestione;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Support\Facades\DB;

/**
 * La delibera che ha approvato l'opera (decisione 322), in un posto solo: il rendiconto per persona (`ConsuntivoPerPersona`) e gli addebiti la chiamano.
 *
 * Il primo piano dell'opera è quello con la delibera **più vecchia**, a parità il numero più basso (non quello scritto per primo), fra i piani **attivi**
 * con la data. Tre esiti per un esercizio (P17 del progetto del registro delle modifiche): una sola delibera nell'esercizio del primo piano, quella; nessuna,
 * la prima dell'opera; **più delibere diverse, nessuna scelta** (`null`, con il motivo): il programma non sceglie per l'amministratore.
 */
final class DeliberaDellOpera
{
    public const FRASE_DELIBERE_DIVERSE = 'Nell\'esercizio del primo piano dell\'opera ci sono delibere con date diverse: il programma non sceglie a chi addebitare. '
        . 'Scegli la persona, o scrivi la competenza sulla fattura.';

    public function __construct(private readonly CompetenzaDelPiano $competenza) {}

    /**
     * Le delibere dei piani attivi, per esercizio del piano; la prima (del primo piano); l'esercizio del primo piano.
     *
     * @param iterable<PianoRate> $piani
     * @return array{0: array<int, list<string>>, 1: ?string, 2: ?int}
     */
    public function delibere(iterable $piani): array
    {
        $perEsercizio = [];
        $ordine = [];
        $piani = collect($piani);
        // Coda 688 (decisione 623 (4)): il piano dei lavori urgenti sulle voci non ha una delibera, ha il giorno dei lavori: vale come la delibera dell'opera,
        // così la fattura pagata senza periodo si divide come le rate.
        $urgenti = \App\Services\Riparto\GiornoDellUrgenza::perPiani($piani->filter(fn ($p) => $p->data_delibera_assemblea === null
            && $p->tipo_autorizzazione === 'urgenza')->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
        foreach ($piani as $p) {
            $giorno = $p->data_delibera_assemblea ?? ($urgenti[(int) $p->id] ?? null);
            if (! (bool) $p->attivo || $giorno === null) {
                continue;
            }
            $e = $this->competenza->esercizioDelPiano($p);
            $d = substr((string) $giorno, 0, 10);
            $perEsercizio[(int) ($e?->id ?? 0)][$d] = $d;
            $ordine[] = [$d, (int) $p->id, (int) ($e?->id ?? 0)];
        }
        sort($ordine);

        return [array_map('array_values', $perEsercizio), $ordine === [] ? null : $ordine[0][0], $ordine === [] ? null : $ordine[0][2]];
    }

    /**
     * L'esercizio con i cui millesimi si divide tutta l'opera (Coda 1039, decisione 1300): quello in cui cade la delibera del primo piano (o il giorno dei
     * lavori urgenti), se la gestione gli è legata; se no quello del primo piano. Lavori finiti prima, e ratificati l'anno dopo: quello in cui sono finiti,
     * perché è il suo rendiconto che li conguaglia, e un cambio dell'anno della ratifica lo cambierebbe anche da approvato. Null se la gestione non è
     * straordinaria o nessun piano ha una delibera: ogni esercizio si legge allora con i suoi.
     */
    public static function esercizioDeiMillesimi(int $gestioneId): ?int
    {
        return self::annoDeiMillesimi($gestioneId)['id'] ?? null;
    }

    /** Lo stesso esercizio, con la ragione: `delibera` o `fine`. @return array{id: int, perche: string}|null */
    public static function annoDeiMillesimi(int $gestioneId): ?array
    {
        $gestione = DB::table('gestioni')->where('id', $gestioneId)->first(['tipo', 'data_fine']);
        if (NaturaGestione::daStringa($gestione?->tipo) !== NaturaGestione::Straordinaria) {
            return null;
        }
        [, $prima, $delPrimo] = (new self(app(CompetenzaDelPiano::class)))->delibere(PianoRate::where('gestione_id', $gestioneId)->delRiparto()->orderBy('id')->get());
        if ($prima === null) {
            return null;
        }
        $contiene = fn (string $giorno) => DB::table('esercizi')->join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $gestioneId)
            ->whereDate('esercizi.data_inizio', '<=', $giorno)->whereDate('esercizi.data_fine', '>=', $giorno)->orderBy('esercizi.data_inizio')->value('esercizi.id');
        $dellaDelibera = $contiene($prima) ?? ($delPrimo ?: null);
        $fine = $gestione->data_fine === null ? null : substr((string) $gestione->data_fine, 0, 10);
        if ($fine !== null && $fine < $prima && ($dellaFine = $contiene($fine)) !== null && (int) $dellaFine !== (int) $dellaDelibera) {
            return ['id' => (int) $dellaFine, 'perche' => 'fine'];
        }

        return $dellaDelibera === null ? null : ['id' => (int) $dellaDelibera, 'perche' => 'delibera'];
    }

    /**
     * L'anno dei millesimi dell'opera e i valori che ne legge, unità per unità: si guardano prima e dopo aver cambiato la data di fine.
     *
     * @return array{id: int, perche: string, valori: array<int, array<int, float>>}|null
     */
    public static function millesimi(Gestione $gestione): ?array
    {
        $anno = self::annoDeiMillesimi((int) $gestione->id);
        $ultimo = $anno === null ? null : $gestione->esercizi()->orderByDesc('esercizi.data_inizio')->orderByDesc('esercizi.id')->first();
        if ($ultimo === null) {
            return null;
        }
        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestione->id)->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
        $lettore = MillesimiDellEsercizio::per($ultimo, (int) $gestione->id);
        $tabelle = array_unique(array_map(fn (object $l) => (int) $l->tabella_id, array_merge(...array_values($lettore->legami($voci)) ?: [[]])));
        $valori = array_map(fn (array $righe) => array_filter(array_map(fn (array $q) => $q['escluso'] ? 0.0 : (float) ($q['valore'] ?? 0), $righe)), $lettore->valori(array_values($tabelle)));
        ksort($valori);

        return $anno + ['valori' => array_map(function (array $v) {
            ksort($v);

            return $v;
        }, $valori)];
    }

    /**
     * La data di fine nuova cambia l'anno dei millesimi dell'opera, e le sue rate o le sue spese ci sono già: la frase che lo dice a chi l'ha scritta. Null se
     * l'anno è lo stesso, o se i due anni hanno gli stessi millesimi.
     *
     * @param  array{id: int, perche: string, valori: array<int, array<int, float>>}|null  $prima  com'era prima di salvare ({@see millesimi()})
     */
    public static function fraseDelCambio(Gestione $gestione, ?array $prima): ?string
    {
        $dopo = $prima === null ? null : self::millesimi($gestione);
        if ($dopo === null || $dopo['id'] === $prima['id'] || $dopo['valori'] == $prima['valori']) {
            return null;
        }
        $conRate = DB::table('rate')->join('piani_rate as p', 'p.id', '=', 'rate.piano_rate_id')->where('p.gestione_id', $gestione->id)->exists();
        if (! $conRate && ! DB::table('righe_scritture as r')->join('scritture_contabili as s', 's.id', '=', 'r.scrittura_id')->whereNull('s.deleted_at')->join('conti as c', 'c.id', '=', 'r.voce_spesa_id')
            ->join('piani_conti as pc', 'pc.id', '=', 'c.piano_conto_id')->where('pc.gestione_id', $gestione->id)->exists()) {
            return null;
        }
        $anno = fn (array $m) => MillesimiConIlTerminato::etichetta(Esercizio::findOrFail($m['id']));

        return 'Con questa data «' . trim((string) $gestione->nome) . '» si divide con i millesimi del ' . $anno($dopo) . ($dopo['perche'] === 'fine' ? ', l\'anno in cui è finita,' : ', l\'anno della delibera,')
            . ' e non più con quelli del ' . $anno($prima) . ': ' . ($conRate ? 'le rate già chieste non cambiano, il conguaglio sì.' : 'il conguaglio cambia.');
    }

    /**
     * Le unità che nell'anno della delibera avevano dei millesimi sulle voci date e oggi non ne hanno più (Coda 1039): un appartamento diviso in due dopo la
     * delibera. L'opera si divide ancora su di loro, e se non hanno più un titolare la quota resta scoperta: la pagina del piano dice perché.
     *
     * @param  list<int>  $voci
     * @return array<int, array{anno: string, millesimi: string}> unità => l'anno dei millesimi dell'opera e i suoi di allora
     */
    public static function unitaSenzaMillesimiOggi(int $gestioneId, array $voci): array
    {
        $esercizio = ($id = self::esercizioDeiMillesimi($gestioneId)) === null ? null : Esercizio::find($id);
        if ($esercizio === null || $voci === []) {
            return [];
        }
        $lettore = MillesimiDellEsercizio::per($esercizio, $gestioneId);
        $tabelle = [];
        foreach ($lettore->legami($voci) as $legami) {
            foreach ($legami as $l) {
                $tabelle[(int) $l->tabella_id] = (int) $l->tabella_id;
            }
        }
        $oggi = MillesimiDellEsercizio::valoriDiOggi(array_values($tabelle));
        $anni = [];
        $esito = [];
        foreach ($lettore->valori(array_values($tabelle)) as $tabella => $righe) {
            foreach ($righe as $unita => $q) {
                $adesso = $oggi[$tabella][$unita] ?? null;
                if ((float) ($q['valore'] ?? 0) > 0 && ! $q['escluso'] && ((float) ($adesso['valore'] ?? 0) === 0.0 || (bool) ($adesso['escluso'] ?? false))) {
                    $esito[(int) $unita] ??= ['anno' => $anni[$lettore->esercizioDellaTabella($tabella) ?? 0] ??= MillesimiConIlTerminato::etichetta(Esercizio::find($lettore->esercizioDellaTabella($tabella)) ?? $esercizio), 'millesimi' => number_format((float) $q['valore'], 2, '.', '')];
                }
            }
        }

        return $esito;
    }

    /**
     * Coda 688: la frase del conguaglio quando il giorno dell'opera è quello dei lavori urgenti di un piano, non una delibera: «Le spese senza periodo sulla
     * fattura vanno a chi era titolare il 02/03/2027, il giorno dei lavori urgenti scritto nel piano «…», come le rate.». Null altrimenti.
     *
     * @param iterable<PianoRate> $piani
     */
    public function fraseDellUrgenza(iterable $piani, ?string $giorno): ?string
    {
        if ($giorno === null) {
            return null;
        }
        $piani = collect($piani)->filter(fn ($p) => (bool) $p->attivo && $p->data_delibera_assemblea === null && $p->tipo_autorizzazione === 'urgenza');
        $urgenti = \App\Services\Riparto\GiornoDellUrgenza::perPiani($piani->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
        $piano = $piani->first(fn ($p) => ($urgenti[(int) $p->id] ?? null) === substr($giorno, 0, 10));

        return $piano === null ? null : 'Le spese senza periodo sulla fattura vanno a chi era titolare il '
            . \Illuminate\Support\Carbon::parse($giorno)->format('d/m/Y') . ', il giorno dei lavori urgenti scritto nel piano «' . $piano->nome . '», come le rate.';
    }

    /** La delibera dell'opera di una gestione per un esercizio: la data, o `null` con il motivo. @return array{delibera: ?string, motivo: ?string} */
    public function perEsercizio(Gestione $gestione, ?int $esercizioId): array
    {
        [$delibereDi, $prima, $esercizioDelPrimo] = $this->delibere(PianoRate::where('gestione_id', $gestione->id)->delRiparto()->orderBy('id')->get());
        $sue = $esercizioId !== null && $esercizioId === $esercizioDelPrimo ? ($delibereDi[$esercizioId] ?? []) : [];
        if (count($sue) > 1) {
            return ['delibera' => null, 'motivo' => self::FRASE_DELIBERE_DIVERSE];
        }

        return ['delibera' => count($sue) === 1 ? $sue[0] : $prima, 'motivo' => null];
    }
}
