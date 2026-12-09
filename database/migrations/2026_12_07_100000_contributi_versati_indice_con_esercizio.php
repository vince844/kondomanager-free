<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 1.13.0-beta.2 (decisioni 1144, 1139 e 1115): il già versato per esercizio. Bianchi ha versato € 2.000,00 per il 2026 e € 500,00 per il 2027 sulla voce
 * «Lavori tetto», Interno 4: sono due righe, una per esercizio. Il vincolo unico di S6 (`cv_target_immobile_persona_unique` su voce, unità e persona) ne
 * ammetteva una sola; diventa voce, unità, persona ed esercizio, con un nome **nuovo** (`cv_target_immobile_persona_esercizio_unique`).
 *
 * Le righe di «Tutti gli esercizi» hanno `esercizio_id` nullo, e un NULL non collide in un UNIQUE (su MySQL e su SQLite): due righe «Tutti» sulla stessa
 * voce, unità e persona le vieta il controller (`ContributoVersatoController`), che rifiuta anche una riga di un esercizio accanto a una riga «Tutti»
 * della stessa voce, unità e persona. Nessun dato si riscrive: le righe di oggi stanno già nel vincolo nuovo, che è più largo.
 *
 * Rieseguibile: prima si crea l'indice nuovo, se manca, poi si toglie il vecchio, se c'è; gli indici si guardano con `Schema::getIndexes()` (mai
 * `SHOW INDEX`, che fa cadere la suite SQLite). Interrotta fra i due passi, la seconda corsa trova il nuovo e toglie il vecchio. Il `down()` rimette il
 * vincolo di S6 finché nessuna persona ha due righe sulla stessa voce e unità; con quelle si ferma sul UNIQUE senza toccare le righe (nessun percorso
 * del prodotto chiama `down()`). Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const VECCHIO = 'cv_target_immobile_persona_unique';
    private const NUOVO = 'cv_target_immobile_persona_esercizio_unique';

    public function up(): void
    {
        if (! Schema::hasTable('contributi_versati') || ! Schema::hasColumn('contributi_versati', 'esercizio_id')) {
            return;
        }
        if (! $this->indiceEsiste(self::NUOVO)) {
            Schema::table('contributi_versati', function (Blueprint $table) {
                $table->unique(['target_type', 'target_id', 'immobile_id', 'anagrafica_id', 'esercizio_id'], self::NUOVO);
            });
        }
        if ($this->indiceEsiste(self::VECCHIO)) {
            Schema::table('contributi_versati', function (Blueprint $table) {
                $table->dropUnique(self::VECCHIO);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('contributi_versati')) {
            return;
        }
        if (! $this->indiceEsiste(self::VECCHIO)) {
            Schema::table('contributi_versati', function (Blueprint $table) {
                $table->unique(['target_type', 'target_id', 'immobile_id', 'anagrafica_id'], self::VECCHIO);
            });
        }
        if ($this->indiceEsiste(self::NUOVO)) {
            Schema::table('contributi_versati', function (Blueprint $table) {
                $table->dropUnique(self::NUOVO);
            });
        }
    }

    private function indiceEsiste(string $nome): bool
    {
        foreach (Schema::getIndexes('contributi_versati') as $indice) {
            if (($indice['name'] ?? null) === $nome) {
                return true;
            }
        }

        return false;
    }
};
