<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scenario delle prove della tappa 7 della 1.13.0-beta.3, «il nuovo anno» (Coda 962: «Riprendi dalle spese», «La voce sale», il piano della differenza).
 *
 * NON contiene nessun it() o test, solo funzioni di supporto.
 *
 * Il caso (lo stesso dello scenario a video `scenario_nuovo_anno_video.php`, nel condominio di prova): tre unità, Rossi (Interno 1), Bianchi (2) e Galli (3),
 * con la tabella «Proprietà» 400/300/300 e «Scale» 200/400/400. Il 2025 è approvato: preventivo e spese per voce
 *   Ascensorino € 600,00 / € 620,00, Cancello € 400,00 / € 450,00 (sotto il capitolo «Manutenzione»), Assicurazione € 900,00 / € 900,00,
 *   Luce € 1.200,00 / € 1.150,00, Pulizie € 1.230,00 / € 1.310,00. Il 2026 è in corso, con gli stessi preventivi (€ 4.330,00) e un piano di 12 rate mensili dal
 *   01/01/2026 che chiede le cinque voci con la loro cifra; le prime tre rate sono emesse (31/03/2026).
 */

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Services\Gestionale\ImportoDellaVoce;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/GestionaleTestHelpers.php';

/** @return array{s: Beta51Scenario, e25: Esercizio, e26: Esercizio, voci: array<string, Conto>, pc: \App\Models\Gestionale\PianoConto} */
function naCaso($test, array $o = []): array
{
    $test->travelTo('2026-04-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)
        ->tabella('Proprietà', ['1' => 400, '2' => 300, '3' => 300])->tabella('Scale', ['1' => 200, '2' => 400, '3' => 400])
        ->titolare('1', 'rossi')->titolare('2', 'bianchi')->titolare('3', 'galli')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Ordinaria', 'Luce', 120000, ['Proprietà' => 100])->voce('Ordinaria', 'Assicurazione', 90000, ['Proprietà' => 100])
        ->voce('Ordinaria', 'Manutenzione', 0, [])->voce('Ordinaria', 'Ascensorino', 60000, ['Proprietà' => 100])->voce('Ordinaria', 'Cancello', 40000, ['Scale' => 100]);
    DB::table('conti')->where('id', $s->voci['Manutenzione']['conto']->id)->update(['is_capitolo' => true]);
    DB::table('conti')->whereIn('id', [$s->voci['Ascensorino']['conto']->id, $s->voci['Cancello']['conto']->id])->update(['parent_id' => $s->voci['Manutenzione']['conto']->id]);
    $voci = array_map(fn (array $v) => $v['conto']->fresh(), $s->voci);

    // Il 2025, approvato, agganciato alla stessa gestione: la fotografia dei preventivi e le spese.
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'approvato']);
    legaAEsercizio($e25, $s->gestioni['Ordinaria']['g']->id);
    ImportoDellaVoce::fotografa($e25, $s->e);
    $costi = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => '60.10', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => now(), 'updated_at' => now()]);
    $debiti = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => '40.10', 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo', 'ruolo' => 'debiti_fornitori', 'categoria' => 'debiti', 'created_at' => now(), 'updated_at' => now()]);
    $spese = $o['spese'] ?? ['Ascensorino' => 62000, 'Cancello' => 45000, 'Assicurazione' => 90000, 'Luce' => 115000, 'Pulizie' => 131000];
    foreach ($spese as $nome => $cents) {
        naSpesa($s, $e25, $voci[$nome], $cents, '2025-06-15', $costi, $debiti);
    }

    // Il piano del 2026: le cinque voci con la loro cifra, 12 rate dal 01/01, le prime tre emesse.
    $s->pianoOrdinario('Rate ordinarie 2026', 'Ordinaria', 12, '2026-01-01', 'prima_rata', false, false, false);
    foreach (['Pulizie', 'Luce', 'Assicurazione', 'Ascensorino', 'Cancello'] as $nome) {
        $s->piani['Rate ordinarie 2026']['p']->capitoli()->attach($voci[$nome]->id, ['importo' => $s->voci[$nome]['importo'], 'note' => 'Inclusione automatica orfani']);
    }
    $s->genera('Rate ordinarie 2026', false);
    if ($o['emetti'] ?? true) {
        $s->emetti('Rate ordinarie 2026', '2026-03-31')->assertSessionHasNoErrors();
    }

    return ['s' => $s, 'e25' => $e25, 'e26' => $s->e, 'voci' => $voci, 'pc' => $s->gestioni['Ordinaria']['pc']];
}

/** Una spesa registrata a giornale sulla voce, nell'esercizio dato. */
function naSpesa(Beta51Scenario $s, Esercizio $e, Conto $voce, int $cents, string $giorno, int $costi, int $debiti): void
{
    static $n = 0;
    $n++;
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $e->id, 'data_registrazione' => $giorno,
        'data_competenza' => $giorno, 'numero_protocollo' => 'NA-' . $n, 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $costi, 'voce_spesa_id' => $voce->id, 'tipo_riga' => 'dare', 'importo' => $cents, 'created_at' => now(), 'updated_at' => now()],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $debiti, 'voce_spesa_id' => null, 'tipo_riga' => 'avere', 'importo' => $cents, 'created_at' => now(), 'updated_at' => now()],
    ]);
}

/** Una voce della finestra «Riprendi dalle spese» per nome, dai dati della pagina. */
function naRiga(array $finestra, string $nome): array
{
    return collect($finestra['voci'])->firstWhere('nome', $nome);
}
