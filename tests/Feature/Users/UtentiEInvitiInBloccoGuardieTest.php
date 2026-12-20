<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le guardie delle azioni in blocco di utenti e inviti, e di «Rinnova» della card (decisioni 952, 994 e 1108).
 *
 * - **Portale dei condòmini spento**, come la card: «Invia l'accesso» lascia fuori chi non ha il pannello
 *   (`UserReinviteController`) e lo dice con la sua frase; «Rinnova», da solo o in blocco, non parte
 *   (`InvitoController::store`); «Elimina» degli inviti lavora come la card, che non guarda il portale.
 * - **`portale` dell'elenco degli inviti** solo a chi può invitare: a chi legge e basta è `null`. Quello dell'elenco degli
 *   utenti, per la finestra di «Invia l'accesso» in blocco (D4 della tappa 16 della 1.13.0-beta.5, `ElencoUtenti.test.ts`).
 * - **Chi tocca chi**: nessuno sospende il proprio account in blocco, nemmeno un collaboratore con «Sospendi utenti».
 * - **Inviti**: «Elimina» e «Rinnova» chiedono «Crea utenti» (`InvitoPolicy`), anche a chi vede l'elenco; un ospite va al
 *   login.
 *
 * Cosa NON copre: il lavoro delle azioni a portale acceso (`UtentiInBloccoTest.php`, `InvitiInBloccoTest.php`), le
 * guardie della card una per una (`ChiPuoToccareChiTest.php`, `ReinviaConLeGuardieTest.php`).
 */

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\Invito;
use App\Models\User;
use App\Notifications\InviteUserNotification;
use App\Notifications\NewUserEmailNotification;
use App\Settings\GeneralSettings;
use App\Support\PortaleCondomini;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();

    $this->amministratore = uigUtente(RoleEnum::AMMINISTRATORE->value, ['name' => 'Zeno Amministratore']);
    $this->condomino = uigUtente(RoleEnum::UTENTE->value, ['name' => 'Bruno Neri']);
    $this->collaboratore = uigUtente(RoleEnum::COLLABORATORE->value, ['name' => 'Carla Studio']);
});

function uigUtente(string $ruolo, array $dati = []): User
{
    $utente = User::factory()->create(['email_verified_at' => now(), ...$dati]);
    $utente->assignRole($ruolo);

    return $utente->fresh();
}

function uigPortale(bool $acceso): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = $acceso;
    $impostazioni->save();
}

function uigInvito(string $email, array $dati = []): Invito
{
    return Invito::create(['email' => $email, 'building_codes' => ['CIN123'], 'expires_at' => now()->subDays(4), ...$dati]);
}

// ── Il portale spento ───────────────────────────────────────────────────────────────────────────────

it('a portale spento «Invia l\'accesso» in blocco parte solo a chi ha il pannello, e la frase dice perché gli altri no', function () {
    uigPortale(false);
    $password = $this->condomino->password;

    $risposta = $this->actingAs($this->amministratore)->from(route('utenti.index'))
        ->post(route('utenti.accesso-in-blocco'), ['ids' => [$this->condomino->id, $this->collaboratore->id]]);

    $risposta->assertRedirect(route('utenti.index'))->assertSessionHas('message', [
        'type' => 'warning',
        'message' => 'Email del primo accesso mandata a 1 utente. Per 1 no: il portale dei condòmini è spento e l\'invito a un condòmino non parte. Per mandarlo accendi il portale in Impostazioni generali.',
    ]);
    expect($this->condomino->fresh()->password)->toBe($password)
        ->and($this->collaboratore->fresh()->password)->toBeNull();
    Notification::assertSentTo($this->collaboratore, NewUserEmailNotification::class);
    Notification::assertNotSentTo($this->condomino, NewUserEmailNotification::class);
});

it('a portale spento «Invia l\'accesso» ai soli condòmini non manda niente: rosso, con le due frasi', function () {
    uigPortale(false);
    $anna = uigUtente(RoleEnum::UTENTE->value, ['name' => 'Anna Bianchi', 'last_login_at' => now()->subDay()]);

    $this->actingAs($this->amministratore)
        ->post(route('utenti.accesso-in-blocco'), ['ids' => [$this->condomino->id, $anna->id]])
        ->assertSessionHas('message', [
            'type' => 'error',
            'message' => 'Nessun utente cambiato. Per 2 no: il portale dei condòmini è spento e l\'invito ai condòmini non parte. Per mandarlo accendi il portale in Impostazioni generali.',
        ]);
    Notification::assertNothingSent();
});

it('a portale acceso «Invia l\'accesso» non conta nessuno fuori per il portale', function () {
    $this->actingAs($this->amministratore)
        ->post(route('utenti.accesso-in-blocco'), ['ids' => [$this->condomino->id]])
        ->assertSessionHas('message', ['type' => 'success', 'message' => 'Email del primo accesso mandata a 1 utente.']);
    Notification::assertSentTo($this->condomino, NewUserEmailNotification::class);
});

it('a portale spento «Rinnova» della card non parte, come «Invita»', function () {
    uigPortale(false);
    $scaduto = uigInvito('scaduto@example.test');

    $this->actingAs($this->amministratore)->from(route('inviti.index'))
        ->post(route('inviti.rinnova', ['inviti' => $scaduto->id]))
        ->assertRedirect(route('inviti.index'))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => PortaleCondomini::INVITI_SPENTI]);

    expect(Invito::sole()->id)->toBe($scaduto->id);
    Notification::assertNothingSent();
});

it('a portale spento «Rinnova» in blocco non parte per nessuno, e la risposta dice perché', function () {
    uigPortale(false);
    $primo = uigInvito('primo@example.test');
    $secondo = uigInvito('secondo@example.test');

    $this->actingAs($this->amministratore)->from(route('inviti.index'))
        ->post(route('inviti.rinnova-in-blocco'), ['ids' => [$primo->id, $secondo->id]])
        ->assertRedirect(route('inviti.index'))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => PortaleCondomini::INVITI_SPENTI]);

    expect(Invito::orderBy('id')->pluck('id')->all())->toBe([$primo->id, $secondo->id]);
    Notification::assertNotSentTo($primo, InviteUserNotification::class);
});

it('a portale spento «Rinnova» chiede prima il permesso: chi non può invitare riceve il divieto di sempre', function () {
    uigPortale(false);
    $scaduto = uigInvito('scaduto@example.test');

    $this->actingAs($this->condomino)->post(route('inviti.rinnova-in-blocco'), ['ids' => [$scaduto->id]])->assertForbidden();
    $this->actingAs($this->condomino)->post(route('inviti.rinnova', ['inviti' => $scaduto->id]))->assertForbidden();
});

it('a portale spento «Elimina» degli inviti lavora come la card, che non guarda il portale', function () {
    uigPortale(false);
    $scaduto = uigInvito('scaduto@example.test');

    $this->actingAs($this->amministratore)->post(route('inviti.elimina-in-blocco'), ['ids' => [$scaduto->id]])
        ->assertSessionHas('message', ['type' => 'success', 'message' => 'Eliminato 1 invito.']);
    expect(Invito::count())->toBe(0);
});

// ── `portale` dell'elenco degli inviti ─────────────────────────────────────────────────────────────

it('la riga del portale spento arriva solo a chi può invitare; a chi legge e basta è null', function () {
    uigPortale(false);
    Spatie\Permission\Models\Role::create(['name' => 'Lettura utenti'])->givePermissionTo([
        PermissionEnum::ACCESS_ADMIN_PANEL->value,
        PermissionEnum::VIEW_USERS->value,
    ]);
    $lettore = uigUtente('Lettura utenti');

    $this->actingAs($lettore)->get(route('inviti.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale', null));
    $this->actingAs($this->amministratore)->get(route('inviti.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale.acceso', false)->where('portale.riga', PortaleCondomini::INVITI_SPENTI));
});

it('l\'elenco degli utenti riceve lo stato del portale, per la finestra di «Invia l\'accesso»', function () {
    uigPortale(false);
    $this->actingAs($this->amministratore)->get(route('utenti.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale', [
            'acceso' => false,
            'riga' => PortaleCondomini::REINVITO_SPENTO,
            'url_interruttore' => route('impostazioni.generali'),
        ]));

    uigPortale(true);
    $this->actingAs($this->amministratore)->get(route('utenti.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('portale.acceso', true)->where('portale.riga', null));
});

// ── Chi tocca chi, in blocco ────────────────────────────────────────────────────────────────────────

it('un collaboratore con «Sospendi utenti» non sospende il proprio account in blocco', function () {
    $this->collaboratore->givePermissionTo(PermissionEnum::SUSPEND_USERS->value);

    $risposta = $this->actingAs($this->collaboratore->fresh())
        ->post(route('utenti.sospendi-in-blocco'), ['ids' => [$this->collaboratore->id, $this->condomino->id]]);

    expect($risposta->getSession()->get('message')['type'])->toBe('warning')
        ->and($this->collaboratore->fresh()->suspended_at)->toBeNull()
        ->and($this->condomino->fresh()->suspended_at)->not->toBeNull();
});

// ── Gli inviti: «Crea utenti» e il login ───────────────────────────────────────────────────────────

it('«Elimina» e «Rinnova» degli inviti chiedono «Crea utenti»: chi vede l\'elenco e basta non li tocca', function () {
    Spatie\Permission\Models\Role::create(['name' => 'Lettura utenti'])->givePermissionTo([
        PermissionEnum::ACCESS_ADMIN_PANEL->value,
        PermissionEnum::VIEW_USERS->value,
    ]);
    $lettore = uigUtente('Lettura utenti');
    $scaduto = uigInvito('scaduto@example.test');

    $this->actingAs($lettore)->post(route('inviti.elimina-in-blocco'), ['ids' => [$scaduto->id]])->assertForbidden();
    $this->actingAs($lettore)->post(route('inviti.rinnova-in-blocco'), ['ids' => [$scaduto->id]])->assertForbidden();
    $this->actingAs($lettore)->post(route('inviti.rinnova', ['inviti' => $scaduto->id]))->assertForbidden();

    expect(Invito::sole()->id)->toBe($scaduto->id);
    Notification::assertNothingSent();
});

it('la policy degli inviti: eliminare e rinnovare li può chi può invitare, nessun altro', function () {
    $invito = uigInvito('scaduto@example.test');

    expect($this->amministratore->can('delete', $invito))->toBeTrue()
        ->and($this->amministratore->can('rinnova', $invito))->toBeTrue()
        ->and($this->collaboratore->can('rinnova', $invito))->toBeTrue()
        ->and($this->condomino->can('delete', $invito))->toBeFalse()
        ->and($this->condomino->can('rinnova', $invito))->toBeFalse();
});

it('un ospite non arriva alle azioni in blocco di utenti e inviti: va al login', function (string $metodo, string $rotta, array $parametri) {
    $invito = uigInvito('scaduto@example.test');
    $url = route($rotta, $parametri === [] ? ['ids' => [$this->condomino->id, $invito->id]] : ['inviti' => $invito->id]);

    $this->{$metodo}($url)->assertRedirect(route('login'));

    expect(Invito::count())->toBe(1)->and($this->condomino->fresh()->suspended_at)->toBeNull();
})->with([
    'sospendi' => ['post', 'utenti.sospendi-in-blocco', []],
    'riattiva' => ['post', 'utenti.riattiva-in-blocco', []],
    'accesso' => ['post', 'utenti.accesso-in-blocco', []],
    'esporta' => ['get', 'utenti.esporta-in-blocco', []],
    'elimina inviti' => ['post', 'inviti.elimina-in-blocco', []],
    'rinnova inviti' => ['post', 'inviti.rinnova-in-blocco', []],
    'rinnova della card' => ['post', 'inviti.rinnova', ['invito']],
]);

it('un condòmino non arriva alle azioni in blocco degli utenti: 403, e nessuno cambia', function () {
    $this->actingAs($this->condomino)->post(route('utenti.sospendi-in-blocco'), ['ids' => [$this->collaboratore->id]])->assertForbidden();
    $this->actingAs($this->condomino)->post(route('utenti.accesso-in-blocco'), ['ids' => [$this->collaboratore->id]])->assertForbidden();
    $this->actingAs($this->condomino)->get(route('utenti.esporta-in-blocco', ['ids' => [$this->collaboratore->id]]))->assertForbidden();

    expect($this->collaboratore->fresh()->suspended_at)->toBeNull();
    Notification::assertNothingSent();
});
