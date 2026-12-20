<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La data di registrazione nell'elenco degli utenti: il giorno sulla card, l'ordine e il filtro «Dal» e «Al».
 *
 * Il giorno è quello dell'orologio dello studio (`app.user_timezone`), non quello del database, che scrive in UTC: chi si registra a
 * mezzanotte e mezza del primo luglio a Roma è scritto alle 22:30 del 30 giugno. La card e il filtro devono dire lo stesso giorno.
 *
 * A video: `resources/js/pages/utenti/ElencoUtenti.test.ts` e `resources/js/components/utenti/CardUtente.test.ts`.
 */

use App\Enums\Role as RoleEnum;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.user_timezone' => 'Europe/Rome']);
    $this->seed(RolesAndPermissionsSeeder::class);

    // `created_at` in UTC, come lo scrive il database. I nomi non seguono le date, così l'ordine per nome non passa per quello per data.
    $nato = fn (string $nome, string $quando) => User::factory()->create(['name' => $nome, 'created_at' => $quando, 'email_verified_at' => now()]);
    $this->amministratore = $nato('Marta Admin', '2025-03-19 11:50:00');
    $this->amministratore->assignRole(RoleEnum::AMMINISTRATORE->value);
    $nato('Zeno Giugno', '2026-06-30 21:59:59');       // a Roma il 30 giugno, un secondo prima di mezzanotte
    $nato('Aldo Mezzanotte', '2026-06-30 22:30:00');   // a Roma è già il primo luglio
    $nato('Nora Luglio', '2026-07-31 21:59:59');       // a Roma il 31 luglio, un secondo prima di mezzanotte
    $nato('Bice Agosto', '2026-07-31 22:00:00');       // a Roma la mezzanotte del primo agosto
});

/** Gli utenti che l'elenco mostra con questi parametri, nell'ordine in cui li mostra: nome => giorno sulla card. */
function registratiNellElenco(array $parametri = []): array
{
    $props = test()->actingAs(test()->amministratore)->get(route('utenti.index', $parametri + ['per_page' => 50]))->assertOk()->viewData('page')['props'];

    return collect($props['users'])->pluck('registrato_il', 'name')->all();
}

it('la card porta il giorno della registrazione con l\'ora dello studio', function () {
    expect(registratiNellElenco())->toBe([
        'Aldo Mezzanotte' => '2026-07-01',
        'Bice Agosto' => '2026-08-01',
        'Marta Admin' => '2025-03-19',
        'Nora Luglio' => '2026-07-31',
        'Zeno Giugno' => '2026-06-30',
    ]);
});

it('l\'elenco si ordina per data di registrazione nei due versi', function () {
    $dallaPiuVecchia = ['Marta Admin', 'Zeno Giugno', 'Aldo Mezzanotte', 'Nora Luglio', 'Bice Agosto'];

    expect(array_keys(registratiNellElenco(['sort' => 'created_at', 'direction' => 'asc'])))->toBe($dallaPiuVecchia)
        ->and(array_keys(registratiNellElenco(['sort' => 'created_at', 'direction' => 'desc'])))->toBe(array_reverse($dallaPiuVecchia));
});

it('«Dal» e «Al» comprendono tutti e due i giorni, e contano come la card', function (array $date, array $attesi) {
    expect(array_keys(registratiNellElenco($date)))->toBe($attesi);
})->with([
    'tutto luglio' => [['dal' => '2026-07-01', 'al' => '2026-07-31'], ['Aldo Mezzanotte', 'Nora Luglio']],
    'solo dal' => [['dal' => '2026-07-31'], ['Bice Agosto', 'Nora Luglio']],
    'solo al' => [['al' => '2026-06-30'], ['Marta Admin', 'Zeno Giugno']],
    'un giorno solo' => [['dal' => '2026-07-01', 'al' => '2026-07-01'], ['Aldo Mezzanotte']],
    'vuoti, come se non ci fossero' => [['dal' => '', 'al' => ''], ['Aldo Mezzanotte', 'Bice Agosto', 'Marta Admin', 'Nora Luglio', 'Zeno Giugno']],
]);

it('il filtro per data si combina con gli altri, e torna alla pagina', function () {
    User::where('name', 'Nora Luglio')->update(['suspended_at' => now()]);
    $parametri = ['dal' => '2026-07-01', 'al' => '2026-07-31', 'stato' => ['sospeso']];

    expect(array_keys(registratiNellElenco($parametri)))->toBe(['Nora Luglio']);
    $this->actingAs($this->amministratore)->get(route('utenti.index', $parametri))
        ->assertInertia(fn ($pagina) => $pagina->where('filters.dal', '2026-07-01')->where('filters.al', '2026-07-31')->where('meta.total', 1));
});

it('una data che non è una data non passa', function (string $data) {
    $this->actingAs($this->amministratore)->get(route('utenti.index', ['dal' => $data]))->assertSessionHasErrors('dal');
})->with(['ieri', '01/07/2026', '2026-13-40']);
