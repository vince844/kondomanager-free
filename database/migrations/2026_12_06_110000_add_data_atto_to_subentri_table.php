<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La data dell'atto di un passaggio (1.13.0-beta.2, decisioni 1113 e 1130): un atto datato in un esercizio approvato o bloccato cambia la titolarità solo
 * dal primo giorno dell'esercizio in corso, e `subentri.decorrenza` dice quel giorno; la data dell'atto resta qui, per chi la legge come data dell'atto
 * (la nota di solidarietà, le frasi del passaggio). Vuota per i passaggi di prima e per quelli che non si spostano: vale la decorrenza.
 *
 * Nessun dato riscritto. Rieseguibile: una guardia per la colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subentri') && ! Schema::hasColumn('subentri', 'data_atto')) {
            Schema::table('subentri', function (Blueprint $table) {
                $table->date('data_atto')->nullable()->after('decorrenza')
                    ->comment('La data dell\'atto quando la titolarità cambia dopo, dal primo giorno dell\'esercizio in corso (decisione 1113); vuota: è la decorrenza.');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('subentri') && Schema::hasColumn('subentri', 'data_atto')) {
            Schema::table('subentri', fn (Blueprint $table) => $table->dropColumn('data_atto'));
        }
    }
};
