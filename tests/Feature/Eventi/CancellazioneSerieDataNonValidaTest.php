<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La cancellazione di una ripetizione valida la sua data
 *
 * `destroy()` leggeva `occurrence_date` senza validarla, mentre `edit()` la valida con `nullable|date`. Una stringa che non è
 * una data faceva fallire `new \DateTime()` («Da questa in poi») o il cast `datetime` di `EccezioneEvento` («Solo questa
 * data»): un errore 500 al posto dell'errore di validazione, e niente da dire a chi la manda. Ora risponde come `edit()`.
 *
 * Vale per il pannello e per il portale.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\CategoriaEvento;
use App\Models\EccezioneEvento;
use App\Models\Evento;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

require_once __DIR__ . '/../CommentiComunicazioni/CommentiScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00'));
    $this->aurora = \App\Models\Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->admin = ccmUtente([$this->aurora->id], 'Studio Bianchi', Role::AMMINISTRATORE->value);
    $this->giulia = ccmUtente([$this->aurora->id], 'Giulia Redazione');
    $this->giulia->givePermissionTo([Permission::CREATE_EVENTS->value, Permission::EDIT_OWN_EVENTS->value, Permission::DELETE_OWN_EVENTS->value]);
    $this->giulia = $this->giulia->fresh();
    $this->categoria = CategoriaEvento::firstOrCreate(['name' => 'Manutenzione'], ['description' => 'Test']);
});

/** Una serie ogni lunedì dal 04/01/2027, creata da chi guarda: il nome della rotta e la serie. */
function csdnSerie($test, string $chi): array
{
    $utente = $chi === 'studio' ? $test->admin : $test->giulia;
    $rotta = $chi === 'studio' ? 'admin.eventi' : 'user.eventi';
    $test->actingAs($utente)->post(route("{$rotta}.store"), [
        'title' => 'Pulizia delle scale', 'start_time' => '2027-01-04T10:00', 'end_time' => '2027-01-04T11:00',
        'category_id' => $test->categoria->id, 'condomini_ids' => [$test->aurora->id], 'visibility' => 'public',
        'recurrence_frequency' => 'weekly', 'recurrence_interval' => 1, 'recurrence_by_day' => ['MO'],
    ])->assertSessionHasNoErrors();

    return [$rotta, Evento::where('title', 'Pulizia delle scale')->firstOrFail()];
}

it('una data che non è una data non cancella niente: errore di validazione, non 500', function (string $chi, string $modo) {
    [$rotta, $serie] = csdnSerie($this, $chi);
    $ricorrenza = $serie->recurrence_id;

    $this->delete(route("{$rotta}.destroy", $serie), ['mode' => $modo, 'occurrence_date' => 'non-una-data'])
        ->assertStatus(302)
        ->assertSessionHasErrors('occurrence_date');

    expect(Evento::whereKey($serie->id)->exists())->toBeTrue()
        ->and($serie->fresh()->ricorrenza)->not->toBeNull()
        ->and($serie->fresh()->ricorrenza->until)->toBeNull()
        ->and(EccezioneEvento::where('recurrence_id', $ricorrenza)->count())->toBe(0);
})->with(['dallo studio' => ['studio'], 'dal portale' => ['portale']])
  ->with(['solo questa data' => ['only_this'], 'da questa in poi' => ['this_and_future']]);

it('la data come la manda l\'elenco si accetta ancora: «Solo questa data» toglie il 18/01', function (string $chi) {
    [$rotta, $serie] = csdnSerie($this, $chi);

    $this->delete(route("{$rotta}.destroy", $serie), ['mode' => 'only_this', 'occurrence_date' => '2027-01-18T10:00:00.000000Z'])
        ->assertSessionHasNoErrors();

    $eccezione = EccezioneEvento::where('recurrence_id', $serie->recurrence_id)->sole();
    expect($eccezione->is_deleted)->toBeTrue()
        ->and($eccezione->exception_date->format('Y-m-d'))->toBe('2027-01-18')
        ->and(Evento::whereKey($serie->id)->exists())->toBeTrue();
})->with(['dallo studio' => ['studio'], 'dal portale' => ['portale']]);
