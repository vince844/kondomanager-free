<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La fotografia del preventivo (1.13.0-beta.2, decisione 1122): l'importo di ogni voce di spesa nell'esercizio che termina, scritto quando si apre il
 * successivo. Da lì il preventivo dell'anno nuovo cambia `conti.importo`, e l'anno terminato legge la sua voce dalla fotografia (il riepilogo per
 * competenza, lo sforo di una fattura tardiva, la copertura, il tetto). Una riga per esercizio e voce, l'importo in centesimi.
 *
 * Rieseguibile: una guardia per la tabella, l'indice unico e ogni chiave esterna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const TABELLA = 'fotografie_del_preventivo';

    private const UNICO = 'fotografie_del_preventivo_esercizio_conto_unique';

    /** Colonna => [tabella di arrivo, regola alla cancellazione]. L'esercizio la trattiene dall'eliminazione nel codice (`datiCheTrattengonoLEsercizio`). */
    private const CHIAVI = [
        'esercizio_id' => ['esercizi', 'cascade'],
        'conto_id' => ['conti', 'cascade'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            Schema::create(self::TABELLA, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('esercizio_id');
                $table->unsignedBigInteger('conto_id')->comment('La voce di spesa (`conti`).');
                $table->bigInteger('importo')->comment('L\'importo della voce in quell\'esercizio, in centesimi.');
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex(self::TABELLA, self::UNICO)) {
            Schema::table(self::TABELLA, fn (Blueprint $t) => $t->unique(['esercizio_id', 'conto_id'], self::UNICO));
        }

        foreach (self::CHIAVI as $colonna => [$arrivo, $regola]) {
            if (Schema::hasTable($arrivo) && ! $this->chiaveEsiste($colonna)) {
                Schema::table(self::TABELLA, function (Blueprint $t) use ($colonna, $arrivo, $regola) {
                    $chiave = $t->foreign($colonna, self::TABELLA . "_{$colonna}_foreign")->references('id')->on($arrivo);
                    $regola === 'cascade' ? $chiave->cascadeOnDelete() : $chiave->restrictOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABELLA);
    }

    /** Esiste una chiave esterna su questa colonna? Su SQLite si legge `PRAGMA foreign_key_list`. */
    private function chiaveEsiste(string $colonna): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            foreach (DB::select('PRAGMA foreign_key_list(' . self::TABELLA . ')') as $fk) {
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
        ', [self::TABELLA, $colonna])->n > 0;
    }
};
