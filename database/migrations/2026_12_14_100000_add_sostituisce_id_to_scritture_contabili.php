<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `scritture_contabili.sostituisce_id`: l'incasso che questo incasso sostituisce, quando «Rimetti in ordine» annulla un versamento e lo registra di nuovo
 * con la stessa data e la stessa cifra su un'altra rata (1.13.0-beta.4, Coda 1092, decisione 1380 (3)).
 *
 * Il caso: il versamento di Rossi del 25/01/2027 (INC-2027-0012) era sulla rata 10; registrato il suo versamento del 20/12/2026, «Rimetti in ordine»
 * annulla il 25/01 e lo registra di nuovo sulla rata 11 (INC-2027-0031). La ricevuta nuova dice «Sostituisce la ricevuta INC-2027-0012 del 25/01/2027:
 * è cambiata solo la rata pagata», e quella vecchia non va fra le «annullate da comunicare». Gli incassi di prima non hanno il legame (nullo).
 *
 * Rieseguibile: guardie separate per la colonna, l'indice e la chiave esterna (su MySQL sono istruzioni distinte e il DDL non è transazionale).
 */
return new class extends Migration
{
    private const INDICE = 'scritture_contabili_sostituisce_id_index';

    private const CHIAVE = 'scritture_contabili_sostituisce_id_foreign';

    public function up(): void
    {
        if (! Schema::hasTable('scritture_contabili')) {
            return;
        }
        if (! Schema::hasColumn('scritture_contabili', 'sostituisce_id')) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->unsignedBigInteger('sostituisce_id')->nullable()
                ->comment('L\'incasso che questo sostituisce («Rimetti in ordine»): la ricevuta nuova lo dice, e la vecchia non va fra le annullate da comunicare.'));
        }
        if (! $this->haIndice(self::INDICE)) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->index('sostituisce_id', self::INDICE));
        }
        if (DB::getDriverName() === 'mysql' && ! $this->haChiave(self::CHIAVE)) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->foreign('sostituisce_id', self::CHIAVE)
                ->references('id')->on('scritture_contabili')->nullOnDelete());
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('scritture_contabili')) {
            return;
        }
        if (DB::getDriverName() === 'mysql' && $this->haChiave(self::CHIAVE)) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->dropForeign(self::CHIAVE));
        }
        if ($this->haIndice(self::INDICE)) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->dropIndex(self::INDICE));
        }
        if (Schema::hasColumn('scritture_contabili', 'sostituisce_id')) {
            Schema::table('scritture_contabili', fn (Blueprint $t) => $t->dropColumn('sostituisce_id'));
        }
    }

    private function haIndice(string $nome): bool
    {
        return collect(Schema::getIndexes('scritture_contabili'))->contains(fn (array $i) => $i['name'] === $nome);
    }

    private function haChiave(string $nome): bool
    {
        return collect(Schema::getForeignKeys('scritture_contabili'))->contains(fn (array $k) => $k['name'] === $nome);
    }
};
