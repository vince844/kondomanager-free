<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'approvazione degli eventi dello studio (decisione 1443 (4)).
 *
 * - **(a)** `CreateEventoRequest` calcola `is_approved` dal permesso «Approva scadenze in agenda», ma `EventoController::store` non lo scriveva: ogni
 *   evento creato dallo studio nasceva «Da approvare», e apriva il compito «Evento da approvare» nell'Action inbox. Ora nasce come dice la richiesta:
 *   approvato per chi ha il permesso (dal modulo, una serie, dal calendario), «Da approvare» per chi non ce l'ha, come prima.
 * - **(b)** «Tutta la serie» e «Questo e quelli dopo» cancellano con una query, che non fa partire `Evento::deleted`: il compito «Evento da approvare» di
 *   una serie da approvare restava aperto, con l'evento che non c'era più. Ora si toglie, come quando si elimina un evento solo.
 */

use App\Enums\CategoriaEventoEnum;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\User;
use App\Services\Gestionale\Inbox\CompitoDaModerare;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00'));
    $this->condominio = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->categoria = CategoriaEvento::diSerie(CategoriaEventoEnum::GENERICHE);
    // Mario, amministratore; Paola, collaboratrice come la crea il programma: tutte e due hanno «Approva scadenze in agenda».
    $this->mario = User::factory()->create(['email_verified_at' => now()]);
    $this->mario->assignRole(Role::AMMINISTRATORE->value);
    $this->paola = User::factory()->create(['email_verified_at' => now()]);
    $this->paola->assignRole(Role::COLLABORATORE->value);
    // Luigi entra nel pannello, crea, pubblica ed elimina, ma non approva.
    $this->luigi = User::factory()->create(['email_verified_at' => now()]);
    $this->luigi->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_EVENTS->value, Permission::CREATE_EVENTS->value,
        Permission::PUBLISH_EVENTS->value, Permission::DELETE_EVENTS->value]);
    foreach (['mario', 'paola', 'luigi'] as $chi) {
        $this->{$chi} = $this->{$chi}->fresh();
    }
});

afterEach(fn () => Carbon::setTestNow());

/** Il modulo di «Nuovo evento»; con `$serie` ogni settimana, il lunedì e il giovedì. */
function apsModulo($test, string $titolo, bool $serie = false, array $campi = []): array
{
    return array_merge([
        'title' => $titolo, 'start_time' => '2027-01-18T10:00', 'end_time' => '2027-01-18T11:00', 'category_id' => $test->categoria->id,
        'condomini_ids' => [$test->condominio->id], 'visibility' => 'public',
    ], $serie ? ['recurrence_frequency' => 'weekly', 'recurrence_interval' => 1, 'recurrence_by_day' => ['MO', 'TH']] : [], $campi);
}

function apsCrea($test, User $chi, array $modulo): Evento
{
    $test->actingAs($chi)->post(route('admin.eventi.store'), $modulo)->assertRedirect(route('admin.eventi.index'))->assertSessionHasNoErrors();

    return Evento::where('title', $modulo['title'])->sole();
}

/** I compiti «Evento da approvare» ancora aperti di un evento. */
function apsCompitiAperti(Evento $evento): int
{
    return Evento::query()->where('tipo', CompitoDaModerare::TIPO)->where('eventable_type', $evento->getMorphClass())
        ->where('eventable_id', $evento->id)->where('is_completed', false)->count();
}

test('chi ha «Approva scadenze in agenda» crea un evento già approvato, senza il compito «Evento da approvare»: dal modulo, una serie, dal calendario', function () {
    $singolo = apsCrea($this, $this->mario, apsModulo($this, 'Riunione con il fornitore'));
    $serie = apsCrea($this, $this->mario, apsModulo($this, 'Pulizia delle scale', true));
    $daPaola = apsCrea($this, $this->paola, apsModulo($this, 'Sopralluogo del tetto', false, ['visibility' => 'hidden']));

    // Dal calendario: il clic su un giorno apre lo stesso modulo con l'ora scelta, che si salva con la stessa rotta.
    $this->actingAs($this->mario)->get(route('admin.eventi.create', ['inizio' => '2027-01-20T09:00', 'fine' => '2027-01-20T10:00']))->assertOk()
        ->assertInertia(fn ($p) => $p->component('eventi/EventiNew')->where('inizio', '2027-01-20T09:00'));
    $dalCalendario = apsCrea($this, $this->mario, apsModulo($this, 'Lettura dei contatori', false, ['start_time' => '2027-01-20T09:00', 'end_time' => '2027-01-20T10:00']));

    foreach ([$singolo, $serie, $daPaola, $dalCalendario] as $evento) {
        expect((bool) $evento->is_approved)->toBeTrue("«{$evento->title}» nasce approvato")
            ->and(apsCompitiAperti($evento))->toBe(0);
    }
    expect($serie->recurrence_id)->not->toBeNull()
        ->and($daPaola->visibility)->toBe('hidden')
        ->and(Evento::where('tipo', CompitoDaModerare::TIPO)->count())->toBe(0);

    // Nel portale l'evento pubblico c'è subito (prima aspettava l'approvazione); quello «Solo lo studio» no, come sempre.
    $giulia = User::factory()->create(['email_verified_at' => now()]);
    $giulia->assignRole(Role::UTENTE->value);
    \App\Models\Anagrafica::factory()->create(['user_id' => $giulia->id])->condomini()->attach($this->condominio->id);
    // L'agenda del portale (tappa 12 della 1.13.0-beta.5) con tutti i mesi: le righe hanno il `titolo`.
    $portale = $this->actingAs($giulia->fresh())->get(route('user.eventi.index', ['mesi' => 'tutti']))->assertOk()->viewData('page')['props']['voci'];
    $titoli = collect($portale)->pluck('titolo')->unique()->sort()->values()->all();
    expect($titoli)->toBe(['Lettura dei contatori', 'Pulizia delle scale', 'Riunione con il fornitore']);
});

test('chi non ha «Approva scadenze in agenda» crea un evento «Da approvare», con il suo compito, come prima', function () {
    $evento = apsCrea($this, $this->luigi, apsModulo($this, 'Festa del palazzo'));
    $serie = apsCrea($this, $this->luigi, apsModulo($this, 'Mercatino del giovedì', true));

    expect((bool) $evento->is_approved)->toBeFalse()
        ->and((bool) $serie->is_approved)->toBeFalse()
        ->and(apsCompitiAperti($evento))->toBe(1)
        ->and(apsCompitiAperti($serie))->toBe(1);
});

test('una serie da approvare eliminata con «Tutta la serie» non lascia il compito «Evento da approvare» aperto', function () {
    $serie = apsCrea($this, $this->luigi, apsModulo($this, 'Mercatino del giovedì', true));
    expect(apsCompitiAperti($serie))->toBe(1);

    $this->actingAs($this->mario)->delete(route('admin.eventi.destroy', $serie), ['mode' => 'all'])->assertSessionHasNoErrors();

    expect(Evento::find($serie->id))->toBeNull()
        ->and(apsCompitiAperti($serie))->toBe(0)
        ->and(Evento::where('tipo', CompitoDaModerare::TIPO)->count())->toBe(0);
});

test('«Questo e quelli dopo» dalla prima data toglie la serie e il suo compito; da una data dopo la serie resta, e il compito con lei', function () {
    $dallaPrima = apsCrea($this, $this->luigi, apsModulo($this, 'Mercatino del giovedì', true));
    $dallaTerza = apsCrea($this, $this->luigi, apsModulo($this, 'Pulizia delle scale', true));
    expect(apsCompitiAperti($dallaPrima))->toBe(1)->and(apsCompitiAperti($dallaTerza))->toBe(1);

    $this->actingAs($this->mario)->delete(route('admin.eventi.destroy', $dallaPrima), ['mode' => 'this_and_future', 'occurrence_date' => '2027-01-18 10:00:00'])
        ->assertSessionHasNoErrors();
    // Lunedì 18, giovedì 21, lunedì 25: dal 25 in poi. Restano le prime due date, ancora da approvare.
    $this->actingAs($this->mario)->delete(route('admin.eventi.destroy', $dallaTerza), ['mode' => 'this_and_future', 'occurrence_date' => '2027-01-25 10:00:00'])
        ->assertSessionHasNoErrors();

    expect(Evento::find($dallaPrima->id))->toBeNull()
        ->and(apsCompitiAperti($dallaPrima))->toBe(0)
        ->and(Evento::find($dallaTerza->id))->not->toBeNull()
        ->and(apsCompitiAperti($dallaTerza))->toBe(1);
});

test('eliminare un evento solo toglie il suo compito, come prima', function () {
    $evento = apsCrea($this, $this->luigi, apsModulo($this, 'Festa del palazzo'));
    expect(apsCompitiAperti($evento))->toBe(1);

    $this->actingAs($this->mario)->delete(route('admin.eventi.destroy', $evento))->assertSessionHasNoErrors();

    expect(apsCompitiAperti($evento))->toBe(0);
});
