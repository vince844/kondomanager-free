<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le due cifre in testa all'elenco delle fatture, «Fatture aperte» e «Importo da pagare», dopo uno storno e con un pagamento parziale; e la nota
 * dello storno, che nasce «aperta» ma non ha niente da pagare: fuori dalle cifre e dal filtro delle aperte, con il segno «Storno» nella colonna.
 *
 * Il caso: fatture A e B da € 1.220,00 (€ 1.000,00 + IVA 22%). A si storna: prima le cifre dicevano 2 aperte e € 0,00 da pagare (la nota dello
 * storno, aperta e col netto negativo, toglieva A due volte). Poi C da € 1.220,00 pagata per € 200,00: prima la parziale non entrava affatto.
 * Le cifre vere: 1 aperta e € 1.220,00; poi € 2.240,00 (B più il resto di C). Una nota di credito vera del fornitore, aperta, toglie il suo resto.
 * Le note dello storno si riconoscono dal legame sulla fattura (`stornata_da_id`), che hanno anche le più vecchie.
 */

use App\Models\CategoriaEvento;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\User;
use App\Services\Gestionale\PagamentoFornitoreService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole('amministratore');
    CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'x']);
});

function cfdsRiga(array $ctx, string $numero, array $extra = []): array
{
    return array_merge(['numero_documento' => $numero, 'righe' => [['descrizione' => 'Pulizie', 'importo_imponibile' => 1000.00, 'aliquota_iva' => 22,
        'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]], $extra);
}

function cfdsElenco($test, array $ctx, array $filtri = []): array
{
    return $test->actingAs($test->admin)->get(route('admin.gestionale.fatture.index', [$ctx[0]->id] + $filtri))->assertOk()->viewData('page')['props'];
}

it('dopo lo storno e con una parziale le due cifre dicono il vero', function () {
    $ctx = setupPagamentiService();
    $a = registraFatturaServiceTest($ctx, cfdsRiga($ctx, 'A-1'));
    registraFatturaServiceTest($ctx, cfdsRiga($ctx, 'B-1'));
    expect(cfdsElenco($this, $ctx)['stats'])->toMatchArray(['totale_aperte' => 2, 'importo_da_pagare' => 244000]);

    $this->actingAs($this->admin)->post(route('admin.gestionale.fatture.storno', [$ctx[0]->id, $a->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect(cfdsElenco($this, $ctx)['stats'])->toMatchArray(['totale_aperte' => 1, 'importo_da_pagare' => 122000]);

    $c = registraFatturaServiceTest($ctx, cfdsRiga($ctx, 'C-1'));
    (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $c, ['allocazioni' => [['fattura_id' => $c->id, 'tipo' => 'pagamento', 'importo_allocato_cents' => 20000]],
        'esercizio_id' => $ctx[1]->id, 'data_pagamento' => now()->toDateString()]));
    expect($c->fresh()->stato_pagamento->value)->toBe('parziale');
    // La parte della cifra che resta su fatture pagate in parte, per la riga sotto: € 1.020,00 di C su una sola.
    expect(cfdsElenco($this, $ctx)['stats'])->toMatchArray(['totale_aperte' => 1, 'importo_da_pagare' => 224000, 'importo_parziali' => 102000, 'numero_parziali' => 1]);
});

it('una nota di credito vera del fornitore, aperta, toglie il suo resto e conta fra le aperte', function () {
    $ctx = setupPagamentiService();
    registraFatturaServiceTest($ctx, cfdsRiga($ctx, 'B-2'));
    registraFatturaServiceTest($ctx, cfdsRiga($ctx, 'NC-2', ['tipo_documento' => 'nota_credito', 'righe' => [['descrizione' => 'Sconto', 'importo_imponibile' => 100.00,
        'aliquota_iva' => 22, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]));

    expect(cfdsElenco($this, $ctx)['stats'])->toMatchArray(['totale_aperte' => 2, 'importo_da_pagare' => 122000 - 12200]);
});

it('la nota dello storno sta fuori dal filtro delle aperte e porta il segno della nota dello storno', function () {
    $ctx = setupPagamentiService();
    $a = registraFatturaServiceTest($ctx, cfdsRiga($ctx, 'A-3'));
    registraFatturaServiceTest($ctx, cfdsRiga($ctx, 'B-3'));
    $this->actingAs($this->admin)->post(route('admin.gestionale.fatture.storno', [$ctx[0]->id, $a->id]))->assertRedirect()->assertSessionHasNoErrors();
    $nota = FatturaPassiva::find($a->fresh()->dati_extra['stornata_da_id']);
    expect($nota->stato_pagamento->value)->toBe('aperta');

    $aperte = collect(cfdsElenco($this, $ctx, ['stato_pagamento' => 'aperta'])['fatture']['data'])->pluck('numero_documento')->all();
    expect($aperte)->toBe(['B-3']);

    $riga = collect(cfdsElenco($this, $ctx)['fatture']['data'])->firstWhere('id', $nota->id);
    expect($riga['e_nata_da_storno'])->toBeTrue();

    // E la nota non si offre alla compensazione con le fatture del fornitore.
    expect((new PagamentoFornitoreService)->trovaNoteCreditoCompensabili($ctx[3]->id, $ctx[0]->id))->toHaveCount(0);
});
