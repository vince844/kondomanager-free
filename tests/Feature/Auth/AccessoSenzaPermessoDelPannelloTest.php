<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Se nel database manca il permesso «Accesso pannello amministratore» (il passo «Ruoli e permessi» di un ripristino saltato), chi non ha un ruolo del
 * pannello entra lo stesso, nel suo portale, invece di ricevere una pagina d'errore (Coda 400 (14)).
 */

use App\Enums\Permission;
use App\Helpers\RedirectHelper;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    PermissionModel::query()->where('name', Permission::ACCESS_ADMIN_PANEL->value)->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('Coda 400 (14) — chi non ha un ruolo del pannello va al suo portale, non a una pagina d\'errore', function () {
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]));

    expect(RedirectHelper::userHomeRoute())->toBe(route('user.anagrafiche.create'));
});

it('Coda 400 (14) — l\'accesso dal modulo riesce', function () {
    $utente = User::factory()->create(['email_verified_at' => now()]);

    $this->post('/login', ['email' => $utente->email, 'password' => 'password'])
        ->assertRedirect(route('user.anagrafiche.create'));
    $this->assertAuthenticatedAs($utente);
});

it('Coda 400 (14) — il condòmino con l\'anagrafica apre la sua pagina iniziale, senza errore', function () {
    $utente = User::factory()->create(['email_verified_at' => now()]);
    \App\Models\Anagrafica::factory()->create(['user_id' => $utente->id]);

    $this->actingAs($utente)->get(route('user.dashboard'))->assertOk();
});
