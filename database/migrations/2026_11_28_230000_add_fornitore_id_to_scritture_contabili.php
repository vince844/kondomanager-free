<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `scritture_contabili.fornitore_id`: il fornitore di una regolazione immediata, scritto sulla registrazione (e ricopiato dal suo storno). Prima il
 * fornitore si ricordava solo attraverso il suo primo rappresentante, scritto sulla riga del costo: senza rappresentanti si perdeva, e cancellata la
 * persona dalla rubrica il registro perdeva la ditta. `restrictOnDelete`: un fornitore con regolazioni non si elimina.
 *
 * I DATI GIÀ SCRITTI: le regolazioni e i loro storni prendono il fornitore che il registro di contabilità mostra già oggi, con la stessa lettura
 * (`RegistroContabilitaService::controparteSql()`): le persone delle righe della registrazione sono rappresentanti di un fornitore solo. Se sono di due
 * fornitori, o di nessuno, la registrazione resta senza, e il registro mostra quello che mostrava. Solo le registrazioni senza fornitore: rieseguita,
 * non tocca quelle già scritte.
 *
 * Rieseguibile: una guardia per la colonna, una per l'indice e una per la chiave esterna (su MySQL sono istruzioni distinte, e il DDL non è
 * transazionale), e il riempimento solo dove la colonna è vuota.
 */
return new class extends Migration
{
    private const INDICE = 'scritture_contabili_fornitore_id_index';

    private const CHIAVE = 'scritture_contabili_fornitore_id_foreign';

    private const TIPI = ['regolazione_immediata', 'storno_regolazione_immediata'];

    public function up(): void
    {
        if (! Schema::hasTable('scritture_contabili') || ! Schema::hasTable('fornitori')) {
            return;
        }
        if (! Schema::hasColumn('scritture_contabili', 'fornitore_id')) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->unsignedBigInteger('fornitore_id')->nullable()->after('scrittura_padre_id')
                ->comment('Il fornitore di una regolazione immediata e del suo storno, scritto sulla registrazione.'));
        }
        if (! Schema::hasIndex('scritture_contabili', self::INDICE)) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->index('fornitore_id', self::INDICE));
        }
        if (! $this->chiaveEsiste('scritture_contabili', 'fornitore_id')) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->foreign('fornitore_id', self::CHIAVE)->references('id')->on('fornitori')->restrictOnDelete());
        }

        $this->riempi();
    }

    public function down(): void
    {
        if (! Schema::hasTable('scritture_contabili')) {
            return;
        }
        if ($this->chiaveEsiste('scritture_contabili', 'fornitore_id')) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => DB::getDriverName() === 'mysql' ? $t->dropForeign(self::CHIAVE) : $t->dropForeign(['fornitore_id']));
        }
        if (Schema::hasIndex('scritture_contabili', self::INDICE)) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->dropIndex(self::INDICE));
        }
        if (Schema::hasColumn('scritture_contabili', 'fornitore_id')) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->dropColumn('fornitore_id'));
        }
    }

    /** Il fornitore che il registro mostra oggi: le persone delle righe sono rappresentanti di un fornitore solo. */
    private function riempi(): void
    {
        if (! Schema::hasTable('righe_scritture') || ! Schema::hasTable('anagrafica_fornitore')) {
            return;
        }
        $trovati = DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('anagrafica_fornitore as af', 'af.anagrafica_id', '=', 'rs.anagrafica_id')
            ->join('fornitori as f', 'f.id', '=', 'af.fornitore_id')
            ->whereIn('sc.tipo_movimento', self::TIPI)
            ->whereNull('sc.fornitore_id')
            ->groupBy('rs.scrittura_id')
            ->havingRaw('COUNT(DISTINCT f.id) = 1')
            ->selectRaw('rs.scrittura_id as scrittura_id, MIN(f.id) as fornitore_id')
            ->get();

        foreach ($trovati as $t) {
            DB::table('scritture_contabili')->where('id', $t->scrittura_id)->whereNull('fornitore_id')->update(['fornitore_id' => (int) $t->fornitore_id]);
        }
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
