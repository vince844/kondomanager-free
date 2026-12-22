<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Dove, a parole» di una segnalazione (1.13.0-beta.6, Coda 1179, decisione 1601): con «Altro» scelto in «Dove» chi segnala scrive anche il posto, in poche
 * parole. Una stringa corta (sessanta caratteri, il limite lo controllano le richieste), nulla: la scrive solo chi sceglie «Altro», e le segnalazioni di
 * prima non ce l'hanno.
 *
 * Il caso: Paolo segnala «Perde il tubo della caldaia centrale», sceglie «Altro» e scrive «locale caldaia»; la riga ha `dove = altro` e
 * `dove_altro = locale caldaia`, e lo studio legge «Altro: locale caldaia».
 *
 * Nessun dato riscritto. Rieseguibile: una guardia sulla colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('segnalazioni', 'dove_altro')) {
            Schema::table('segnalazioni', fn (Blueprint $table) => $table->string('dove_altro', 60)->nullable()->after('dove')
                ->comment('Il posto scritto a parole quando «Dove» è «altro»; nullo con le altre parti e per le segnalazioni di prima.'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('segnalazioni', 'dove_altro')) {
            Schema::table('segnalazioni', fn (Blueprint $table) => $table->dropColumn('dove_altro'));
        }
    }
};
