<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `righe_scritture.voce_assegnata_il` e `voce_assegnata_da`: la riga del giornale che ha preso la voce dalla pagina delle commissioni e degli storni senza
 * voce (`CommissioniSenzaVoce`), quando e da chi. La pagina le elenca in «Assegnate da qui», dove la voce si cambia o si toglie. Prima la traccia era
 * solo una frase nella nota della riga, che si modifica e si perde. `nullOnDelete`: l'utente cancellato lascia la data.
 *
 * I DATI GIÀ SCRITTI: le righe con la frase «Voce assegnata il gg/mm/aaaa» nella nota, che hanno ancora una voce, prendono quel giorno (l'ultima frase,
 * se ce n'è più di una); chi l'ha assegnata resta vuoto (la nota tiene il nome). Le righe assegnate e poi riscritte senza la nota (la modifica del
 * pagamento delle versioni di prima) non si ritrovano. Solo le righe senza la data: rieseguita, non tocca quelle già scritte, né quelle a cui la voce è
 * stata tolta (non hanno più la voce).
 *
 * Rieseguibile: una guardia per ogni colonna, una per l'indice e una per la chiave esterna (su MySQL sono istruzioni distinte, e il DDL non è
 * transazionale), e il riempimento solo dove la data è vuota.
 */
return new class extends Migration
{
    private const INDICE = 'righe_scritture_voce_assegnata_da_index';

    private const CHIAVE = 'righe_scritture_voce_assegnata_da_foreign';

    public function up(): void
    {
        if (! Schema::hasTable('righe_scritture') || ! Schema::hasTable('users')) {
            return;
        }
        if (! Schema::hasColumn('righe_scritture', 'voce_assegnata_il')) {
            Schema::table('righe_scritture', fn (Blueprint $t) => $t->timestamp('voce_assegnata_il')->nullable()
                ->comment('Quando la riga ha preso la voce dalla pagina delle commissioni e degli storni senza voce.'));
        }
        if (! Schema::hasColumn('righe_scritture', 'voce_assegnata_da')) {
            Schema::table('righe_scritture', fn (Blueprint $t) => $t->unsignedBigInteger('voce_assegnata_da')->nullable()
                ->comment('Chi ha dato la voce alla riga dalla pagina delle commissioni e degli storni senza voce.'));
        }
        if (! Schema::hasIndex('righe_scritture', self::INDICE)) {
            Schema::table('righe_scritture', fn (Blueprint $t) => $t->index('voce_assegnata_da', self::INDICE));
        }
        if (! $this->chiaveEsiste('righe_scritture', 'voce_assegnata_da')) {
            Schema::table('righe_scritture', fn (Blueprint $t) => $t->foreign('voce_assegnata_da', self::CHIAVE)->references('id')->on('users')->nullOnDelete());
        }

        $this->riempi();
    }

    public function down(): void
    {
        if (! Schema::hasTable('righe_scritture')) {
            return;
        }
        if ($this->chiaveEsiste('righe_scritture', 'voce_assegnata_da')) {
            Schema::table('righe_scritture', fn (Blueprint $t) => DB::getDriverName() === 'mysql' ? $t->dropForeign(self::CHIAVE) : $t->dropForeign(['voce_assegnata_da']));
        }
        if (Schema::hasIndex('righe_scritture', self::INDICE)) {
            Schema::table('righe_scritture', fn (Blueprint $t) => $t->dropIndex(self::INDICE));
        }
        if (Schema::hasColumn('righe_scritture', 'voce_assegnata_da')) {
            Schema::table('righe_scritture', fn (Blueprint $t) => $t->dropColumn('voce_assegnata_da'));
        }
        if (Schema::hasColumn('righe_scritture', 'voce_assegnata_il')) {
            Schema::table('righe_scritture', fn (Blueprint $t) => $t->dropColumn('voce_assegnata_il'));
        }
    }

    /** Il giorno dell'ultima frase «Voce assegnata il gg/mm/aaaa» della nota, sulle righe che hanno ancora una voce e non hanno la data. */
    private function riempi(): void
    {
        DB::table('righe_scritture')
            ->whereNull('voce_assegnata_il')
            ->whereNotNull('voce_spesa_id')
            ->where('note', 'like', '%Voce assegnata il %')
            ->orderBy('id')
            ->select(['id', 'note'])
            ->chunkById(500, function ($righe) {
                foreach ($righe as $r) {
                    if (! preg_match_all('/Voce assegnata il (\d{2})\/(\d{2})\/(\d{4})/u', (string) $r->note, $m, PREG_SET_ORDER)) {
                        continue;
                    }
                    [, $g, $mese, $anno] = end($m);
                    if (! checkdate((int) $mese, (int) $g, (int) $anno)) {
                        continue;
                    }
                    DB::table('righe_scritture')->where('id', $r->id)->whereNull('voce_assegnata_il')
                        ->update(['voce_assegnata_il' => sprintf('%04d-%02d-%02d 00:00:00', $anno, $mese, $g)]);
                }
            });
    }

    /** Esiste una chiave esterna su questa colonna? Su SQLite si legge `PRAGMA foreign_key_list`. */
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
