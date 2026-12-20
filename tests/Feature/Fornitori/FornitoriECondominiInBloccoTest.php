<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco di fornitori e condomini (decisione 946), dalla rotta come la pagina:
 *
 * - fornitori: «Categoria», una per fornitore, che prende il posto di quella di prima («Nessuna» la toglie), ed «Esporta CSV»;
 * - condomini: «Esporta CSV» e «Scrivi una comunicazione», che apre «Nuova comunicazione» con i condomini scelti.
 *
 * I CSV come quello delle anagrafiche: BOM, `;`, e la cella che comincia con `=` prende un apostrofo davanti.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\CategoriaFornitore;
use App\Models\Condominio;
use App\Models\Fornitore;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->idraulico = CategoriaFornitore::create(['name' => 'Idraulico']);
    $this->elettricista = CategoriaFornitore::create(['name' => 'Elettricista']);
    $this->rossi = Fornitore::create(['ragione_sociale' => 'Idraulica Rossi', 'partita_iva' => '01234567890', 'categoria_id' => $this->idraulico->id, 'email' => 'rossi@esempio.it']);
    $this->bianchi = Fornitore::create(['ragione_sociale' => '=Bianchi Impianti', 'partita_iva' => '09876543210', 'comune' => 'Milano', 'provincia' => 'MI']);
});

function fcibMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

/** Le righe del CSV lette come le legge un foglio di calcolo, senza il BOM. @return list<list<string>> */
function fcibRighe(string $csv): array
{
    expect($csv)->toStartWith("\xEF\xBB\xBF");
    $f = fopen('php://memory', 'r+');
    fwrite($f, substr($csv, 3));
    rewind($f);
    $righe = [];
    while (($riga = fgetcsv($f, null, ';', '"', '')) !== false) {
        $righe[] = $riga;
    }
    fclose($f);

    return $righe;
}

it('categoria per tutti: prende il posto di quella di prima; chi l\'aveva già si conta', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.fornitori.categoria-in-blocco'), ['ids' => [$this->rossi->id, $this->bianchi->id], 'categoria_id' => $this->elettricista->id]);

    expect(fcibMessaggio($risposta))->toBe(['type' => 'success', 'message' => 'Categoria «Elettricista» per 2 fornitori.'])
        ->and((int) $this->rossi->fresh()->categoria_id)->toBe($this->elettricista->id)
        ->and((int) $this->bianchi->fresh()->categoria_id)->toBe($this->elettricista->id);

    $risposta = $this->actingAs($this->admin)->post(route('admin.fornitori.categoria-in-blocco'), ['ids' => [$this->rossi->id], 'categoria_id' => null]);
    expect(fcibMessaggio($risposta)['message'])->toBe('Tolta la categoria a 1 fornitore.')
        ->and($this->rossi->fresh()->categoria_id)->toBeNull();
});

it('senza il permesso di modificare i fornitori la categoria non cambia', function () {
    $lettore = User::factory()->create(['email_verified_at' => now()]);
    $lettore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value]);

    $risposta = $this->actingAs($lettore->fresh())->post(route('admin.fornitori.categoria-in-blocco'), ['ids' => [$this->rossi->id], 'categoria_id' => $this->elettricista->id]);

    expect(fcibMessaggio($risposta)['type'])->toBe('error')
        ->and((int) $this->rossi->fresh()->categoria_id)->toBe($this->idraulico->id);
});

it('esporta il CSV dei fornitori scelti, con la cella che sembra una formula disinnescata', function () {
    $csv = $this->actingAs($this->admin)->get(route('admin.fornitori.esporta-in-blocco', ['ids' => [$this->rossi->id, $this->bianchi->id]]))
        ->assertOk()->streamedContent();

    expect(fcibRighe($csv))->toBe([
        ['Ragione sociale', 'Partita IVA', 'Codice fiscale', 'Categoria', 'Indirizzo', 'Email', 'PEC', 'Telefono', 'Cellulare'],
        ["'=Bianchi Impianti", '09876543210', '', '', 'Milano (MI)', '', '', '', ''],
        ['Idraulica Rossi', '01234567890', '', 'Idraulico', '', 'rossi@esempio.it', '', '', ''],
    ]);
});

it('esporta il CSV dei condomini scelti, con le persone contate', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora', 'codice_fiscale' => '97123456789', 'comune' => 'Torino', 'provincia' => 'TO']);
    $altro = Condominio::factory()->create(['nome' => 'Condominio Borea']);

    $csv = $this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', ['ids' => [$aurora->id]]))->assertOk()->streamedContent();

    $righe = fcibRighe($csv);
    expect($righe)->toHaveCount(2)
        ->and($righe[0])->toBe(['Nome', 'Codice', 'Codice fiscale', 'Indirizzo', 'Email', 'Persone'])
        ->and($righe[1][0])->toBe('Condominio Aurora')
        ->and($righe[1][2])->toBe('97123456789')
        ->and($righe[1][3])->toEndWith('Torino (TO)')
        ->and($righe[1][5])->toBe('0');
});

it('«Scrivi una comunicazione» dai condomini: la nuova comunicazione si apre con quei condomini e nessuna persona scelta', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $borea = Condominio::factory()->create(['nome' => 'Condominio Borea']);

    $this->actingAs($this->admin)->get(route('admin.comunicazioni.create', ['condomini' => [$borea->id, $aurora->id, 999999]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p
            ->where('precompilata.condomini_ids', [$aurora->id, $borea->id])
            ->where('precompilata.anagrafiche', [])
            ->etc());
});
