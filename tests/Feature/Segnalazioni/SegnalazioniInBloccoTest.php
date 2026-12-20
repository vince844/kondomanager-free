<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco dell'elenco «Segnalazioni» (decisioni 941 e 943), dalla rotta come la pagina. A ogni segnalazione la regola dell'azione
 * della scheda:
 *
 * - stato e priorità come le azioni veloci (`AzioniVelociSchedaTest`): chi ha cambiato, il compito dell'Action inbox chiuso con «Chiusa», nessuna
 *   email;
 * - l'assegnazione come `SegnalazioneAssegnazioneController`: l'avviso per ognuna a chi la riceve; chi non può ricevere è un rifiuto per tutte;
 * - l'approvazione come `toggle-approval`: approvata e pubblicata, l'evento per ognuna; quelle già approvate non sono un errore;
 * - l'evidenza, che prima si cambiava solo da «Modifica»;
 * - la cancellazione, che porta via il compito dell'Action inbox;
 * - il permesso della scheda segnalazione per segnalazione, e il messaggio che dice quante sì e quante no.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Events\Segnalazioni\NotifyUserOfApprovedSegnalazione;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Segnalazione;
use App\Models\User;
use App\Notifications\Segnalazioni\SegnalazioneAssegnataNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->condominio = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->admin = User::factory()->create(['name' => 'Vincenzo', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->elena = User::factory()->create(['name' => 'Elena Studio', 'email_verified_at' => now()]);
    $this->elena->assignRole(Role::COLLABORATORE->value);

    $crea = fn (string $oggetto, array $campi = []) => Segnalazione::create(array_merge([
        'subject' => $oggetto, 'description' => 'Da vedere.', 'created_by' => $this->admin->id, 'condominio_id' => $this->condominio->id,
        'priority' => 'media', 'stato' => 'aperta', 'is_published' => true, 'is_approved' => true, 'is_private' => false, 'can_comment' => true,
    ], $campi));
    $this->ascensore = $crea('Ascensore fermo');
    $this->portone = $crea('Portone rotto', ['is_approved' => false, 'is_published' => false]);
    $this->luce = $crea('Luce scale', ['priority' => 'bassa']);
    $this->ids = [$this->ascensore->id, $this->portone->id, $this->luce->id];
});

function sibMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

function sibCompito(Segnalazione $s): ?Evento
{
    return Evento::where('tipo', 'segnalazione_guasto')->where('eventable_id', $s->id)->first();
}

it('lo stato per tutte, come l\'azione veloce: chi ha cambiato, «Chiusa» chiude il compito dell\'Action inbox, nessuna email', function () {
    $risposta = $this->actingAs($this->elena)->post(route('admin.segnalazioni.stato-in-blocco'), ['ids' => $this->ids, 'valore' => 'chiusa'])
        ->assertRedirect();

    expect(sibMessaggio($risposta))->toBe(['type' => 'success', 'message' => 'Stato «Chiusa» per 3 segnalazioni. Come dalla scheda, non parte nessuna email.']);
    foreach ([$this->ascensore, $this->portone, $this->luce] as $s) {
        expect($s->fresh()->stato)->toBe('chiusa')
            ->and((int) $s->fresh()->updated_by)->toBe($this->elena->id);
    }
    expect(sibCompito($this->ascensore)?->is_completed)->toBeTrue();
    Notification::assertNothingSent();
});

it('la priorità per tutte; un valore che non c\'è è un errore con le parole della pagina', function () {
    $this->actingAs($this->admin)->post(route('admin.segnalazioni.priorita-in-blocco'), ['ids' => $this->ids, 'valore' => 'urgente'])->assertSessionHasNoErrors();
    expect(Segnalazione::whereIn('id', $this->ids)->pluck('priority')->unique()->values()->all())->toBe(['urgente']);

    $this->actingAs($this->admin)->post(route('admin.segnalazioni.priorita-in-blocco'), ['ids' => $this->ids, 'valore' => 'altissima'])
        ->assertSessionHasErrors(['valore' => __('segnalazioni.quick.invalid_priority')]);
});

it('l\'assegnazione per tutte, con l\'avviso per ognuna a chi la riceve', function () {
    DB::table('notification_preferences')->updateOrInsert(['user_id' => $this->elena->id, 'type' => 'ticket_assigned'], ['enabled' => true]);

    $risposta = $this->actingAs($this->admin)->post(route('admin.segnalazioni.assegna-in-blocco'), ['ids' => $this->ids, 'assigned_to' => $this->elena->id]);

    expect(sibMessaggio($risposta))->toBe(['type' => 'success', 'message' => '3 segnalazioni assegnate a Elena Studio. Gli avvisi partono come dalla scheda.'])
        ->and(Segnalazione::whereIn('id', $this->ids)->pluck('assigned_to')->unique()->values()->all())->toBe([$this->elena->id]);
    Notification::assertSentToTimes($this->elena, SegnalazioneAssegnataNotification::class, 3);

    // «Nessuno» toglie l'assegnazione a tutte.
    $this->actingAs($this->admin)->post(route('admin.segnalazioni.assegna-in-blocco'), ['ids' => $this->ids, 'assigned_to' => null])->assertSessionHasNoErrors();
    expect(Segnalazione::whereIn('id', $this->ids)->whereNotNull('assigned_to')->count())->toBe(0);
});

it('chi non può ricevere segnalazioni è un rifiuto per tutte, con la frase della scheda', function () {
    $this->elena->forceFill(['suspended_at' => now()])->save();

    $this->actingAs($this->admin)->post(route('admin.segnalazioni.assegna-in-blocco'), ['ids' => $this->ids, 'assigned_to' => $this->elena->id])
        ->assertSessionHasErrors(['assigned_to' => __('segnalazioni.assignment.not_assignable')]);
    expect(Segnalazione::whereIn('id', $this->ids)->whereNotNull('assigned_to')->count())->toBe(0);
});

it('approva: quella da approvare diventa approvata e pubblicata con il suo evento; le altre lo erano già', function () {
    Event::fake([NotifyUserOfApprovedSegnalazione::class]);

    $risposta = $this->actingAs($this->admin)->post(route('admin.segnalazioni.approva-in-blocco'), ['ids' => $this->ids]);

    expect(sibMessaggio($risposta))->toBe(['type' => 'success', 'message' => '1 segnalazione approvata e pubblicata. Gli avvisi partono come dalla scheda. 2 lo erano già.'])
        ->and((bool) $this->portone->fresh()->is_approved)->toBeTrue()
        ->and((bool) $this->portone->fresh()->is_published)->toBeTrue();
    Event::assertDispatchedTimes(NotifyUserOfApprovedSegnalazione::class, 1);
});

it('in evidenza per tutte, e di nuovo fuori', function () {
    $this->actingAs($this->admin)->post(route('admin.segnalazioni.evidenza-in-blocco'), ['ids' => $this->ids, 'in_evidenza' => true])->assertSessionHasNoErrors();
    expect(Segnalazione::whereIn('id', $this->ids)->where('is_featured', true)->count())->toBe(3);

    $risposta = $this->actingAs($this->admin)->post(route('admin.segnalazioni.evidenza-in-blocco'), ['ids' => $this->ids, 'in_evidenza' => false]);
    expect(sibMessaggio($risposta)['message'])->toBe('3 segnalazioni tolte dall\'evidenza.')
        ->and(Segnalazione::whereIn('id', $this->ids)->where('is_featured', true)->count())->toBe(0);
});

it('elimina: le segnalazioni e i loro compiti dell\'Action inbox se ne vanno', function () {
    expect(sibCompito($this->ascensore))->not->toBeNull();

    $risposta = $this->actingAs($this->admin)->post(route('admin.segnalazioni.elimina-in-blocco'), ['ids' => [$this->ascensore->id, $this->luce->id]]);

    expect(sibMessaggio($risposta))->toBe(['type' => 'success', 'message' => '2 segnalazioni eliminate.'])
        ->and(Segnalazione::whereIn('id', $this->ids)->pluck('id')->all())->toBe([$this->portone->id])
        ->and(sibCompito($this->ascensore))->toBeNull();
});

it('il permesso è della scheda, segnalazione per segnalazione: chi elimina solo le proprie elimina solo quelle', function () {
    $condomino = User::factory()->create(['email_verified_at' => now()]);
    $condomino->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::DELETE_OWN_SEGNALAZIONI->value]);
    $this->luce->forceFill(['created_by' => $condomino->id])->save();

    $risposta = $this->actingAs($condomino->fresh())->post(route('admin.segnalazioni.elimina-in-blocco'), ['ids' => [$this->ascensore->id, $this->luce->id]]);

    expect(sibMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 segnalazione eliminata. Per 1 no: non hai il permesso.'])
        ->and(Segnalazione::find($this->ascensore->id))->not->toBeNull()
        ->and(Segnalazione::find($this->luce->id))->toBeNull();
});

it('senza il permesso per nessuna: niente cambia e il messaggio è rosso', function () {
    $lettore = User::factory()->create(['email_verified_at' => now()]);
    $lettore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value]);

    $risposta = $this->actingAs($lettore->fresh())->post(route('admin.segnalazioni.stato-in-blocco'), ['ids' => $this->ids, 'valore' => 'chiusa']);

    expect(sibMessaggio($risposta))->toBe(['type' => 'error', 'message' => 'Nessuna segnalazione cambiata. Per 3 no: non hai il permesso.'])
        ->and(Segnalazione::whereIn('id', $this->ids)->where('stato', 'chiusa')->count())->toBe(0);
});

it('al massimo 100 segnalazioni per volta', function () {
    $this->actingAs($this->admin)->post(route('admin.segnalazioni.elimina-in-blocco'), ['ids' => range(1, 101)])->assertSessionHasErrors('ids');
});
