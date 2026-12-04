<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Una serie dell'agenda si modifica davvero (Code 925 e 926)
 *
 * - **I giorni della serie (Coda 925).** Chi creava la serie scriveva i giorni con `json_encode` su una colonna che il cast
 *   `array` codifica già: la «Modifica evento» riceveva la stringa `'["MO","TH"]'`, la rimandava così e la regola `array`
 *   la respingeva, senza un messaggio nella pagina. Ora si scrivono una volta sola, e le serie scritte prima si leggono
 *   come elenco (`RicorrenzaEvento::giorni()`).
 * - **«Solo questa data» (Coda 926).** La pagina riceveva inizio e fine della serie, e salvando senza toccarli la data
 *   staccata finiva sul primo giorno della serie. Ora la pagina parte dalla data scelta, con la durata dell'evento.
 *
 * Vale per il pannello e per il portale.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\CategoriaEvento;
use App\Models\EccezioneEvento;
use App\Models\Evento;
use App\Models\RicorrenzaEvento;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/../CommentiComunicazioni/CommentiScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00'));
    $this->aurora = \App\Models\Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->admin = ccmUtente([$this->aurora->id], 'Studio Bianchi', Role::AMMINISTRATORE->value);
    $this->giulia = ccmUtente([$this->aurora->id], 'Giulia Redazione');
    $this->giulia->givePermissionTo([Permission::CREATE_EVENTS->value, Permission::EDIT_OWN_EVENTS->value]);
    $this->giulia = $this->giulia->fresh();
    $this->categoria = CategoriaEvento::firstOrCreate(['name' => 'Manutenzione'], ['description' => 'Test']);
});

/** Il modulo di «Nuovo evento»: una serie ogni settimana dal lunedì 04/01/2027, alle 10, nei giorni scelti. */
function simNuovaSerie($test, array $giorni, array $campi = []): array
{
    return array_merge([
        'title' => 'Pulizia delle scale', 'start_time' => '2027-01-04T10:00', 'end_time' => '2027-01-04T11:00',
        'category_id' => $test->categoria->id, 'condomini_ids' => [$test->aurora->id], 'visibility' => 'public',
        'recurrence_frequency' => 'weekly', 'recurrence_interval' => 1, 'recurrence_by_day' => $giorni,
    ], $campi);
}

/** Ciò che la pagina di modifica manda salvando senza toccare niente, più ciò che si cambia. */
function simDallaPagina(array $evento, array $campi = []): array
{
    return array_merge([
        'title' => $evento['title'], 'description' => $evento['description'], 'note' => $evento['note'],
        'start_time' => $evento['start_time'], 'end_time' => $evento['end_time'], 'category_id' => $evento['category_id'],
        'condomini_ids' => $evento['condomini_ids'], 'visibility' => $evento['visibility'],
        'recurrence_frequency' => $evento['recurrence']['frequency'] ?? null, 'recurrence_interval' => $evento['recurrence']['interval'] ?? 1,
        'recurrence_by_day' => $evento['recurrence']['by_day'] ?? [], 'recurrence_until' => $evento['recurrence']['until'] ?? '',
    ], $campi);
}

/** Le date dell'agenda dello studio fra il 01/01 e il 31/01/2027, come «giorno ora titolo». */
function simDateDiGennaio($test): array
{
    $date = [];
    $test->actingAs($test->admin)->get(route('admin.eventi.index', ['date_from' => '2027-01-01', 'date_to' => '2027-02-01']))
        ->assertInertia(function (Assert $p) use (&$date) {
            $date = collect($p->toArray()['props']['eventi'])
                ->map(fn ($e) => Carbon::parse($e['occurs'])->format('d/m H:i') . ' ' . $e['title'])->sort()->values()->all();
        });

    return $date;
}

it('la serie creata dallo studio scrive i giorni una volta sola, la modifica li legge come elenco e «tutta la serie» si salva', function () {
    $this->actingAs($this->admin)->post(route('admin.eventi.store'), simNuovaSerie($this, ['MO', 'TH']))->assertSessionHasNoErrors();
    $serie = Evento::where('title', 'Pulizia delle scale')->firstOrFail();

    expect(DB::table('ricorrenze_eventi')->where('id', $serie->recurrence_id)->value('by_day'))->toBe('["MO","TH"]');

    $pagina = null;
    $this->get(route('admin.eventi.edit', ['evento' => $serie->id, 'mode' => 'all']))
        ->assertInertia(function (Assert $p) use (&$pagina) {
            $p->where('evento.recurrence.by_day', ['MO', 'TH']);
            $pagina = $p->toArray()['props']['evento'];
        });

    $this->put(route('admin.eventi.update', $serie), simDallaPagina($pagina, ['mode' => 'all', 'title' => 'Pulizia delle scale e dell\'androne']))
        ->assertRedirect(route('admin.eventi.index'))->assertSessionHasNoErrors();

    $dopo = Evento::where('title', 'Pulizia delle scale e dell\'androne')->firstOrFail();
    expect($dopo->ricorrenza->giorni())->toBe(['MO', 'TH']);
});

it('una serie scritta prima, con i giorni codificati due volte, si legge come elenco e si salva', function (string $chi) {
    $ricorrenza = RicorrenzaEvento::create(['frequency' => 'weekly', 'interval' => 1, 'type' => 'rrule', 'timezone' => 'UTC',
        'rrule' => 'FREQ=WEEKLY;INTERVAL=1;BYDAY=MO,TH']);
    // Com'era nel database fino alla beta.18: una stringa dentro una stringa.
    DB::table('ricorrenze_eventi')->where('id', $ricorrenza->id)->update(['by_day' => json_encode(json_encode(['MO', 'TH']))]);
    expect($ricorrenza->fresh()->by_day)->toBe('["MO","TH"]');

    $utente = $chi === 'studio' ? $this->admin : $this->giulia;
    $serie = Evento::create(['title' => 'Lettura dei contatori', 'start_time' => '2027-01-04 10:00:00', 'end_time' => '2027-01-04 11:00:00',
        'created_by' => $this->giulia->id, 'category_id' => $this->categoria->id, 'visibility' => 'public', 'is_approved' => true,
        'recurrence_id' => $ricorrenza->id]);
    $serie->condomini()->attach($this->aurora->id);
    $rotta = $chi === 'studio' ? 'admin.eventi' : 'user.eventi';

    $pagina = null;
    $this->actingAs($utente)->get(route("{$rotta}.edit", ['evento' => $serie->id, 'mode' => 'all']))
        ->assertInertia(function (Assert $p) use (&$pagina) {
            $p->where('evento.recurrence.by_day', ['MO', 'TH']);
            $pagina = $p->toArray()['props']['evento'];
        });

    $this->put(route("{$rotta}.update", $serie), simDallaPagina($pagina, ['mode' => 'all', 'recurrence_interval' => 2]))
        ->assertSessionHasNoErrors();

    $dopo = Evento::where('title', 'Lettura dei contatori')->firstOrFail();
    expect($dopo->ricorrenza->interval)->toBe(2)->and($dopo->ricorrenza->giorni())->toBe(['MO', 'TH']);
})->with(['dallo studio' => ['studio'], 'dal portale' => ['portale']]);

it('«Solo questa data» parte dalla data scelta: salvata con un titolo nuovo resta il 18/01, le altre date non si muovono', function (string $chi) {
    $utente = $chi === 'studio' ? $this->admin : $this->giulia;
    $rotta = $chi === 'studio' ? 'admin.eventi' : 'user.eventi';
    $this->actingAs($utente)->post(route("{$rotta}.store"), simNuovaSerie($this, ['MO']))->assertSessionHasNoErrors();
    $serie = Evento::where('title', 'Pulizia delle scale')->firstOrFail();
    $serie->update(['is_approved' => true, 'visibility' => 'public']);
    // La data come la rimanda l'elenco, dal suo `occurs`.
    $scelta = '2027-01-18T10:00:00.000000Z';

    $pagina = null;
    $this->get(route("{$rotta}.edit", ['evento' => $serie->id, 'mode' => 'only_this', 'occurrence_date' => $scelta]))
        ->assertInertia(function (Assert $p) use (&$pagina) {
            $p->where('evento.start_time', '2027-01-18T10:00')->where('evento.end_time', '2027-01-18T11:00');
            $pagina = $p->toArray()['props']['evento'];
        });

    $this->put(route("{$rotta}.update", $serie), simDallaPagina($pagina, [
        'mode' => 'only_this', 'occurrence_date' => $scelta, 'title' => 'Pulizia straordinaria',
        'recurrence_frequency' => null, 'recurrence_by_day' => [], 'recurrence_until' => '',
    ]))->assertSessionHasNoErrors();

    $staccata = Evento::where('title', 'Pulizia straordinaria')->firstOrFail();
    expect($staccata->start_time->format('Y-m-d H:i'))->toBe('2027-01-18 10:00')
        ->and($staccata->end_time->format('Y-m-d H:i'))->toBe('2027-01-18 11:00')
        ->and($staccata->recurrence_id)->toBeNull()
        ->and(EccezioneEvento::where('recurrence_id', $serie->recurrence_id)->count())->toBe(1);

    expect(simDateDiGennaio($this))->toBe([
        '04/01 10:00 Pulizia delle scale',
        '11/01 10:00 Pulizia delle scale',
        '18/01 10:00 Pulizia straordinaria',
        '25/01 10:00 Pulizia delle scale',
    ]);
})->with(['dallo studio' => ['studio'], 'dal portale' => ['portale']]);

it('«Solo questa data» di un evento che passa la mezzanotte tiene la durata', function () {
    $this->actingAs($this->admin)->post(route('admin.eventi.store'), simNuovaSerie($this, ['MO'], [
        'title' => 'Turno di guardia', 'start_time' => '2027-01-04T23:30', 'end_time' => '2027-01-05T01:00',
    ]))->assertSessionHasNoErrors();
    $serie = Evento::where('title', 'Turno di guardia')->firstOrFail();

    $this->get(route('admin.eventi.edit', ['evento' => $serie->id, 'mode' => 'only_this', 'occurrence_date' => '2027-01-11T23:30:00.000000Z']))
        ->assertInertia(fn (Assert $p) => $p->where('evento.start_time', '2027-01-11T23:30')->where('evento.end_time', '2027-01-12T01:00'));
});

it('«Tutta la serie» e un evento singolo aprono come prima, con le loro date', function () {
    $this->actingAs($this->admin)->post(route('admin.eventi.store'), simNuovaSerie($this, ['MO']))->assertSessionHasNoErrors();
    $serie = Evento::where('title', 'Pulizia delle scale')->firstOrFail();
    $this->get(route('admin.eventi.edit', ['evento' => $serie->id, 'mode' => 'all', 'occurrence_date' => '2027-01-18T10:00:00.000000Z']))
        ->assertInertia(fn (Assert $p) => $p->where('evento.start_time', '2027-01-04T10:00'));

    $singolo = Evento::create(['title' => 'Sopralluogo', 'start_time' => '2027-02-02 09:00:00', 'end_time' => '2027-02-02 10:00:00',
        'created_by' => $this->admin->id, 'category_id' => $this->categoria->id, 'visibility' => 'public', 'is_approved' => true]);
    $this->get(route('admin.eventi.edit', ['evento' => $singolo->id, 'mode' => 'only_this', 'occurrence_date' => '2027-03-01T09:00:00.000000Z']))
        ->assertInertia(fn (Assert $p) => $p->where('evento.start_time', '2027-02-02T09:00'));
});
