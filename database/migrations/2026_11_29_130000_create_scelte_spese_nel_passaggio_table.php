<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Come va, dopo un passaggio, la spesa di una sola unità che l'amministratore ha dato a una persona nel piano («chi indico io»): una riga per passaggio
 * e riga di fattura.
 *
 * `scelta` è `resta` (tutta a chi esce, la scelta già proposta), `giorni` (per giorni sul tratto di chi esce), `passa` (tutta a chi entra) o `a_mano`.
 * Le due cifre in centesimi dividono la parte che chi esce aveva di quella spesa prima del passaggio: la somma è quella parte. `importo_nella_coppia`
 * è quanto della parte di chi entra è andato nella coppia del passaggio (il resto lo prende un piano ricalcolato o una rata in bozza passata). La riga
 * resta con il passaggio anche quando il passaggio si annulla (la nota non si perde): chi legge le scelte salta i passaggi annullati.
 *
 * Rieseguibile: su MySQL la tabella, le colonne, l'indice e le chiavi esterne sono statement distinti e il DDL non è transazionale, quindi una guardia
 * per ognuno. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const TABELLA = 'scelte_spese_nel_passaggio';

    private const INDICE = 'scelte_spese_nel_passaggio_subentro_riga_unique';

    /** Colonna => [tabella di arrivo, che cosa succede quando la riga di arrivo se ne va]. */
    private const CHIAVI = [
        'condominio_id'          => ['condomini', 'cascade'],
        'subentro_id'            => ['subentri', 'cascade'],
        'riga_fattura_id'        => ['righe_fattura', 'cascade'],
        'anagrafica_uscente_id'  => ['anagrafiche', 'null'],
        'anagrafica_entrante_id' => ['anagrafiche', 'null'],
        'gestione_id'            => ['gestioni', 'null'],
        'esercizio_id'           => ['esercizi', 'null'],
        'user_id'                => ['users', 'null'],
    ];

    public function up(): void
    {
        $colonne = [
            'condominio_id'          => fn (Blueprint $t) => $t->unsignedBigInteger('condominio_id'),
            'subentro_id'            => fn (Blueprint $t) => $t->unsignedBigInteger('subentro_id'),
            'riga_fattura_id'        => fn (Blueprint $t) => $t->unsignedBigInteger('riga_fattura_id'),
            'scelta'                 => fn (Blueprint $t) => $t->string('scelta', 20)->comment('resta, giorni, passa o a_mano.'),
            'anagrafica_uscente_id'  => fn (Blueprint $t) => $t->unsignedBigInteger('anagrafica_uscente_id')->nullable(),
            'anagrafica_entrante_id' => fn (Blueprint $t) => $t->unsignedBigInteger('anagrafica_entrante_id')->nullable(),
            'importo_uscente'        => fn (Blueprint $t) => $t->bigInteger('importo_uscente')->default(0)->comment('Centesimi: la parte che resta a chi esce.'),
            'importo_entrante'       => fn (Blueprint $t) => $t->bigInteger('importo_entrante')->default(0)->comment('Centesimi: la parte che va a chi entra.'),
            'giorni_uscente'         => fn (Blueprint $t) => $t->unsignedInteger('giorni_uscente')->nullable(),
            'giorni_entrante'        => fn (Blueprint $t) => $t->unsignedInteger('giorni_entrante')->nullable(),
            'importo_nella_coppia'   => fn (Blueprint $t) => $t->bigInteger('importo_nella_coppia')->default(0)->comment('Centesimi della parte di chi entra andati nella coppia.'),
            'gestione_id'            => fn (Blueprint $t) => $t->unsignedBigInteger('gestione_id')->nullable()->comment('La gestione della coppia, se c\'è.'),
            'esercizio_id'           => fn (Blueprint $t) => $t->unsignedBigInteger('esercizio_id')->nullable()->comment('L\'esercizio della coppia, se c\'è.'),
            'nota'                   => fn (Blueprint $t) => $t->text('nota')->nullable(),
            'user_id'                => fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable(),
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
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->unique(['subentro_id', 'riga_fattura_id'], self::INDICE));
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
