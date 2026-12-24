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
 * - **Le date eliminate restano eliminate (Coda 1060).** Una data tolta si riconosce dal giorno e dall'ora: cambiando l'ora di «tutta la serie» dal
 *   modulo le date tolte restavano scritte con l'ora di prima, e tornavano nell'agenda. Lo stesso la prima data dopo una serie chiusa con «questo e i
 *   successivi», anche cambiando solo il titolo.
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
    // Fino al 31: nell'agenda della grafica nuova (decisione 935) il giorno finale è compreso, e l'01/02 è un lunedì della serie.
    $test->actingAs($test->admin)->get(route('admin.eventi.index', ['date_from' => '2027-01-01', 'date_to' => '2027-01-31']))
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

/** Salva «tutta la serie» dal modulo, com'è aperto più ciò che si cambia. */
function simSalvaTutta($test, string $rotta, array $campi): void
{
    $serie = Evento::whereNotNull('recurrence_id')->firstOrFail();
    $pagina = null;
    $test->get(route("{$rotta}.edit", ['evento' => $serie->id, 'mode' => 'all']))
        ->assertInertia(function (Assert $p) use (&$pagina) {
            $pagina = $p->toArray()['props']['evento'];
        });
    // Come la pagina: «Fino al» è un giorno, e parte con la fine di quel giorno.
    $fino = $pagina['recurrence']['until'] ? substr((string) $pagina['recurrence']['until'], 0, 10) . 'T23:59' : '';
    $test->put(route("{$rotta}.update", $serie), simDallaPagina($pagina, $campi + ['mode' => 'all', 'recurrence_until' => $fino]))->assertSessionHasNoErrors();
}

it('cambiando l\'ora di tutta la serie una data eliminata resta eliminata', function (string $chi) {
    $utente = $chi === 'studio' ? $this->admin : $this->giulia;
    $rotta = $chi === 'studio' ? 'admin.eventi' : 'user.eventi';
    $this->actingAs($utente)->post(route("{$rotta}.store"), simNuovaSerie($this, ['MO']))->assertSessionHasNoErrors();
    $serie = Evento::whereNotNull('recurrence_id')->firstOrFail();
    $serie->update(['is_approved' => true, 'visibility' => 'public']);
    EccezioneEvento::create(['recurrence_id' => $serie->recurrence_id, 'evento_id' => $serie->id, 'exception_date' => '2027-01-18 10:00:00', 'is_deleted' => true]);

    simSalvaTutta($this, $rotta, ['start_time' => '2027-01-04T08:30', 'end_time' => '2027-01-04T09:30']);
    expect(simDateDiGennaio($this))->toBe(['04/01 08:30 Pulizia delle scale', '11/01 08:30 Pulizia delle scale', '25/01 08:30 Pulizia delle scale']);

    // E ancora, dopo la prima volta; poi la serie finisce, e le sue date tolte vanno via con lei.
    $this->actingAs($utente);
    simSalvaTutta($this, $rotta, ['start_time' => '2027-01-04T15:00', 'end_time' => '2027-01-04T16:00']);
    expect(simDateDiGennaio($this))->toBe(['04/01 15:00 Pulizia delle scale', '11/01 15:00 Pulizia delle scale', '25/01 15:00 Pulizia delle scale'])
        ->and(EccezioneEvento::whereNotNull('recurrence_id')->sole()->recurrence_id)->toBe(Evento::whereNotNull('recurrence_id')->sole()->recurrence_id);
})->with(['dallo studio' => ['studio'], 'dal portale' => ['portale']]);

it('una data spostata resta spostata, con il titolo e l\'ora nuovi di tutta la serie; da serie a evento singolo e di nuovo a serie riparte senza date tolte', function () {
    $this->actingAs($this->admin)->post(route('admin.eventi.store'), simNuovaSerie($this, ['MO']))->assertSessionHasNoErrors();
    $serie = Evento::whereNotNull('recurrence_id')->sole();
    $this->delete(route('admin.eventi.destroy', $serie), ['mode' => 'only_this', 'occurrence_date' => '2027-01-11 10:00:00']);
    // Il 18/01 passa al 19/01.
    $this->put(route('admin.eventi.update', $serie), simNuovaSerie($this, [], ['start_time' => '2027-01-19T10:00', 'end_time' => '2027-01-19T11:00', 'recurrence_frequency' => null,
        'mode' => 'only_this', 'occurrence_date' => '2027-01-18 10:00:00']))->assertSessionHasNoErrors();

    simSalvaTutta($this, 'admin.eventi', ['title' => 'Pulizia']);
    simSalvaTutta($this, 'admin.eventi', ['start_time' => '2027-01-04T09:00', 'end_time' => '2027-01-04T10:00']);
    expect(simDateDiGennaio($this))->toBe(['04/01 09:00 Pulizia', '19/01 10:00 Pulizia delle scale', '25/01 09:00 Pulizia']);

    simSalvaTutta($this, 'admin.eventi', ['recurrence_frequency' => null, 'recurrence_by_day' => []]);
    expect(simDateDiGennaio($this))->toBe(['04/01 09:00 Pulizia', '19/01 10:00 Pulizia delle scale']);
    $this->put(route('admin.eventi.update', Evento::where('title', 'Pulizia')->sole()), simNuovaSerie($this, ['MO'], ['title' => 'Pulizia', 'mode' => 'all']))->assertSessionHasNoErrors();
    expect(simDateDiGennaio($this))->toBe(['04/01 10:00 Pulizia', '11/01 10:00 Pulizia', '18/01 10:00 Pulizia', '19/01 10:00 Pulizia delle scale', '25/01 10:00 Pulizia']);
});

it('se la serie passa a un altro giorno la data eliminata la segue; se comincia dopo, o perde un giorno, resta dov\'era', function (array $giorni, string $tolta, array $campi, array $attese) {
    $this->actingAs($this->admin)->post(route('admin.eventi.store'), simNuovaSerie($this, $giorni))->assertSessionHasNoErrors();
    $this->delete(route('admin.eventi.destroy', Evento::whereNotNull('recurrence_id')->sole()), ['mode' => 'only_this', 'occurrence_date' => $tolta]);

    simSalvaTutta($this, 'admin.eventi', $campi);

    expect(array_map(fn ($riga) => substr($riga, 0, 11), simDateDiGennaio($this)))->toBe($attese);
})->with([
    'dal lunedì al martedì' => [['MO'], '2027-01-18 10:00:00', ['start_time' => '2027-01-05T10:00', 'end_time' => '2027-01-05T11:00', 'recurrence_by_day' => ['TU']],
        ['05/01 10:00', '12/01 10:00', '26/01 10:00']],
    'comincia una settimana dopo' => [['MO'], '2027-01-18 10:00:00', ['start_time' => '2027-01-11T09:00', 'end_time' => '2027-01-11T10:00'],
        ['11/01 09:00', '25/01 09:00']],
    'resta solo il giovedì' => [['MO', 'TH'], '2027-01-18 10:00:00', ['start_time' => '2027-01-07T10:00', 'end_time' => '2027-01-07T11:00', 'recurrence_by_day' => ['TH']],
        ['07/01 10:00', '14/01 10:00', '21/01 10:00', '28/01 10:00']],
]);

it('una serie chiusa con «questo e i successivi» resta chiusa salvando dal modulo; una fine scelta apposta vale', function () {
    $this->actingAs($this->admin)->post(route('admin.eventi.store'), simNuovaSerie($this, ['MO']))->assertSessionHasNoErrors();
    $this->delete(route('admin.eventi.destroy', Evento::whereNotNull('recurrence_id')->sole()), ['mode' => 'this_and_future', 'occurrence_date' => '2027-01-18 10:00:00']);
    $chiusa = fn (string $ora) => ["04/01 {$ora}", "11/01 {$ora}"];
    $date = fn () => array_map(fn ($riga) => substr($riga, 0, 11), simDateDiGennaio($this));
    expect($date())->toBe($chiusa('10:00'));

    simSalvaTutta($this, 'admin.eventi', ['title' => 'Pulizia']);
    expect($date())->toBe($chiusa('10:00'));
    simSalvaTutta($this, 'admin.eventi', ['start_time' => '2027-01-04T08:00', 'end_time' => '2027-01-04T09:00']);
    expect($date())->toBe($chiusa('08:00'));
    simSalvaTutta($this, 'admin.eventi', ['start_time' => '2027-01-04T17:00', 'end_time' => '2027-01-04T18:00']);
    expect($date())->toBe($chiusa('17:00'));

    simSalvaTutta($this, 'admin.eventi', ['recurrence_until' => '2027-01-25T23:59']);
    expect($date())->toBe(['04/01 17:00', '11/01 17:00', '18/01 17:00', '25/01 17:00']);
});
