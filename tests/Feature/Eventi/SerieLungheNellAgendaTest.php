<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Una serie cominciata anni fa si legge ancora (decisione 1443 (2)).
 *
 * La libreria delle serie (Recurr) si ferma a 732 date contate dall'inizio della serie, non dall'inizio della lettura: «Apertura della portineria», ogni
 * giorno dal 01/01/2024, il 13/01/2027 non c'era più né nell'elenco, né nelle card, né nel calendario, né nella dashboard. Ora le date prima della
 * lettura non si contano, e la lettura si ferma alla sua ultima data. Una regola con COUNT (l'agenda non lo scrive) conta ancora ogni data dall'inizio.
 */

use App\Enums\CategoriaEventoEnum;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\RicorrenzaEvento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    // Il 13/01/2027 alle 11:00 di Roma.
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00'));
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
    $this->condominio = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->categoria = CategoriaEvento::diSerie(CategoriaEventoEnum::GENERICHE);
});

afterEach(fn () => Carbon::setTestNow());

/** Una serie dell'agenda alle 08:00, scritta come la scrive `EventoController::store`; con `$count` la regola ha COUNT. */
function slaSerie($test, string $titolo, string $inizio, string $frequenza = 'DAILY', ?int $count = null, array $giorni = []): Evento
{
    $evento = Evento::create([
        'title' => $titolo, 'start_time' => "{$inizio} 08:00:00", 'end_time' => "{$inizio} 08:30:00", 'created_by' => $test->admin->id,
        'category_id' => $test->categoria->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true, 'timezone' => 'UTC',
    ]);
    $evento->condomini()->attach($test->condominio->id);
    $regola = (new \Recurr\Rule())->setStartDate(new \DateTime("{$inizio} 08:00:00", new \DateTimeZone('UTC')))->setTimezone('UTC')
        ->setFreq($frequenza)->setInterval(1);
    if ($count !== null) {
        $regola->setCount($count);
    }
    if ($giorni !== []) {
        $regola->setByDay($giorni);
    }
    $ricorrenza = RicorrenzaEvento::create(['frequency' => strtolower($frequenza), 'interval' => 1, 'type' => 'rrule', 'rrule' => $regola->getString(), 'timezone' => 'UTC']);
    $evento->update(['recurrence_id' => $ricorrenza->id]);

    return $evento;
}

/** @return array{elenco: int, card: array<string, int>, calendario: int, imminenti: int, dashboard: int} */
function slaLetture($test): array
{
    $elenco = $test->actingAs($test->admin)->get(route('admin.eventi.index', ['vista' => 'elenco', 'per_page' => 100]))->assertOk()->viewData('page')['props'];
    $calendario = $test->actingAs($test->admin)->get(route('admin.eventi.index', ['vista' => 'calendario', 'giorno' => '2027-01-13']))->assertOk()->viewData('page')['props'];
    $dashboard = $test->actingAs($test->admin)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props'];
    $blocco = json_decode(json_encode($dashboard['eventi']), true);

    return [
        'elenco' => $elenco['meta']['total'],
        'card' => $elenco['conteggi_card'],
        'calendario' => count($calendario['eventi']),
        'imminenti' => $dashboard['stats']['scadenze_imminenti'],
        'dashboard' => $blocco['meta']['total'] ?? count($blocco['data'] ?? $blocco),
    ];
}

test('una serie giornaliera dà le stesse righe, le stesse card e lo stesso calendario, cominciata un mese fa o dieci anni fa', function (string $inizio) {
    slaSerie($this, 'Apertura della portineria', $inizio);

    expect(slaLetture($this))->toBe([
        // Dal 13/01 al 14/03 (i «Prossimi 60 giorni»).
        'elenco' => 61,
        'card' => ['tutti' => 61, 'scaduti' => 7, 'sette' => 8, 'trenta' => 31],
        // Il mese a settimane intere: dal 28/12/2026 al 31/01/2027.
        'calendario' => 35,
        // Dal 14/01 (il 13/01 alle 08:00 è passato) al 20/01, e al 13/04.
        'imminenti' => 7,
        'dashboard' => 90,
    ]);
})->with(['2026-12-01', '2025-01-01', '2024-01-01', '2017-01-01']);

test('una serie con COUNT, che l\'agenda non scrive, conta ancora ogni data dall\'inizio: dieci date dal 2017 non arrivano al 2027', function () {
    slaSerie($this, 'Dieci date dal 2017', '2017-01-01', 'DAILY', 10);
    // Venti date dal 28/12/2026: fino al 16/01/2027.
    slaSerie($this, 'Venti date dal 28 dicembre', '2026-12-28', 'DAILY', 20);

    $elenco = $this->actingAs($this->admin)->get(route('admin.eventi.index', ['vista' => 'elenco', 'per_page' => 100]))->assertOk()->viewData('page')['props'];
    $giorni = collect(json_decode(json_encode($elenco['eventi']), true))->map(fn (array $r) => $r['title'] . ' ' . $r['giorno'])->all();

    expect($giorni)->toBe([
        'Venti date dal 28 dicembre 2027-01-13', 'Venti date dal 28 dicembre 2027-01-14',
        'Venti date dal 28 dicembre 2027-01-15', 'Venti date dal 28 dicembre 2027-01-16',
    ]);
});

test('una serie dal lunedì al venerdì e una mensile cominciate nel 2017 hanno le loro date di oggi', function () {
    // Cinque date alla settimana: le 732 date finivano nell'ottobre del 2019.
    slaSerie($this, 'Pulizia delle scale', '2017-01-02', 'WEEKLY', null, ['MO', 'TU', 'WE', 'TH', 'FR']);
    slaSerie($this, 'Lettura dei contatori', '2017-01-13', 'MONTHLY');

    $elenco = $this->actingAs($this->admin)->get(route('admin.eventi.index', ['vista' => 'elenco', 'per_page' => 100]))->assertOk()->viewData('page')['props'];
    $giorni = collect(json_decode(json_encode($elenco['eventi']), true))->groupBy('title')->map(fn ($righe) => $righe->pluck('giorno')->all());

    expect($giorni['Lettura dei contatori'])->toBe(['2027-01-13', '2027-02-13', '2027-03-13'])
        // I giorni feriali dal 13/01 al 14/03.
        ->and(count($giorni['Pulizia delle scale'] ?? []))->toBe(43)
        ->and($giorni['Pulizia delle scale'][0] ?? null)->toBe('2027-01-13')
        ->and(collect($giorni['Pulizia delle scale'] ?? [])->last())->toBe('2027-03-12');
});
