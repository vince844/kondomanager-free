<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Dove» di una segnalazione (1.13.0-beta.5, decisione 700 (2)): la parte del palazzo, scelta dal condòmino nella finestra «Nuova segnalazione» del
 * portale. Una stringa corta, nulla: le segnalazioni di prima e quelle dello studio non ce l'hanno. I valori dell'elenco fisso (`ingresso`, `scale`,
 * `ascensore`, `cortile`, `tetto_facciata`, `box_cantine`, `casa_mia`, `altro`) li controlla la richiesta (`MandaSegnalazioneDalPortaleRequest`), non il
 * database: un valore nuovo dell'elenco non chiede una migrazione.
 *
 * Il caso: Lucia segnala «Il portone non chiude» e sceglie «Ingresso»; la riga ha `dove = ingresso`, e il portale scrive «Ingresso» sotto il titolo.
 *
 * Nessun dato riscritto. Rieseguibile: una guardia sulla colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('segnalazioni', 'dove')) {
            Schema::table('segnalazioni', fn (Blueprint $table) => $table->string('dove', 30)->nullable()->after('description')
                ->comment('La parte del palazzo scelta dal condòmino nel portale; nulla per le segnalazioni di prima e dello studio.'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('segnalazioni', 'dove')) {
            Schema::table('segnalazioni', fn (Blueprint $table) => $table->dropColumn('dove'));
        }
    }
};
