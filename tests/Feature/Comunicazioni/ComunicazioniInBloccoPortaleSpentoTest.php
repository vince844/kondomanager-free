<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Approva» in blocco delle comunicazioni con il portale dei condòmini spento fa quello che fa la card
 * (`ComunicazioneApprovalController`, 1.12.0-beta.16): l'approvazione vale, ma la comunicazione resta bozza, non parte nessuna
 * email e il messaggio è giallo, con la frase `PortaleCondomini::COMUNICAZIONE_APPROVATA_IN_BOZZA`.
 *
 * Con il portale acceso resta com'è: approvata, pubblicata, con l'evento degli avvisi (`ComunicazioniInBloccoTest`).
 *
 * L'elenco riceve lo stato del portale (`portale`): la finestra di «Approva» lo dice prima di mandare (D2 della tappa 16 della
 * 1.13.0-beta.5, `ComunicazioniList.test.ts`).
 */

use App\Enums\Role;
use App\Events\Comunicazioni\NotifyUserOfApprovedComunicazione;
use App\Events\Comunicazioni\NotifyUserOfCreatedComunicazione;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Models\Comunicazione;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\PortaleCondomini;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $crea = fn (string $oggetto, array $campi = []) => Comunicazione::factory()->create(array_merge([
        'subject' => $oggetto, 'created_by' => $this->admin->id, 'is_published' => false, 'is_approved' => false, 'is_featured' => false,
    ], $campi));
    $this->daApprovare = $crea('Assemblea di maggio');
    $this->altraDaApprovare = $crea('Pulizia della cantina');
    $this->bozza = $crea('Bozza del regolamento', ['is_approved' => true]);

    Event::fake([NotifyUserOfApprovedComunicazione::class, NotifyUserOfCreatedComunicazione::class, DestinatariDaAvvisare::class]);
});

function cbpsPortale(bool $acceso): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = $acceso;
    $impostazioni->save();
}

function cbpsNessunAvviso(): void
{
    Event::assertNotDispatched(NotifyUserOfApprovedComunicazione::class);
    Event::assertNotDispatched(NotifyUserOfCreatedComunicazione::class);
    Event::assertNotDispatched(DestinatariDaAvvisare::class);
}

it('portale spento: le approva e le lascia bozze, nessuna email, il messaggio giallo con la frase del portale', function () {
    cbpsPortale(false);

    $risposta = $this->actingAs($this->admin)->post(route('admin.comunicazioni.approva-in-blocco'), [
        'ids' => [$this->daApprovare->id, $this->altraDaApprovare->id, $this->bozza->id],
    ]);

    $risposta->assertRedirect();
    foreach ([$this->daApprovare, $this->altraDaApprovare] as $c) {
        expect((bool) $c->fresh()->is_approved)->toBeTrue()
            ->and((bool) $c->fresh()->is_published)->toBeFalse();
    }
    // La bozza già approvata non si tocca, come con il portale acceso.
    expect((bool) $this->bozza->fresh()->is_approved)->toBeTrue()
        ->and((bool) $this->bozza->fresh()->is_published)->toBeFalse();
    cbpsNessunAvviso();

    expect($risposta->getSession()->get('message'))->toBe([
        'type' => 'warning',
        'message' => PortaleCondomini::COMUNICAZIONE_APPROVATA_IN_BOZZA . ' 1 lo era già.',
    ]);
});

it('portale spento: la stessa comunicazione esce uguale dalla card e dal blocco', function () {
    cbpsPortale(false);

    $this->actingAs($this->admin)->put(route('admin.comunicazioni.toggle-approval', $this->daApprovare))->assertRedirect();
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.approva-in-blocco'), ['ids' => [$this->altraDaApprovare->id]])->assertRedirect();

    $stato = fn (Comunicazione $c) => [(bool) $c->fresh()->is_approved, (bool) $c->fresh()->is_published];
    expect($stato($this->altraDaApprovare))->toBe($stato($this->daApprovare))
        ->and($stato($this->altraDaApprovare))->toBe([true, false]);
    cbpsNessunAvviso();
});

it('portale acceso: come prima, approvate e pubblicate con l\'evento per ognuna, messaggio verde', function () {
    cbpsPortale(true);

    $risposta = $this->actingAs($this->admin)->post(route('admin.comunicazioni.approva-in-blocco'), [
        'ids' => [$this->daApprovare->id, $this->altraDaApprovare->id],
    ]);

    foreach ([$this->daApprovare, $this->altraDaApprovare] as $c) {
        expect((bool) $c->fresh()->is_approved)->toBeTrue()
            ->and((bool) $c->fresh()->is_published)->toBeTrue();
    }
    Event::assertDispatchedTimes(NotifyUserOfApprovedComunicazione::class, 2);
    expect($risposta->getSession()->get('message'))->toBe([
        'type' => 'success',
        'message' => "2 comunicazioni approvate e pubblicate: le email dell'avviso partono come dalla card.",
    ]);
});

it('l\'elenco riceve lo stato del portale, per la finestra di «Approva»: spento con la riga della bozza, acceso senza', function () {
    cbpsPortale(false);
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale', [
            'acceso' => false,
            'riga' => PortaleCondomini::COMUNICAZIONE_IN_BOZZA,
            'url_interruttore' => route('impostazioni.generali'),
        ]));

    cbpsPortale(true);
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale.acceso', true)->where('portale.riga', null));
});
