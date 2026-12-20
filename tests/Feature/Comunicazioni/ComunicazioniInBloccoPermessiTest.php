<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Le azioni in blocco delle comunicazioni rifiutano ciò che la card rifiuta (1.13.0-beta.5, tappa 4)
 *
 * Il permesso si guarda comunicazione per comunicazione, con la policy della card (`ApplicaInBlocco`), e solo fra quelle
 * dell'elenco dello studio. Qui le prove che rifiutano, ruolo per ruolo: il collaboratore di serie non approva e non
 * elimina; un ruolo su misura con «Accesso pannello» senza «Elimina comunicazioni» non elimina; un collaboratore il cui
 * ruolo non ha più «Accesso pannello» tocca solo le comunicazioni dei condomini della sua anagrafica
 * (`PerimetroFuoriPannello`); 101 id, id che non sono numeri, nessun id; il condòmino e l'ospite non arrivano alla rotta;
 * un errore in una comunicazione la conta fra i «no» e non ferma le altre.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Events\Comunicazioni\NotifyUserOfApprovedComunicazione;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role as RuoloSpatie;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    Event::fake([NotifyUserOfApprovedComunicazione::class]);

    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->borea = Condominio::factory()->create(['nome' => 'Condominio Borea']);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $crea = function (Condominio $condominio, array $campi = []) {
        $c = Comunicazione::factory()->create(array_merge([
            'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'is_private' => false,
        ], $campi));
        $c->condomini()->attach($condominio->id);

        return $c;
    };
    $this->inAurora = $crea($this->aurora);
    $this->inBorea = $crea($this->borea);
    $this->daApprovare = $crea($this->aurora, ['is_published' => false, 'is_approved' => false]);
});

function cibpMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

test('il collaboratore di serie mette in evidenza, ma non approva e non elimina', function () {
    $elena = User::factory()->create(['email_verified_at' => now()]);
    $elena->assignRole(Role::COLLABORATORE->value);

    $this->actingAs($elena)->post(route('admin.comunicazioni.evidenza-in-blocco'), ['ids' => [$this->inAurora->id, $this->inBorea->id], 'in_evidenza' => true]);
    expect(Comunicazione::where('is_featured', true)->count())->toBe(2);

    $approva = $this->actingAs($elena)->post(route('admin.comunicazioni.approva-in-blocco'), ['ids' => [$this->daApprovare->id]]);
    expect(cibpMessaggio($approva))->toBe(['type' => 'error', 'message' => 'Nessuna comunicazione cambiata. Per 1 no: non hai il permesso.'])
        ->and((bool) $this->daApprovare->fresh()->is_approved)->toBeFalse();
    Event::assertNotDispatched(NotifyUserOfApprovedComunicazione::class);

    $elimina = $this->actingAs($elena)->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => [$this->inAurora->id, $this->inBorea->id]]);
    expect(cibpMessaggio($elimina)['type'])->toBe('error')
        ->and(Comunicazione::count())->toBe(3);
});

test('un ruolo su misura con «Accesso pannello» e senza «Elimina comunicazioni» non elimina', function () {
    $ruolo = RuoloSpatie::create(['name' => 'Segreteria', 'guard_name' => 'web']);
    $ruolo->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_COMUNICAZIONI->value, Permission::EDIT_COMUNICAZIONI->value]);
    $segreteria = User::factory()->create(['email_verified_at' => now()]);
    $segreteria->assignRole('Segreteria');

    $risposta = $this->actingAs($segreteria)->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => [$this->inAurora->id]]);

    expect(cibpMessaggio($risposta))->toBe(['type' => 'error', 'message' => 'Nessuna comunicazione cambiata. Per 1 no: non hai il permesso.'])
        ->and(Comunicazione::find($this->inAurora->id))->not->toBeNull();
});

test('fuori dal pannello si toccano solo le comunicazioni dei propri condomini: quella di un altro condominio è un «no»', function () {
    RuoloSpatie::findByName(Role::COLLABORATORE->value)->revokePermissionTo(Permission::ACCESS_ADMIN_PANEL->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $elena = User::factory()->create(['email_verified_at' => now()]);
    $elena->assignRole(Role::COLLABORATORE->value);
    Anagrafica::factory()->create(['user_id' => $elena->id])->condomini()->attach($this->aurora->id);

    $risposta = $this->actingAs($elena->fresh())->post(route('admin.comunicazioni.evidenza-in-blocco'), [
        'ids' => [$this->inAurora->id, $this->inBorea->id], 'in_evidenza' => true,
    ]);

    expect(cibpMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 comunicazione in evidenza. Per 1 no: non hai il permesso.'])
        ->and((bool) $this->inAurora->fresh()->is_featured)->toBeTrue()
        ->and((bool) $this->inBorea->fresh()->is_featured)->toBeFalse();
});

test('gli id: al massimo 100, solo numeri, almeno uno', function (mixed $ids) {
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => $ids])->assertSessionHasErrors('ids*');
    expect(Comunicazione::count())->toBe(3);
})->with([
    '101 id' => [range(1, 101)],
    'un testo' => [['abc']],
    'lo zero' => [[0]],
    'nessuno' => [[]],
    'non una lista' => ['1,2'],
]);

test('l\'evidenza senza dire quale è un errore, e non tocca niente', function () {
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.evidenza-in-blocco'), ['ids' => [$this->inAurora->id]])
        ->assertSessionHasErrors('in_evidenza');
    expect((bool) $this->inAurora->fresh()->is_featured)->toBeFalse();
});

test('il condòmino non arriva alla rotta, l\'ospite va all\'accesso', function () {
    $mario = User::factory()->create(['email_verified_at' => now()]);
    $mario->assignRole(Role::UTENTE->value);
    $mario->givePermissionTo([Permission::DELETE_COMUNICAZIONI->value]);

    $this->actingAs($mario)->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => [$this->inAurora->id]])->assertForbidden();
    auth()->logout();
    $this->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => [$this->inAurora->id]])->assertRedirect(route('login'));
    expect(Comunicazione::count())->toBe(3);
});

test('un errore su una comunicazione la conta fra i «no», va nel registro e non ferma le altre', function () {
    $rotta = $this->inBorea->id;
    Comunicazione::deleting(function (Comunicazione $c) use ($rotta) {
        if ($c->id === $rotta) {
            throw new RuntimeException('disco pieno');
        }
    });
    Log::spy();

    $risposta = $this->actingAs($this->admin)->post(route('admin.comunicazioni.elimina-in-blocco'), ['ids' => [$this->inAurora->id, $this->inBorea->id]]);

    expect(cibpMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 comunicazione eliminata. Per 1 no: non hai il permesso.'])
        ->and(Comunicazione::find($this->inAurora->id))->toBeNull()
        ->and(Comunicazione::find($this->inBorea->id))->not->toBeNull();
    Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'disco pieno'))->once();
});

test('approva: un evento per ogni comunicazione approvata, nessuno per quelle già approvate', function () {
    $altra = Comunicazione::factory()->create(['created_by' => $this->admin->id, 'is_published' => false, 'is_approved' => false]);

    $this->actingAs($this->admin)->post(route('admin.comunicazioni.approva-in-blocco'), [
        'ids' => [$this->daApprovare->id, $altra->id, $this->inAurora->id, $this->inBorea->id],
    ]);

    Event::assertDispatchedTimes(NotifyUserOfApprovedComunicazione::class, 2);
});
