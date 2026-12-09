<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\BudgetMovement;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Services\Gestionale\BudgetCoverageService;
use App\Services\Gestionale\SpesaPerVoceService;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\StagioneDelPiano;
use Illuminate\Support\Facades\DB;

/**
 * La parte del preventivo dell'esercizio che termina che nessun piano chiede (1.13.0-beta.2; decisioni 1159 (b) e 1160; righe K127 e K128 del
 * laboratorio). Dopo il clic dell'apertura i piani del terminato non cambiano più (1117): quella parte non si mette più a rate, e la recupererà il
 * conguaglio quando si approverà il rendiconto (1085). Il wizard lo dice prima del clic, voce per voce, con tre cifre:
 *
 * - il preventivo della voce nell'esercizio (`ImportoDellaVoce`: la fotografia se c'è, altrimenti `conti.importo`);
 * - quanto ne chiedono i piani dell'esercizio, bozze comprese (`BudgetCoverageService::analyze`, il pianificato per esercizio, come la pagina del piano);
 *   per un'ordinaria a cavallo di due esercizi (`StagioneDelPiano::dellaGestione`) i piani della gestione di ogni esercizio, perché il piano della
 *   stagione è di quello in cui comincia (Coda 987);
 * - lo speso registrato nell'esercizio, senza gli incassi da terzi (`SpesaPerVoceService`).
 *
 * Una voce compare quando il preventivo supera il chiesto. È ambra quando lo speso supera il chiesto (c'è qualcosa da recuperare, `da_recuperare`); grigia
 * quando lo speso non lo supera (per ora niente: una fattura che arriva dopo la conterà il conguaglio). Lo sforo puro, preventivo e chiesto pari ma speso
 * oltre, resta fuori: ha la sua strada nella fattura. Con la voce, quanto ne è stato ceduto con «Sposta spesa» e a quale voce (gli spostamenti stornati e
 * gli storni no).
 *
 * Contano le voci di spesa delle gestioni ordinarie dell'esercizio, senza sottovoci: le straordinarie hanno il preventivo dei lavori, che attraversa gli
 * anni (1147). Fuori le voci tecniche e i loro figli (le sopravvenienze e il ripianamento del deficit, che ripartono da € 0,00) e le spese scritte con il
 * meno, che il motore addebita in positivo.
 */
final class PreventivoNonARate
{
    /**
     * @return array{voci: list<array{id: int, nome: string, gestione: string, preventivo_cents: int, chiesto_cents: int, speso_cents: int, non_a_rate_cents: int,
     *     da_recuperare_cents: int, ceduti: list<array{a: string, importo_cents: int}>, piani: array{etichetta: string, href: string}}>, non_a_rate_cents: int, da_recuperare_cents: int,
     *     piani: ?array{etichetta: string, href: string}}
     */
    public static function dellEsercizio(Condominio $condominio, Esercizio $esercizio): array
    {
        $ordinarie = $esercizio->gestioni()->where('gestioni.tipo', 'ordinaria')->orderBy('gestioni.id')->get();
        $voci = [];
        $pianiDelleOrdinarie = collect();
        $spesaPerVoce = app(SpesaPerVoceService::class);
        $speso = $spesaPerVoce->perTipo($spesaPerVoce->perEsercizio($esercizio), $esercizio)['spese'];
        $competenza = app(CompetenzaDelPiano::class);

        foreach ($ordinarie as $gestione) {
            // Coda 987: un'ordinaria a cavallo (il riscaldamento dal 01/10/2024 al 30/09/2025) ha il piano della stagione nell'esercizio in cui comincia
            // (1085, 1117). Il preventivo della stagione lo chiedono i piani della gestione, di qualunque esercizio: nel 2025 non è «non a rate».
            $stagione = StagioneDelPiano::dellaGestione($gestione, $esercizio) !== null;
            $piani = PianoRate::query()->where('gestione_id', $gestione->id)->orderBy('id')->get()
                ->filter(fn (PianoRate $p) => $stagione || (int) ($competenza->esercizioDelPiano($p)?->id ?? 0) === (int) $esercizio->id)->values();
            // Il collegamento «Apri il piano» o «Apri i piani» porta ai piani dell'esercizio, dove il piano che manca si crea: non al piano della stagione,
            // di un altro esercizio (scettico della Coda 987).
            $pianiDelleOrdinarie = $pianiDelleOrdinarie->merge($piani->filter(fn (PianoRate $p) => (int) ($competenza->esercizioDelPiano($p)?->id ?? 0) === (int) $esercizio->id));
            $report = app(BudgetCoverageService::class)->analyze(Gestione::query()->findOrFail($gestione->id), [], [], $stagione ? null : (int) $esercizio->id, (int) $esercizio->id);
            $delPiano = self::vociDelPiano($gestione);
            // Il collegamento della voce (1229 (5)): il piano della sua gestione nell'esercizio, o l'elenco dei piani.
            $pianiDellaVoce = self::collegamentoAiPiani($condominio, $esercizio, $piani->filter(fn (PianoRate $p) => (int) ($competenza->esercizioDelPiano($p)?->id ?? 0) === (int) $esercizio->id));
            $ceduti = self::ceduti($piani->pluck('id')->map(fn ($id) => (int) $id)->all());

            foreach ($report['items'] ?? [] as $r) {
                $voce = $delPiano[(int) $r['id']] ?? null;
                if ($voce === null || ! $r['is_leaf'] || (int) $r['segno'] <= 0 || $r['spesa_negativa'] || self::tecnica($voce, $delPiano)) {
                    continue;
                }
                $preventivo = (int) $r['budget_teorico'];
                $chiesto = (int) $r['pianificato'];
                if ($preventivo <= $chiesto) {
                    continue;
                }
                $spesoDellaVoce = (int) ($speso[(int) $r['id']] ?? 0);
                $voci[] = [
                    'id' => (int) $r['id'],
                    'nome' => $r['padre'] ? $r['padre'] . ' › ' . $r['nome'] : (string) $r['nome'],
                    'gestione' => (string) $gestione->nome,
                    'preventivo_cents' => $preventivo,
                    'chiesto_cents' => $chiesto,
                    'speso_cents' => $spesoDellaVoce,
                    'non_a_rate_cents' => $preventivo - $chiesto,
                    'da_recuperare_cents' => max(0, $spesoDellaVoce - $chiesto),
                    'ceduti' => $ceduti[(int) $r['id']] ?? [],
                    'piani' => $pianiDellaVoce,
                ];
            }
        }

        return [
            'voci' => $voci,
            'non_a_rate_cents' => (int) array_sum(array_column($voci, 'non_a_rate_cents')),
            'da_recuperare_cents' => (int) array_sum(array_column($voci, 'da_recuperare_cents')),
            'piani' => $voci === [] ? null : self::collegamentoAiPiani($condominio, $esercizio, $pianiDelleOrdinarie),
        ];
    }

    /** Il piano, se le ordinarie dell'esercizio ne hanno uno solo; altrimenti l'elenco dei piani dell'esercizio, dove se ne crea uno. */
    private static function collegamentoAiPiani(Condominio $condominio, Esercizio $esercizio, \Illuminate\Support\Collection $piani): array
    {
        if ($piani->count() === 1) {
            return ['etichetta' => 'Apri il piano', 'href' => route('admin.gestionale.esercizi.piani-rate.show',
                ['condominio' => $condominio->id, 'esercizio' => $esercizio->id, 'pianoRate' => $piani->first()->id], false)];
        }

        return ['etichetta' => 'Apri i piani', 'href' => route('admin.gestionale.esercizi.piani-rate.index',
            ['condominio' => $condominio->id, 'esercizio' => $esercizio->id], false)];
    }

    /**
     * Le voci del piano dei conti della gestione, per id.
     *
     * @return array<int, Conto>
     */
    private static function vociDelPiano(Gestione $gestione): array
    {
        $piani = DB::table('piani_conti')->where('gestione_id', $gestione->id)->pluck('id')->all();

        return Conto::query()->whereIn('piano_conto_id', $piani === [] ? [0] : $piani)->get(['id', 'parent_id', 'is_tecnico'])->keyBy('id')->all();
    }

    /** Se la voce è tecnica: segnata lei, o un suo antenato (come il preventivo della proposta, `AperturaDellEsercizio::tecnica`). */
    private static function tecnica(Conto $voce, array $voci): bool
    {
        for ($c = $voce, $giri = 0; $c !== null && $giri < 10; $c = $c->parent_id === null ? null : ($voci[(int) $c->parent_id] ?? null), $giri++) {
            if ($c->is_tecnico) {
                return true;
            }
        }

        return false;
    }

    /**
     * Quanto ogni voce ha ceduto con «Sposta spesa» nei piani, per voce che l'ha ricevuto: gli spostamenti non stornati, senza gli storni.
     *
     * @param  list<int>  $piani
     * @return array<int, list<array{a: string, importo_cents: int}>>
     */
    private static function ceduti(array $piani): array
    {
        if ($piani === []) {
            return [];
        }
        $movimenti = BudgetMovement::query()->with('destinationConto:id,nome')->whereIn('piano_rate_id', $piani)->whereNull('reverses_movement_id')
            ->whereDoesntHave('storno')->orderBy('id')->get(['id', 'source_conto_id', 'destination_conto_id', 'amount']);
        $perVoce = [];
        foreach ($movimenti as $m) {
            $a = (string) ($m->destinationConto?->nome ?? '');
            $perVoce[(int) $m->source_conto_id][$a] = ($perVoce[(int) $m->source_conto_id][$a] ?? 0) + (int) $m->amount;
        }

        return array_map(fn (array $destinazioni) => array_map(fn ($a, $importo) => ['a' => (string) $a, 'importo_cents' => (int) $importo],
            array_keys($destinazioni), array_values($destinazioni)), $perVoce);
    }
}
