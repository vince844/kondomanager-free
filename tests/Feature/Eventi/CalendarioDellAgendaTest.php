<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'agenda dello studio a calendario (Coda 1055).
 *
 * - Mostra le stesse righe dell'elenco nello stesso periodo, più gli eventi cominciati prima e non ancora finiti.
 * - L'elenco resta la vista di partenza; la scelta si ricorda per persona e dispositivo, e non da un indirizzo aperto da fuori o da un precaricamento.
 * - Il calendario si apre sul mese, e riceve sempre il mese intero: settimana, giorno, ricerca e categorie li fa la pagina.
 * - Trascinare cambia solo le date: di un evento, di una data di una serie, o di tutta la serie con i giorni, la fine e le date tolte.
 * - Non si trascina ciò che ha la data altrove: la scadenza di una rata, la seduta di un'assemblea, i compiti dello studio.
 */

use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\EccezioneEvento;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00'));

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->actingAs($this->admin);

    $this->condominio = Condominio::factory()->create(['nome' => 'Via Roma']);
    $this->categoria = CategoriaEvento::create(['name' => 'Manutenzione', 'description' => 'Test']);

    $this->evento = function (string $titolo, string $inizio, string $fine, array $dati = []): Evento {
        $evento = Evento::create(array_merge([
            'title' => $titolo, 'start_time' => $inizio, 'end_time' => $fine, 'created_by' => $this->admin->id,
            'category_id' => $this->categoria->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true,
        ], $dati));
        $evento->condomini()->attach($this->condominio->id);

        return $evento;
    };

    /** Una serie creata dal modulo, dal lunedì 04/01/2027 alle 10, un'ora. */
    $this->serie = function (array $giorni, array $campi = []): Evento {
        $this->post(route('admin.eventi.store'), array_merge([
            'title' => 'Pulizia delle scale', 'start_time' => '2027-01-04T10:00', 'end_time' => '2027-01-04T11:00', 'note' => 'Chiavi in portineria',
            'category_id' => $this->categoria->id, 'condomini_ids' => [$this->condominio->id], 'visibility' => 'public',
            'recurrence_frequency' => 'weekly', 'recurrence_interval' => 1, 'recurrence_by_day' => $giorni,
        ], $campi))->assertSessionHasNoErrors();

        return Evento::where('title', 'Pulizia delle scale')->latest('id')->firstOrFail();
    };

    /** Le righe del calendario, come «giorno ora–giorno di fine ora titolo». */
    $this->calendario = function (array $parametri = []): array {
        $righe = [];
        $this->get(route('admin.eventi.index', array_merge(['vista' => 'calendario', 'giorno' => '2027-01-13'], $parametri)))->assertOk()
            ->assertInertia(function (Assert $p) use (&$righe) {
                $p->component('eventi/EventiCalendario');
                $righe = collect($p->toArray()['props']['eventi'])->map(fn ($e) => Carbon::parse($e['giorno'])->format('d/m').' '.$e['ora'].' '.$e['title'])->all();
            });

        return $righe;
    };

    $this->sposta = fn (Evento $evento, string $inizio, string $fine, array $campi = []) => $this->from(route('admin.eventi.index', ['vista' => 'calendario', 'giorno' => '2027-01-13']))
        ->put(route('admin.eventi.sposta', $evento), ['start_time' => $inizio, 'end_time' => $fine] + $campi);
});

test('il calendario mostra le settimane intere del mese, le stesse righe dell\'elenco e gli eventi ancora in corso', function () {
    ($this->evento)('Lunedì della prima settimana', '2026-12-28 09:00:00', '2026-12-28 10:00:00');
    ($this->evento)('Domenica prima, fuori', '2026-12-27 09:00:00', '2026-12-27 10:00:00');
    ($this->evento)('Ultima domenica', '2027-01-31 18:00:00', '2027-01-31 19:00:00');
    ($this->evento)('Lunedì dopo, fuori', '2027-02-01 09:00:00', '2027-02-01 10:00:00');
    ($this->evento)('Ponteggio', '2026-12-20 08:00:00', '2027-01-10 18:00:00');
    ($this->evento)('Finito prima', '2026-12-20 08:00:00', '2026-12-27 18:00:00');

    expect(($this->calendario)())->toBe(['20/12 08:00 Ponteggio', '28/12 09:00 Lunedì della prima settimana', '31/01 18:00 Ultima domenica']);

    $this->get(route('admin.eventi.index', ['vista' => 'calendario', 'giorno' => '2027-01-13']))
        ->assertInertia(fn (Assert $p) => $p->where('modo', 'mese')->where('giorno', '2027-01-13')
            ->where('eventi.0.giorno_fine', '2027-01-10')->where('eventi.0.ora_fine', '18:00')
            ->where('eventi.0.puo', ['modificare' => true, 'eliminare' => true, 'approvare' => true, 'spostare' => true]));

    // L'elenco non cambia: ciò che è cominciato prima del periodo resta fuori, e la riga non ha i dati del calendario.
    $this->get(route('admin.eventi.index', ['date_from' => '2026-12-28', 'date_to' => '2027-01-31']))
        ->assertInertia(fn (Assert $p) => $p->component('eventi/EventiList')->where('meta.total', 2)
            ->missing('eventi.0.giorno_fine')->where('eventi.0.puo', ['modificare' => true, 'eliminare' => true, 'approvare' => true]));
});

test('arriva sempre il mese intero, anche per la settimana e il giorno; la ricerca e le categorie tornano per l\'indirizzo e filtra la pagina', function () {
    ($this->evento)('Primo lunedì', '2026-12-28 09:00:00', '2026-12-28 10:00:00');
    ($this->evento)('Mercoledì', '2027-01-13 00:00:00', '2027-01-13 23:59:00');
    ($this->evento)('Ultima domenica', '2027-01-31 22:00:00', '2027-02-01 02:00:00');
    ($this->evento)('Il mese dopo', '2027-02-01 09:00:00', '2027-02-01 10:00:00');
    $mese = ['28/12 09:00 Primo lunedì', '13/01 00:00 Mercoledì', '31/01 22:00 Ultima domenica'];

    foreach (['mese', 'settimana', 'giorno'] as $modo) {
        expect(($this->calendario)(['modo' => $modo]))->toBe($mese);
    }
    expect(($this->calendario)(['search' => 'mercoled', 'category_id' => [$this->categoria->id]]))->toBe($mese);
    $this->get(route('admin.eventi.index', ['vista' => 'calendario', 'giorno' => '2027-01-13', 'search' => 'mercoled']))
        ->assertInertia(fn (Assert $p) => $p->where('periodo', ['da' => '2026-12-28', 'a' => '2027-01-31'])->where('modo', 'mese')->where('filters.search', 'mercoled'));
});

test('una data di una serie cominciata il giorno prima e ancora in corso c\'è', function () {
    ($this->serie)(['MO', 'TU'], ['title' => 'Pulizia delle scale', 'start_time' => '2027-01-04T22:00', 'end_time' => '2027-01-05T02:00']);

    expect(($this->calendario)(['giorno' => '2027-01-13']))->toContain('12/01 22:00 Pulizia delle scale');
});

test('i promemoria di una rata sono una riga sola anche nel calendario, e non si trascinano', function () {
    $esercizio = Esercizio::factory()->create(['condominio_id' => $this->condominio->id]);
    $piano = PianoRate::factory()->create(['condominio_id' => $this->condominio->id, 'esercizio_id' => $esercizio->id]);
    foreach (['Marta Acciaioli', 'Tobia Cecchino'] as $nome) {
        $rata = ($this->evento)('Scadenza rata 1 - Piano', '2027-01-05 00:00:00', '2027-01-05 23:59:59', [
            'visibility' => VisibilityStatus::PRIVATE->value, 'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO,
            'meta' => ['type' => 'scadenza_rata_condomino', 'numero_rata' => 1, 'importo_originale' => 1000, 'context' => ['piano_rate_id' => $piano->id]],
        ]);
        $rata->anagrafiche()->attach(Anagrafica::factory()->create(['nome' => $nome])->id);
    }

    $this->get(route('admin.eventi.index', ['vista' => 'calendario', 'giorno' => '2027-01-13']))
        ->assertInertia(fn (Assert $p) => $p->has('eventi', 1)->has('eventi.0.gruppo.persone', 2)->where('eventi.0.puo.spostare', false));

    ($this->sposta)($rata, '2027-01-08T00:00', '2027-01-08T23:59')->assertForbidden();
    expect((string) $rata->fresh()->start_time)->toBe('2027-01-05 00:00:00');
});

test('senza una scelta c\'è l\'elenco; la scelta si ricorda solo dentro il programma, e un indirizzo con i filtri apre l\'elenco', function () {
    $cookie = 'agenda_vista_'.$this->admin->id;
    $versione = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $dalProgramma = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versione];
    $calendario = route('admin.eventi.index', ['vista' => 'calendario']);

    $this->get(route('admin.eventi.index'))->assertInertia(fn (Assert $p) => $p->component('eventi/EventiList'))->assertCookieMissing($cookie);

    // Un collegamento aperto da fuori, o un mese precaricato, mostra il calendario ma non cambia la scelta.
    $this->get($calendario)->assertCookieMissing($cookie);
    $this->get($calendario, $dalProgramma + ['Purpose' => 'prefetch'])->assertCookieMissing($cookie);
    $this->flushHeaders();

    $this->get($calendario, $dalProgramma)->assertCookie($cookie, 'calendario');

    $this->flushHeaders();
    $this->withCookie($cookie, 'calendario')->get(route('admin.eventi.index'))
        ->assertInertia(fn (Assert $p) => $p->component('eventi/EventiCalendario')->where('modo', 'mese')->where('giorno', '2027-01-13'));
    $this->withCookie($cookie, 'calendario')->get(route('admin.eventi.index', ['card' => 'sette']))
        ->assertInertia(fn (Assert $p) => $p->component('eventi/EventiList'));
    // Un cookie scritto male vale come nessuna scelta.
    $this->withCookie($cookie, 'griglia')->get(route('admin.eventi.index'))->assertInertia(fn (Assert $p) => $p->component('eventi/EventiList'));
});

test('dal modulo e dalle categorie si torna a ciò che si guardava, anche cambiato senza passare dal server; dal menu si vede il mese di oggi', function () {
    $this->withCookie('agenda_vista_'.$this->admin->id, 'calendario');
    $evento = ($this->evento)('Verifica', '2027-03-10 09:00:00', '2027-03-10 10:00:00');
    $modifica = route('admin.eventi.edit', $evento);
    $guardava = fn (string $modo, string $giorno) => route('admin.eventi.index', ['vista' => 'calendario', 'modo' => $modo, 'giorno' => $giorno]);
    $torna = function (string $da, string $modo, string $giorno) {
        $this->get(route('admin.eventi.index'), ['referer' => $da])->assertInertia(fn (Assert $p) => $p->where('modo', $modo)->where('giorno', $giorno));
    };

    $this->get($modifica, ['referer' => $guardava('settimana', '2027-03-10')])->assertOk();
    $torna($modifica, 'settimana', '2027-03-10');
    // Il modulo riaperto dopo un errore non lo fa dimenticare.
    $this->get($modifica, ['referer' => $modifica])->assertOk();
    $torna($modifica, 'settimana', '2027-03-10');
    $torna(url('/admin/dashboard'), 'mese', '2027-01-13');

    $this->get(route('admin.eventi.create'), ['referer' => $guardava('mese', '2027-04-01')])->assertOk();
    $torna(route('admin.eventi.create'), 'mese', '2027-04-01');

    // Anche dalle categorie (Coda 936), dopo averne salvata una.
    $categorie = route('admin.eventi.categorie.index');
    $this->get($categorie, ['referer' => $guardava('mese', '2027-05-01')])->assertOk();
    $this->get($categorie, ['referer' => $categorie])->assertOk();
    $torna($categorie, 'mese', '2027-05-01');

    // Da un'altra pagina, o con un giorno che non è una data: il mese di oggi.
    foreach ([url('/admin/dashboard'), $guardava('mese', 'domani')] as $altrove) {
        $this->get($modifica, ['referer' => $altrove])->assertOk();
        $torna($modifica, 'mese', '2027-01-13');
    }
});

test('un evento singolo cambia solo le date, con la riga del registro', function () {
    $evento = ($this->evento)('Verifica dell\'ascensore', '2027-01-12 09:00:00', '2027-01-12 10:30:00', ['description' => 'Tutti', 'note' => 'Portare le chiavi']);

    ($this->sposta)($evento, '2027-01-14T15:00', '2027-01-14T16:30')
        ->assertRedirect(route('admin.eventi.index', ['vista' => 'calendario', 'giorno' => '2027-01-13']))->assertSessionHasNoErrors()->assertSessionMissing('message');

    $evento->refresh();
    expect((string) $evento->start_time)->toBe('2027-01-14 15:00:00')->and((string) $evento->end_time)->toBe('2027-01-14 16:30:00')
        ->and($evento->only(['title', 'description', 'note', 'category_id', 'visibility', 'created_by']))->toBe([
            'title' => 'Verifica dell\'ascensore', 'description' => 'Tutti', 'note' => 'Portare le chiavi',
            'category_id' => $this->categoria->id, 'visibility' => 'public', 'created_by' => $this->admin->id,
        ])
        ->and($evento->condomini()->pluck('condomini.id')->all())->toBe([$this->condominio->id])
        ->and(calRegistro())->toContain('Spostato: dal 12/01/2027 al 14/01/2027');

    // Lo stesso giorno: il registro dice l'ora. Solo la fine: dice la fine.
    ($this->sposta)($evento, '2027-01-14T16:00', '2027-01-14T17:30');
    expect(calRegistro())->toContain('Spostato: il 14/01/2027, dalle 15:00 alle 16:00');
    ($this->sposta)($evento, '2027-01-14T16:00', '2027-01-14T18:00');
    expect(calRegistro())->toContain('Cambiata la fine: il 14/01/2027, dalle 17:30 alle 18:00')
        ->and(Evento::count())->toBe(1);
});

test('la fine non viene prima dell\'inizio, e di una serie si dice quale data', function () {
    $evento = ($this->evento)('Verifica', '2027-01-12 09:00:00', '2027-01-12 10:00:00');
    ($this->sposta)($evento, '2027-01-14T15:00', '2027-01-14T15:00')->assertSessionHasErrors('end_time');
    expect((string) $evento->fresh()->start_time)->toBe('2027-01-12 09:00:00');

    $serie = ($this->serie)(['MO']);
    ($this->sposta)($serie, '2027-01-12T10:00', '2027-01-12T11:00')->assertSessionHasErrors(['mode', 'occurrence_date']);
});

test('una data sola di una serie si stacca con tutti i suoi dati, e una seconda richiesta uguale non la raddoppia', function () {
    $serie = ($this->serie)(['MO']);
    $persona = Anagrafica::factory()->create();
    $serie->anagrafiche()->attach($persona->id);
    $scelta = ['mode' => 'only_this', 'occurrence_date' => '2027-01-11T10:00:00.000000Z'];

    ($this->sposta)($serie, '2027-01-13T15:00', '2027-01-13T16:00', $scelta)->assertSessionHasNoErrors();
    ($this->sposta)($serie, '2027-01-13T15:00', '2027-01-13T16:00', $scelta);

    expect(($this->calendario)())->toBe(['04/01 10:00 Pulizia delle scale', '13/01 15:00 Pulizia delle scale', '18/01 10:00 Pulizia delle scale', '25/01 10:00 Pulizia delle scale']);
    $staccata = Evento::whereNull('recurrence_id')->where('title', 'Pulizia delle scale')->sole();
    expect($staccata->note)->toBe('Chiavi in portineria')->and($staccata->visibility)->toBe('public')->and((bool) $staccata->is_approved)->toBe((bool) $serie->is_approved)
        ->and($staccata->condomini()->pluck('condomini.id')->all())->toBe([$this->condominio->id])
        ->and($staccata->anagrafiche()->pluck('anagrafiche.id')->all())->toBe([$persona->id])
        ->and(calRegistro())->toContain('Spostato: dal 11/01/2027 al 13/01/2027');
});

test('tutta la serie si sposta con i giorni, la fine e le date tolte', function () {
    $serie = ($this->serie)(['MO', 'TH'], ['recurrence_until' => '2027-01-21T23:59']);
    // La data di giovedì 7 è stata tolta: spostando la serie non deve tornare.
    $this->delete(route('admin.eventi.destroy', $serie), ['mode' => 'only_this', 'occurrence_date' => '2027-01-07T10:00:00.000000Z']);
    expect(($this->calendario)())->toBe(['04/01 10:00 Pulizia delle scale', '11/01 10:00 Pulizia delle scale', '14/01 10:00 Pulizia delle scale',
        '18/01 10:00 Pulizia delle scale', '21/01 10:00 Pulizia delle scale']);

    // Il lunedì 11 alle 10 va a martedì 12 alle 15:30, e dura due ore.
    ($this->sposta)($serie, '2027-01-12T15:30', '2027-01-12T17:30', ['mode' => 'all', 'occurrence_date' => '2027-01-11T10:00:00.000000Z'])->assertSessionHasNoErrors();

    expect(($this->calendario)())->toBe(['05/01 15:30 Pulizia delle scale', '12/01 15:30 Pulizia delle scale', '15/01 15:30 Pulizia delle scale',
        '19/01 15:30 Pulizia delle scale', '22/01 15:30 Pulizia delle scale']);
    $serie->refresh();
    expect($serie->ricorrenza->giorni())->toBe(['TU', 'FR'])->and((string) $serie->ricorrenza->until)->toBe('2027-01-22 23:59:00')
        ->and((string) $serie->end_time)->toBe('2027-01-05 17:30:00')
        ->and((string) EccezioneEvento::sole()->exception_date)->toBe('2027-01-08 15:30:00')
        ->and(calRegistro())->toContain('Spostato: dal 11/01/2027 al 12/01/2027, con tutte le ripetizioni');

    // E indietro: la serie torna com'era.
    ($this->sposta)($serie, '2027-01-11T10:00', '2027-01-11T11:00', ['mode' => 'all', 'occurrence_date' => '2027-01-12T15:30:00.000000Z']);
    expect(($this->calendario)())->toBe(['04/01 10:00 Pulizia delle scale', '11/01 10:00 Pulizia delle scale', '14/01 10:00 Pulizia delle scale',
        '18/01 10:00 Pulizia delle scale', '21/01 10:00 Pulizia delle scale']);
});

test('una serie chiusa con «questo e quelli dopo» resta chiusa alla stessa data quando si sposta l\'ora', function () {
    $serie = ($this->serie)(['MO']);
    $this->delete(route('admin.eventi.destroy', $serie), ['mode' => 'this_and_future', 'occurrence_date' => '2027-01-25T10:00:00.000000Z']);
    expect(($this->calendario)())->toHaveCount(3);

    ($this->sposta)($serie, '2027-01-11T12:00', '2027-01-11T13:00', ['mode' => 'all', 'occurrence_date' => '2027-01-11T10:00:00.000000Z']);

    expect(($this->calendario)())->toBe(['04/01 12:00 Pulizia delle scale', '11/01 12:00 Pulizia delle scale', '18/01 12:00 Pulizia delle scale']);
});

test('una serie ogni mese si sposta al giorno nuovo di ogni mese', function () {
    $serie = ($this->serie)([], ['recurrence_frequency' => 'monthly', 'recurrence_by_day' => []]);
    ($this->sposta)($serie, '2027-01-06T10:00', '2027-01-06T11:00', ['mode' => 'all', 'occurrence_date' => '2027-01-04T10:00:00.000000Z'])->assertSessionHasNoErrors();

    expect(($this->calendario)(['giorno' => '2027-03-10']))->toBe(['06/03 10:00 Pulizia delle scale']);
});

test('una serie ogni due settimane che non si ripeterebbe più allo stesso modo non si sposta, e lo dice', function () {
    $serie = ($this->serie)(['MO', 'SU'], ['recurrence_interval' => 2]);
    $prima = ($this->calendario)();

    ($this->sposta)($serie, '2027-01-05T10:00', '2027-01-05T11:00', ['mode' => 'all', 'occurrence_date' => '2027-01-04T10:00:00.000000Z'])
        ->assertSessionHas('message', fn ($m) => $m['type'] === 'error' && str_contains($m['message'], 'cambiala da «Modifica»'));

    expect(($this->calendario)())->toBe($prima)->and((string) $serie->fresh()->start_time)->toBe('2027-01-04 10:00:00');
});

test('trascina chi può modificare: un condòmino non sposta, chi ha solo le proprie sposta le sue', function () {
    $evento = ($this->evento)('Verifica', '2027-01-12 09:00:00', '2027-01-12 10:00:00');
    $collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $collaboratore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_EVENTS->value, Permission::EDIT_OWN_EVENTS->value]);
    $suo = ($this->evento)('Suo', '2027-01-12 11:00:00', '2027-01-12 12:00:00', ['created_by' => $collaboratore->id]);
    $compito = ($this->evento)('Fattura da pagare', '2027-01-12 09:00:00', '2027-01-12 10:00:00', ['tipo' => EventoTipo::PAGAMENTO_FORNITORE,
        'meta' => ['type' => 'pagamento_fornitore', 'requires_action' => true]]);

    ($this->sposta)($compito, '2027-01-14T09:00', '2027-01-14T10:00')->assertForbidden();

    $this->actingAs($collaboratore->fresh());
    ($this->sposta)($evento, '2027-01-14T09:00', '2027-01-14T10:00')->assertForbidden();
    ($this->sposta)($suo, '2027-01-14T11:00', '2027-01-14T12:00')->assertSessionHasNoErrors();

    expect((string) $evento->fresh()->start_time)->toBe('2027-01-12 09:00:00')->and((string) $suo->fresh()->start_time)->toBe('2027-01-14 11:00:00');
});

test('«Nuovo evento» riceve il giorno e le ore del clic, e rifiuta ciò che non è una data', function () {
    $this->get(route('admin.eventi.create', ['inizio' => '2027-01-20T09:00', 'fine' => '2027-01-20T10:00']))
        ->assertInertia(fn (Assert $p) => $p->component('eventi/EventiNew')->where('inizio', '2027-01-20T09:00')->where('fine', '2027-01-20T10:00'));
    $this->get(route('admin.eventi.create'))->assertInertia(fn (Assert $p) => $p->where('inizio', null)->where('fine', null));
    $this->get(route('admin.eventi.create', ['inizio' => 'domani']))->assertSessionHasErrors('inizio');
});

/** I riepiloghi scritti nel registro delle modifiche, in ordine. */
function calRegistro(): array
{
    return DB::table('registro_modifiche')->orderBy('id')->pluck('riepilogo')->all();
}
