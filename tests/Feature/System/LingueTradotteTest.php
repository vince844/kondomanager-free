<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Code 397 (1)(3)(5), 820 (2)(3) e 518 — le frasi che escono nella lingua delle impostazioni sono tradotte, le due frasi dell'approvazione di un
 * evento ci sono in tutte le lingue, e i testi brevi dicono le cose come stanno.
 */

use App\Livewire\Installer\MailSettings;
use Livewire\Livewire;

/** Le frasi di un file di lingua, con la chiave intera («security_alert.greeting»). */
function lingueFrasi(string $lingua, string $file): array
{
    $piatto = function (array $a, string $prefisso = '') use (&$piatto): array {
        $esito = [];
        foreach ($a as $k => $v) {
            $esito += is_array($v) ? $piatto($v, "{$prefisso}{$k}.") : ["{$prefisso}{$k}" => $v];
        }

        return $esito;
    };

    return $piatto(require lang_path("{$lingua}/{$file}.php"));
}

/** I segnaposto di una frase («:name»), in ordine alfabetico. */
function lingueSegnaposto(string $frase): array
{
    preg_match_all('/:[a-zA-Z_]+/', $frase, $m);
    $trovati = $m[0];
    sort($trovati);

    return $trovati;
}

it('le email e i messaggi di avviso sono tradotti in spagnolo e in portoghese, con gli stessi segnaposto dell\'inglese', function (string $lingua) {
    $inglese = lingueFrasi('en', 'notifications');
    $frasi = lingueFrasi($lingua, 'notifications');

    expect(array_keys(array_diff_key($inglese, $frasi)))->toBe([]);
    $uguali = array_keys(array_filter($frasi, fn ($v, $k) => isset($inglese[$k]) && $v === $inglese[$k] && preg_match('/[a-z]{4,}/i', $v), ARRAY_FILTER_USE_BOTH));
    expect($uguali)->toBe([]);
    $diversi = array_keys(array_filter($frasi, fn ($v, $k) => isset($inglese[$k]) && lingueSegnaposto($v) !== lingueSegnaposto($inglese[$k]), ARRAY_FILTER_USE_BOTH));
    expect($diversi)->toBe([]);
})->with(['es', 'pt']);

it('le due frasi dell\'approvazione di un evento ci sono in ogni lingua', function (string $lingua) {
    $frasi = lingueFrasi($lingua, 'eventi');

    expect($frasi['success_approve_event'] ?? '')->not->toBe('')
        ->and($frasi['error_approve_event'] ?? '')->not->toBe('');
})->with(['it', 'en', 'es', 'pt']);

it('nelle pagine d\'errore spagnole e portoghesi il collegamento per tornare indietro è tradotto', function () {
    // «Error :numero» in spagnolo è già la forma giusta: resta uguale all'inglese di proposito.
    expect(lingueFrasi('es', 'errors')['back_to_dashboard'])->toBe('Volver al panel')
        ->and(lingueFrasi('pt', 'errors')['back_to_dashboard'])->toBe('Voltar ao painel');
});

it('le impostazioni generali e la pagina delle impostazioni non hanno frasi in inglese in spagnolo e in portoghese', function (string $lingua) {
    $sorgenti = file_get_contents(resource_path('js/pages/impostazioni/impostazioniGenerali.vue')) . file_get_contents(resource_path('js/pages/impostazioni/impostazioni.vue'));
    preg_match_all('/impostazioni\.([a-z_0-9]+\.[a-z_\.0-9]+[a-z_0-9])/', $sorgenti, $m);
    $inglese = lingueFrasi('en', 'impostazioni');
    $frasi = lingueFrasi($lingua, 'impostazioni');
    $lette = array_filter(array_unique($m[1]), fn (string $k) => isset($inglese[$k]));
    expect(count($lette))->toBeGreaterThan(30);

    $uguali = array_values(array_filter($lette, fn (string $k) => ($frasi[$k] ?? null) === $inglese[$k] && preg_match('/[a-z]{4,}/i', $inglese[$k])));
    expect($uguali)->toBe([]);
})->with(['es', 'pt']);

it('«Righe per pagina» dice che il giornale, il registro e i mastrini partono da 20', function (string $lingua, string $coda) {
    expect(lingueFrasi($lingua, 'impostazioni')['dialogs.default_per_page_description'])->toEndWith($coda);
})->with([
    'it' => ['it', 'Libro giornale, registro di contabilità e mastrini partono da 20.'],
    'en' => ['en', 'The general journal, the accounting register and the ledgers start at 20.'],
    'es' => ['es', 'El libro diario, el registro de contabilidad y los mayores empiezan en 20.'],
    'pt' => ['pt', 'O diário, o registo de contabilidade e os razões começam em 20.'],
]);

it('la prova della posta all\'installazione dice che il server ha accettato, non che l\'email è arrivata', function (string $lingua, string $frase) {
    app()->setLocale($lingua);
    config(['mail.mailers.array' => ['transport' => 'array']]);

    Livewire::test(MailSettings::class)
        ->set('mailMailer', 'array')->set('mailHost', '127.0.0.1')->set('mailPort', '587')->set('mailUsername', 'utente')->set('mailPassword', 'segreta')
        ->set('mailFromAddress', 'studio@esempio.it')->set('mailFromName', 'Studio')->set('testEmailRecipient', 'io@studio.it')
        ->call('sendTestEmail')
        ->assertSet('testStatus', 'success')
        ->assertSet('testMessage', $frase);
})->with([
    'it' => ['it', 'Il server di posta ha accettato l\'email di prova per io@studio.it: controlla che sia arrivata.'],
    'en' => ['en', 'The mail server accepted the test email for io@studio.it: check that it has arrived.'],
]);
