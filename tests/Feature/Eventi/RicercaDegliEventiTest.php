<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'elenco degli eventi del pannello rimanda alla pagina la ricerca che ha applicato (Coda 880): la casella nasce con
 * quella, e la paginazione non la perde. Il periodo scelto e le categorie viaggiano allo stesso modo. Nella grafica nuova torna
 * anche la card dell'agenda (decisione 935), «tutti» quando non se ne sceglie una.
 */

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->chi = User::factory()->create(['email_verified_at' => now()]);
    $this->chi->assignRole(Role::AMMINISTRATORE->value);
});

test('la ricerca, le categorie e il periodo applicati tornano alla pagina', function () {
    $filtri = ['title' => 'assemblea', 'date_from' => '2026-01-01', 'date_to' => '2026-01-31'];

    $props = $this->actingAs($this->chi)->get(route('admin.eventi.index', [...$filtri, 'page' => 1]))->assertOk()->viewData('page')['props'];

    expect($props['filters'] ?? null)->toBe([...$filtri, 'card' => 'tutti']);
});

test('senza filtri la pagina riceve solo la card di serie', function () {
    $props = $this->actingAs($this->chi)->get(route('admin.eventi.index'))->assertOk()->viewData('page')['props'];

    expect($props['filters'] ?? null)->toBe(['card' => 'tutti']);
});
