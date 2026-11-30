<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A chi va una spesa di una sola unità senza periodo, con la data fuori dal periodo del piano da fatture: una riga per riga di fattura.
 *
 * La scelta è della spesa, non del piano: il piano, il consuntivo per persona e il conguaglio la leggono tutti da qui, e danno lo stesso numero.
 * `scelta` è `giorni_del_piano` (la divisione sui giorni del periodo, quella già proposta), `giorno_della_fattura` (chi era titolare quel giorno) o
 * `persona` (chi indica l'amministratore, in `anagrafica_id`). `piano_rate_id` è il piano da cui è stata scelta. La riga se ne va con la riga di fattura.
 *
 * Rieseguibile: su MySQL la tabella, le colonne, l'indice e le chiavi esterne sono statement distinti e il DDL non è transazionale, quindi una guardia
 * per ognuno. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const TABELLA = 'scelte_spese_senza_periodo';

    private const INDICE = 'scelte_spese_senza_periodo_riga_fattura_id_unique';

    /** Colonna => [tabella di arrivo, che cosa succede quando la riga di arrivo se ne va]. */
    private const CHIAVI = [
        'riga_fattura_id' => ['righe_fattura', 'cascade'],
        'anagrafica_id'   => ['anagrafiche', 'null'],
        'piano_rate_id'   => ['piani_rate', 'null'],
        'user_id'         => ['users', 'null'],
        'condominio_id'   => ['condomini', 'cascade'],
    ];

    public function up(): void
    {
        $colonne = [
            'riga_fattura_id' => fn (Blueprint $t) => $t->unsignedBigInteger('riga_fattura_id'),
            'condominio_id'   => fn (Blueprint $t) => $t->unsignedBigInteger('condominio_id'),
            'scelta'          => fn (Blueprint $t) => $t->string('scelta', 30)->comment('giorni_del_piano, giorno_della_fattura o persona.'),
            'anagrafica_id'   => fn (Blueprint $t) => $t->unsignedBigInteger('anagrafica_id')->nullable()->comment('Con «persona»: chi la paga.'),
            'piano_rate_id'   => fn (Blueprint $t) => $t->unsignedBigInteger('piano_rate_id')->nullable()->comment('Il piano da cui è stata scelta.'),
            'user_id'         => fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable(),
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
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->unique('riga_fattura_id', self::INDICE));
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
