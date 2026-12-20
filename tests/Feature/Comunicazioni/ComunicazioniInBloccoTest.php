<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco dell'elenco «Comunicazioni» (decisione 946), dalla rotta come la pagina. A ogni comunicazione la regola
 * della card:
 *
 * - «Approva» solo quelle da approvare, approvate e pubblicate con l'evento per ognuna; le altre (pubblicate, bozze,
 *   programmate) non si toccano: lì il pulsante della card toglierebbe l'approvazione;
 * - l'evidenza, che prima si cambiava solo da «Modifica»;
 * - la cancellazione;
 * - il permesso della card comunicazione per comunicazione, e il messaggio che dice quante sì e quante no.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Events\Comunicazioni\NotifyUserOfApprovedComunicazione;
use App\Models\Comunicazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $crea = fn (string $oggetto, array $campi = []) => Comunicazione::factory()->create(array_merge([
        'subject' => $oggetto, 'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true, 'is_featured' => false,
    ], $campi));
    $this->pubblicata = $crea('Pulizia scale');
    $this->daApprovare = $crea('Assemblea di maggio', ['is_published' => false, 'is_approved' => false]);
    $this->bozza = $crea('Bozza del regolamento', ['is_published' => false]);
    $this->ids = [$this->pubblicata->id, $this->daApprovare->id, $this->bozza->id];
});

function cibMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

it('approva: quella da approvare esce, con il suo evento; la pubblicata e la bozza restano come sono', function () {
    Event::fake([NotifyUserOfApprovedComunicazione::class]);

    $risposta = $this->actingAs($this->admin)->post(route('admin.comunicazioni.approva-in-blocco'), ['ids' => $this->ids]);

    expect(cibMessaggio($risposta))->toBe(['type' => 'success', 'message' => "1 comunicazione approvata e pubblicata: le email dell'avviso partono come dalla card. 2 lo erano già."])
        ->and((bool) $this->daApprovare->fresh()->is_approved)->toBeTrue()
        ->and((bool) $this->daApprovare->fresh()->is_published)->toBeTrue()
        // La bozza resta una bozza: il pulsante della card le avrebbe tolto l'approvazione.
        ->and((bool) $this->bozza->fresh()->is_approved)->toBeTrue()
        ->and((bool) $this->bozza->fresh()->is_published)->toBeFalse();
    Event::assertDispatchedTimes(NotifyUserOfApprovedComunicazione::class, 1);
});

it('in evidenza per tutte, e di nuovo fuori', function () {
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.evidenza-in-blocco'), ['ids' => $this->ids, 'in_evidenza' => true])->assertSessionHasNoErrors();
    expect(Comunicazione::whereIn('id', $this->ids)->where('is_featured', true)->count())->toBe(3);

    $risposta = $this->actingAs($this->admin)->post(route('admin.comunicazioni.evidenza-in-blocco'), ['ids' => $this->ids, 'in_evidenza' => false]);
    expect(cibMessaggio($risposta)['message'])->toBe("3 comunicazioni tolte dall'evidenza.")
        ->and(Comunicazione::whereIn('id', $this->ids)->where('is_featured', true)->count())->toBe(0);
});

it('elimina le comunicazioni scelte', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => [$this->pubblicata->id, $this->bozza->id]]);

    expect(cibMessaggio($risposta))->toBe(['type' => 'success', 'message' => '2 comunicazioni eliminate.'])
        ->and(Comunicazione::whereIn('id', $this->ids)->pluck('id')->all())->toBe([$this->daApprovare->id]);
});

it('senza il permesso niente cambia e il messaggio è rosso', function () {
    $lettore = User::factory()->create(['email_verified_at' => now()]);
    $lettore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value]);

    $risposta = $this->actingAs($lettore->fresh())->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => $this->ids]);

    expect(cibMessaggio($risposta))->toBe(['type' => 'error', 'message' => 'Nessuna comunicazione cambiata. Per 3 no: non hai il permesso.'])
        ->and(Comunicazione::whereIn('id', $this->ids)->count())->toBe(3);
});

it('una comunicazione che non c\'è più è un «no», le altre si fanno: il messaggio è giallo', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.comunicazioni.evidenza-in-blocco'), ['ids' => [$this->pubblicata->id, 999999], 'in_evidenza' => true]);

    expect(cibMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 comunicazione in evidenza. Per 1 no: non hai il permesso.']);
});

it('al massimo 100 comunicazioni per volta', function () {
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => range(1, 101)])->assertSessionHasErrors('ids');
});
