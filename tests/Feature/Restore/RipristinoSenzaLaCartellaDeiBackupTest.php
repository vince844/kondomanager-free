<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il ripristino dei file non scrive mai dentro `storage/app/backups`, anche quando l'archivio la porta.
 *
 * Un backup fatto su Windows prima della correzione dell'esclusione (`FileSelector::prefissiEsclusi()`) conteneva la cartella dei
 * backup: gli archivi di prima, `tmp` e la password salvata. `setCurrentFilesAside()` lascia già stare quella cartella; qui si prova
 * che anche la copia dei file estratti la salta, così l'archivio non mette la sua password o i suoi archivi sopra quelli vivi.
 *
 * ## Cosa questo file NON copre
 *
 * L'estrazione e la verifica dell'archivio (le fa `ArchiveReader`, provato a parte): qui l'archivio finto si estrae con `ZipArchive`
 * dove lo mette il ripristino, e si esegue solo il passo dei file. Tutto vive in una cartella usa-e-getta, `storage_path()` compreso.
 */

use App\Enums\RestoreStatus;
use App\Services\Backup\Support\StepBudget;
use App\Services\Restore\RestoreManager;
use App\Services\Restore\RestoreState;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->radice = sys_get_temp_dir().'/km-ripristino-backups-'.bin2hex(random_bytes(6));
    $this->app->useStoragePath($this->radice.'/storage');

    $viva = $this->radice.'/storage/app';
    File::ensureDirectoryExists($viva.'/backups');
    config()->set('filesystems.disks.backups.root', $viva.'/backups');
    config()->set('backup.disk', 'backups');
    config()->set('backup.tmp_path', $viva.'/backups/tmp');
    config()->set('backup.restore.state_file', $this->radice.'/restore-state.json');
    config()->set('backup.restore.lock_file', $this->radice.'/restore-lock');
    config()->set('backup.restore.marker_file', $this->radice.'/restore-marker');
});

afterEach(function () {
    File::deleteDirectory($this->radice);
});

test('il ripristino dei file non scrive sopra la cartella dei backup, anche se l\'archivio la contiene', function () {
    $viva = storage_path('app');
    File::ensureDirectoryExists($viva.'/documenti');
    File::put($viva.'/documenti/verbale.pdf', 'il verbale di oggi');
    File::put($viva.'/backups/.default-password', 'la password di oggi');
    File::put($viva.'/backups/km_di_oggi.zip', 'l\'archivio di oggi');

    // L'archivio finto, come lo faceva un backup su Windows: con i file dello studio, anche la cartella dei backup.
    $uuid = 'cartella-dei-backup';
    $archivio = $this->radice.'/archivio.zip';
    $zip = new ZipArchive;
    $zip->open($archivio, ZipArchive::CREATE);
    $zip->addFromString('files/storage/app/documenti/verbale.pdf', 'il verbale dell\'archivio');
    $zip->addFromString('files/storage/app/backups/.default-password', 'la password dell\'archivio');
    $zip->addFromString('files/storage/app/backups/km_di_prima.zip', 'un archivio di prima');
    $zip->addFromString('files/storage/app/backups/tmp/db/database.sql', '-- un dump a metà');
    $zip->close();
    $zip->open($archivio);
    $zip->extractTo(config('backup.tmp_path').'/restore-'.$uuid.'/extracted');
    $zip->close();

    $stato = app(RestoreState::class)->put(['uuid' => $uuid, 'phase' => RestoreStatus::RESTORING_FILES->value, 'checkpoint' => []]);
    $manager = app(RestoreManager::class);
    $stato = (new ReflectionMethod($manager, 'advanceRestoringFiles'))->invoke($manager, $stato, new StepBudget(30.0));

    expect($stato['phase'])->toBe(RestoreStatus::FINALIZING->value)
        ->and(File::get($viva.'/documenti/verbale.pdf'))->toBe('il verbale dell\'archivio')
        ->and(File::get($viva.'/backups/.default-password'))->toBe('la password di oggi')
        ->and(File::get($viva.'/backups/km_di_oggi.zip'))->toBe('l\'archivio di oggi')
        ->and(File::exists($viva.'/backups/km_di_prima.zip'))->toBeFalse()
        ->and(File::exists($viva.'/backups/tmp/db/database.sql'))->toBeFalse();
});

test('la cartella dei backup si riconosce anche con le cartelle unite da \\, come le legge Windows', function () {
    $nella = new ReflectionMethod(RestoreManager::class, 'nellaCartellaDeiBackup');

    expect($nella->invoke(null, 'backups\\.default-password', 'backups'))->toBeTrue()
        ->and($nella->invoke(null, 'backups\\tmp\\db\\database.sql', 'backups'))->toBeTrue()
        ->and($nella->invoke(null, 'backups/km_di_prima.zip', 'backups'))->toBeTrue()
        ->and($nella->invoke(null, 'documenti\\verbale.pdf', 'backups'))->toBeFalse()
        ->and($nella->invoke(null, 'backups-di-prima\\nota.txt', 'backups'))->toBeFalse();
});
