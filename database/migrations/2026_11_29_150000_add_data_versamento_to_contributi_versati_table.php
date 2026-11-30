<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Il giorno del versamento nel «già versato» di una voce, facoltativo.
 *
 * Un versamento senza persona con il giorno va a chi era titolare di diritto reale quel giorno (con più titolari, per le loro quote); senza un
 * titolare quel giorno resta dell'unità. Senza il giorno resta dell'unità e si divide per i giorni di ciascuno, com'era.
 *
 * La migrazione aggiunge la colonna e **non riempie le righe già salvate**: restano senza giorno, e nessuna cifra cambia. Nessuna chiave esterna e nessun
 * indice: l'indice unico della pagina (unità e persona) resta quello.
 *
 * Rieseguibile: una guardia sulla tabella e una sulla colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contributi_versati')) {
            return;
        }

        if (! Schema::hasColumn('contributi_versati', 'data_versamento')) {
            Schema::table('contributi_versati', function (Blueprint $table) {
                $table->date('data_versamento')->nullable()->after('importo_cents')
                    ->comment('Il giorno del versamento, facoltativo: senza persona va a chi era titolare quel giorno. Nullo: dell\'unità, per giorni.');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contributi_versati') && Schema::hasColumn('contributi_versati', 'data_versamento')) {
            Schema::table('contributi_versati', function (Blueprint $table) {
                $table->dropColumn('data_versamento');
            });
        }
    }
};
