<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * 1.13.0-beta.4, lente «decide l'amministratore» della chiusura, R1: «Sposta l'acconto» con una data prima di versamenti già registrati. La finestra chiede
 * «Rimetti in ordine» o «Sulle rate di oggi»; senza nessuna delle due il server non sceglie al posto dell'amministratore. Bianchi ha un acconto di
 * € 150,00 nella Facciata e le rate 1 e 2 emesse il 20/11/2026; il 01/12 paga la rata 1; oggi, 12/12, sposta € 50,00 con data 25/11.
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestione;
use App\Services\Gestionale\AccontiDellePersone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

function ldsCaso($test): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'esercizi' => [['2026', '2026-01-01', '2026-12-31']], 'rate' => 4, 'prima_scadenza' => '2026-02-15',
        'preventivo' => 72000, 'oggi' => '2026-01-10 10:00:00']);
    $g = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Facciata 2025', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => null]);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'PC Facciata']);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Facciata', 'tipo' => 'spesa', 'natura_spesa' => 'straordinaria', 'importo' => 100000]);
    $tabella = \App\Models\Tabella::create(['condominio_id' => $s['c']->id, 'nome' => 'Tabella Facciata', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    DB::table('conto_tabella_millesimale')->insert(['conto_id' => $voce->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['A' => 1000, 'B' => 0] as $interno => $valore) {
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $s['immobili'][$interno]->id, 'valore' => (float) $valore, 'created_at' => now(), 'updated_at' => now()]);
    }
    $s['facciata'] = $g;
    $test->travelTo('2026-11-20 10:00:00');
    lcdEmetti($test, $s, [1, 2], '2026-11-20');
    $test->travelTo('2026-12-12 10:00:00');
    $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-06-10', 'importo_totale' => '150.00',
        'descrizione' => 'Bonifico', 'gestione_id' => $g->id, 'dettaglio_pagamenti' => [],
    ])->assertSessionHasNoErrors();
    AccontiDellePersone::dimentica();
    // Il versamento del 01/12 sulla rata 1.
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-12-01', 'importo_totale' => '90.00', 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => lcdQuota($s, 'bianchi', 1), 'importo' => '90.00']],
    ])->assertSessionHasNoErrors();

    return $s;
}

function ldsSposta($test, array $s, array $in, string $data = '2026-11-25')
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.anagrafiche.acconti.sposta', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id]),
        $in + ['gestione_id' => $s['g']->id, 'importo' => '50,00', 'data' => $data, 'nota' => null]);
}

/** Su quali rate sono andati i soldi dello spostamento, con la data: [[quota, centesimi, giorno]]. */
function ldsDove(): array
{
    return DB::table('quota_scrittura')->join('scritture_contabili as s', 's.id', '=', 'quota_scrittura.scrittura_contabile_id')->where('s.tipo_movimento', 'spostamento_acconto')
        ->get(['quota_scrittura.rate_quota_id', 'quota_scrittura.importo_pagato', 'quota_scrittura.data_pagamento'])
        ->map(fn ($r) => [(int) $r->rate_quota_id, (int) $r->importo_pagato, substr((string) $r->data_pagamento, 0, 10)])->all();
}

it('R1: senza «Rimetti in ordine» e senza «Sulle rate di oggi» lo spostamento che cambierebbe rata a un versamento dopo non si scrive, e la frase dice le due scelte', function () {
    $s = ldsCaso($this);
    $ordine = $this->actingAs($this->user)->postJson(route('admin.gestionale.anagrafiche.acconti.ordine', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id]),
        ['gestione_id' => $s['g']->id, 'importo' => '50,00', 'data' => '2026-11-25'])->assertOk()->json('ordine');
    expect($ordine)->not->toBeNull();
    $prima = DB::table('scritture_contabili')->count();

    ldsSposta($this, $s, [])->assertSessionHasErrors(['acconto' => 'Bianchi ha un versamento registrato con una data dopo il 25/11/2026: con lo spostamento a quel giorno cambia rata. '
        . 'Scegli «Rimetti in ordine» oppure «Sulle rate di oggi».']);
    // Anche «rimetti_in_ordine» falso, detto, non è una scelta: è l'assenza di «Rimetti in ordine».
    ldsSposta($this, $s, ['rimetti_in_ordine' => false])->assertSessionHasErrors('acconto');

    expect(DB::table('scritture_contabili')->count())->toBe($prima);
});

it('R1: con «Sulle rate di oggi» detta, i € 50,00 vanno sulla rata ancora da pagare oggi, la 2, con la data 25/11, come prima', function () {
    $s = ldsCaso($this);
    ldsSposta($this, $s, ['sulle_rate_di_oggi' => true])->assertSessionHasNoErrors();

    expect(ldsDove())->toBe([[lcdQuota($s, 'bianchi', 2), 5000, '2026-11-25']]);
});

it('R1: con la data di oggi niente cambia rata e non serve nessuna scelta', function () {
    $s = ldsCaso($this);
    ldsSposta($this, $s, [], '2026-12-12')->assertSessionHasNoErrors();

    expect(ldsDove())->toBe([[lcdQuota($s, 'bianchi', 2), 5000, '2026-12-12']]);
});
