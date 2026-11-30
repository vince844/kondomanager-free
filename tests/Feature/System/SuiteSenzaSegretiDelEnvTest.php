<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La suite non usa la posta del `.env` di chi la lancia (Coda 203).
 *
 * `phpunit.xml` fissava solo il mailer finto (`MAIL_MAILER=array`): server, utente e password SMTP del `.env` restavano nella configurazione dei
 * test, e una prova che costruisce il trasporto SMTP da sé si collegava al server vero, con le credenziali vere. Ora `phpunit.xml` li fissa
 * tutti a valori finti: al più si arriva a un server di prova sulla macchina.
 *
 * I valori si confrontano e non si stampano mai: un fallimento non deve scrivere una password o il nome di un server nel terminale o nel
 * registro di una verifica automatica. Per questo ogni confronto è un sì o no con il suo messaggio.
 *
 * Cosa NON copre: gli altri servizi di posta con la loro chiave (Postmark, Resend, SES), che nei test restano come nel `.env`, né ciò che una
 * prova scrive nella configurazione per conto suo (le prove dell'invio vero scrivono i loro valori).
 */

it('nei test la posta è quella finta di phpunit.xml, non quella del .env della macchina', function () {
    $smtp = config('mail.mailers.smtp');

    expect(config('mail.default') === 'array')->toBeTrue('Il mailer dei test non è «array».')
        ->and($smtp['url'] === null)->toBeTrue('MAIL_URL del .env passa nei test: manca in phpunit.xml.')
        ->and($smtp['scheme'] === null)->toBeTrue('MAIL_SCHEME del .env passa nei test: manca in phpunit.xml.')
        ->and($smtp['host'] === '127.0.0.1')->toBeTrue('Il server SMTP dei test non è 127.0.0.1: manca MAIL_HOST in phpunit.xml.')
        ->and((string) $smtp['port'] === '1025')->toBeTrue('La porta SMTP dei test non è la 1025: manca MAIL_PORT in phpunit.xml.')
        ->and($smtp['username'] === null)->toBeTrue('L\'utente SMTP del .env passa nei test: manca MAIL_USERNAME in phpunit.xml.')
        ->and($smtp['password'] === null)->toBeTrue('La password SMTP del .env passa nei test: manca MAIL_PASSWORD in phpunit.xml.')
        ->and(config('mail.from.address') === 'prove@example.test')->toBeTrue('Il mittente dei test viene dal .env: manca MAIL_FROM_ADDRESS in phpunit.xml.')
        ->and(config('mail.from.name') === 'KondoManager')->toBeTrue('Il nome del mittente viene dal .env: manca MAIL_FROM_NAME in phpunit.xml.');
});
