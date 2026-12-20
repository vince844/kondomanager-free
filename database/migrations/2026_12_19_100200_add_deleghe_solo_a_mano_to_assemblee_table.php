<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Come si firmano» le deleghe dal portale (1.13.0-beta.5, tappa 15, decisione 1541): `assemblee.deleghe_solo_a_mano`, spenta di serie. Spenta, il
 * condòmino sceglie se firmare con il suo accesso o a mano; accesa, lo studio accetta dal portale solo la delega firmata a mano e caricata.
 *
 * Il caso: lo studio di Via Roma preferisce la firma autografa e accende «Solo firmate a mano» il 05/01; da quel momento Cecilia scarica la delega, la
 * firma e ne carica la foto. Le assemblee di prima restano come sono: nessun dato riscritto.
 *
 * Rieseguibile: una guardia sulla colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('assemblee', 'deleghe_solo_a_mano')) {
            Schema::table('assemblee', fn (Blueprint $table) => $table->boolean('deleghe_solo_a_mano')->default(false)
                ->comment('Deleghe dal portale solo firmate a mano (caricate dal condòmino); spenta di serie: si firma anche con l\'accesso.'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('assemblee', 'deleghe_solo_a_mano')) {
            Schema::table('assemblee', fn (Blueprint $table) => $table->dropColumn('deleghe_solo_a_mano'));
        }
    }
};
