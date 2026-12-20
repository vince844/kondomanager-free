<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Le azioni in blocco delle segnalazioni rifiutano ciò che la scheda rifiuta (1.13.0-beta.5, tappa 4)
 *
 * Il permesso si guarda segnalazione per segnalazione, con la policy della scheda, e solo fra quelle dell'elenco dello
 * studio (`SegnalazioniInBlocco`, con `ApplicaInBlocco`). Le prove che rifiutano: il collaboratore di serie non approva
 * e non elimina; un ruolo su misura senza «Assegna segnalazioni» non assegna; un collaboratore il cui ruolo non ha più
 * «Accesso pannello» cambia lo stato solo alle segnalazioni dei condomini della sua anagrafica; chi non può riceverle
 * (senza «Visualizza segnalazioni») è un rifiuto per tutte; 101 id, id che non sono numeri, valori che non esistono; il
 * condòmino e l'ospite non arrivano alla rotta.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Events\Segnalazioni\NotifyUserOfApprovedSegnalazione;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role as RuoloSpatie;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    Event::fake([NotifyUserOfApprovedSegnalazione::class]);

    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->borea = Condominio::factory()->create(['nome' => 'Condominio Borea']);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->elena = User::factory()->create(['name' => 'Elena Studio', 'email_verified_at' => now()]);
    $this->elena->assignRole(Role::COLLABORATORE->value);

    $crea = fn (Condominio $condominio, array $campi = []) => Segnalazione::create(array_merge([
        'subject' => 'Guasto', 'description' => 'Da vedere.', 'created_by' => $this->admin->id, 'condominio_id' => $condominio->id,
        'priority' => 'media', 'stato' => 'aperta', 'is_published' => true, 'is_approved' => true, 'is_private' => false, 'can_comment' => true,
    ], $campi));
    $this->inAurora = $crea($this->aurora);
    $this->inBorea = $crea($this->borea);
    $this->daApprovare = $crea($this->aurora, ['is_approved' => false, 'is_published' => false]);
});

function sibpMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

test('il collaboratore di serie cambia stato, priorità ed evidenza e assegna, ma non approva e non elimina', function () {
    $ids = [$this->inAurora->id, $this->inBorea->id];
    $this->actingAs($this->elena)->post(route('admin.segnalazioni.stato-in-blocco'), ['ids' => $ids, 'valore' => 'in lavorazione'])->assertSessionHasNoErrors();
    $this->actingAs($this->elena)->post(route('admin.segnalazioni.assegna-in-blocco'), ['ids' => $ids, 'assigned_to' => $this->elena->id])->assertSessionHasNoErrors();
    expect(Segnalazione::whereIn('id', $ids)->where('stato', 'in lavorazione')->where('assigned_to', $this->elena->id)->count())->toBe(2);

    $approva = $this->actingAs($this->elena)->post(route('admin.segnalazioni.approva-in-blocco'), ['ids' => [$this->daApprovare->id]]);
    expect(sibpMessaggio($approva))->toBe(['type' => 'error', 'message' => 'Nessuna segnalazione cambiata. Per 1 no: non hai il permesso.'])
        ->and((bool) $this->daApprovare->fresh()->is_approved)->toBeFalse();
    Event::assertNotDispatched(NotifyUserOfApprovedSegnalazione::class);

    $elimina = $this->actingAs($this->elena)->post(route('admin.segnalazioni.elimina-in-blocco'), ['ids' => $ids]);
    expect(sibpMessaggio($elimina)['type'])->toBe('error')
        ->and(Segnalazione::count())->toBe(3);
});

test('un ruolo su misura senza «Assegna segnalazioni» non assegna nessuna segnalazione', function () {
    $ruolo = RuoloSpatie::create(['name' => 'Portineria', 'guard_name' => 'web']);
    $ruolo->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_SEGNALAZIONI->value, Permission::EDIT_SEGNALAZIONI->value]);
    $portineria = User::factory()->create(['email_verified_at' => now()]);
    $portineria->assignRole('Portineria');

    $risposta = $this->actingAs($portineria)->post(route('admin.segnalazioni.assegna-in-blocco'), [
        'ids' => [$this->inAurora->id, $this->inBorea->id], 'assigned_to' => $this->elena->id,
    ]);

    expect(sibpMessaggio($risposta)['type'])->toBe('error')
        ->and(Segnalazione::whereNotNull('assigned_to')->count())->toBe(0);
    Notification::assertNothingSent();
});

test('fuori dal pannello si cambia lo stato solo alle segnalazioni dei propri condomini: quella di un altro condominio è un «no»', function () {
    RuoloSpatie::findByName(Role::COLLABORATORE->value)->revokePermissionTo(Permission::ACCESS_ADMIN_PANEL->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $carla = User::factory()->create(['email_verified_at' => now()]);
    $carla->assignRole(Role::COLLABORATORE->value);
    Anagrafica::factory()->create(['user_id' => $carla->id])->condomini()->attach($this->aurora->id);

    $risposta = $this->actingAs($carla->fresh())->post(route('admin.segnalazioni.stato-in-blocco'), [
        'ids' => [$this->inAurora->id, $this->inBorea->id], 'valore' => 'chiusa',
    ]);

    expect(sibpMessaggio($risposta)['type'])->toBe('warning')
        ->and($this->inAurora->fresh()->stato)->toBe('chiusa')
        ->and($this->inBorea->fresh()->stato)->toBe('aperta');
});

test('chi non ha «Visualizza segnalazioni» non le riceve: è un rifiuto per tutte, con la frase della scheda', function () {
    $mario = User::factory()->create(['email_verified_at' => now()]);
    $mario->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value]);

    $this->actingAs($this->admin)->post(route('admin.segnalazioni.assegna-in-blocco'), ['ids' => [$this->inAurora->id], 'assigned_to' => $mario->id])
        ->assertSessionHasErrors(['assigned_to' => __('segnalazioni.assignment.not_assignable')]);
    expect($this->inAurora->fresh()->assigned_to)->toBeNull();
    Notification::assertNothingSent();
});

test('gli id e i valori: al massimo 100, solo numeri, solo gli stati e le priorità che esistono', function (string $rotta, array $corpo, string $errore) {
    $this->actingAs($this->admin)->post(route($rotta), $corpo)->assertSessionHasErrors($errore);
    expect(Segnalazione::where('stato', 'aperta')->where('priority', 'media')->count())->toBe(3);
})->with([
    '101 id' => ['admin.segnalazioni.stato-in-blocco', ['ids' => range(1, 101), 'valore' => 'chiusa'], 'ids'],
    'un id che è un testo' => ['admin.segnalazioni.priorita-in-blocco', ['ids' => ['uno'], 'valore' => 'alta'], 'ids.0'],
    'nessun id' => ['admin.segnalazioni.stato-in-blocco', ['ids' => [], 'valore' => 'chiusa'], 'ids'],
    'uno stato che non c\'è' => ['admin.segnalazioni.stato-in-blocco', ['ids' => [1], 'valore' => 'sospesa'], 'valore'],
    'assegnata a chi non c\'è' => ['admin.segnalazioni.assegna-in-blocco', ['ids' => [1], 'assigned_to' => 999999], 'assigned_to'],
]);

test('il condòmino non arriva alla rotta, l\'ospite va all\'accesso', function () {
    $mario = User::factory()->create(['email_verified_at' => now()]);
    $mario->assignRole(Role::UTENTE->value);
    $mario->givePermissionTo([Permission::EDIT_SEGNALAZIONI->value]);

    $this->actingAs($mario)->post(route('admin.segnalazioni.stato-in-blocco'), ['ids' => [$this->inAurora->id], 'valore' => 'chiusa'])->assertForbidden();
    auth()->logout();
    $this->post(route('admin.segnalazioni.stato-in-blocco'), ['ids' => [$this->inAurora->id], 'valore' => 'chiusa'])->assertRedirect(route('login'));
    expect($this->inAurora->fresh()->stato)->toBe('aperta');
});
