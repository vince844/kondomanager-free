<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La descrizione di un backup («prima della chiusura del 2025»): facoltativa, la scrive chi lo crea o il programma
 * quando il backup è suo (prima di un aggiornamento o di un ripristino). Coda 836.
 *
 * La stessa colonna la aggiunge al volo `SystemUpgradeController::ensureBackupsMetadataColumns()`, perché il backup
 * prima dell'aggiornamento gira prima delle migrazioni: qui è la fonte, lì la stessa guardia.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('backups', 'description')) {
            Schema::table('backups', function (Blueprint $table) {
                $colonna = $table->string('description', 200)->nullable()->after('encrypted');

                // utf8mb4 anche dove la tabella è nata `utf8` (installazioni dal file a singolo su hosting condiviso):
                // senza, un'emoji nella descrizione darebbe un errore. Solo MySQL e MariaDB hanno queste regole.
                if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $colonna->charset('utf8mb4')->collation('utf8mb4_unicode_ci');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('backups', 'description')) {
            Schema::table('backups', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
    }
};
