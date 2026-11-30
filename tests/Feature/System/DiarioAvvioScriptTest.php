<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * `docker/production/diario-avvio.php` (Coda 625): scrive il diario dell'avvio senza avviare il programma. Qui si prova quello
 * che l'entrypoint non mostra: gli ultimi dieci avvii, un file rotto o un collegamento al suo posto, e i segreti tolti dalle
 * righe d'errore.
 */

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

function dasScrivi(string $radice, array $argomenti, string $uscita = '', array $ambiente = []): Process
{
    $processo = new Process([PHP_BINARY, base_path('docker/production/diario-avvio.php'), ...$argomenti], null, $ambiente + ['KM_RADICE' => $radice]);
    $processo->setInput($uscita);
    $processo->mustRun();

    return $processo;
}

function dasDiario(string $radice): array
{
    return json_decode(File::get($radice.'/storage/logs/avvio.json'), true, flags: JSON_THROW_ON_ERROR);
}

beforeEach(fn () => $this->radice = sys_get_temp_dir().'/km-diario-'.uniqid());
afterEach(fn () => File::deleteDirectory($this->radice));

it('tiene gli ultimi dieci avvii, dal più vecchio al più nuovo', function () {
    foreach (range(1, 12) as $n) {
        dasScrivi($this->radice, ['nuovo']);
        dasScrivi($this->radice, ['inizio', "passo {$n}"]);
    }

    $avvii = dasDiario($this->radice)['avvii'];
    expect($avvii)->toHaveCount(10)
        ->and($avvii[0]['passi'][0]['nome'])->toBe('passo 3')
        ->and($avvii[9]['passi'][0]['nome'])->toBe('passo 12')
        ->and($avvii[9]['versione'])->toBe(config('app.version'))
        ->and($avvii[9]['passi'][0]['fine'])->toBeNull();
});

it('toglie dalle righe d\'errore i segreti dell\'ambiente e le stringhe password=, e tiene le ultime trenta', function () {
    $segreti = [
        'DB_PASSWORD' => 'Dbpass-123', 'APP_KEY' => 'base64:Q2hpYXZlU2VncmV0YQ==', 'INSTALL_ADMIN_PASSWORD' => 'Admin-pass-99',
        'MAIL_PASSWORD' => 'posta-segreta', 'AWS_SECRET_ACCESS_KEY' => 'aws-segreta', 'KM_FLEET_TOKEN' => 'gettone-segreto',
    ];
    $uscita = implode("\n", array_map(fn ($n) => "riga {$n}", range(1, 40)))."\n"
        .implode(' ', array_values($segreti))."\nmysql://x?password=altra-in-chiaro&x=1\n";

    dasScrivi($this->radice, ['nuovo']);
    dasScrivi($this->radice, ['inizio', 'Cache']);
    dasScrivi($this->radice, ['fallito', 'Cache', '255'], $uscita, $segreti);

    $avvio = dasDiario($this->radice)['avvii'][0];
    $righe = $avvio['passi'][0]['uscita'];
    expect($righe)->toHaveCount(30)
        ->and($righe[0])->toBe('riga 13')
        ->and(implode("\n", $righe))->toContain('password=***')->not->toContain('altra-in-chiaro')
        ->and($avvio['passi'][0]['codice'])->toBe(255)
        ->and($avvio['esito'])->toBe('fallito');
    foreach ($segreti as $valore) {
        expect(File::get($this->radice.'/storage/logs/avvio.json'))->not->toContain($valore);
    }
});

it('riparte da zero su un file rotto, e non scrive attraverso un collegamento', function () {
    File::ensureDirectoryExists($this->radice.'/storage/logs');
    File::put($this->radice.'/bersaglio', 'da non toccare');
    symlink($this->radice.'/bersaglio', $this->radice.'/storage/logs/avvio.json');

    dasScrivi($this->radice, ['nuovo']);

    expect(File::get($this->radice.'/bersaglio'))->toBe('da non toccare')
        ->and(is_link($this->radice.'/storage/logs/avvio.json'))->toBeFalse()
        ->and(dasDiario($this->radice)['avvii'])->toHaveCount(1);

    File::put($this->radice.'/storage/logs/avvio.json', '{rotto');
    dasScrivi($this->radice, ['inizio', 'Cartelle']);

    expect(dasDiario($this->radice)['avvii'][0]['passi'][0]['nome'])->toBe('Cartelle');
});

it('«Processi» chiude l\'avvio come riuscito', function () {
    dasScrivi($this->radice, ['nuovo']);
    dasScrivi($this->radice, ['processi', 'Processi']);

    $avvio = dasDiario($this->radice)['avvii'][0];
    expect($avvio['esito'])->toBe('riuscito')->and($avvio['fine'])->not->toBeNull()
        ->and($avvio['passi'][0]['nome'])->toBe('Processi');
});
