<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Una segnalazione o una comunicazione mandata dal portale che aspetta l'approvazione dello studio (Coda 389, decisione 262; il segno mancava dalla
 * grafica nuova del portale, 1.13.0-beta.5).
 *
 * Mario Rossi manda «Luce scale rotta» a tutto il condominio. **Paolo Neri, il vicino, non la vede da nessuna parte**: elenco, Casa, numeri delle
 * linguette, scheda, foto, email. **Mario la vede con il segno «da approvare»** nell'elenco, nella Casa e nella scheda, e la comunicazione non
 * risulta «Letta» come se fosse uscita. Dopo l'approvazione Paolo la vede e il segno non c'è più.
 */

use App\Enums\NotificationType;
use App\Models\Anagrafica;
use App\Models\CategoriaEvento;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\NotificationPreference;
use App\Models\Segnalazione;
use App\Models\User;
use App\Notifications\Segnalazioni\ApproveSegnalazioneNotification;
use App\Notifications\Segnalazioni\NewSegnalazioneNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/../../Support/elenchiDelPortale.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Storage::fake('local');
    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->mario = casUtente('Mario Rossi', $this->aurora);
    $this->paolo = casUtente('Paolo Neri', $this->aurora);
    $this->studio = User::factory()->create(['email_verified_at' => now()]);
    $this->studio->assignRole('amministratore');
    foreach (User::all() as $u) {
        foreach (NotificationType::cases() as $tipo) {
            NotificationPreference::updateOrCreate(['user_id' => $u->id, 'type' => $tipo->value], ['enabled' => true]);
        }
    }
    Notification::fake();
});

function casUtente(string $nome, Condominio $condominio): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'name' => $nome]);
    $user->assignRole('utente');
    $anagrafica = Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => $nome, 'email' => $user->email]);
    $anagrafica->condomini()->attach($condominio->id);

    return $user->fresh();
}

function casCasa(User $user): array
{
    app()->forgetScopedInstances();

    return test()->actingAs($user)->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];
}

/** Il segno di ogni riga dell'elenco e della Casa, per titolo. */
function casSegni(User $user, string $elenco, string $riquadro): array
{
    return ['elenco' => array_column(righeNegliElenchiDelPortale($user, $elenco), 'non_uscita', 'titolo'),
        'casa' => array_column(casCasa($user)[$riquadro] ?? [], 'non_uscita', 'titolo')];
}

it('la segnalazione da approvare: il vicino non la vede, non apre la foto e non riceve email; chi l\'ha mandata legge il segno', function () {
    mandaDalPortale($this->mario, ['subject' => 'Luce scale rotta', 'description' => 'Al secondo piano', 'condominio_id' => $this->aurora->id,
        'allegati' => [UploadedFile::fake()->image('luce.jpg')]])->assertSessionHasNoErrors();
    $s = Segnalazione::sole();
    $foto = Documento::sole();

    Notification::assertSentTo($this->studio, ApproveSegnalazioneNotification::class);
    Notification::assertNotSentTo($this->paolo, NewSegnalazioneNotification::class);
    Notification::assertNotSentTo($this->paolo->anagrafica, NewSegnalazioneNotification::class);
    expect(casSegni($this->paolo, 'segnalazioni', 'segnalazioni'))->toBe(['elenco' => [], 'casa' => []])
        ->and(casCasa($this->paolo)['linguette']['segnalazioni'])->toBe(0);
    $this->actingAs($this->paolo)->get(route('user.segnalazioni.show', $s))->assertForbidden();
    $this->actingAs($this->paolo)->get(route('user.allegati.scarica', $foto))->assertForbidden();

    expect(casSegni($this->mario, 'segnalazioni', 'segnalazioni'))
        ->toBe(['elenco' => ['Luce scale rotta' => 'da_approvare'], 'casa' => ['Luce scale rotta' => 'da_approvare']]);
    expect($this->actingAs($this->mario)->get(route('user.segnalazioni.show', $s))->assertOk()->viewData('page')['props']['segnalazione']['non_uscita'])->toBe('da_approvare');

    $this->actingAs($this->studio)->put(route('admin.segnalazioni.toggle-approval', $s))->assertSessionHasNoErrors();
    Notification::assertSentTo($this->paolo, NewSegnalazioneNotification::class);
    expect(casSegni($this->paolo, 'segnalazioni', 'segnalazioni')['elenco'])->toBe(['Luce scale rotta' => null])
        ->and(casSegni($this->mario, 'segnalazioni', 'segnalazioni'))->toBe(['elenco' => ['Luce scale rotta' => null], 'casa' => ['Luce scale rotta' => null]]);
});

it('la privata non ha il segno: la vedono solo chi l\'ha scritta e lo studio, prima e dopo; approvata e non pubblicata dice «bozza»', function () {
    mandaDalPortale($this->mario, ['subject' => 'Rumori del vicino', 'description' => 'x', 'condominio_id' => $this->aurora->id, 'is_private' => true])->assertSessionHasNoErrors();
    expect(Segnalazione::sole()->is_approved)->toBeFalsy()
        ->and(casSegni($this->mario, 'segnalazioni', 'segnalazioni')['elenco'])->toBe(['Rumori del vicino' => null]);

    Segnalazione::query()->update(['is_private' => false, 'is_approved' => true, 'is_published' => false]);
    expect(casSegni($this->mario, 'segnalazioni', 'segnalazioni')['elenco'])->toBe(['Rumori del vicino' => 'bozza']);
});

it('la comunicazione da approvare: il vicino non la vede; chi l\'ha scritta legge il segno, con le aperture registrate e senza', function (bool $aperture) {
    $impostazioni = app(\App\Settings\GeneralSettings::class);
    $impostazioni->comunicazioni_registra_aperture = $aperture;
    $impostazioni->save();
    $c = Comunicazione::create(['subject' => 'Rumori di notte', 'description' => 'x', 'priority' => 'media', 'created_by' => $this->mario->id,
        'is_private' => false, 'is_published' => false, 'is_approved' => false, 'is_featured' => false, 'can_comment' => false]);
    $c->condomini()->attach($this->aurora->id);

    expect(casSegni($this->paolo, 'comunicazioni', 'bacheca'))->toBe(['elenco' => [], 'casa' => []]);
    $this->actingAs($this->paolo)->get(route('user.comunicazioni.show', $c))->assertForbidden();
    expect(casSegni($this->mario, 'comunicazioni', 'bacheca'))->toBe(['elenco' => ['Rumori di notte' => 'da_approvare'], 'casa' => ['Rumori di notte' => 'da_approvare']])
        ->and($this->actingAs($this->mario)->get(route('user.comunicazioni.show', $c))->assertOk()->viewData('page')['props']['comunicazione']['non_uscita'])->toBe('da_approvare');

    $c->update(['is_published' => true, 'is_approved' => true]);
    expect(casSegni($this->paolo, 'comunicazioni', 'bacheca')['elenco'])->toBe(['Rumori di notte' => null])
        ->and(casSegni($this->mario, 'comunicazioni', 'bacheca')['casa'])->toBe(['Rumori di notte' => null]);
})->with(['aperture registrate' => true, 'aperture spente' => false]);

it('l\'evento creato dal portale nasce approvato solo per chi ha «Approva scadenze in agenda», come dallo studio', function (array $permessi, bool $approvato) {
    $categoria = CategoriaEvento::firstOrCreate(['name' => 'Riunioni'], ['description' => 'x']);
    $this->mario->givePermissionTo($permessi);
    $this->actingAs($this->mario->fresh())->post(route('user.eventi.store'), ['title' => 'Pranzo in cortile', 'start_time' => now()->addDays(3)->format('Y-m-d H:i:s'),
        'end_time' => now()->addDays(3)->addHour()->format('Y-m-d H:i:s'), 'condomini_ids' => [$this->aurora->id], 'category_id' => $categoria->id])->assertSessionHasNoErrors();

    expect((bool) Evento::where('title', 'Pranzo in cortile')->sole()->is_approved)->toBe($approvato);
})->with([
    'può solo creare' => [['Crea scadenza in agenda'], false],
    'può anche approvare' => [['Crea scadenza in agenda', 'Approva scadenze in agenda'], true],
]);

it('l\'evento da approvare: chi l\'ha scritto lo trova nella sua agenda con il segno, il vicino no; non è nella Casa né nel calendario', function () {
    $this->travelTo('2026-12-22 09:00:00');
    $categoria = CategoriaEvento::firstOrCreate(['name' => 'Riunioni'], ['description' => 'x']);
    $this->mario->givePermissionTo('Crea scadenza in agenda');
    $mario = $this->mario->fresh();
    $agenda = fn (User $u) => array_column($this->actingAs($u->fresh())->get(route('user.eventi.index', ['condominio' => $this->aurora->id]))->assertOk()
        ->viewData('page')['props']['voci'], 'non_uscita', 'titolo');
    $nuovo = fn (string $titolo, array $piu = []) => $this->actingAs($mario)->post(route('user.eventi.store'), $piu + ['title' => $titolo, 'start_time' => '2026-12-28 13:00:00',
        'end_time' => '2026-12-28 14:00:00', 'condomini_ids' => [$this->aurora->id], 'category_id' => $categoria->id])->assertSessionHasNoErrors();
    $nuovo('Pranzo in cortile');

    expect($agenda($mario))->toBe(['Pranzo in cortile' => 'da_approvare'])
        ->and($agenda($this->paolo))->toBe([])
        ->and(array_column(casCasa($mario)['agenda'] ?? [], 'titolo'))->toBe([]);
    $this->actingAs($mario)->get(route('user.eventi.calendario', ['condominio' => $this->aurora->id]))->assertDontSee('Pranzo in cortile');

    // Approvato e rimasto «Solo lo studio»: lo vede ancora solo Mario. Pubblicato, lo vede anche Paolo, senza segno.
    $evento = Evento::where('title', 'Pranzo in cortile')->sole();
    $evento->update(['is_approved' => true]);
    expect($agenda($mario))->toBe(['Pranzo in cortile' => 'bozza'])->and($agenda($this->paolo))->toBe([]);
    $evento->update(['visibility' => 'public']);
    expect($agenda($mario))->toBe(['Pranzo in cortile' => null])->and($agenda($this->paolo))->toBe(['Pranzo in cortile' => null]);

    // Una serie, con tutte le sue date; e un compito del programma scritto a suo nome, che nell'agenda non entra.
    $evento->delete();
    $nuovo('Prove del coro', ['recurrence_frequency' => 'weekly', 'recurrence_interval' => 1, 'recurrence_by_day' => ['MO'], 'recurrence_until' => '2027-01-12 23:59:00']);
    Evento::create(['title' => 'Verifica un bonifico', 'start_time' => '2026-12-29 09:00:00', 'end_time' => '2026-12-29 10:00:00', 'created_by' => $mario->id, 'category_id' => $categoria->id,
        'visibility' => 'hidden', 'is_approved' => false, 'meta' => ['type' => 'verifica_pagamento']])->condomini()->attach($this->aurora->id);
    $voci = $this->actingAs($mario)->get(route('user.eventi.index', ['condominio' => $this->aurora->id, 'mesi' => 'tutti']))->viewData('page')['props']['voci'];
    expect(array_map(fn ($v) => [$v['giorno'], $v['titolo'], $v['non_uscita'], $v['calendario_url']], $voci))->toBe([
        ['2026-12-28', 'Prove del coro', 'da_approvare', null], ['2027-01-04', 'Prove del coro', 'da_approvare', null], ['2027-01-11', 'Prove del coro', 'da_approvare', null],
    ]);
});
