<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * I riquadri che un utente ha chiuso in un condominio, oggi il solo «Crediti da riallineare» in sola lettura degli incassi.
 *
 * Una riga per utente, condominio e riquadro. `impronta` è la fotografia delle voci che il riquadro mostrava quando è stato chiuso: se le voci
 * cambiano non combacia più, e il riquadro torna aperto. La riga se ne va con l'utente o con il condominio.
 *
 * Rieseguibile: su MySQL la tabella, le colonne, l'indice e le chiavi esterne sono statement distinti e il DDL non è transazionale, quindi una guardia
 * per ognuno. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const TABELLA = 'riquadri_chiusi';

    private const INDICE = 'riquadri_chiusi_utente_condominio_riquadro_unique';

    /** Colonna => tabella di arrivo. */
    private const CHIAVI = ['user_id' => 'users', 'condominio_id' => 'condomini'];

    public function up(): void
    {
        $colonne = [
            'user_id'       => fn (Blueprint $t) => $t->unsignedBigInteger('user_id'),
            'condominio_id' => fn (Blueprint $t) => $t->unsignedBigInteger('condominio_id'),
            'riquadro'      => fn (Blueprint $t) => $t->string('riquadro', 60)->comment('Quale riquadro: «crediti_da_riallineare».'),
            'impronta'      => fn (Blueprint $t) => $t->string('impronta', 64)->comment('sha256 delle voci che il riquadro mostrava quando è stato chiuso.'),
            'chiuso_il'     => fn (Blueprint $t) => $t->timestamp('chiuso_il')->nullable(),
        ];

        if (! Schema::hasTable(self::TABELLA)) {
            Schema::create(self::TABELLA, function (Blueprint $table) use ($colonne) {
                $table->id();
                foreach ($colonne as $aggiungi) {
                    $aggiungi($table);
                }
                $table->timestamps();
            });
        }

        foreach ($colonne as $colonna => $aggiungi) {
            if (! Schema::hasColumn(self::TABELLA, $colonna)) {
                Schema::table(self::TABELLA, $aggiungi);
            }
        }

        if (! Schema::hasIndex(self::TABELLA, self::INDICE)) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->unique(['user_id', 'condominio_id', 'riquadro'], self::INDICE));
        }

        foreach (self::CHIAVI as $colonna => $arrivo) {
            if (Schema::hasTable($arrivo) && ! $this->foreignKeyEsiste(self::TABELLA, $colonna)) {
                Schema::table(self::TABELLA, fn (Blueprint $table) => $table->foreign($colonna, self::TABELLA . "_{$colonna}_foreign")
                    ->references('id')->on($arrivo)->cascadeOnDelete());
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABELLA);
    }

    /** Esiste una chiave esterna su questa colonna? Su SQLite si legge `PRAGMA foreign_key_list`. */
    private function foreignKeyEsiste(string $tabella, string $colonna): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            foreach (DB::select("PRAGMA foreign_key_list({$tabella})") as $fk) {
                if (($fk->from ?? null) === $colonna) {
                    return true;
                }
            }

            return false;
        }

        return DB::selectOne('
            SELECT COUNT(*) AS n
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE table_schema = DATABASE()
              AND table_name = ?
              AND column_name = ?
              AND referenced_table_name IS NOT NULL
        ', [$tabella, $colonna])->n > 0;
    }
};
