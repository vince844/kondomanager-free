<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le assemblee nel portale dei condòmini (1.13.0-beta.5, tappa 15; decisione 684 (2) e «I gesti dello studio» del progetto del portale):
 *
 * - `nel_portale_dal`: il momento in cui lo studio ha acceso «Mostra l'assemblea ai convocati»; nulla finché è spenta, che è il valore di serie. Un'assemblea
 *   si vede nel portale solo con questa data e solo ai suoi convocati.
 * - `deleghe_dal_portale`: «Deleghe dal portale», accesa di serie; spenta, il convocato vede l'assemblea ma non dà la delega dal portale.
 *
 * Il caso: lo studio convoca l'assemblea del 20/01 di Via Roma e accende «Mostra l'assemblea ai convocati» il 05/01 alle 10:12; da quel momento Cecilia la
 * trova in «Assemblee» e può dare la delega. Le assemblee di prima restano spente: nessun dato riscritto.
 *
 * Rieseguibile: una guardia per colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('assemblee', 'nel_portale_dal')) {
            Schema::table('assemblee', fn (Blueprint $table) => $table->dateTime('nel_portale_dal')->nullable()
                ->comment('«Mostra l\'assemblea ai convocati»: da quando lo studio la mostra nel portale; nulla quando è spenta (di serie).'));
        }
        if (! Schema::hasColumn('assemblee', 'deleghe_dal_portale')) {
            Schema::table('assemblee', fn (Blueprint $table) => $table->boolean('deleghe_dal_portale')->default(true)
                ->comment('«Deleghe dal portale»: il convocato può dare la delega dal portale; accesa di serie.'));
        }
    }

    public function down(): void
    {
        foreach (['deleghe_dal_portale', 'nel_portale_dal'] as $colonna) {
            if (Schema::hasColumn('assemblee', $colonna)) {
                Schema::table('assemblee', fn (Blueprint $table) => $table->dropColumn($colonna));
            }
        }
    }
};
