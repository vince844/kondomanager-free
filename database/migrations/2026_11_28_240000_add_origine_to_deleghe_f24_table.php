<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `deleghe_f24.origine`: da dove viene la delega. `programma` (di serie) è la delega che il programma prepara e di cui registra il versamento;
 * `fuori` è la ritenuta segnata «versata fuori dal programma», con l'F24 di un altro programma o della banca: una delega già versata con le sole
 * ritenute scelte, con la scrittura del versamento o senza (`DelegaF24::ORIGINE_FUORI`). Le deleghe esistenti sono tutte del programma, ed è
 * vero: il valore di serie le descrive com'erano.
 *
 * Rieseguibile: la guardia sulla colonna. Nessun indice e nessuna chiave esterna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('deleghe_f24')) {
            return;
        }
        if (! Schema::hasColumn('deleghe_f24', 'origine')) {
            Schema::table('deleghe_f24', fn (Blueprint $t) => $t->string('origine', 20)->default('programma')->after('stato')
                ->comment('programma: preparata e versata dal programma; fuori: versata con un F24 fatto fuori dal programma.'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('deleghe_f24') && Schema::hasColumn('deleghe_f24', 'origine')) {
            Schema::table('deleghe_f24', fn (Blueprint $t) => $t->dropColumn('origine'));
        }
    }
};
