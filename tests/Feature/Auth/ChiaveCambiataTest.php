<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Coda 760 (1) — la chiave dell'installazione è cambiata
 *
 * La chiave dell'applicazione cambia quando il programma si sposta su un altro computer o il file di configurazione si riscrive: da quel momento ciò che era
 * cifrato non si legge più.
 *
 * - La verifica in due passaggi **si toglie** per chi mette email e password giuste (il segreto non si legge più e nessun codice può andare bene), con l'avviso
 *   di sicurezza al titolare, come fa il ripristino da un backup. Password sbagliata, utente sospeso o chiave di prima fra le precedenti: resta.
 * - La password della posta che non si legge non parte verso il server (prima partiva il testo cifrato), la pagina della posta lo dice e la prova chiede di
 *   riscriverla.
 * - Le letture della password della posta sono una sola ({@see \App\Support\SegretoCifrato}), la stessa della casella PEC.
 *
 * Che cosa non copre: un cambio di chiave vero (si cifra con un'altra chiave); i backup, che hanno la loro password cifrata.
 */

use App\Actions\TwoFactorAuth\VerifyTwoFactorCode;
use App\Enums\Role;
use App\Models\MailLog;
use App\Models\User;
use App\Notifications\Users\AvvisoDiSicurezzaNotification;
use App\Providers\MailConfigServiceProvider;
use App\Services\Notifiche\AvvisiDiSicurezza;
use App\Services\Posta\CasellaPec;
use App\Services\Posta\ImprontaDellaCasella;
use App\Services\Posta\ProveDelleCaselle;
use App\Settings\MailSettings;
use App\Support\SegretoCifrato;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    (new ReflectionClass(MailConfigServiceProvider::class))->setStaticPropertyValue('defaultConfig', null);
});

/** La chiave di prima: ciò che cifra lei, il programma di adesso non lo legge. */
function chiaveDiPrima(): Encrypter
{
    return new Encrypter(random_bytes(32), 'AES-256-CBC');
}

/** Chi ha la verifica in due passaggi attiva, con il segreto e i codici cifrati dalla chiave data (o da quella di adesso). */
function utenteConDueFattoriCifrati(?Encrypter $chiave = null): User
{
    $cifra = fn (string $valore) => $chiave ? $chiave->encrypt($valore) : encrypt($valore);

    return User::factory()->create([
        'email_verified_at'         => now(),
        'two_factor_secret'         => $cifra((new Google2FA)->generateSecretKey()),
        'two_factor_recovery_codes' => $cifra(json_encode(['recupero-uno-0001', 'recupero-due-0002'])),
        'two_factor_confirmed_at'   => now(),
    ]);
}

/** La sessione come la lascia la password giusta: è lo stato che la sfida si aspetta. */
function sfidaAperta(User $utente): array
{
    return ['login.id' => $utente->id, 'login.remember' => false, 'login.at' => now()->getTimestamp(), 'login.tentativi' => 0];
}

/** La posta dello studio con la password salvata cifrata dalla chiave data, o da quella di adesso. */
function postaConPasswordCifrata(?Encrypter $chiave = null, string $password = 'segreto-smtp'): MailSettings
{
    $posta = app(MailSettings::class);
    $posta->mail_enabled = true;
    $posta->mail_driver = 'smtp';
    $posta->mail_host = 'smtp.vero.example';
    $posta->mail_port = 587;
    $posta->mail_username = 'utente@vero.example';
    $posta->mail_password = $chiave ? $chiave->encryptString($password) : Crypt::encryptString($password);
    $posta->mail_encryption = 'tls';
    $posta->mail_from_address = 'condominio@vero.example';
    $posta->mail_from_name = 'Studio';
    $posta->save();

    return $posta;
}

function amministratoreConPasswordRidigitata(object $test)
{
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole(Role::AMMINISTRATORE->value);

    return $test->actingAs($utente)->withSession(['auth.password_confirmed_at' => time()]);
}

/* ------------------------------------------------------------------ La verifica in due passaggi */

/** L'accesso con email e password, come dalla pagina di accesso. */
function accediConPassword(object $test, User $utente, string $password = 'password')
{
    return $test->from('/login')->post('/login', ['email' => $utente->email, 'password' => $password]);
}

function verificaRimasta(User $utente): bool
{
    $utente->refresh();

    return $utente->two_factor_secret !== null && $utente->two_factor_confirmed_at !== null && $utente->two_factor_recovery_codes !== null;
}

it('con la chiave cambiata email e password giuste fanno entrare, la verifica si toglie e il titolare viene avvisato', function () {
    $utente = utenteConDueFattoriCifrati(chiaveDiPrima());

    accediConPassword($this, $utente)->assertRedirect()->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($utente);
    $utente->refresh();
    expect($utente->two_factor_secret)->toBeNull()
        ->and($utente->two_factor_recovery_codes)->toBeNull()
        ->and($utente->two_factor_confirmed_at)->toBeNull();
    Notification::assertSentTo($utente, AvvisoDiSicurezzaNotification::class,
        fn (AvvisoDiSicurezzaNotification $avviso) => $avviso->evento === AvvisiDiSicurezza::DUE_FATTORI_DISATTIVATA);
});

it('con la chiave cambiata una password sbagliata non fa entrare e la verifica resta', function () {
    $utente = utenteConDueFattoriCifrati(chiaveDiPrima());

    accediConPassword($this, $utente, 'sbagliata-di-sicuro')->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(verificaRimasta($utente))->toBeTrue();
    Notification::assertNothingSent();
});

it('con la chiave cambiata un utente sospeso resta fuori e la verifica resta', function () {
    $utente = utenteConDueFattoriCifrati(chiaveDiPrima());
    $utente->forceFill(['suspended_at' => now()])->save();

    accediConPassword($this, $utente)->assertSessionHasErrors(['email' => __('auth.suspended')]);

    $this->assertGuest();
    expect(verificaRimasta($utente))->toBeTrue();
    Notification::assertNothingSent();
});

it('con la chiave di prima fra le chiavi precedenti la verifica resta e si chiede il codice', function () {
    $chiave = random_bytes(32);
    $utente = utenteConDueFattoriCifrati(new Encrypter($chiave, 'AES-256-CBC'));
    app('encrypter')->previousKeys([$chiave]);

    accediConPassword($this, $utente)->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
    expect(verificaRimasta($utente))->toBeTrue();
});

it('con la chiave di sempre l\'accesso chiede il codice come prima', function () {
    $utente = utenteConDueFattoriCifrati();

    accediConPassword($this, $utente)->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
    expect(verificaRimasta($utente))->toBeTrue();
});

it('una sfida già aperta con il segreto illeggibile rimanda alla password, senza togliere niente', function (array $campi) {
    $utente = utenteConDueFattoriCifrati(chiaveDiPrima());

    $this->withSession(sfidaAperta($utente))
        ->from('/two-factor-challenge')
        ->post('/two-factor-challenge', $campi)
        ->assertRedirect(route('login'))
        ->assertSessionHas('avviso', __('auth.two_factor_key_restart'))
        ->assertSessionMissing('login.id');

    $this->assertGuest();
    expect(verificaRimasta($utente))->toBeTrue();
})->with([
    'codice dell\'app' => [['code' => '123456']],
    'codice di recupero' => [['recovery_code' => 'recupero-uno-0001']],
]);

it('solo i codici di recupero illeggibili, con il segreto buono: la verifica resta e il codice dell\'app continua a valere', function () {
    $utente = utenteConDueFattoriCifrati();
    $utente->forceFill(['two_factor_recovery_codes' => chiaveDiPrima()->encrypt(json_encode(['recupero-uno-0001']))])->save();

    $this->withSession(sfidaAperta($utente))
        ->from('/two-factor-challenge')
        ->post('/two-factor-challenge', ['recovery_code' => 'recupero-uno-0001'])
        ->assertRedirect('/two-factor-challenge')
        ->assertSessionHasErrors(['recovery_code' => __('auth.two_factor_key_changed')]);

    $this->assertGuest();
    expect(verificaRimasta($utente))->toBeTrue();
});

it('controprova: con la chiave di sempre un codice sbagliato resta «non valido»', function () {
    $utente = utenteConDueFattoriCifrati();

    $this->withSession(sfidaAperta($utente))
        ->from('/two-factor-challenge')
        ->post('/two-factor-challenge', ['recovery_code' => 'inventato-0000'])
        ->assertSessionHasErrors(['recovery_code' => __('auth.invalid_2fa_recovery_code')]);
});

it('la frase della chiave c\'è nelle quattro lingue', function (string $lingua) {
    app()->setLocale($lingua);
    expect(__('auth.two_factor_key_changed'))->not->toBe('auth.two_factor_key_changed')
        ->and(__('auth.two_factor_key_restart'))->not->toBe('auth.two_factor_key_restart');
})->with(['it', 'en', 'es', 'pt']);

it('Coda 760 (1) — la pagina della verifica in due passaggi del profilo si apre anche con codici che non si leggono', function () {
    $utente = utenteConDueFattoriCifrati(chiaveDiPrima());
    // Dalla 1.13.0-beta.5 la pagina è dello studio: un account senza ruolo è del portale e va al suo profilo (`portale.rimanda`). Qui l'account è di
    // una collaboratrice.
    $utente->assignRole(Role::COLLABORATORE->value);

    $this->actingAs($utente)->withSession(['auth.password_confirmed_at' => time()])->get(route('two-factor.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('settings/TwoFactor')->where('codiciRimasti', 0)->missing('recoveryCodes'));
});

it('Coda 760 (1) — la conferma della verifica nel profilo, con un segreto illeggibile, dice la frase della chiave', function () {
    $utente = utenteConDueFattoriCifrati(chiaveDiPrima());
    $utente->forceFill(['two_factor_confirmed_at' => null])->save();

    $this->actingAs($utente)->withSession(['auth.password_confirmed_at' => time()])
        ->postJson(route('two-factor.confirm'), ['code' => '123456'])
        ->assertStatus(422)
        ->assertJson(['message' => __('auth.two_factor_key_changed')]);
});

/* ------------------------------------------------------------------ La password della posta */

it('Coda 760 (1) — le letture della password della posta sono quella della casella PEC: vuota, buona, illeggibile', function () {
    $buona = Crypt::encryptString('segreto');
    $illeggibile = chiaveDiPrima()->encryptString('segreto');
    $provider = new MailConfigServiceProvider(app());
    $leggiIlProvider = new ReflectionMethod($provider, 'decryptPassword');

    foreach ([[null, null], ['', null], [$buona, 'segreto'], [$illeggibile, null]] as [$salvata, $attesa]) {
        expect(SegretoCifrato::decifra($salvata))->toBe($attesa)
            ->and(CasellaPec::decifra($salvata))->toBe($attesa)
            ->and($leggiIlProvider->invoke($provider, $salvata))->toBe($attesa);
    }

    expect(SegretoCifrato::illeggibile($illeggibile))->toBeTrue()
        ->and(SegretoCifrato::illeggibile($buona))->toBeFalse()
        ->and(SegretoCifrato::illeggibile(null))->toBeFalse();
});

it('Coda 760 (1) — la password illeggibile non parte verso il server di posta', function () {
    $posta = postaConPasswordCifrata(chiaveDiPrima());

    app(MailConfigServiceProvider::class, ['app' => app()])->boot();

    expect(config('mail.mailers.smtp.password'))->toBeNull()
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.vero.example')
        ->and($posta->mail_password)->not->toBe('');
});

it('Coda 760 (1) — l\'impronta della posta con la password illeggibile è quella senza password, non quella del testo cifrato', function () {
    $posta = postaConPasswordCifrata(chiaveDiPrima());

    expect(ProveDelleCaselle::improntaDellaPosta($posta))
        ->toBe(ImprontaDellaCasella::di('smtp', 'smtp.vero.example', 587, 'tls', 'utente@vero.example', null));
});

it('Coda 760 (1) — la pagina della posta dice che la password salvata non si legge più, e non che gli invii continuano', function () {
    postaConPasswordCifrata(chiaveDiPrima());

    amministratoreConPasswordRidigitata($this)->get(route('impostazioni.mail'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('password_set', false)
            ->where('password_illeggibile', true)
            ->where('caselle.posta.stato', 'da_provare')
            ->where('caselle.posta.adesso', 'Adesso: la password salvata non si legge più, perché la chiave di questa installazione è cambiata. Scrivila di nuovo e salva.')
            ->where('caselle.posta.consiglio', null)
            ->where('caselle.posta.card.sotto', 'la password va scritta di nuovo'));
});

it('controprova: con la password che si legge la pagina è quella di sempre', function () {
    postaConPasswordCifrata();

    amministratoreConPasswordRidigitata($this)->get(route('impostazioni.mail'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('password_set', true)
            ->where('password_illeggibile', false)
            ->where('caselle.posta.consiglio', 'Fai una prova quando puoi: gli invii continuano.'));
});

it('Coda 760 (1) — la prova con il campo vuoto e la password illeggibile chiede di riscriverla, e non parte', function () {
    Mail::fake();
    postaConPasswordCifrata(chiaveDiPrima());
    Config::set('mail.mailers.smtp.password', 'quella-di-prima-in-memoria');

    amministratoreConPasswordRidigitata($this)->postJson(route('admin.settings.mail.test'), [
        'mail_enabled' => true, 'mail_driver' => 'smtp', 'mail_host' => 'smtp.vero.example', 'mail_port' => 587,
        'mail_username' => 'utente@vero.example', 'mail_password' => '', 'mail_encryption' => 'tls',
        'mail_from_address' => 'condominio@vero.example', 'mail_from_name' => 'Studio', 'test_email' => 'prova@vero.example',
    ])
        ->assertStatus(422)
        ->assertJson(['campo' => 'password', 'message' => __('impostazioni.error_test_mail_password_unreadable')]);

    expect(MailLog::count())->toBe(0)
        ->and(config('mail.mailers.smtp.password'))->toBe('quella-di-prima-in-memoria');
});

it('la frase della prova con la password illeggibile c\'è nelle quattro lingue', function (string $lingua) {
    app()->setLocale($lingua);
    expect(__('impostazioni.error_test_mail_password_unreadable'))->not->toBe('impostazioni.error_test_mail_password_unreadable');
})->with(['it', 'en', 'es', 'pt']);

it('la verifica del codice lascia uscire l\'errore di lettura, che il chiamante traduce', function () {
    $utente = utenteConDueFattoriCifrati(chiaveDiPrima());

    app(VerifyTwoFactorCode::class)($utente, '123456');
})->throws(\Illuminate\Contracts\Encryption\DecryptException::class);
