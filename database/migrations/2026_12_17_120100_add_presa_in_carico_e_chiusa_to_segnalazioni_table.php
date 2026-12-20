<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Il giorno di «Presa in carico» e di «Chiusa» di una segnalazione (1.13.0-beta.5, decisione 1488): due colonne nulle, scritte dal modello quando lo
 * stato cambia (`Segnalazione::booted`, `saving`), da ogni strada che lo cambia: la modifica, le azioni veloci della scheda, le azioni in blocco,
 * l'assegnazione che porta «in lavorazione», il ripristino dal registro. Il portale le legge in «Com'è andata».
 *
 * Il caso: la 66 «Ascensore fermo» passa a «in lavorazione» il 05/11 e a «chiusa» il 21/11; la scheda del portale ha le tappe «5 nov · Presa in carico» e
 * «21 nov · Chiusa». Le segnalazioni già in lavorazione o chiuse prima di questa migrazione non hanno il giorno: la tappa non compare, e nessuna data si
 * inventa da `updated_at` o da `assegnata_il`.
 *
 * Nessun dato riscritto. Rieseguibile: una guardia per colonna (su MySQL ogni `ALTER` è un'istruzione a sé e il DDL non è transazionale). Nel dataset di
 * `UpgradeMigrationsRerunTest`, con la prova dell'interruzione dopo la prima colonna.
 */
return new class extends Migration
{
    /** Colonna => la colonna dopo cui va. */
    private const COLONNE = [
        'presa_in_carico_il' => 'assegnata_il',
        'chiusa_il' => 'presa_in_carico_il',
    ];

    public function up(): void
    {
        foreach (self::COLONNE as $colonna => $dopo) {
            if (! Schema::hasColumn('segnalazioni', $colonna)) {
                Schema::table('segnalazioni', function (Blueprint $table) use ($colonna, $dopo) {
                    $nuova = $table->dateTime($colonna)->nullable();
                    if (Schema::hasColumn('segnalazioni', $dopo)) {
                        $nuova->after($dopo);
                    }
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys(self::COLONNE)) as $colonna) {
            if (Schema::hasColumn('segnalazioni', $colonna)) {
                Schema::table('segnalazioni', fn (Blueprint $table) => $table->dropColumn($colonna));
            }
        }
    }
};
