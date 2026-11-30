<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La prova dell'invio composta come le email vere (Coda 875): oggetto in italiano con il nome e il giorno di Roma, testo e HTML, chiusura e
 * «Rispondi a» dello studio. La posta di prova passa dal trasporto vero del programma; qui la voce Sendmail è un trasporto che tiene i messaggi.
 */

use App\Enums\Role;
use App\Models\MailLog;
use App\Models\User;
use App\Settings\PrintSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->amministratore = User::factory()->create(['email_verified_at' => now()]);
    $this->amministratore->assignRole(Role::AMMINISTRATORE->value);
    Config::set('mail.mailers.sendmail', ['transport' => 'array']);
    // Le 23:20 in UTC del 29/11 sono le 00:20 del 30/11 a Roma: il giorno e l'ora sono quelli dello studio.
    $this->travelTo('2026-11-29 23:20:00');
});

function pdpStudio(?string $nome, ?string $email): void
{
    $s = app(PrintSettings::class);
    $s->studio_nome = $nome;
    $s->studio_email = $email;
    $s->save();
}

function pdpProva($test)
{
    return $test->actingAs($test->amministratore)->withSession(['auth.password_confirmed_at' => time()])
        ->postJson(route('admin.settings.mail.test'), [
            'mail_driver' => 'sendmail', 'mail_from_address' => 'segreteria@studio.example', 'mail_from_name' => 'Studio',
            'test_email' => 'prova@casella.example',
        ]);
}

function pdpMandata(): \Symfony\Component\Mime\Email
{
    $messaggi = app('mail.manager')->mailer('sendmail')->getSymfonyTransport()->messages();
    expect($messaggi)->toHaveCount(1);

    return $messaggi->first()->getOriginalMessage();
}

it('la prova parte in testo e HTML, con oggetto, testo, chiusura e «Rispondi a» dello studio', function () {
    pdpStudio('Studio Costa', 'costa@studio.example');

    pdpProva($this)->assertOk()->assertJsonPath('success', true);

    $m = pdpMandata();
    expect($m->getTo()[0]->getAddress())->toBe('prova@casella.example')
        ->and($m->getSubject())->toBe('Studio Costa — Prova della posta del 30/11/2026')
        ->and($m->getReplyTo()[0]->getAddress())->toBe('costa@studio.example');
    foreach ([$m->getTextBody(), strip_tags(html_entity_decode((string) $m->getHtmlBody(), ENT_QUOTES | ENT_HTML5))] as $corpo) {
        expect($corpo)->toContain('Buongiorno,')
            ->toContain('questa è una prova mandata il 30/11/2026 alle 00:20 dall\'indirizzo segreteria@studio.example.')
            ->toContain('Se la stai leggendo, le email dello studio partono da qui.')
            ->toContain('Se rispondi, la risposta arriva a costa@studio.example.')
            ->toContain('Cordiali saluti, Studio Costa');
    }
    expect(MailLog::where('recipient', 'prova@casella.example')->sole()->subject)->toBe('Studio Costa — Prova della posta del 30/11/2026');
});

it('senza i dati dello studio: il nome di serie, nessun «Rispondi a» e nessuna riga sulle risposte', function () {
    pdpStudio(null, null);

    pdpProva($this)->assertOk();

    $m = pdpMandata();
    expect($m->getSubject())->toBe('KondoManager — Prova della posta del 30/11/2026')
        ->and($m->getReplyTo())->toBe([])
        ->and($m->getTextBody())->toContain('Cordiali saluti, KondoManager')
        ->not->toContain('Se rispondi');
});

it('la prova non riuscita va nel registro con lo stesso oggetto', function () {
    pdpStudio('Studio Costa', null);
    Notification::shouldReceive('route')->andThrow(new RuntimeException('connessione rifiutata'));

    pdpProva($this)->assertJsonPath('success', false);

    $riga = MailLog::where('recipient', 'prova@casella.example')->sole();
    expect($riga->status)->toBe('failed')
        ->and($riga->subject)->toBe('Studio Costa — Prova della posta del 30/11/2026');
});
