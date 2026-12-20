<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Pubblica nel portale» del verbale registrato (1.13.0-beta.5, tappa 15; decisioni 492 (10) e 684 (1)): `assemblee_verbali.nel_portale_dal`, il momento in
 * cui lo studio l'ha pubblicato; nulla finché non lo pubblica. Con la data, i convocati che lo ricevono per legge vedono nel portale com'erano in sala e il
 * giorno del verbale. La pubblicazione non vale come trasmissione: nessun termine corre dal portale.
 *
 * Il caso: il verbale n. 2 dell'assemblea del 22/11 di Via delle Acacie, registrato il 22/11, pubblicato il 25/11 alle 09:30: da allora Mario legge nel
 * portale «Verbale registrato il 22/11» e «Tu: presente di persona».
 *
 * Nessun dato riscritto. Rieseguibile: una guardia sulla colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('assemblee_verbali', 'nel_portale_dal')) {
            Schema::table('assemblee_verbali', fn (Blueprint $table) => $table->dateTime('nel_portale_dal')->nullable()
                ->comment('«Pubblica nel portale»: da quando i convocati vedono il verbale registrato nel portale; nulla finché lo studio non lo pubblica.'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('assemblee_verbali', 'nel_portale_dal')) {
            Schema::table('assemblee_verbali', fn (Blueprint $table) => $table->dropColumn('nel_portale_dal'));
        }
    }
};
