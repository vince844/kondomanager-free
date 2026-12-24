<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'acconto di chi ha i saldi non ancora in un piano rate (Coda 1083). Bianchi deve € 300,00 nell'ordinaria, ha € 150,00 di credito nel riscaldamento e versa un
 * acconto di € 120,00: 300 − 150 − 120 = **€ 30,00 da versare**. La lettura delle sole rate dice − € 120,00, perché i saldi fuori dal piano non sono rate: la
 * scheda della persona non la mostra come saldo.
 */

use App\Models\Gestione;
use App\Models\Saldo;
use App\Services\Gestionale\AccontiDellePersone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('la scheda dice € 30,00 da versare, con le due gestioni separate', function () {
    $this->travelTo('2027-03-10 10:00:00');
    $s = lcdScenario(['1' => ['bianchi', 500], '2' => ['rossi', 500]], 1, 'tutte_rate', [], 60000, '2026-03-05');
    $bianchi = $s['persone']['bianchi'];
    DB::table('rate_quote')->where('anagrafica_id', $bianchi->id)->delete();
    $riscaldamento = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Riscaldamento', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01',
        'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e'], $riscaldamento->id);
    foreach ([[30000, $s['g']->id], [-15000, $riscaldamento->id]] as [$centesimi, $gestione]) {
        Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $bianchi->id, 'immobile_id' => $s['immobili']['1']->id,
            'gestione_id' => $gestione, 'saldo_iniziale' => $centesimi, 'origine' => 'manuale', 'is_applicato' => false]);
    }
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), ['acconto' => true, 'pagante_id' => $bianchi->id, 'cassa_id' => $s['cassa']->id,
        'data_pagamento' => '2026-06-10', 'importo_totale' => '120.00', 'descrizione' => 'Bonifico', 'gestione_id' => $s['g']->id, 'dettaglio_pagamenti' => []])
        ->assertSessionHasNoErrors();
    app()->forgetScopedInstances();
    AccontiDellePersone::dimentica();

    expect(lcdLeggi($s, 'bianchi')['totali']['netto'])->toBe(-12000);
    $scheda = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $bianchi]))->assertOk()->viewData('page')['props']['stats'];
    expect($scheda['saldo_raw'])->toBe(3000)
        ->and(array_column($scheda['credito_per_gestione'], 'frase', 'gestione_nome'))->toBe([$s['g']->nome => '€ 180,00 da versare', 'Riscaldamento' => '€ 150,00 di credito']);
});
