<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Due scelte dello studio nella sezione «Il portale dei condòmini» delle impostazioni del condominio (1.13.0-beta.6, Coda 1054): due colonne in
 * `impostazioni_condominio`, **accese di serie**, così chi aggiorna trova il portale come prima.
 *
 * - `portale_usa_credito` (decisione 1614): «I condòmini possono usare il loro credito». Acceso, la cifra da versare ha già tolto il credito di ogni
 *   gestione e, quando il credito paga tutto, il condòmino chiede allo studio di usarlo. Spento, la cifra resta intera e il credito si vede a parte:
 *   come usarlo lo decide lo studio, secondo quello che decide l'assemblea.
 * - `portale_segnalazioni` (decisione 1615): «I condòmini possono segnalare i bonifici». Spento, il portale mostra cifre, IBAN e causale, ma nessuna
 *   richiesta parte dal portale: lo studio registra gli incassi dall'estratto conto.
 *
 * Il caso: Anna Bianchi ha € 150,00 di credito sull'ordinaria e la rata 1 da € 100,00. Con il credito acceso vede la rata pagata dal credito e chiede
 * allo studio di usarlo; spento, vede € 100,00 da versare e il credito a parte.
 *
 * Nessun dato riscritto; nessuna chiave esterna. Rieseguibile: una guardia per ogni colonna (su MySQL sono istruzioni distinte e il DDL non è
 * transazionale). Nel dataset di `UpgradeMigrationsRerunTest`, con la prova interrotta dopo la prima colonna.
 */
return new class extends Migration
{
    private const TABELLA = 'impostazioni_condominio';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            return;
        }
        if (! Schema::hasColumn(self::TABELLA, 'portale_usa_credito')) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->boolean('portale_usa_credito')->default(true)
                ->comment('«I condòmini possono usare il loro credito»: acceso di serie (decisione 1614).'));
        }
        if (! Schema::hasColumn(self::TABELLA, 'portale_segnalazioni')) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->boolean('portale_segnalazioni')->default(true)
                ->comment('«I condòmini possono segnalare i bonifici»: acceso di serie (decisione 1615).'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            return;
        }
        foreach (['portale_segnalazioni', 'portale_usa_credito'] as $colonna) {
            if (Schema::hasColumn(self::TABELLA, $colonna)) {
                Schema::table(self::TABELLA, fn (Blueprint $table) => $table->dropColumn($colonna));
            }
        }
    }
};
