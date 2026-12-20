<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Scrivi una comunicazione» dall'elenco delle anagrafiche (decisione 943): `?anagrafiche[]=` apre la nuova comunicazione
 * con le persone scelte (`ComunicazioneController::allePersone`), ma solo quelle che chi scrive può aprire
 * (`AnagraficaPolicy::view`). Un id che non è un numero, o non è positivo, non dice niente.
 *
 * Cosa NON copre: il caso dell'amministratore, con i condomini delle persone (`AnagraficheInBloccoTest.php`).
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role as RuoloSpatie;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();

    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->ada = Anagrafica::query()->create(['nome' => 'Ada Bassi', 'indirizzo' => 'Via Aurora 1']);
    $this->ada->condomini()->attach($this->aurora->id);
});

it('chi scrive comunicazioni ma non vede le anagrafiche non riceve le persone: la comunicazione si apre vuota', function () {
    RuoloSpatie::create(['name' => 'Redazione'])->givePermissionTo([
        Permission::ACCESS_ADMIN_PANEL->value,
        Permission::CREATE_COMUNICAZIONI->value,
        Permission::VIEW_COMUNICAZIONI->value,
    ]);
    $redazione = User::factory()->create(['email_verified_at' => now()]);
    $redazione->assignRole('Redazione');

    $this->actingAs($redazione->fresh())->get(route('admin.comunicazioni.create', ['anagrafiche' => [$this->ada->id]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('precompilata', null));
});

it('un id che non è un numero positivo non conta; quelli giusti sì', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::AMMINISTRATORE->value);

    $this->actingAs($admin->fresh())->get(route('admin.comunicazioni.create', ['anagrafiche' => ['x', -3, 0, $this->ada->id, $this->ada->id]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p
            ->where('precompilata.anagrafiche', [$this->ada->id])
            ->where('precompilata.condomini_ids', [$this->aurora->id]));

    $this->actingAs($admin->fresh())->get(route('admin.comunicazioni.create', ['anagrafiche' => ['x', -3]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('precompilata', null));
});
