<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La carta «Ultimi 7 giorni» dell'agenda
 *
 * Conta ciò che l'elenco mostra quando si clicca (lo stesso intervallo, dai sette giorni prima a oggi, nel calendario di chi guarda),
 * non ogni evento passato: né quelli nascosti, né quelli di giorni che l'elenco non mostra.
 */

use App\Enums\Role;
use App\Helpers\DateHelper;
use App\Models\Evento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

afterEach(fn () => Carbon::setTestNow());

function t6i_evento($test, string $titolo, string $quando, array $campi = []): Evento
{
    return Evento::create(array_merge([
        'title' => $titolo, 'start_time' => $quando, 'end_time' => $quando, 'created_by' => $test->admin->id,
        'visibility' => 'public', 'is_approved' => true,
    ], $campi));
}

/** Il numero della carta e l'elenco che si apre cliccandola, con l'intervallo che la pagina manda. */
function t6i_carta_ed_elenco($test): array
{
    $oggi = Carbon::parse(DateHelper::oggiUtente());
    $stats = $test->actingAs($test->admin)->get(route('admin.eventi.index'))->assertOk()->viewData('page')['props']['stats'];
    $props = $test->actingAs($test->admin)->get(route('admin.eventi.index', [
        'date_from' => $oggi->copy()->subDays(7)->toDateString(), 'date_to' => $oggi->toDateString(), 'per_page' => 100,
    ]))->assertOk()->viewData('page')['props'];
    $titoli = collect(json_decode(json_encode($props['eventi']), true))->pluck('title')->sort()->values()->all();

    return [$stats['expired_last_seven_days'], $titoli, $props['meta']['total']];
}

test('il numero della carta è quello dell\'elenco che apre: non conta i nascosti né i giorni che l\'elenco non mostra', function () {
    Carbon::setTestNow('2026-11-29 12:00:00');
    t6i_evento($this, 'Assemblea fatta', '2026-11-25 18:00:00', ['is_completed' => true]);
    t6i_evento($this, 'Scadenza di oggi', '2026-11-29 09:00:00');
    t6i_evento($this, 'Nascosto', '2026-11-26 10:00:00', ['visibility' => 'hidden']);
    t6i_evento($this, 'Dieci giorni fa', '2026-11-19 10:00:00');

    [$numero, $titoli, $totale] = t6i_carta_ed_elenco($this);

    expect($titoli)->toBe(['Assemblea fatta'])
        ->and($numero)->toBe($totale)
        ->and($numero)->toBe(1);
});

test('dopo la mezzanotte di Roma l\'intervallo è quello dei giorni di chi guarda, non di Greenwich', function () {
    // Alle 23:30 UTC del 29/11 a Roma è già il 30/11.
    Carbon::setTestNow('2026-11-29 23:30:00');
    expect(DateHelper::oggiUtente())->toBe('2026-11-30');
    t6i_evento($this, 'Ieri a mezzogiorno', '2026-11-29 12:00:00');
    t6i_evento($this, 'Ieri sera', '2026-11-29 18:00:00');
    t6i_evento($this, 'Otto giorni fa', '2026-11-22 12:00:00');

    [$numero, $titoli] = t6i_carta_ed_elenco($this);

    expect($titoli)->toBe(['Ieri a mezzogiorno', 'Ieri sera'])->and($numero)->toBe(2);
});
