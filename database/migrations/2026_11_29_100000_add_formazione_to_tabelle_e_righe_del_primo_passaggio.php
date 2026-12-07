<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La tabella «in due passaggi» (issue #75, il supercondominio amministrato al solo livello sopra): la spesa si divide prima fra gli edifici, con una riga
 * per palazzina, e poi dentro ogni edificio con la sua tabella interna. Il risultato **si scrive sulle unità**, in `quote_tabella`, come in una tabella
 * normale: il motore di riparto e chi rifà il peso per conto suo (il preventivo per l'assemblea, il già versato, i controlli del conguaglio, la sala) non
 * cambiano, perché leggono già `quote_tabella`.
 *
 * - `tabelle.formazione`: come si forma la tabella, `a_mano` (di serie, e tutte quelle che ci sono) o `due_passaggi`. Non è il `tipo`, che dice che cosa
 *   la tabella ripartisce (scale, ascensore, riscaldamento) e resta com'è.
 * - `tabelle.provvisoria`: il segno della tabella interna messa «in via provvisoria» (le parti uguali fra le unità di un edificio che non ha ancora
 *   la sua tabella). Resta se la tabella si rinomina: con lui il segno accanto all'edificio e, quando arriva la tabella vera, i piani che cambierebbero.
 * - `tabelle_primo_passaggio`: le righe del primo passaggio, una per palazzina: il valore dell'edificio e la tabella interna con cui la sua parte scende
 *   sulle unità. La tabella interna può mancare (l'amministratore dell'edificio non l'ha ancora mandata): la riga resta, e la generazione del piano si ferma.
 *
 * **Nessun riempimento** dai dati di oggi: nessuna tabella diventa in due passaggi da questa migrazione. Tolta la tabella, le sue righe vanno con lei
 * (`cascade`), come le quote; tolta la palazzina, la sua riga va con lei; tolta la tabella interna, la riga resta senza (`set null`).
 *
 * Rieseguibile: una guardia per ogni colonna, una per la tabella e una per ogni chiave esterna (su MySQL sono statement distinti, e il DDL non è
 * transazionale). Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const RIGHE = 'tabelle_primo_passaggio';

    /** colonna => [tabella di arrivo, regola alla cancellazione] */
    private const CHIAVI = [
        'tabella_id' => ['tabelle', 'cascade'],
        'palazzina_id' => ['palazzine', 'cascade'],
        'tabella_interna_id' => ['tabelle', 'set null'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('tabelle') || ! Schema::hasTable('palazzine')) {
            return;
        }

        if (! Schema::hasColumn('tabelle', 'formazione')) {
            Schema::table('tabelle', fn (Blueprint $t) => $t->string('formazione', 20)->default('a_mano')
                ->comment('Come si forma la tabella: a_mano, o due_passaggi (fra gli edifici, poi dentro ciascuno con la sua tabella interna).'));
        }

        if (! Schema::hasColumn('tabelle', 'provvisoria')) {
            Schema::table('tabelle', fn (Blueprint $t) => $t->boolean('provvisoria')->default(false)
                ->comment('Tabella interna messa in via provvisoria (parti uguali fra le unità di un edificio), finché non arriva quella vera.'));
        }

        if (! Schema::hasTable(self::RIGHE)) {
            Schema::create(self::RIGHE, function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tabella_id')->comment('La tabella in due passaggi di cui questa è una riga.');
                $t->unsignedBigInteger('palazzina_id')->comment('L\'edificio.');
                $t->unsignedBigInteger('tabella_interna_id')->nullable()->comment('La tabella con cui la parte dell\'edificio scende sulle unità; vuota finché manca.');
                $t->decimal('valore', 12, 5)->nullable()->comment('Il valore dell\'edificio nel primo passaggio.');
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['tabella_id', 'palazzina_id'], 'tabelle_primo_passaggio_tabella_palazzina_unique');
                $t->index('tabella_interna_id', 'tabelle_primo_passaggio_tabella_interna_index');
            });
        }

        foreach (self::CHIAVI as $colonna => [$arrivo, $regola]) {
            if (! $this->chiaveEsiste(self::RIGHE, $colonna)) {
                Schema::table(self::RIGHE, function (Blueprint $t) use ($colonna, $arrivo, $regola) {
                    $chiave = $t->foreign($colonna, self::RIGHE . "_{$colonna}_foreign")->references('id')->on($arrivo);
                    $regola === 'cascade' ? $chiave->cascadeOnDelete() : $chiave->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(self::RIGHE);

        foreach (['provvisoria', 'formazione'] as $colonna) {
            if (Schema::hasTable('tabelle') && Schema::hasColumn('tabelle', $colonna)) {
                Schema::table('tabelle', fn (Blueprint $t) => $t->dropColumn($colonna));
            }
        }
    }

    private function chiaveEsiste(string $tabella, string $colonna): bool
    {
        if (! Schema::hasColumn($tabella, $colonna)) {
            return false;
        }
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
