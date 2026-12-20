<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\User;
use App\Support\Accesso\RispostaAlloSpam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Spatie\Honeypot\ProtectAgainstSpam;

/**
 * Il campo trappola sui moduli che mandano posta a un indirizzo scritto da chiunque (1.13.0-beta.1, Coda 944, issue 31): la registrazione, «Password
 * dimenticata» e «Rimanda l'email». Un invio con il campo pieno, senza i due campi o prima di un secondo dall'apertura non crea l'utente né manda posta;
 * un invio normale passa. Nelle altre prove il controllo è spento (`HONEYPOT_ENABLED` in `phpunit.xml`): qui si accende. Anche il collegamento «Clicca qui per
 * ricevere una nuova email di verifica» di Impostazioni › Profilo passa dal controllo, con i due campi della sua pagina (Fase 1-bis, RB-1).
 *
 * Cosa resta scoperto: che la pagina mandi davvero i due campi lo prova vitest (`campoTrappolaNellePagine.test.ts`), non questa prova, che li costruisce
 * dai props; che il riempimento automatico del browser lasci vuoto il campo nascosto si guarda solo a video.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config(['honeypot.enabled' => true]);
    Notification::fake();
    app(\App\Settings\GeneralSettings::class)->user_frontend_registration = true;
    app(\App\Settings\GeneralSettings::class)->save();
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => \App\Enums\Permission::ACCESS_ADMIN_PANEL->value, 'guard_name' => 'web']);
    \Spatie\Permission\Models\Role::firstOrCreate(['name' => \App\Enums\Role::UTENTE->value, 'guard_name' => 'web']);
    \Spatie\Permission\Models\Role::firstOrCreate(['name' => \App\Enums\Role::AMMINISTRATORE->value, 'guard_name' => 'web']);
});

/** I due campi come li manda la pagina: il nome casuale vuoto (o con il valore dato) e il momento cifrato dell'apertura. */
function ctCampi($test, string $pagina, string $valore = ''): array
{
    $t = $test->get($pagina)->assertOk()->viewData('page')['props']['trappola'];

    return [$t['nome'] => $valore, $t['nomeDelMomento'] => $t['momento']];
}

function ctRegistrazione(array $campi = []): array
{
    return ['name' => 'Persona Vera', 'email' => 'persona@example.test', 'password' => 'password-nuova', 'password_confirmation' => 'password-nuova', ...$campi];
}

it('le tre rotte hanno il controllo, l\'invito no', function () {
    foreach (['register' => 'POST', 'password.email' => 'POST', 'verification.send' => 'POST'] as $nome => $metodo) {
        $rotta = $nome === 'register' ? collect(Route::getRoutes()->get($metodo))->first(fn ($r) => $r->uri() === 'register') : Route::getRoutes()->getByName($nome);
        expect($rotta->gatherMiddleware())->toContain(ProtectAgainstSpam::class);
    }
    expect(Route::getRoutes()->getByName('invito.register.store')->gatherMiddleware())->not->toContain(ProtectAgainstSpam::class);
});

it('la pagina riceve i nomi dei campi e il momento cifrato; con il controllo spento niente', function () {
    $t = $this->get('/register')->viewData('page')['props']['trappola'];
    expect($t['nome'])->toStartWith('my_name_')->and($t['nomeDelMomento'])->toBe('valid_from')->and($t['momento'])->not->toBe('');

    config(['honeypot.enabled' => false]);
    expect($this->get('/register')->viewData('page')['props']['trappola'])->toBeNull();
});

it('registrazione: il campo pieno, i campi tolti o l\'invio troppo veloce non creano l\'utente', function () {
    $pieno = ctCampi($this, '/register', 'bot');
    $this->travel(2)->seconds();
    $this->post('/register', ctRegistrazione($pieno))->assertRedirect()->assertSessionHasErrors('modulo');

    $this->post('/register', ctRegistrazione())->assertSessionHasErrors('modulo');

    // La frase è una per le tre cause, e dice che cosa fare (Fase 1-bis, RB-2): qui la si guarda una volta.
    $veloce = ctCampi($this, '/register');
    $this->post('/register', ctRegistrazione($veloce))->assertRedirect()->assertSessionHasErrors(['modulo' => RispostaAlloSpam::FRASE]);

    expect(User::where('email', 'persona@example.test')->exists())->toBeFalse();
    $this->assertGuest();
    Notification::assertNothingSent();
});

it('registrazione: un invio normale passa', function () {
    $campi = ctCampi($this, '/register');
    $this->travel(2)->seconds();

    $this->post('/register', ctRegistrazione($campi))->assertSessionHasNoErrors()->assertRedirect(route('verification.notice', absolute: false));

    expect(User::where('email', 'persona@example.test')->exists())->toBeTrue();
    $this->assertAuthenticated();
});

it('«Password dimenticata»: il campo pieno non manda posta, un invio normale sì', function () {
    User::factory()->create(['email' => 'persona@example.test']);

    $pieno = ctCampi($this, '/forgot-password', 'bot');
    $this->travel(2)->seconds();
    $this->post('/forgot-password', ['email' => 'persona@example.test', ...$pieno])->assertSessionHasErrors('modulo');
    $this->post('/forgot-password', ['email' => 'persona@example.test'])->assertSessionHasErrors('modulo');
    Notification::assertNothingSent();

    $campi = ctCampi($this, '/forgot-password');
    $this->travel(2)->seconds();
    $this->post('/forgot-password', ['email' => 'persona@example.test', ...$campi])->assertSessionHasNoErrors();
    Notification::assertCount(1);
});

it('«Rimanda l\'email»: il campo pieno non manda posta, un invio normale sì', function () {
    $utente = User::factory()->unverified()->create();
    $this->actingAs($utente);

    $pieno = ctCampi($this, '/verify-email', 'bot');
    $this->travel(2)->seconds();
    $this->post(route('verification.send'), $pieno)->assertSessionHasErrors('modulo');
    Notification::assertNothingSent();

    $campi = ctCampi($this, '/verify-email');
    $this->travel(2)->seconds();
    $this->post(route('verification.send'), $campi)->assertSessionHasNoErrors();
    Notification::assertCount(1);
});

it('Impostazioni › Profilo: «Clicca qui per ricevere una nuova email di verifica» manda la mail con i due campi della pagina, il campo pieno no (Fase 1-bis, RB-1)', function () {
    // Dalla 1.13.0-beta.5 la pagina è dello studio: un account senza ruolo è del portale e va al suo profilo (`portale.rimanda`). Qui l'account è di
    // una collaboratrice.
    \Spatie\Permission\Models\Role::firstOrCreate(['name' => \App\Enums\Role::COLLABORATORE->value, 'guard_name' => 'web']);
    $utente = User::factory()->create();
    $utente->assignRole(\App\Enums\Role::COLLABORATORE->value);
    $this->actingAs($utente)->patch('/settings/profile', ['name' => 'Persona Vera', 'email' => 'nuova@example.test', 'current_password' => 'password'])
        ->assertSessionHasNoErrors();
    Notification::fake();
    // L'orologio fermo: il controllo chiede un secondo fra la pagina e l'invio, e in una suite lenta quel secondo passava da solo (Coda 969).
    $this->freezeTime();

    $subito = ctCampi($this, '/settings/profile');
    $this->from('/settings/profile')->post(route('verification.send'), $subito)->assertRedirect('/settings/profile')->assertSessionHasErrors('modulo');
    Notification::assertNothingSent();

    $pieno = ctCampi($this, '/settings/profile', 'bot');
    $this->travel(2)->seconds();
    $this->from('/settings/profile')->post(route('verification.send'), $pieno)->assertSessionHasErrors('modulo');
    Notification::assertNothingSent();

    $campi = ctCampi($this, '/settings/profile');
    $this->travel(2)->seconds();
    $this->from('/settings/profile')->post(route('verification.send'), $campi)->assertSessionHasNoErrors()->assertSessionHas('status', 'verification-link-sent');
    Notification::assertSentTo($utente->fresh(), \App\Notifications\CustomVerifyEmailNotification::class);
});
