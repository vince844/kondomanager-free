<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1164: dopo l'accesso la pagina chiesta prima (`url.intended`) si apre solo se la persona può aprirla, altrimenti la sua pagina iniziale.
 *
 * Il caso: nello stesso browser qualcuno aveva aperto `/admin/dashboard` senza essere dentro, e Laravel l'aveva salvata come pagina chiesta;
 * il condòmino entrato dopo finiva lì, con un 403. Lo stesso controllo vale per le altre strade che portano alla pagina chiesta
 * (i due passaggi, la conferma della password, la verifica dell'email, i dati del portale) e per `RedirectHelper::backOr()`.
 *
 * Dallo scettico della tappa 1 della 1.13.0-beta.6: il link della verifica dell'email aperto prima di entrare, la pagina chiesta in https con la
 * richiesta in http (un proxy non scritto in `TRUSTED_PROXIES`), KondoManager in una sottocartella, le pagine dello studio sull'account che per
 * il condòmino portano al portale, una rotta con `permission:`, gli indirizzi che Symfony rifiuta.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Helpers\RedirectHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
});

function c1164Condomino(array $campi = []): User
{
    $utente = User::factory()->create(['email_verified_at' => now()] + $campi);
    $utente->assignRole(Role::UTENTE->value);
    Anagrafica::factory()->create(['user_id' => $utente->id])->condomini()->attach(Condominio::factory()->create()->id);

    return $utente->fresh();
}

function c1164Persona(string $ruolo): User
{
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole($ruolo);

    return $utente;
}

it('Coda 1164 — il condòmino con «/admin/dashboard» come pagina chiesta va alla sua pagina iniziale, che si apre', function () {
    $condomino = c1164Condomino();

    $this->withSession(['url.intended' => url('/admin/dashboard')])
        ->post('/login', ['email' => $condomino->email, 'password' => 'password'])
        ->assertRedirect(route('user.dashboard'));

    $this->assertAuthenticatedAs($condomino);
    expect(session()->has('url.intended'))->toBeFalse();
    $this->get(route('user.dashboard'))->assertOk();
});

it('Coda 1164 — l\'amministratore con la stessa pagina chiesta ci arriva, come prima', function () {
    $amministratore = c1164Persona(Role::AMMINISTRATORE->value);

    $this->withSession(['url.intended' => url('/admin/dashboard')])
        ->post('/login', ['email' => $amministratore->email, 'password' => 'password'])
        ->assertRedirect(url('/admin/dashboard'));
});

it('Coda 1164 — una pagina del portale chiesta prima si apre per il condòmino, anche scritta come percorso', function () {
    $condomino = c1164Condomino();

    $this->withSession(['url.intended' => '/user/comunicazioni?pagina=2'])
        ->post('/login', ['email' => $condomino->email, 'password' => 'password'])
        ->assertRedirect(url('/user/comunicazioni?pagina=2'));
});

it('Coda 1164 — una pagina che controlla i permessi nel controller (utenti) non si apre per il condòmino', function () {
    $condomino = c1164Condomino();

    $this->withSession(['url.intended' => url('/utenti')])
        ->post('/login', ['email' => $condomino->email, 'password' => 'password'])
        ->assertRedirect(route('user.dashboard'));
});

it('Coda 1164 — chi non entra nel pannello ma ha il permesso di una pagina la apre', function () {
    $condomino = c1164Condomino();
    $condomino->givePermissionTo(Permission::VIEW_CONDOMINI->value);

    $this->withSession(['url.intended' => url('/condomini')])
        ->post('/login', ['email' => $condomino->email, 'password' => 'password'])
        ->assertRedirect(url('/condomini'));
});

it('Coda 1164 — il collaboratore non va a una pagina del solo amministratore', function () {
    $collaboratore = c1164Persona(Role::COLLABORATORE->value);

    $this->withSession(['url.intended' => url('/impostazioni/assemblee')])
        ->post('/login', ['email' => $collaboratore->email, 'password' => 'password'])
        ->assertRedirect(route('admin.dashboard'));
});

it('Coda 1164 — una pagina chiesta di un altro sito, o che non esiste, porta alla pagina iniziale', function (string $chiesta) {
    $amministratore = c1164Persona(Role::AMMINISTRATORE->value);

    $this->withSession(['url.intended' => $chiesta])
        ->post('/login', ['email' => $amministratore->email, 'password' => 'password'])
        ->assertRedirect(route('admin.dashboard'));
})->with([
    'un altro host' => 'https://altro.example/admin/dashboard',
    'lo stesso nome dentro un altro host' => 'http://localhost.altro.example/admin/dashboard',
    'un utente davanti all\'host' => 'http://localhost@altro.example/admin/dashboard',
    'due barre' => '//altro.example/admin/dashboard',
    'barra e barra rovescia' => '/\\altro.example/admin/dashboard',
    'due barre dopo il nome del sito' => fn () => url('/').'//altro.example/admin/dashboard',
    'una pagina che non c\'è' => fn () => url('/non-esiste-questa-pagina'),
    'una pagina che si apre solo con POST' => fn () => url('/logout'),
    // Symfony le rifiuta (`BadRequestException`): un 500 al login, se non si prendessero.
    'una barra rovescia nel percorso' => '/admin\\dashboard',
    'un a capo' => "/admin/dashboard\r\nX: y",
]);

it('Coda 1164 — dopo i due passaggi vale lo stesso controllo', function () {
    $condomino = c1164Condomino([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recupero-1164-0001'])),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->withSession(['url.intended' => url('/admin/dashboard')])
        ->post('/login', ['email' => $condomino->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.challenge'));

    $this->post('/two-factor-challenge', ['recovery_code' => 'recupero-1164-0001'])
        ->assertRedirect(route('user.dashboard'));
    $this->assertAuthenticatedAs($condomino);
});

it('Coda 1164 — dopo la conferma della password e dopo la verifica dell\'email vale lo stesso controllo', function () {
    $condomino = c1164Condomino();

    $this->actingAs($condomino)
        ->withSession(['url.intended' => url('/admin/dashboard')])
        ->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('user.dashboard'));

    $this->withSession(['url.intended' => url('/admin/dashboard')])
        ->get(route('verification.notice'))
        ->assertRedirect(route('user.dashboard'));
});

it('Coda 1164 — backOr() non torna a un altro sito salvato dall\'intestazione Referer', function () {
    $this->actingAs(c1164Persona(Role::AMMINISTRATORE->value));

    session(['url.intended' => 'https://altro.example/']);
    expect(RedirectHelper::backOr(url('/admin/dashboard'))->getTargetUrl())->toBe(url('/admin/dashboard'));

    session(['url.intended' => url('/condomini')]);
    expect(RedirectHelper::backOr(url('/admin/dashboard'))->getTargetUrl())->toBe(url('/condomini'));
});

it('Coda 1164 — il condòmino che apre il link della verifica dell\'email prima di entrare ci torna dopo l\'accesso, e l\'email risulta verificata', function () {
    $condomino = c1164Condomino(['email_verified_at' => null]);
    $link = url(URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $condomino->id, 'hash' => sha1($condomino->email)], absolute: false));

    $this->get($link)->assertRedirect(route('login'));
    $this->post('/login', ['email' => $condomino->email, 'password' => 'password'])->assertRedirect($link);
    $this->get($link)->assertRedirect(route('user.dashboard').'?verified=1');

    expect($condomino->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('Coda 1164 — con il codice dei due passaggi vale lo stesso controllo', function () {
    $segreto = (new Google2FA)->generateSecretKey();
    $condomino = c1164Condomino(['two_factor_secret' => encrypt($segreto), 'two_factor_confirmed_at' => now()]);

    $this->withSession(['url.intended' => url('/admin/dashboard')])
        ->post('/login', ['email' => $condomino->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.challenge'));

    $secondo = fmod(microtime(true), 30);
    if ($secondo > 27) {
        usleep((int) ((30 - $secondo) * 1_000_000) + 100_000);
    }
    $g = new Google2FA;
    $this->post('/two-factor-challenge', ['code' => $g->oathTotp($segreto, $g->getTimestamp())])
        ->assertRedirect(route('user.dashboard'));
    $this->assertAuthenticatedAs($condomino);
});

it('Coda 1164 — la pagina chiesta in https con la richiesta in http (un proxy non dichiarato) si apre, come prima', function () {
    // Come `AppServiceProvider` con APP_URL in https e `X-Forwarded-Proto: https`, senza `TRUSTED_PROXIES`: i link sono in https, la richiesta in http.
    $chiesta = preg_replace('#^http://#', 'https://', url('/impostazioni/generali'));
    URL::forceScheme('https');
    $amministratore = c1164Persona(Role::AMMINISTRATORE->value);

    $this->actingAs($amministratore)
        ->withSession(['url.intended' => $chiesta])
        ->call('POST', preg_replace('#^https://#', 'http://', url('/confirm-password')), ['password' => 'password'])
        ->assertRedirect($chiesta);
});

it('Coda 1164 — backOr() torna all\'elenco salvato in https anche se la richiesta arriva in http', function () {
    $this->actingAs(c1164Persona(Role::AMMINISTRATORE->value));
    $elenco = preg_replace('#^http://#', 'https://', url('/admin/fornitori?page=3'));
    expect(request()->getScheme())->toBe('http');

    session(['url.intended' => $elenco]);
    expect(RedirectHelper::backOr(url('/admin/dashboard'))->getTargetUrl())->toBe($elenco);
});

it('Coda 1164 — con KondoManager in una sottocartella la pagina chiesta dentro la cartella si apre', function () {
    $amministratore = c1164Persona(Role::AMMINISTRATORE->value);
    $cartella = ['SCRIPT_NAME' => '/kondomanager/index.php', 'SCRIPT_FILENAME' => '/var/www/kondomanager/index.php'];
    $chiesta = 'http://localhost/kondomanager/condomini?page=2';

    $this->withSession(['url.intended' => $chiesta])
        ->call('POST', 'http://localhost/kondomanager/login', ['email' => $amministratore->email, 'password' => 'password'], [], [], $cartella)
        ->assertRedirect($chiesta);
});

it('Coda 1164 — il condòmino con una pagina dello studio sull\'account come pagina chiesta arriva alla pagina del portale', function () {
    $condomino = c1164Condomino();

    $this->withSession(['url.intended' => url('/settings/password')])
        ->post('/login', ['email' => $condomino->email, 'password' => 'password'])
        ->assertRedirect(url('/settings/password'));

    $this->get(url('/settings/password'))->assertRedirect(route('user.profilo.accesso'));
});

it('Coda 1164 — una rotta con «permission:» si apre solo a chi ha quel permesso', function () {
    $collaboratore = c1164Persona(Role::COLLABORATORE->value);

    $this->withSession(['url.intended' => url('/impostazioni/mail')])
        ->post('/login', ['email' => $collaboratore->email, 'password' => 'password'])
        ->assertRedirect(route('admin.dashboard'));
    $this->post('/logout');

    $collaboratore->givePermissionTo(Permission::MANAGE_GENERAL_SETTINGS->value);
    $this->withSession(['url.intended' => url('/impostazioni/mail')])
        ->post('/login', ['email' => $collaboratore->email, 'password' => 'password'])
        ->assertRedirect(url('/impostazioni/mail'));
});
