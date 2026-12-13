<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La chiusura dell'esercizio (1.13.0-beta.3, tappa 4a; decisioni 1252, 1254, 1258, 1261, 1265, 1268 e 1271).
 *
 * `chiusure_degli_esercizi`: una riga per ogni «Approva il …». Dice quale versione del rendiconto si è riportata, in quale esercizio, con quali scelte,
 * che cosa è andato a ciascuno (`righe`) e che cosa il clic ha tolto o cambiato (`tolto`), per rimetterlo com'era. Una riga annullata non si cancella:
 * resta come traccia. Al più una non annullata per esercizio: lo controlla il servizio, sotto il lucchetto del condominio.
 *
 * Le colonne sulle altre tabelle dicono **che cosa viene da una chiusura**:
 * - `saldi.chiusura_id`: la riga scritta dal riporto. Non occupa il posto di un saldo scritto a mano, e si toglie solo annullando;
 * - `rate_quote.chiusura_id` e `rate_quote.riportato`: quanto della quota è passato nel nuovo esercizio, in centesimi e con il segno. È compreso in
 *   `importo_pagato` ({@see \App\Models\Gestionale\RataQuote::ricalcolaStato()}): chi calcola il residuo non chiede due volte gli stessi soldi.
 *   `rate_quote.riportata_il` è il giorno: una lettura a una data di prima vede ancora la rata com'era;
 * - `accordi_rientro.chiusura_id`: l'accordo di rientro che il clic ha chiuso, perché le sue rate sono andate nel saldo (decisione 1302);
 * - `scritture_contabili.chiusura_id`: le scritture di chiusura (tappa 4b);
 * - `rendiconto_versioni`: chi ha annullato l'approvazione, quando e perché; e la delibera del riparto, quando l'assemblea lo approva dopo il consuntivo.
 *
 * Le chiavi verso condominio, esercizi, versione e chiusura **non cancellano in cascata** (`restrict`), come quelle di `rendiconto_versioni`: il
 * condominio dimostrativo toglie le sue righe a mano, prima del condominio. Quelle verso gli utenti vanno a nullo.
 *
 * Nessun dato riscritto. Rieseguibile: una guardia per la tabella, per ogni colonna, per l'indice e per ogni chiave (su MySQL sono statement distinti e
 * il DDL non è transazionale). Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const CHIUSURE = 'chiusure_degli_esercizi';

    private const INDICE = 'chiusure_degli_esercizi_esercizio_stato_index';

    /** Tabella => colonna => [tabella di arrivo, regola alla cancellazione]. */
    private const CHIAVI = [
        self::CHIUSURE => [
            'condominio_id' => ['condomini', 'restrict'],
            'esercizio_id' => ['esercizi', 'restrict'],
            'versione_id' => ['rendiconto_versioni', 'restrict'],
            'nuovo_esercizio_id' => ['esercizi', 'restrict'],
            'approvata_da' => ['users', 'set null'],
            'annullata_da' => ['users', 'set null'],
            'bloccata_da' => ['users', 'set null'],
        ],
        'saldi' => ['chiusura_id' => [self::CHIUSURE, 'restrict']],
        'rate_quote' => ['chiusura_id' => [self::CHIUSURE, 'restrict']],
        'scritture_contabili' => ['chiusura_id' => [self::CHIUSURE, 'restrict']],
        'accordi_rientro' => ['chiusura_id' => [self::CHIUSURE, 'restrict']],
        'rendiconto_versioni' => ['annullata_da' => ['users', 'set null']],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::CHIUSURE)) {
            Schema::create(self::CHIUSURE, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('condominio_id');
                $table->unsignedBigInteger('esercizio_id')->comment('L\'esercizio approvato.');
                $table->unsignedBigInteger('versione_id')->comment('La versione del rendiconto da cui vengono le cifre.');
                $table->unsignedBigInteger('nuovo_esercizio_id')->nullable()->comment('L\'esercizio in corso che riceve il riporto; vuoto finché il riporto è rinviato.');
                $table->string('stato', 20)->comment('approvata, riporto_rinviato, annullata.');
                $table->string('rate_non_pagate', 20)->nullable()->comment('restano, nel_saldo (decisione 1183).');
                $table->string('rate_mai_emesse', 20)->nullable()->comment('nel_conguaglio; vuoto se non ce n\'erano (decisioni 1184 e 1261).');
                $table->json('scelte')->nullable()->comment('Le scelte dei passi, come sono arrivate.');
                $table->longText('righe')->nullable()->comment('Il riporto persona per persona, con le parti, e ciò che è rimasto fuori, in JSON.');
                $table->longText('tolto')->nullable()->comment('Ciò che il clic ha tolto o cambiato, per rimetterlo, in JSON.');
                $table->unsignedBigInteger('approvata_da')->nullable();
                $table->dateTime('approvata_il');
                $table->dateTime('riportata_il')->nullable();
                $table->unsignedBigInteger('annullata_da')->nullable();
                $table->dateTime('annullata_il')->nullable();
                $table->string('motivo', 40)->nullable()->comment('errore_materiale, delibera_impugnata, fatto_sopravvenuto, scelte_rifatte.');
                $table->text('nota')->nullable();
                $table->unsignedBigInteger('bloccata_da')->nullable();
                $table->dateTime('bloccata_il')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex(self::CHIUSURE, self::INDICE)) {
            Schema::table(self::CHIUSURE, fn (Blueprint $table) => $table->index(['esercizio_id', 'stato'], self::INDICE));
        }

        foreach ($this->colonne() as $tabella => $colonne) {
            foreach ($colonne as $colonna => $scrivi) {
                if (Schema::hasTable($tabella) && ! Schema::hasColumn($tabella, $colonna)) {
                    Schema::table($tabella, $scrivi);
                }
            }
        }

        foreach (self::CHIAVI as $tabella => $colonne) {
            foreach ($colonne as $colonna => [$arrivo, $regola]) {
                if (Schema::hasTable($tabella) && Schema::hasTable($arrivo) && ! $this->chiaveEsiste($tabella, $colonna)) {
                    Schema::table($tabella, function (Blueprint $table) use ($tabella, $colonna, $arrivo, $regola) {
                        $chiave = $table->foreign($colonna, "{$tabella}_{$colonna}_foreign")->references('id')->on($arrivo);
                        $regola === 'restrict' ? $chiave->restrictOnDelete() : $chiave->nullOnDelete();
                    });
                }
            }
        }
    }

    public function down(): void
    {
        $mysql = DB::getDriverName() === 'mysql';
        foreach (self::CHIAVI as $tabella => $colonne) {
            if ($tabella === self::CHIUSURE || ! Schema::hasTable($tabella)) {
                continue;
            }
            foreach (array_keys($colonne) as $colonna) {
                if (Schema::hasColumn($tabella, $colonna) && $this->chiaveEsiste($tabella, $colonna)) {
                    // SQLite non sa togliere una chiave per nome: la forma per colonne ricostruisce la tabella.
                    Schema::table($tabella, fn (Blueprint $table) => $mysql ? $table->dropForeign("{$tabella}_{$colonna}_foreign") : $table->dropForeign([$colonna]));
                }
            }
        }
        foreach ($this->colonne() as $tabella => $colonne) {
            foreach (array_keys($colonne) as $colonna) {
                if (Schema::hasTable($tabella) && Schema::hasColumn($tabella, $colonna)) {
                    Schema::table($tabella, fn (Blueprint $table) => $table->dropColumn($colonna));
                }
            }
        }
        Schema::dropIfExists(self::CHIUSURE);
    }

    /** Le colonne nuove sulle tabelle che ci sono già: tabella => colonna => come si scrive. @return array<string, array<string, \Closure>> */
    private function colonne(): array
    {
        $chiusura = fn (string $commento) => fn (Blueprint $t) => $t->unsignedBigInteger('chiusura_id')->nullable()->comment($commento);

        return [
            'saldi' => ['chiusura_id' => $chiusura('La chiusura che ha scritto la riga; nullo per tutte le altre.')],
            'rate_quote' => [
                'chiusura_id' => $chiusura('La chiusura che ha portato la quota nel nuovo esercizio.'),
                'riportato' => fn (Blueprint $t) => $t->bigInteger('riportato')->default(0)
                    ->comment('Quanto della quota è passato nel nuovo esercizio, in centesimi e con il segno; è compreso in importo_pagato.'),
                'riportata_il' => fn (Blueprint $t) => $t->date('riportata_il')->nullable()->comment('Il giorno in cui la quota è passata nel nuovo esercizio.'),
            ],
            'scritture_contabili' => ['chiusura_id' => $chiusura('La chiusura che ha scritto la registrazione.')],
            'accordi_rientro' => ['chiusura_id' => $chiusura('La chiusura che ha chiuso l\'accordo, portando le sue rate nel nuovo esercizio.')],
            'rendiconto_versioni' => [
                'annullata_da' => fn (Blueprint $t) => $t->unsignedBigInteger('annullata_da')->nullable(),
                'annullata_il' => fn (Blueprint $t) => $t->dateTime('annullata_il')->nullable(),
                'motivo_annullamento' => fn (Blueprint $t) => $t->string('motivo_annullamento', 40)->nullable()->comment('errore_materiale, delibera_impugnata, fatto_sopravvenuto.'),
                'nota_annullamento' => fn (Blueprint $t) => $t->text('nota_annullamento')->nullable(),
                'data_delibera_riparto' => fn (Blueprint $t) => $t->date('data_delibera_riparto')->nullable()->comment('La delibera del riparto, se è venuta dopo quella del consuntivo.'),
                'numero_verbale_riparto' => fn (Blueprint $t) => $t->string('numero_verbale_riparto', 50)->nullable(),
            ],
        ];
    }

    /** Esiste una chiave esterna su questa colonna? Su SQLite si legge `PRAGMA foreign_key_list`. */
    private function chiaveEsiste(string $tabella, string $colonna): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            foreach (DB::select('PRAGMA foreign_key_list(' . $tabella . ')') as $fk) {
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
