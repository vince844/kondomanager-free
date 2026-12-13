<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `scritture_contabili.acconto_anno_dopo`: l'acconto versato per le rate dell'esercizio dopo (1.13.0-beta.3, tappa 7, decisioni 1351 (2) e 1352 (2)).
 *
 * Il caso: il 12/12/2026 Rossi versa € 120,00 «per la rata di gennaio 2027». Con le rate del 2026 ancora da pagare, quell'acconto non va scalato
 * dall'emissione di una rata del 2026: il segno sulla registrazione dice che si propone solo alle rate di un esercizio dopo quello in cui è stato scritto.
 * Gli acconti di prima non hanno il segno (falso di serie) e si comportano come sempre. Lo storno lo legge dalla registrazione che stornano.
 *
 * Rieseguibile: una guardia sulla colonna, nessun dato riscritto.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scritture_contabili')) {
            return;
        }
        if (! Schema::hasColumn('scritture_contabili', 'acconto_anno_dopo')) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->boolean('acconto_anno_dopo')->default(false)
                ->comment("L'acconto versato per le rate dell'esercizio dopo: lo scalo lo propone solo alle emissioni di un esercizio seguente."));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('scritture_contabili') && Schema::hasColumn('scritture_contabili', 'acconto_anno_dopo')) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->dropColumn('acconto_anno_dopo'));
        }
    }
};
