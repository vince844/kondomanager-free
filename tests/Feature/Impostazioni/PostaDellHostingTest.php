<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 720 (decisioni 578 e 832) — «La posta dell'hosting»: il terzo modo di mandare, con la funzione mail() di PHP, per gli hosting condivisi come
 * Altervista che chiudono le porte dei server di posta esterni.
 *
 * La funzione mail() qui è sempre finta, passata al trasporto: nessuna email parte davvero.
 *
 * - Il salvataggio accetta il modo; la configurazione sceglie il trasporto; un modo sconosciuto resta SMTP.
 * - Il trasporto passa a mail() destinatario e oggetto a parte, le altre intestazioni senza To e Subject, con CRLF, senza il quinto parametro.
 * - Nessuna intestazione si inietta da un oggetto, un nome o un indirizzo con un a capo dentro.
 * - Le risposte vanno allo studio (Reply-To), se la sua email è un indirizzo e il messaggio non ne ha già una.
 * - mail() che risponde no, e la funzione spenta in disable_functions: il motivo in parole.
 * - La prova manda testo e HTML; il registro delle email scrive il modo; la riga «Adesso» e il registro delle modifiche lo nominano.
 */

use App\Enums\Role;
use App\Models\MailLog;
use App\Models\User;
use App\Providers\MailConfigServiceProvider;
use App\Services\Posta\CaselleDelloStudio;
use App\Services\Posta\TrasportoPostaDellHosting;
use App\Settings\MailSettings;
use App\Settings\PrintSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    (new ReflectionClass(MailConfigServiceProvider::class))->setStaticPropertyValue('defaultConfig', null);
    $this->amministratore = User::factory()->create(['email_verified_at' => now()]);
    $this->amministratore->assignRole(Role::AMMINISTRATORE->value);
});

/** La funzione mail() finta: ricorda ogni chiamata con tutti i suoi argomenti e risponde come le si dice. */
function t6g_mailFinta(bool $risposta = true, string $spente = ''): object
{
    $finta = new class {
        /** @var list<list<string>> */
        public array $chiamate = [];
    };
    app()->instance(TrasportoPostaDellHosting::class, new TrasportoPostaDellHosting(
        function (...$argomenti) use ($finta, $risposta) {
            $finta->chiamate[] = $argomenti;

            return $risposta;
        },
        fn () => $spente,
    ));

    return $finta;
}

function t6g_postaDellHosting(): void
{
    $s = app(MailSettings::class);
    $s->mail_enabled = true;
    $s->mail_driver = 'phpmail';
    $s->mail_host = null;
    $s->mail_from_address = 'nomedeltuosito@altervista.org';
    $s->mail_from_name = 'Studio';
    $s->save();
    app(MailConfigServiceProvider::class, ['app' => app()])->boot();
}

function t6g_studio(?string $email, ?string $nome = 'Studio Rossi'): void
{
    $p = app(PrintSettings::class);
    $p->studio_email = $email;
    $p->studio_nome = $nome;
    $p->save();
}

function t6g_prova($test, array $piu = [])
{
    return $test->actingAs($test->amministratore)->withSession(['auth.password_confirmed_at' => time()])
        ->postJson(route('admin.settings.mail.test'), array_merge([
            'mail_enabled' => true,
            'mail_driver' => 'phpmail',
            'mail_from_address' => 'nomedeltuosito@altervista.org',
            'mail_from_name' => 'Studio',
            'test_email' => 'prova@esempio.it',
        ], $piu));
}

/** Le intestazioni passate a mail(), una per riga, già ricomposte se vanno a capo. @return list<string> */
function t6g_righe(string $intestazioni): array
{
    return explode("\r\n", preg_replace("/\r\n[ \t]+/", ' ', $intestazioni));
}

it('il salvataggio accetta «La posta dell\'hosting» e non tiene i campi del server', function () {
    $this->actingAs($this->amministratore)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('admin.settings.mail.update'), [
            'mail_enabled' => true, 'mail_driver' => 'phpmail', 'mail_host' => 'smtp.altro.example', 'mail_port' => 465,
            'mail_from_address' => 'nomedeltuosito@altervista.org', 'mail_from_name' => 'Studio',
        ])->assertSessionHasNoErrors()->assertRedirect();

    $s = app(MailSettings::class)->refresh();
    expect($s->mail_driver)->toBe('phpmail')
        ->and($s->mail_host)->toBeNull()
        ->and($s->mail_impostata_il)->not->toBeNull();
});

it('la configurazione sceglie il trasporto dell\'hosting; un modo sconosciuto resta SMTP', function () {
    t6g_postaDellHosting();
    expect(config('mail.default'))->toBe('phpmail')
        ->and(config('mail.mailers.phpmail.transport'))->toBe('phpmail')
        ->and(config('mail.from.address'))->toBe('nomedeltuosito@altervista.org')
        ->and(Mail::mailer('phpmail')->getSymfonyTransport())->toBeInstanceOf(TrasportoPostaDellHosting::class);

    $s = app(MailSettings::class);
    $s->mail_driver = 'scritto_a_mano';
    $s->mail_host = 'smtp.vero.example';
    $s->save();
    app(MailConfigServiceProvider::class, ['app' => app()])->boot();
    expect(config('mail.default'))->toBe('smtp');
});

it('mail() riceve destinatario e oggetto a parte, le intestazioni senza To e Subject, con CRLF, e nessun quinto parametro', function () {
    $finta = t6g_mailFinta();
    t6g_postaDellHosting();

    Mail::raw('Il testo dell\'avviso.', fn ($m) => $m->to('rossi@esempio.it', 'Mario Rossi')->subject('Avviso di rata'));

    expect($finta->chiamate)->toHaveCount(1);
    [$a, $oggetto, $corpo, $intestazioni] = $finta->chiamate[0];
    expect(count($finta->chiamate[0]))->toBe(4)
        ->and($a)->toContain('rossi@esempio.it')
        ->and($oggetto)->toBe('Avviso di rata')
        ->and($corpo)->toContain('Il testo dell\'avviso.')
        ->and($intestazioni)->toContain("\r\n")
        ->and($intestazioni)->not->toContain("\r\n\r\n")
        ->and(preg_match('/(^|\r\n)(To|Subject):/i', $intestazioni))->toBe(0)
        ->and($intestazioni)->toContain('From: Studio <nomedeltuosito@altervista.org>');

    expect(MailLog::query()->latest('id')->first())
        ->mailer->toBe('phpmail')
        ->status->toBe('sent');
});

it('nessuna intestazione si inietta da un oggetto, un nome o un indirizzo con un a capo dentro', function () {
    $finta = t6g_mailFinta();
    t6g_postaDellHosting();

    Mail::raw('Testo', fn ($m) => $m->to('rossi@esempio.it', "Mario\r\nBcc: spia@esempio.it")
        ->from('nomedeltuosito@altervista.org', "Studio\nBcc: spia@esempio.it")
        ->subject("Avviso\r\nBcc: spia@esempio.it\r\nX-Altro: si"));

    [$a, $oggetto, , $intestazioni] = $finta->chiamate[0];
    expect($oggetto)->not->toMatch('/[\r\n]/')
        ->and($a)->not->toMatch('/[\r\n]/');
    foreach (t6g_righe($intestazioni) as $riga) {
        expect($riga)->not->toMatch('/^(Bcc|X-Altro):/i');
    }
});

it('le risposte vanno allo studio, se la sua email è un indirizzo, e una risposta già scelta resta', function () {
    $finta = t6g_mailFinta();
    t6g_postaDellHosting();
    t6g_studio('segreteria@studio.example');

    Mail::raw('Testo', fn ($m) => $m->to('rossi@esempio.it')->subject('Uno'));
    Mail::raw('Testo', fn ($m) => $m->to('rossi@esempio.it')->replyTo('altro@studio.example')->subject('Due'));
    t6g_studio('non è un indirizzo');
    Mail::raw('Testo', fn ($m) => $m->to('rossi@esempio.it')->subject('Tre'));

    expect($finta->chiamate[0][3])->toContain('Reply-To: Studio Rossi <segreteria@studio.example>')
        ->and($finta->chiamate[1][3])->toContain('Reply-To: altro@studio.example')
        ->and($finta->chiamate[1][3])->not->toContain('segreteria@studio.example')
        ->and($finta->chiamate[2][3])->not->toContain('Reply-To');
});

it('la prova manda testo e HTML insieme, e risponde andata', function () {
    $finta = t6g_mailFinta();

    t6g_prova($this)->assertOk()->assertJsonPath('success', true);

    [, , $corpo, $intestazioni] = $finta->chiamate[0];
    expect($intestazioni)->toContain('multipart/alternative')
        ->and($corpo)->toContain('text/plain')
        ->and($corpo)->toContain('text/html');
    expect(app(MailSettings::class)->refresh()->mail_ultima_prova['andata'])->toBeTrue();
});

it('mail() che risponde no: «L\'hosting ha rifiutato l\'email subito», nel registro con il modo', function () {
    t6g_mailFinta(false);

    t6g_prova($this)->assertStatus(500)
        ->assertJsonPath('motivo.titolo', 'L\'hosting ha rifiutato l\'email subito.')
        ->assertJsonPath('motivo.azione', null);

    expect(MailLog::query()->latest('id')->first())->mailer->toBe('phpmail')->status->toBe('failed');
});

it('la funzione spenta in disable_functions: «Questo hosting ha spento la funzione mail()», e mail() non si chiama', function () {
    $finta = t6g_mailFinta(true, 'exec, proc_open , mail,shell_exec');

    t6g_prova($this)->assertStatus(500)->assertJsonPath('motivo.titolo', 'Questo hosting ha spento la funzione mail().');

    expect($finta->chiamate)->toBe([]);
});

it('la riga «Adesso» e la riga della casella nominano la posta dell\'hosting; la prova andata vale per la casella salvata', function () {
    t6g_mailFinta();
    t6g_postaDellHosting();
    t6g_prova($this)->assertOk();

    $posta = app(CaselleDelloStudio::class)->posta();
    expect($posta['stato'])->toBe(CaselleDelloStudio::PROVATA)
        ->and($posta['adesso'])->toStartWith('Adesso: le email partono con la posta dell\'hosting, provata il ')
        ->and($posta['riga'])->toBe('nomedeltuosito@altervista.org · la posta dell\'hosting');
});

it('il registro delle modifiche delle impostazioni nomina il modo nuovo', function () {
    $etichette = \App\Services\RegistroModifiche\ImpostazioniNelRegistro::ETICHETTE;

    expect($etichette['mail']['mail_driver'][1][1]['phpmail'] ?? null)->toBe('La posta dell\'hosting');
});
