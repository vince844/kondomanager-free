<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La pagina iniziale (decisioni 963, 964 e 966): che cosa le passa il server.
 *
 * - `can_register` segue «Abilita registrazione utenti»; `nome_installazione` il nome di Impostazioni › Generali.
 * - `studio`: i dati di Impostazioni › Stampe, `null` quelli vuoti (anche quelli di soli spazi); niente PEC né codice fiscale. Indirizzo,
 *   telefono ed email solo con «Mostra i recapiti nella pagina iniziale» acceso, e l'email mai in chiaro nell'HTML.
 * - `area`: per chi è entrato, dove va e se è il gestionale; per l'ospite `null`.
 * - `avviso_studio`: solo a chi può scrivere i dati dello studio, e solo quando il nome manca.
 */

use App\Enums\Role;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function piStudio(array $dati): void
{
    $stampe = app(PrintSettings::class);
    foreach ($dati as $campo => $valore) {
        $stampe->{$campo} = $valore;
    }
    $stampe->save();
}

it('all\'ospite: le registrazioni, il nome dell\'installazione, lo studio vuoto, niente area né avviso', function () {
    $generali = app(GeneralSettings::class);
    $generali->user_frontend_registration = false;
    $generali->app_name = 'Condomini Rossi';
    $generali->save();

    $this->get('/')->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->component('Welcome')
        ->where('can_register', false)
        ->where('nome_installazione', 'Condomini Rossi')
        ->where('studio.nome', null)
        ->where('studio.email_nascosta', null)
        ->where('area', null)
        ->where('avviso_studio', false)
    );
});

it('con le registrazioni aperte, `can_register` è vero', function () {
    $generali = app(GeneralSettings::class);
    $generali->user_frontend_registration = true;
    $generali->save();

    $this->get('/')->assertInertia(fn (Assert $pagina) => $pagina->where('can_register', true));
});

it('lo studio di Impostazioni › Stampe con i recapiti accesi: i dati scritti, null quelli vuoti, e mai la PEC o il codice fiscale', function () {
    piStudio([
        'studio_recapiti_pubblici' => true,
        'studio_nome' => 'Studio Rossi Amministrazioni',
        'studio_comune' => 'Milano',
        'studio_indirizzo' => 'Via Moscova 12',
        'studio_telefono' => '   ',
        'studio_email' => 'info@studiorossi.it',
        'studio_partita_iva' => '01234567890',
        'studio_pec' => 'studio@pec.it',
        'studio_codice_fiscale' => '01234567890',
    ]);

    $this->get('/')->assertInertia(fn (Assert $pagina) => $pagina
        ->where('studio.nome', 'Studio Rossi Amministrazioni')
        ->where('studio.comune', 'Milano')
        ->where('studio.indirizzo', 'Via Moscova 12')
        ->where('studio.telefono', null)
        ->where('studio.email_nascosta', base64_encode(strrev('info@studiorossi.it')))
        ->missing('studio.email')
        ->where('studio.partita_iva', '01234567890')
        ->where('studio.logo_url', null)
        ->missing('studio.pec')
        ->missing('studio.codice_fiscale')
    );
});

it('a chi è entrato: dove va, e se è il gestionale o il portale', function () {
    $amministratore = User::factory()->create(['email_verified_at' => now()]);
    $amministratore->assignRole(Role::AMMINISTRATORE->value);

    $this->actingAs($amministratore)->get('/')->assertInertia(fn (Assert $pagina) => $pagina
        ->where('area.url', route('admin.dashboard'))
        ->where('area.gestionale', true)
    );

    $condomino = User::factory()->create(['email_verified_at' => now()]);
    $condomino->assignRole(Role::UTENTE->value);

    $this->actingAs($condomino)->get('/')->assertInertia(fn (Assert $pagina) => $pagina->where('area.gestionale', false));
});

it('la striscia dei dati dello studio: a chi li può scrivere e solo quando il nome manca; mai a un condòmino', function () {
    $amministratore = User::factory()->create(['email_verified_at' => now()]);
    $amministratore->assignRole(Role::AMMINISTRATORE->value);
    $condomino = User::factory()->create(['email_verified_at' => now()]);
    $condomino->assignRole(Role::UTENTE->value);

    $this->actingAs($amministratore)->get('/')->assertInertia(fn (Assert $pagina) => $pagina->where('avviso_studio', true));
    $this->actingAs($condomino)->get('/')->assertInertia(fn (Assert $pagina) => $pagina->where('avviso_studio', false));

    piStudio(['studio_nome' => 'Studio Rossi']);
    $this->actingAs($amministratore)->get('/')->assertInertia(fn (Assert $pagina) => $pagina->where('avviso_studio', false));
});

it('con i recapiti spenti, come di serie, indirizzo, telefono ed email non arrivano; nome, comune e partita IVA sì (decisione 966)', function () {
    piStudio([
        'studio_nome' => 'Studio Rossi Amministrazioni',
        'studio_comune' => 'Milano',
        'studio_indirizzo' => 'Via Moscova 12',
        'studio_telefono' => '02 1234 5678',
        'studio_email' => 'info@studiorossi.it',
        'studio_partita_iva' => '01234567890',
    ]);

    $risposta = $this->get('/');
    $risposta->assertInertia(fn (Assert $pagina) => $pagina
        ->where('studio.nome', 'Studio Rossi Amministrazioni')
        ->where('studio.comune', 'Milano')
        ->where('studio.partita_iva', '01234567890')
        ->where('studio.indirizzo', null)
        ->where('studio.telefono', null)
        ->where('studio.email_nascosta', null)
    );
    expect($risposta->getContent())->not->toContain('Via Moscova')->not->toContain('1234 5678')->not->toContain('studiorossi');
});

it('con i recapiti accesi l\'email non è mai in chiaro nell\'HTML della pagina, nemmeno con le lettere accentate', function () {
    piStudio(['studio_recapiti_pubblici' => true, 'studio_nome' => 'Studio Rossi', 'studio_email' => 'niccolò@studiò.it']);

    $risposta = $this->get('/');
    $html = $risposta->getContent();
    expect($html)->not->toContain('niccolò@studiò.it')
        ->and($html)->not->toContain(json_encode('niccolò@studiò.it'))
        ->and($html)->not->toContain('@studi');

    // La stessa stringa che la pagina ricompone (`emailInChiaro()` di `lib/paginaIniziale/studio.ts`, provata con lo stesso valore).
    $risposta->assertInertia(fn (Assert $pagina) => $pagina->where('studio.email_nascosta', 'dGkuw7JpZHV0c0DDsmxvY2Npbg=='));
});

it('il collaboratore: va nel gestionale, ma la striscia dei dati dello studio no, perché non può scriverli', function () {
    $collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $collaboratore->assignRole(Role::COLLABORATORE->value);

    $this->actingAs($collaboratore)->get('/')->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->where('area.url', route('admin.dashboard'))
        ->where('area.gestionale', true)
        ->where('avviso_studio', false)
    );
});

it('un ruolo su misura: il gestionale con «Accesso pannello amministratore», il portale senza; la striscia solo con il permesso delle impostazioni', function () {
    $conPannello = \Spatie\Permission\Models\Role::create(['name' => 'Segreteria', 'guard_name' => 'web']);
    $conPannello->givePermissionTo([\App\Enums\Permission::ACCESS_ADMIN_PANEL->value, \App\Enums\Permission::MANAGE_GENERAL_SETTINGS->value]);
    $senzaPannello = \Spatie\Permission\Models\Role::create(['name' => 'Consigliere', 'guard_name' => 'web']);
    $senzaPannello->givePermissionTo(\App\Enums\Permission::VIEW_CONDOMINI->value);

    $segreteria = User::factory()->create(['email_verified_at' => now()]);
    $segreteria->assignRole($conPannello);
    $consigliere = User::factory()->create(['email_verified_at' => now()]);
    $consigliere->assignRole($senzaPannello);

    $this->actingAs($segreteria)->get('/')->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->where('area.url', route('admin.dashboard'))
        ->where('area.gestionale', true)
        ->where('avviso_studio', true)
    );
    $this->actingAs($consigliere)->get('/')->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->where('area.gestionale', false)
        ->where('avviso_studio', false)
    );
});
