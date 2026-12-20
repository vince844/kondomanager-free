<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Adesso» delle scadenze è l'ora dello studio (decisione 1443 (1)).
 *
 * Le ore dell'agenda si scrivono come si leggono a Roma. `RecurrenceService::getEventsInNextDays`, quando chi chiama non dà le date, partiva
 * dall'ora di Greenwich: alle 11:00 di Roma (le 10:00 UTC d'inverno) la riunione delle 10:30, già passata, era ancora fra le «Scadenze imminenti»;
 * d'estate lo scarto era di due ore. Le strade sono quattro: il numero «Scadenze imminenti» e il blocco dell'agenda della dashboard dello studio, il
 * blocco della dashboard del condòmino e «Le mie scadenze» del portale. L'agenda dello studio passa sempre le date e non cambia.
 */

use App\Enums\CategoriaEventoEnum;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
    $this->condominio = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->categoria = CategoriaEvento::diSerie(CategoriaEventoEnum::GENERICHE);
});

afterEach(fn () => Carbon::setTestNow());

/** Un evento pubblico di Aurora, con l'ora scritta come si legge a Roma. */
function adsEvento($test, string $titolo, string $quando): Evento
{
    $evento = Evento::create([
        'title' => $titolo, 'start_time' => $quando, 'end_time' => Carbon::parse($quando)->addMinutes(30), 'created_by' => $test->admin->id,
        'category_id' => $test->categoria->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true,
    ]);
    $evento->condomini()->attach($test->condominio->id);

    return $evento;
}

/** @return list<string> */
function adsTitoli(mixed $righe): array
{
    $righe = json_decode(json_encode($righe), true);

    return collect($righe['data'] ?? $righe)->map(fn (array $r) => $r['title'] ?? $r['titolo'])->sort()->values()->all();
}

/** Le date dell'agenda del portale (dalla 1.13.0-beta.5, tappa 12, `portale/agenda/Agenda`), con tutti i mesi. */
function adsAgendaDelPortale($test, User $user): array
{
    return $test->actingAs($user)->get(route('user.eventi.index', ['mesi' => 'tutti']))->assertOk()->viewData('page')['props']['voci'];
}

function adsCondomina($test): User
{
    $giulia = User::factory()->create(['email_verified_at' => now()]);
    $giulia->assignRole(Role::UTENTE->value);
    Anagrafica::factory()->create(['user_id' => $giulia->id])->condomini()->attach($test->condominio->id);

    return $giulia->fresh();
}

test('alle 11:00 di Roma la dashboard dello studio non conta come imminenti le riunioni già passate, d\'inverno e d\'estate', function (string $adessoUtc, string $giorno) {
    // 11:00 a Roma: le 10:00 UTC d'inverno, le 09:00 d'estate.
    Carbon::setTestNow(Carbon::parse($adessoUtc));
    adsEvento($this, 'Riunione delle 09:30', "{$giorno} 09:30:00");
    adsEvento($this, 'Riunione delle 10:30', "{$giorno} 10:30:00");
    adsEvento($this, 'Riunione delle 11:30', "{$giorno} 11:30:00");

    $dashboard = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props'];

    expect($dashboard['stats']['scadenze_imminenti'])->toBe(1)
        ->and(adsTitoli($dashboard['eventi']))->toBe(['Riunione delle 11:30']);

    // L'agenda dello studio legge il giorno intero, come prima.
    $agenda = $this->actingAs($this->admin)->get(route('admin.eventi.index', ['vista' => 'elenco']))->assertOk()->viewData('page')['props'];
    expect(adsTitoli($agenda['eventi']))->toBe(['Riunione delle 09:30', 'Riunione delle 10:30', 'Riunione delle 11:30']);
})->with([
    'inverno' => ['2027-01-13 10:00:00', '2027-01-13'],
    'estate' => ['2027-07-13 09:00:00', '2027-07-13'],
]);

test('alle 11:00 di Roma la condòmina non vede più la riunione delle 10:30, né nella dashboard né in «Le mie scadenze»', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00'));
    adsEvento($this, 'Riunione delle 09:30', '2027-01-13 09:30:00');
    adsEvento($this, 'Riunione delle 10:30', '2027-01-13 10:30:00');
    adsEvento($this, 'Riunione delle 11:30', '2027-01-13 11:30:00');
    $giulia = adsCondomina($this);

    $lista = adsAgendaDelPortale($this, $giulia);
    // La dashboard del condòmino è la Casa del portale (tappa 12): il riquadro delle date.
    $dashboard = $this->actingAs($giulia)->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['agenda'];

    expect(adsTitoli($lista))->toBe(['Riunione delle 11:30'])
        ->and(adsTitoli($dashboard))->toBe(['Riunione delle 11:30']);
});

test('a cavallo della mezzanotte: alle 00:30 di Roma i sette giorni partono da adesso a Roma, e finiscono alle 00:30 del settimo giorno', function () {
    // Le 23:30 UTC del 13/01 sono le 00:30 del 14/01 a Roma.
    Carbon::setTestNow(Carbon::parse('2027-01-13 23:30:00'));
    adsEvento($this, 'Ieri alle 23:45', '2027-01-13 23:45:00');
    adsEvento($this, 'Oggi alle 00:15', '2027-01-14 00:15:00');
    adsEvento($this, 'Oggi alle 01:00', '2027-01-14 01:00:00');
    adsEvento($this, 'Fra sette giorni alle 00:15', '2027-01-21 00:15:00');
    adsEvento($this, 'Fra sette giorni alle 00:45', '2027-01-21 00:45:00');
    $giulia = adsCondomina($this);

    $dashboard = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props'];
    expect($dashboard['stats']['scadenze_imminenti'])->toBe(2);

    $lista = adsAgendaDelPortale($this, $giulia);
    expect(adsTitoli($lista))->toBe(['Fra sette giorni alle 00:15', 'Fra sette giorni alle 00:45', 'Oggi alle 01:00']);
});
