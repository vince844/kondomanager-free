<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La lettura iniziale delle letture di fine anno: il consumo è la lettura finale (`lettura`) meno quella iniziale (`lettura_iniziale`).
 *
 * Vuota nelle letture salvate prima, che restano come sono: senza l'iniziale la loro `lettura` vale come consumo. Nessun dato si riscrive.
 *
 * Una guardia sulla tabella e una sulla colonna: la migrazione si può rieseguire.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('letture_consuntivo') && ! Schema::hasColumn('letture_consuntivo', 'lettura_iniziale')) {
            Schema::table('letture_consuntivo', function (Blueprint $table) {
                $table->decimal('lettura_iniziale', 12, 3)->nullable();
            });
        }
    }

    /**
     * Attenzione: togliendo la colonna le letture iniziali si perdono. Le finali (`lettura`) tornano lette come consumi, quindi le percentuali del
     * consuntivo cambiano, e con loro il conguaglio.
     */
    public function down(): void
    {
        if (Schema::hasTable('letture_consuntivo') && Schema::hasColumn('letture_consuntivo', 'lettura_iniziale')) {
            Schema::table('letture_consuntivo', function (Blueprint $table) {
                $table->dropColumn('lettura_iniziale');
            });
        }
    }
};
