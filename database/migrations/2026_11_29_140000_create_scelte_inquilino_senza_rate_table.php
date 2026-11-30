<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Che cosa fa l'inquilino senza rate a suo nome con la sua parte a consuntivo: una riga per esercizio, gestione, unità e inquilino.
 *
 * `scelta` è `proprietario_rimborsa` (il condominio la chiede a chi ha le rate, l'inquilino gliela rimborsa), `inquilino` (la chiede all'inquilino),
 * `fra_loro` (la chiede a chi ha le rate, senza rimborso) o `due_importi` (all'inquilino `importo_inquilino`, in centesimi, il resto a chi ha le rate).
 * `nota` è il perché scritto dall'amministratore. Senza una riga vale la proposta: l'ultima scelta salvata nel condominio.
 *
 * Rieseguibile: su MySQL la tabella, le colonne, l'indice e le chiavi esterne sono statement distinti e il DDL non è transazionale, quindi una guardia
 * per ognuno. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const TABELLA = 'scelte_inquilino_senza_rate';

    private const INDICE = 'scelte_inquilino_senza_rate_riga_unique';

    /** Colonna => [tabella di arrivo, che cosa succede quando la riga di arrivo se ne va]. */
    private const CHIAVI = [
        'condominio_id' => ['condomini', 'cascade'],
        'esercizio_id'  => ['esercizi', 'cascade'],
        'gestione_id'   => ['gestioni', 'cascade'],
        'immobile_id'   => ['immobili', 'cascade'],
        'anagrafica_id' => ['anagrafiche', 'cascade'],
        'user_id'       => ['users', 'null'],
    ];

    public function up(): void
    {
        $colonne = [
            'condominio_id'     => fn (Blueprint $t) => $t->unsignedBigInteger('condominio_id'),
            'esercizio_id'      => fn (Blueprint $t) => $t->unsignedBigInteger('esercizio_id'),
            'gestione_id'       => fn (Blueprint $t) => $t->unsignedBigInteger('gestione_id'),
            'immobile_id'       => fn (Blueprint $t) => $t->unsignedBigInteger('immobile_id'),
            'anagrafica_id'     => fn (Blueprint $t) => $t->unsignedBigInteger('anagrafica_id')->comment('L\'inquilino senza rate a suo nome.'),
            'scelta'            => fn (Blueprint $t) => $t->string('scelta', 30)->comment('proprietario_rimborsa, inquilino, fra_loro o due_importi.'),
            'importo_inquilino' => fn (Blueprint $t) => $t->bigInteger('importo_inquilino')->nullable()->comment('Con due_importi: quanto chiede il condominio all\'inquilino, in centesimi.'),
            'nota'              => fn (Blueprint $t) => $t->text('nota')->nullable(),
            'user_id'           => fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable(),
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
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->unique(['esercizio_id', 'gestione_id', 'immobile_id', 'anagrafica_id'], self::INDICE));
        }

        foreach (self::CHIAVI as $colonna => [$arrivo, $quando]) {
            if (Schema::hasTable($arrivo) && ! $this->foreignKeyEsiste(self::TABELLA, $colonna)) {
                Schema::table(self::TABELLA, function (Blueprint $table) use ($colonna, $arrivo, $quando) {
                    $chiave = $table->foreign($colonna, self::TABELLA . "_{$colonna}_foreign")->references('id')->on($arrivo);
                    $quando === 'cascade' ? $chiave->cascadeOnDelete() : $chiave->nullOnDelete();
                });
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
