<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La sezione «Il portale dei condòmini» della scheda «Impostazioni» del condominio (1.13.0-beta.5, tappa 13, decisione 1505): due colonne in
 * `impostazioni_condominio`.
 *
 * - `portale_mostra_situazione`: «I condòmini vedono la loro posizione». **Spento di serie**: con l'interruttore spento il server non manda nessuna
 *   cifra al portale di quel condominio, in nessuna pagina.
 * - `portale_conto_corrente_id`: «Il conto per i bonifici», il conto che il condòmino vede in «Come pagare». Nullo di serie («Nessuno»): il portale
 *   non mostra nessun IBAN. Va a nullo se il conto si cancella. Che sia il conto di una cassa dello stesso condominio lo controlla il server quando
 *   si salva (`ContoCorrente` è polimorfico: anche un fornitore ha i suoi conti).
 *
 * Il caso: Via Roma ha il conto Intesa San Paolo (predefinito). Dopo l'aggiornamento il portale di Via Roma non mostra cifre e nessun IBAN; lo studio
 * accende l'interruttore e sceglie il conto, e Cecilia Angeli vede le sue rate e il conto per il bonifico.
 *
 * Nessun dato riscritto. Rieseguibile: una guardia per ogni colonna e una per la chiave esterna (su MySQL sono istruzioni distinte e il DDL non è
 * transazionale). Nel dataset di `UpgradeMigrationsRerunTest`, con la prova interrotta dopo la prima colonna.
 */
return new class extends Migration
{
    private const TABELLA = 'impostazioni_condominio';

    private const CHIAVE = 'impostazioni_condominio_portale_conto_corrente_id_foreign';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            return;
        }
        if (! Schema::hasColumn(self::TABELLA, 'portale_mostra_situazione')) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->boolean('portale_mostra_situazione')->default(false)
                ->comment('«I condòmini vedono la loro posizione»: spento di serie, nessuna cifra nel portale.'));
        }
        if (! Schema::hasColumn(self::TABELLA, 'portale_conto_corrente_id')) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->unsignedBigInteger('portale_conto_corrente_id')->nullable()
                ->comment('«Il conto per i bonifici» del portale: nullo, nessun IBAN.'));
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
        foreach (['portale_conto_corrente_id', 'portale_mostra_situazione'] as $colonna) {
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
