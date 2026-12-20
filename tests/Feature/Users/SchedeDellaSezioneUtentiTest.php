<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Decisione 950 (3) — le schede della sezione «Utenti e accessi» si vedono solo a chi le può aprire.
 *
 * I quattro elenchi (utenti, ruoli, permessi, inviti) mandano la prop `schede`: una chiave per ogni scheda che chi
 * guarda può aprire, con il numero dell'archivio intero. La regola è la porta di ogni controller: «Utenti» e «Inviti»
 * con «Visualizza utenti», «Ruoli» al solo amministratore, «Permessi» ad amministratore e collaboratore. Prima la barra
 * mostrava sempre «Permessi» e «Inviti», e chi non poteva riceveva «non autorizzato».
 *
 * La barra a video è provata in `resources/js/layouts/utenti/Layout.test.ts`.
 */

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\Invito;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->amministratore = User::factory()->create(['email_verified_at' => now()]);
    $this->amministratore->assignRole(RoleEnum::AMMINISTRATORE->value);

    $this->collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $this->collaboratore->assignRole(RoleEnum::COLLABORATORE->value);

    // Un ruolo su misura con il pannello e «Visualizza utenti», senza essere amministratore né collaboratore.
    Role::create(['name' => 'Segreteria'])->givePermissionTo([
        PermissionEnum::ACCESS_ADMIN_PANEL->value,
        PermissionEnum::VIEW_USERS->value,
    ]);
    $this->segreteria = User::factory()->create(['email_verified_at' => now()]);
    $this->segreteria->assignRole('Segreteria');

    foreach (['uno@esempio.it', 'due@esempio.it'] as $email) {
        Invito::create(['email' => $email, 'building_codes' => [], 'expires_at' => now()->addDays(3)]);
    }
});

function schedeDellaPagina(User $chi, string $indirizzo): array
{
    $schede = null;

    test()->actingAs($chi)->get($indirizzo)->assertOk()
        ->assertInertia(function (AssertableInertia $pagina) use (&$schede) {
            $schede = $pagina->toArray()['props']['schede'] ?? null;
        });

    return $schede;
}

test("l'amministratore vede le quattro schede, ognuna con il numero dell'archivio", function () {
    expect(schedeDellaPagina($this->amministratore, '/utenti'))->toBe([
        'utenti'   => User::count(),
        'ruoli'    => Role::count(),
        'permessi' => Permission::count(),
        'inviti'   => 2,
    ]);
});

test('il collaboratore non vede «Ruoli», ma vede «Permessi»', function () {
    expect(array_keys(schedeDellaPagina($this->collaboratore, '/utenti')))->toBe(['utenti', 'permessi', 'inviti']);
});

test('un ruolo su misura con «Visualizza utenti» vede solo «Utenti» e «Inviti»: i permessi non li può aprire', function () {
    expect(array_keys(schedeDellaPagina($this->segreteria, '/utenti')))->toBe(['utenti', 'inviti']);

    $this->actingAs($this->segreteria)->get('/permessi')->assertForbidden();
});

test('le schede arrivano anche con gli elenchi dei ruoli, dei permessi e degli inviti', function () {
    foreach (['/ruoli', '/permessi', '/inviti'] as $indirizzo) {
        expect(array_keys(schedeDellaPagina($this->amministratore, $indirizzo)))
            ->toBe(['utenti', 'ruoli', 'permessi', 'inviti']);
    }
});

test('un ricarico parziale dei filtri non ricalcola le schede', function () {
    $this->actingAs($this->amministratore)
        ->get('/utenti?name=x', [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'utenti/ElencoUtenti',
            'X-Inertia-Partial-Data'      => 'users,stats',
        ])
        ->assertOk()
        ->assertJsonMissingPath('props.schede');
});
