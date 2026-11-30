<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Dopo un ripristino non restano email trattenute di un altro momento: `email_ferme` segue la sorte della coda.
 *
 * La finalizzazione la svuota con `jobs` e `failed_jobs`, e l'importatore non ne scrive i dati dal backup. Dove la tabella non c'è ancora, il
 * ripristino va avanti senza.
 *
 * ## Cosa questo file NON copre
 *
 * La tabella vera e chi la riempie: qui, se manca, se ne crea una di prova con le colonne principali.
 */

use App\Services\Restore\DatabaseImporter;
use App\Services\Restore\RestoreManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function rsefTabella(): void
{
    if (! Schema::hasTable('email_ferme')) {
        Schema::create('email_ferme', function (Blueprint $t) {
            $t->id();
            $t->string('classe');
            $t->longText('payload');
        });
    }
}

/** Una riga qualsiasi, riempiendo ogni colonna obbligatoria che la tabella ha. */
function rsefRiga(): array
{
    $riga = [];
    foreach (Schema::getColumns('email_ferme') as $colonna) {
        if ($colonna['name'] === 'id' || $colonna['nullable'] || $colonna['default'] !== null) {
            continue;
        }
        $tipo = strtolower($colonna['type_name']);
        $riga[$colonna['name']] = str_contains($tipo, 'int') ? 1 : (str_contains($tipo, 'date') || str_contains($tipo, 'time') ? now() : 'x');
    }

    return $riga;
}

function rsefAzzera(): void
{
    $manager = app(RestoreManager::class);
    (new ReflectionMethod($manager, 'resetVolatileState'))->invoke($manager);
}

it('la finalizzazione di un ripristino svuota le email trattenute', function () {
    rsefTabella();
    DB::table('email_ferme')->insert(rsefRiga());

    rsefAzzera();

    expect(DB::table('email_ferme')->count())->toBe(0);
});

it('dove la tabella non c\'è la finalizzazione va avanti senza chiederla al database', function () {
    Schema::dropIfExists('email_ferme');
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);

    $istruzioni = [];
    DB::listen(function ($q) use (&$istruzioni) {
        $istruzioni[] = $q->sql;
    });

    rsefAzzera();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(array_filter($istruzioni, fn (string $sql) => preg_match('/delete from ["`]?email_ferme/i', $sql) === 1))->toBe([]);
});

it('l\'importatore non scrive le email trattenute che il backup porta', function () {
    $importatore = new DatabaseImporter;
    $salta = new ReflectionMethod($importatore, 'datiDaNonScrivere');

    expect($salta->invoke($importatore, "INSERT INTO `email_ferme` (`id`) VALUES (1)"))->toBeTrue()
        ->and($salta->invoke($importatore, "INSERT INTO `condomini` (`id`) VALUES (1)"))->toBeFalse();
});
