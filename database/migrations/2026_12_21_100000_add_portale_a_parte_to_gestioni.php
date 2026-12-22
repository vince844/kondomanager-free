<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Si paga a parte» (1.13.0-beta.6, Coda 1054, decisione 1611 (3)): due colonne in `gestioni`.
 *
 * - `portale_a_parte`: la gestione si paga con un bonifico suo. **Spenta di serie**: ogni gestione entra nella cifra unica del portale e si paga sul
 *   conto del palazzo («Il conto per i bonifici» delle impostazioni del condominio).
 * - `portale_conto_corrente_id`: il conto della gestione a parte. Nullo di serie: vale il conto del palazzo. Va a nullo se il conto si cancella. Che
 *   sia il conto di una cassa dello stesso condominio lo controlla il server quando si salva (`ContoCorrente` è polimorfico: anche un fornitore ha i
 *   suoi conti).
 *
 * Il caso: Via Roma ha il conto Intesa Sanpaolo per l'ordinaria e il riscaldamento, e i lavori della facciata con un conto loro alla BCC. Lo studio
 * segna «Si paga a parte» sui lavori e sceglie il conto BCC: Mario Rossi vede € 200,00 da versare entro il 31/01 (rata 1 e R3) sul conto Intesa, e a
 * parte € 250,00 entro il 15/02 (rata F2) sul conto BCC; la lettera di sollecito divide i due blocchi allo stesso modo.
 *
 * Nessun dato riscritto: dopo l'aggiornamento ogni gestione resta nella cifra unica. Rieseguibile: una guardia per ogni colonna e una per la chiave
 * esterna (su MySQL sono istruzioni distinte e il DDL non è transazionale). Nel dataset di `UpgradeMigrationsRerunTest`, con la prova interrotta dopo
 * la prima colonna.
 */
return new class extends Migration
{
    private const TABELLA = 'gestioni';

    private const CHIAVE = 'gestioni_portale_conto_corrente_id_foreign';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            return;
        }
        if (! Schema::hasColumn(self::TABELLA, 'portale_a_parte')) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->boolean('portale_a_parte')->default(false)
                ->comment('«Si paga a parte» nel portale: la gestione ha una cifra e un bonifico suoi. Spenta di serie.'));
        }
        // Su SQLite aggiungere la chiave a una tabella che c'è già vuol dire rifarla, e una tabella rifatta passa in fondo all'elenco: cancellando un
        // condominio la cascata arrivava alle gestioni prima che ai loro saldi, la cui chiave le ferma, e l'annullamento di un'importazione falliva.
        // Lì la colonna nasce con la sua chiave, e la tabella resta al suo posto.
        if (DB::getDriverName() === 'sqlite' && Schema::hasTable('conti_correnti') && ! Schema::hasColumn(self::TABELLA, 'portale_conto_corrente_id')) {
            DB::statement('alter table "' . self::TABELLA . '" add column "portale_conto_corrente_id" integer null references "conti_correnti" ("id") on delete set null');
        }
        if (! Schema::hasColumn(self::TABELLA, 'portale_conto_corrente_id')) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->unsignedBigInteger('portale_conto_corrente_id')->nullable()
                ->comment('Il conto della gestione che si paga a parte: nullo, il conto del palazzo.'));
        }
        if (Schema::hasTable('conti_correnti') && ! $this->chiaveEsiste()) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->foreign('portale_conto_corrente_id', self::CHIAVE)
                ->references('id')->on('conti_correnti')->nullOnDelete());
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            return;
        }
        if ($this->chiaveEsiste()) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->dropForeign(self::CHIAVE));
        }
        foreach (['portale_conto_corrente_id', 'portale_a_parte'] as $colonna) {
            if (Schema::hasColumn(self::TABELLA, $colonna)) {
                Schema::table(self::TABELLA, fn (Blueprint $table) => $table->dropColumn($colonna));
            }
        }
    }

    /** Esiste una chiave esterna sulla colonna del conto? */
    private function chiaveEsiste(): bool
    {
        return collect(Schema::getForeignKeys(self::TABELLA))->contains(fn (array $k) => $k['columns'] === ['portale_conto_corrente_id']);
    }
};
