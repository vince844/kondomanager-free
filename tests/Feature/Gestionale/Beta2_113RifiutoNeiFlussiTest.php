<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, lo scettico della tappa 2, M2 e B7 (decisioni 1095 e 1125): il rifiuto «apri il 2027» arriva alla pagina con il suo codice anche dai
 * flussi che hanno un `catch` generico, e i dati del pulsante stanno fuori dagli errori del modulo.
 *
 * Il condominio ha il solo 2026 in corso. Ogni flusso scrive con una data del 04/01/2027: la pagina riceve l'errore `esercizio_da_aprire` con la frase,
 * una riga sola, e il flash `esercizio_da_aprire` con l'esercizio da aprire, il dal e l'al, per il pulsante «Apri il 2027» della tappa 3 (catena C49).
 * La generazione delle deleghe F24 non scrive con una data (le deleghe nascono nell'esercizio in corso): il suo `catch` c'è, ma il rifiuto non la
 * raggiunge; lo storno del versamento F24, che scrive con la data dello storno, sta al suo posto.
 */

use App\Models\CategoriaEvento;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\User;
use App\Services\Gestionale\PagamentoFornitoreService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

const B2RF_FRASE = 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.';

beforeEach(function () {
    $this->travelTo('2026-12-10 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole('amministratore');
    CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Promemoria tecnici per l\'amministratore']);
});

/** Il condominio con il solo 2026 in corso e una fattura del 10/12/2026 da € 1.220,00. */
function b2rfScenario(): array
{
    $ctx = setupPagamentiService();

    return [$ctx, registraFatturaServiceTest($ctx)];
}

/** Il rifiuto come la pagina lo riceve: la frase sotto il codice, sola; i dati del pulsante nel flash. */
function b2rfRifiutato($risposta): void
{
    $risposta->assertRedirect();
    expect(session('errors')?->getMessages())->toBe(['esercizio_da_aprire' => [B2RF_FRASE]])
        ->and(session('esercizio_da_aprire'))->toBe(['da_aprire' => '2027', 'dal' => '2027-01-01', 'al' => '2027-12-31']);
}

/** Un pagamento di tutta la fattura, del 15/12/2026, con il 2026 in corso. */
function b2rfPagamento(array $ctx, FatturaPassiva $fattura): PagamentoFornitore
{
    return (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura, ['data_pagamento' => '2026-12-15']));
}

/** Il fornitore con la ritenuta del 4 %, la fattura da € 20.000,00, il pagamento del 10/12/2026 e la delega in bozza. */
function b2rfDelega($test): array
{
    $ctx = setupPagamentiService();
    $ctx[3]->update(['soggetto_ritenuta' => true, 'perc_ritenuta' => 4, 'perc_imponibile_ritenuta' => 100, 'tipo_ritenuta' => 'appalto_4', 'natura_percipiente' => 'persona_fisica_irpef']);
    $ctx[0]->update(['codice_fiscale' => '80012345678']);
    $fattura = registraFatturaServiceTest($ctx, ['applica_ritenuta' => true, 'righe' => [['descrizione' => 'Manutenzione', 'importo_imponibile' => 20000.00, 'aliquota_iva' => 22,
        'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);
    (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura, ['data_pagamento' => '2026-12-10']));
    $test->actingAs($test->admin)->post(route('admin.gestionale.f24.genera', $ctx[0]->id))->assertRedirect()->assertSessionHasNoErrors();

    return [$ctx, DelegaF24::where('condominio_id', $ctx[0]->id)->sole()];
}

it('M2 — il pagamento del 04/01/2027, con il solo 2026: il codice e la frase, i dati nel flash; in JSON accanto agli errori', function () {
    [$ctx, $fattura] = b2rfScenario();
    $this->travelTo('2027-01-05 10:00:00');
    $corpo = datiPagamento($ctx, $fattura, ['data_pagamento' => '2027-01-04']);

    b2rfRifiutato($this->actingAs($this->admin)->from('/pagamenti/nuovo')->post(route('admin.gestionale.pagamenti-fornitori.store', [$ctx[0]]), $corpo));
    expect(PagamentoFornitore::count())->toBe(0);

    $this->actingAs($this->admin)->postJson(route('admin.gestionale.pagamenti-fornitori.store', [$ctx[0]]), $corpo)->assertStatus(422)
        ->assertExactJson(['message' => B2RF_FRASE, 'errors' => ['esercizio_da_aprire' => [B2RF_FRASE]],
            'esercizio_da_aprire' => ['da_aprire' => '2027', 'dal' => '2027-01-01', 'al' => '2027-12-31']]);
});

it('M2 — la modifica del pagamento portato al 04/01/2027: il codice e la frase; il pagamento resta del 15/12/2026', function () {
    [$ctx, $fattura] = b2rfScenario();
    $pagamento = b2rfPagamento($ctx, $fattura);
    $this->travelTo('2027-01-05 10:00:00');

    b2rfRifiutato($this->actingAs($this->admin)->from('/pagamenti/modifica')->put(route('admin.gestionale.pagamenti-fornitori.update', [$ctx[0], $pagamento]), [
        'conto_corrente_id' => $ctx[4], 'data_pagamento' => '2027-01-04', 'metodo_pagamento' => 'bonifico',
        'importo_lordo_cents' => $pagamento->importo_lordo, 'importo_netto_cents' => $pagamento->importo_netto, 'importo_ritenuta_cents' => $pagamento->importo_ritenuta,
        'iban_confermato_manualmente' => true,
    ]));
    expect($pagamento->fresh()->data_pagamento->toDateString())->toBe('2026-12-15');
});

it('M2 — lo storno del pagamento come «versamento tornato» il 04/01/2027, con il solo 2026: il codice e la frase, non «Errore di sistema»', function () {
    [$ctx, $fattura] = b2rfScenario();
    $pagamento = b2rfPagamento($ctx, $fattura);
    $this->travelTo('2027-01-04 10:00:00');

    b2rfRifiutato($this->actingAs($this->admin)->from('/pagamenti')->post(route('admin.gestionale.pagamenti-fornitori.storno', [$ctx[0], $pagamento]), [
        'motivo' => 'Bonifico tornato indietro dalla banca', 'natura' => 'versamento_tornato',
    ]));
    expect(session('message'))->toBeNull()
        ->and(DB::table('scritture_contabili')->where('scrittura_padre_id', $pagamento->scrittura_contabile_id)->exists())->toBeFalse();
});

it('M2 — il versamento della delega F24 del 04/01/2027, con il solo 2026: il codice e la frase, non sotto «versamento»', function () {
    [$ctx, $delega] = b2rfDelega($this);
    $this->travelTo('2027-01-05 10:00:00');

    b2rfRifiutato($this->actingAs($this->admin)->from(route('admin.gestionale.f24.show', [$ctx[0]->id, $delega->id]))
        ->post(route('admin.gestionale.f24.versa', [$ctx[0]->id, $delega->id]), ['data_versamento' => '2027-01-04', 'conto_corrente_id' => $ctx[4]]));
    expect($delega->fresh()->scrittura_contabile_id)->toBeNull();
});

it('M2 — lo storno del versamento F24 con la data del 04/01/2027, con il solo 2026: il codice e la frase', function () {
    [$ctx, $delega] = b2rfDelega($this);
    $this->travelTo('2026-12-20 10:00:00');
    $this->actingAs($this->admin)->from(route('admin.gestionale.f24.show', [$ctx[0]->id, $delega->id]))
        ->post(route('admin.gestionale.f24.versa', [$ctx[0]->id, $delega->id]), ['data_versamento' => '2026-12-20', 'conto_corrente_id' => $ctx[4]])
        ->assertSessionHasNoErrors();
    $this->travelTo('2027-01-05 10:00:00');

    b2rfRifiutato($this->actingAs($this->admin)->from(route('admin.gestionale.f24.show', [$ctx[0]->id, $delega->id]))
        ->post(route('admin.gestionale.f24.storna', [$ctx[0]->id, $delega->id]), ['motivo' => 'Versamento rifiutato', 'data_storno' => '2027-01-04']));
});

it('M2 — la modifica della fattura con la data del 04/01/2027, con il solo 2026: il codice e la frase, non sotto «error»', function () {
    [$ctx, $fattura] = b2rfScenario();
    $this->travelTo('2027-01-05 10:00:00');
    $riga = DB::table('righe_fattura')->where('fattura_passiva_id', $fattura->id)->first();

    b2rfRifiutato($this->actingAs($this->admin)->from('/fatture/modifica')->put(route('admin.gestionale.fatture.update', [$ctx[0], $fattura]), [
        'fornitore_id' => $fattura->fornitore_id, 'esercizio_id' => $fattura->esercizio_id, 'gestione_id' => $fattura->gestione_id, 'tipo_documento' => 'fattura',
        'is_pregresso' => false, 'numero_documento' => $fattura->numero_documento, 'data_documento' => '2027-01-04', 'data_scadenza' => '2027-02-04',
        'modalita_pagamento' => 'bonifico', 'stato_approvazione' => $fattura->stato_approvazione, 'competenza_dal' => '', 'competenza_al' => '',
        'dati_extra' => ['fiscal' => [], 'override_budget' => null, 'log_legale_sopravvenienza' => null],
        'righe' => [['descrizione' => $riga->descrizione, 'conto_id' => $riga->conto_id, 'immobile_id' => null, 'importo_imponibile' => 1000.00,
            'aliquota_iva' => $riga->aliquota_iva, 'is_sopravvenienza' => false, 'concorre_base_ritenuta' => true]],
    ]));
    expect($fattura->fresh()->data_documento->toDateString())->toBe('2026-12-10');
});
