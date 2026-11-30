<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A chi va il versamento senza persona con il giorno, quando quel giorno l'unità ha titolari con ruoli diversi (usufruttuario e nudo proprietario).
 *
 * `a_chi` nullo: a chi paga la voce (la scelta di serie); `quote`: metà per uno, per le quote di quel giorno. `nota`: il perché, facoltativo; si vede
 * sulla riga e nel registro delle modifiche.
 *
 * Non riempie le righe già salvate: restano nulle, cioè a chi paga la voce. Rieseguibile: una guardia sulla tabella e una per colonna. Nel dataset di
 * `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contributi_versati')) {
            return;
        }

        if (! Schema::hasColumn('contributi_versati', 'a_chi')) {
            Schema::table('contributi_versati', function (Blueprint $table) {
                $table->string('a_chi', 20)->nullable()
                    ->comment('Senza persona, con il giorno e titolari di ruoli diversi: nullo a chi paga la voce, «quote» per le quote di quel giorno.');
            });
        }

        if (! Schema::hasColumn('contributi_versati', 'nota')) {
            Schema::table('contributi_versati', function (Blueprint $table) {
                $table->string('nota', 255)->nullable()->comment('Il perché della scelta di a chi va, facoltativo: sulla riga e nel registro delle modifiche.');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('contributi_versati')) {
            return;
        }
        foreach (['nota', 'a_chi'] as $colonna) {
            if (Schema::hasColumn('contributi_versati', $colonna)) {
                Schema::table('contributi_versati', function (Blueprint $table) use ($colonna) {
                    $table->dropColumn($colonna);
                });
            }
        }
    }
};
