<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Elimina» in blocco su un compito il cui rinvio è già stato tolto da un'altra pagina (D6 dello scettico della tappa 6).
 *
 * Luigi toglie il rinvio dalla card; Mario, che aveva l'agenda aperta da prima, sceglie lo stesso compito e conferma «Elimina» in blocco. Il compito non è
 * più nell'agenda, e il blocco non lo tocca: giusto. Ma il messaggio diceva «non hai il permesso». Ora dice ciò che dice la card con `solo_rinvio`: il rinvio
 * non c'è più, il compito non è stato eliminato, si ricarica la pagina. Un id fuori dall'agenda per un'altra ragione resta «non hai il permesso».
 */

use App\Enums\CategoriaEventoEnum;
use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\User;
use App\Services\Gestionale\InboxService;
use App\Services\Gestionale\RispostePromemoria;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00'));
    $this->mario = User::factory()->create(['email_verified_at' => now()]);
    $this->mario->assignRole(Role::AMMINISTRATORE->value);
    $this->mario = $this->mario->fresh();
    $this->condominio = Condominio::factory()->create(['nome' => 'Aurora']);
});

afterEach(fn () => Carbon::setTestNow());

/** Un compito dell'Action inbox rimandato con «Ricordamelo» al 20/01; con `$tolto` il rinvio l'ha già tolto Luigi, da un'altra pagina. */
function rgtCompito($test, string $titolo, bool $tolto = true): Evento
{
    $compito = InboxService::createTask(EventoTipo::SCADENZA, $titolo, 'Un compito', Carbon::parse('2027-01-12 09:00:00'), $test->mario->id, $test->condominio->id);
    app(RispostePromemoria::class)->ricordameloDelCompito($compito, '2027-01-20', null, $test->mario);
    if ($tolto) {
        app(RispostePromemoria::class)->togliIlRinvio($compito->fresh(), $test->mario);
    }

    return $compito->fresh();
}

function rgtElimina($test, User $chi, array $ids): array
{
    $test->actingAs($chi)->post(route('admin.eventi.elimina-in-blocco'), ['ids' => $ids])->assertRedirect();

    return session('message');
}

test('il rinvio già tolto: il compito resta, e il messaggio dice quello della card, non «non hai il permesso»', function () {
    $compito = rgtCompito($this, 'Rinnovo assicurazione');

    expect(rgtElimina($this, $this->mario, [$compito->id]))->toBe([
        'type' => 'error',
        'message' => 'Nessun evento cambiato. ' . RispostePromemoria::MESSAGGIO_RINVIO_NON_C_E_PIU,
    ])->and(Evento::find($compito->id))->not->toBeNull();

    // La card, con `solo_rinvio`, dice lo stesso.
    $this->actingAs($this->mario)->delete(route('admin.eventi.destroy', $compito->id), ['solo_rinvio' => 1]);
    expect(session('message')['message'])->toBe(RispostePromemoria::MESSAGGIO_RINVIO_NON_C_E_PIU);
});

test('con un evento eliminato e due compiti dal rinvio già tolto: giallo, con la frase al plurale', function () {
    $riunione = Evento::create(['title' => 'Riunione', 'start_time' => '2027-01-14 10:00:00', 'end_time' => '2027-01-14 11:00:00', 'created_by' => $this->mario->id,
        'category_id' => CategoriaEvento::diSerie(CategoriaEventoEnum::GENERICHE)->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true]);
    $primo = rgtCompito($this, 'Rinnovo assicurazione');
    $secondo = rgtCompito($this, 'Verifica estintori');

    expect(rgtElimina($this, $this->mario, [$riunione->id, $primo->id, $secondo->id]))->toBe([
        'type' => 'warning',
        'message' => '1 evento eliminato. Per 2 compiti il rinvio non c\'è più: non sono stati eliminati. Ricarica la pagina.',
    ])->and(Evento::find($riunione->id))->toBeNull()
        ->and(Evento::whereKey([$primo->id, $secondo->id])->count())->toBe(2);
});

test('un compito ancora rimandato perde solo il rinvio, come prima; uno dell\'Inbox mai rimandato resta «non hai il permesso»', function () {
    $rimandato = rgtCompito($this, 'Rinnovo assicurazione', false);
    $maiRimandato = InboxService::createTask(EventoTipo::SCADENZA, 'Rinnovo del contratto', 'Un compito', Carbon::parse('2027-01-12 09:00:00'), $this->mario->id, $this->condominio->id);

    expect(rgtElimina($this, $this->mario, [$rimandato->id, $maiRimandato->id]))->toBe([
        'type' => 'warning',
        'message' => 'Per 1 compito rimandato ho tolto solo il rinvio: è tornato in «Da fare». Per 1 no: non hai il permesso.',
    ])->and(Evento::whereKey([$rimandato->id, $maiRimandato->id])->count())->toBe(2);
});

test('chi non può eliminare quel compito legge ancora «non hai il permesso», anche se il rinvio è già tolto', function () {
    $compito = rgtCompito($this, 'Rinnovo assicurazione');
    $luigi = User::factory()->create(['email_verified_at' => now()]);
    $luigi->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_EVENTS->value]);

    expect(rgtElimina($this, $luigi->fresh(), [$compito->id]))->toBe([
        'type' => 'error',
        'message' => 'Nessun evento cambiato. Per 1 no: non hai il permesso.',
    ]);
});
