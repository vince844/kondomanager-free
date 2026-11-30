<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Contracts\Backup\DatabaseDumperInterface;
use App\Enums\BackupStatus;
use App\Enums\Permission;
use App\Enums\RestoreStatus;
use App\Models\Backup;
use App\Models\User;
use App\Services\Backup\BackupManager;
use App\Services\Backup\BackupPasswordStore;
use App\Services\Restore\DatabaseImporter;
use App\Services\Restore\RestoreManager;
use App\Services\Restore\RestoreMode;
use App\Services\Restore\RestoreState;
use App\Services\System\SystemFinalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\FakeBackupDumper;

/**
 * Coda 836 — la descrizione di un backup: si scrive quando lo si crea, si cambia dall'elenco, entra nel manifest, i
 * backup del programma se la scrivono da sé, e un ripristino non la perde (la tabella `backups` sta nel dump senza dati:
 * dopo l'import le righe si ricreano dagli archivi sul disco, e quelli cifrati non si leggono).
 */
function ddbAdmin(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::MANAGE_GENERAL_SETTINGS->value);

    return $user;
}

/** Un backup vero del solo database (il dumper è finto), completato; opzionali la descrizione e la password. */
function ddbBackup(?string $descrizione = null, ?string $password = null): Backup
{
    $manager = app(BackupManager::class);
    $backup = $manager->start(null, ['type' => Backup::TYPE_DB_ONLY, 'description' => $descrizione, 'password' => $password]);
    for ($i = 0; $i < 10 && $backup->refresh()->isRunning(); $i++) {
        $manager->runStep($backup);
    }
    expect($backup->refresh()->status)->toBe(BackupStatus::COMPLETED);

    return $backup;
}

/** Il wipe e l'import finti: la tabella dei backup torna vuota, come dopo l'import di un dump senza i suoi dati. */
function ddbImportatore(?Closure $wipe = null, ?Closure $importStep = null): void
{
    test()->mock(DatabaseImporter::class, function ($mock) use ($wipe, $importStep) {
        $mock->shouldReceive('wipe')->andReturnUsing($wipe ?? function () {
            DB::table('backups')->delete();
        });
        $mock->shouldReceive('importStep')->andReturnUsing($importStep ?? fn () => ['done' => true, 'checkpoint' => []]);
    });
}

function ddbFinalizzazione(?Closure $finalize = null): void
{
    test()->mock(SystemFinalizer::class, fn ($mock) => $mock->shouldReceive('finalize')->andReturnUsing($finalize ?? fn () => null));
}

/** Ripristina l'archivio di un backup e lo porta fino in fondo (o a un fallimento). */
function ddbRipristina(Backup $backup, bool $backupDiSicurezza = true, ?User $user = null): array
{
    $manager = app(RestoreManager::class);
    $percorso = Storage::disk('backups')->path($backup->filename);
    $manager->start($percorso, null, ['safety_backup' => $backupDiSicurezza], $user);

    return ddbGuida($manager);
}

function ddbGuida(RestoreManager $manager): array
{
    for ($i = 0; $i < 20; $i++) {
        $stato = $manager->runStep();
        if (! RestoreStatus::from($stato['phase'])->isRunning()) {
            break;
        }
    }

    return $stato;
}

/** Le descrizioni delle righe dei backup, per nome del file. */
function ddbDescrizioni(): array
{
    return Backup::query()->whereNotNull('filename')->pluck('description', 'filename')->all();
}

beforeEach(function () {
    Storage::fake('backups');
    config([
        'filesystems.disks.backups.root' => Storage::disk('backups')->path(''),
        'backup.include' => [],
        'backup.exclude' => [],
    ]);
    app(BackupPasswordStore::class)->clear();
    $this->app->bind(DatabaseDumperInterface::class, fn () => new FakeBackupDumper);

    foreach ([Permission::MANAGE_GENERAL_SETTINGS, Permission::ACCESS_ADMIN_PANEL] as $permesso) {
        Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permesso->value, 'guard_name' => 'web']);
    }
});

afterEach(function () {
    app(RestoreState::class)->clear();
    app(RestoreMode::class)->exit();
    File::deleteDirectory(config('backup.tmp_path'));
});

test('«Crea backup» salva la descrizione senza spazi ai lati; vuota resta vuota', function () {
    $admin = ddbAdmin();

    $primo = $this->actingAs($admin)->postJson('/impostazioni/backups', ['type' => 'db_only', 'description' => '  Prima della chiusura  ']);
    $primo->assertOk()->assertJsonPath('backup.description', 'Prima della chiusura');
    Backup::query()->delete();

    $this->actingAs($admin)->postJson('/impostazioni/backups', ['type' => 'db_only', 'description' => '   '])
        ->assertOk()->assertJsonPath('backup.description', null);

    expect(Backup::query()->value('description'))->toBeNull();
});

test('«Crea backup» rifiuta una descrizione oltre 200 caratteri, in italiano', function () {
    $this->actingAs(ddbAdmin())
        ->postJson('/impostazioni/backups', ['type' => 'db_only', 'description' => str_repeat('a', 201)])
        ->assertStatus(422)
        ->assertJsonPath('errors.description.0', 'La descrizione può avere al massimo 200 caratteri.');

    expect(Backup::count())->toBe(0);
});

test('l\'elenco porta la descrizione nella riga e nella riga in corso', function () {
    Backup::create(['status' => BackupStatus::COMPLETED, 'filename' => 'uno.zip', 'description' => 'Finita']);
    Backup::create(['status' => BackupStatus::DUMPING_DATABASE, 'description' => 'In corso', 'started_at' => now()]);

    $this->actingAs(ddbAdmin())->get('/impostazioni/backups')->assertOk()->assertInertia(fn ($page) => $page
        ->where('runningBackup.description', 'In corso')
        ->where('backups.data.0.description', 'In corso')
        ->where('backups.data.1.description', 'Finita'));
});

test('la descrizione si cambia e si toglie dall\'elenco; il file non si tocca', function () {
    $admin = ddbAdmin();
    $backup = Backup::create(['status' => BackupStatus::COMPLETED, 'filename' => 'uno.zip', 'description' => 'prima della chiusura']);

    $this->actingAs($admin)->from('/impostazioni/backups')
        ->patch("/impostazioni/backups/{$backup->uuid}", ['description' => '  Prima della chiusura del 2025 '])
        ->assertRedirect('/impostazioni/backups');
    expect($backup->refresh()->description)->toBe('Prima della chiusura del 2025')
        ->and($backup->filename)->toBe('uno.zip');

    $this->actingAs($admin)->patch("/impostazioni/backups/{$backup->uuid}", ['description' => ''])->assertSessionHasNoErrors();
    expect($backup->refresh()->description)->toBeNull();

    $this->actingAs($admin)->patch("/impostazioni/backups/{$backup->uuid}", ['description' => str_repeat('a', 201)])
        ->assertSessionHasErrors(['description' => 'La descrizione può avere al massimo 200 caratteri.']);
});

test('cambiare la descrizione chiede il permesso dei backup, risponde 404 a backup spenti e 409 su un backup in corso', function () {
    $backup = Backup::create(['status' => BackupStatus::COMPLETED, 'filename' => 'uno.zip']);
    $inCorso = Backup::create(['status' => BackupStatus::DUMPING_DATABASE, 'started_at' => now()]);

    $this->actingAs(User::factory()->create())->patch("/impostazioni/backups/{$backup->uuid}", ['description' => 'x'])->assertForbidden();

    $admin = ddbAdmin();
    $this->actingAs($admin)->patch("/impostazioni/backups/{$inCorso->uuid}", ['description' => 'x'])->assertStatus(409);

    config()->set('backup.enabled', false);
    $this->actingAs($admin)->patch("/impostazioni/backups/{$backup->uuid}", ['description' => 'x'])->assertNotFound();

    expect(Backup::query()->whereNotNull('description')->count())->toBe(0);
});

test('il manifest del backup completato ha la descrizione, e il formato resta 1', function () {
    $backup = ddbBackup('Prima delle rate');

    $zip = new ZipArchive;
    $zip->open(Storage::disk('backups')->path($backup->filename));
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    $zip->close();

    expect($manifest['description'])->toBe('Prima delle rate')
        ->and($manifest['manifest_format'])->toBe(1);
});

test('il backup di sicurezza del ripristino si descrive da sé, con il giorno e l\'ora della copia', function () {
    $this->travelTo(Illuminate\Support\Carbon::parse('2025-12-28 17:04:00', 'UTC'));
    $copia = ddbBackup('Prima della chiusura del 2025');
    $this->travelBack();
    ddbImportatore();
    ddbFinalizzazione();

    $stato = ddbRipristina($copia);

    $sicurezza = Backup::query()->where('filename', '!=', $copia->filename)->sole();
    expect($stato['phase'])->toBe('completed')
        ->and($sicurezza->description)->toBe('Prima del ripristino del backup del 28/12/2025 alle 18:04');
});

test('un ripristino non perde le descrizioni: cambiate dopo il backup, di un archivio cifrato, del backup di sicurezza', function () {
    $primo = ddbBackup('Prima della chiusura');
    $secondo = ddbBackup('Dopo le rate di gennaio');
    $cifrato = ddbBackup('Prima del subentro di Rossi', 'segreta-123');
    // Cambiata dopo: il manifest ha ancora quella di prima.
    $primo->update(['description' => 'Prima della chiusura del 2025']);
    ddbImportatore();
    ddbFinalizzazione();

    $stato = ddbRipristina($secondo);

    $descrizioni = ddbDescrizioni();
    expect($stato['phase'])->toBe('completed')
        ->and($descrizioni[$primo->filename])->toBe('Prima della chiusura del 2025')
        ->and($descrizioni[$secondo->filename])->toBe('Dopo le rate di gennaio')
        ->and($descrizioni[$cifrato->filename])->toBe('Prima del subentro di Rossi')
        ->and(Backup::count())->toBe(4)
        ->and(array_values(array_filter($descrizioni, fn ($d) => str_starts_with((string) $d, 'Prima del ripristino'))))->toHaveCount(1);
});

test('una descrizione tolta dopo il backup non torna dal manifest', function () {
    $tolta = ddbBackup('Scritta per sbaglio');
    $copia = ddbBackup();
    $tolta->update(['description' => null]);
    ddbImportatore();
    ddbFinalizzazione();

    ddbRipristina($copia, false);

    expect(ddbDescrizioni()[$tolta->filename])->toBeNull();
});

test('un archivio arrivato da un\'altra installazione prende la descrizione dal suo manifest', function () {
    $daRipristinare = ddbBackup();
    $altrove = ddbBackup('Dallo studio di prima');
    $altrove->forceFill(['filename' => null])->saveQuietly(); // il file resta sul disco, la riga non lo conosce
    $nomeAltrove = collect(Storage::disk('backups')->files())->first(fn ($f) => $f !== $daRipristinare->filename && str_ends_with($f, '.zip'));
    ddbImportatore();
    ddbFinalizzazione();

    ddbRipristina($daRipristinare, false);

    expect(ddbDescrizioni()[$nomeAltrove])->toBe('Dallo studio di prima')
        ->and(ddbDescrizioni()[$daRipristinare->filename])->toBeNull();
});

test('l\'archivio di una versione di prima: la colonna torna con le migrazioni, e le descrizioni pure', function () {
    $primo = ddbBackup('Prima della chiusura');
    $secondo = ddbBackup('Dopo le rate');
    $migrazione = require database_path('migrations/2026_11_30_090000_add_description_to_backups_table.php');
    // Il dump di prima non ha la colonna; la ricrea la finalizzazione, che gira le migrazioni.
    ddbImportatore(function () {
        DB::table('backups')->delete();
        Schema::table('backups', fn ($t) => $t->dropColumn('description'));
    });
    ddbFinalizzazione(fn () => $migrazione->up());

    $stato = ddbRipristina($secondo, false);

    expect($stato['phase'])->toBe('completed')
        ->and(ddbDescrizioni()[$primo->filename])->toBe('Prima della chiusura')
        ->and(ddbDescrizioni()[$secondo->filename])->toBe('Dopo le rate');
});

test('il wipe che si ferma a metà e «Riprendi»: le descrizioni sono quelle salvate prima, non quelle della tabella vuota', function () {
    $primo = ddbBackup('Prima della chiusura', 'segreta-123');
    $secondo = ddbBackup('Dopo le rate');
    $volte = 0;
    ddbImportatore(function () use (&$volte) {
        DB::table('backups')->delete();
        if (++$volte === 1) {
            throw new RuntimeException('Il wipe si ferma qui');
        }
    });
    ddbFinalizzazione();

    $stato = ddbRipristina($secondo, false);
    expect($stato['phase'])->toBe('failed');
    $manager = app(RestoreManager::class);
    $manager->resume();
    $stato = ddbGuida($manager);

    expect($stato['phase'])->toBe('completed')
        ->and(ddbDescrizioni()[$primo->filename])->toBe('Prima della chiusura')
        ->and(ddbDescrizioni()[$secondo->filename])->toBe('Dopo le rate');
});

test('una riga rimasta nel dump di prima (dati della tabella compresi) riprende la descrizione salvata', function () {
    $copia = ddbBackup('Prima della chiusura');
    // Il dump di un backup vecchio portava le righe: dopo l'import la riga c'è, senza descrizione.
    ddbImportatore(function () use ($copia) {
        DB::table('backups')->where('filename', '!=', $copia->filename)->delete();
        DB::table('backups')->update(['description' => null]);
    });
    ddbFinalizzazione();

    ddbRipristina($copia, false);

    expect(ddbDescrizioni()[$copia->filename])->toBe('Prima della chiusura');
});
