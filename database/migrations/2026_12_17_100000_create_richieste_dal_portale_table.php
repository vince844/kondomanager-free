<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le richieste del condòmino allo studio dal suo profilo nel portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480): «Elimina l'account» e «Chiedi
 * una correzione». Una tabella per tutte e due (`tipo`): la richiesta resta dopo che il compito di «Da fare» si chiude e dopo che l'account è eliminato
 * (`user_id` va a nullo, il nome e l'email della persona restano nelle loro colonne), come traccia per la privacy (Coda 770).
 *
 * Il caso: Mario chiede di eliminare il suo account il 17/12/2026 con la sua password; nasce la riga `eliminazione`, `in_attesa`, e il compito per chi ha
 * «Elimina utenti». Andrea lo elimina dall'elenco utenti: la riga diventa `eliminata`, con chi e quando; l'email a Mario parte dopo, all'indirizzo
 * scritto nella riga, perché l'account non c'è più.
 *
 * **Una sola richiesta in attesa per persona e tipo**: `attesa_chiave` è `"{user_id}:{tipo}"` finché la richiesta aspetta, nulla quando è chiusa, e
 * l'indice è unico. MySQL non ha indici unici parziali, ma ammette più valori nulli: due clic veloci non fanno due richieste.
 *
 * Nessun dato riscritto. Rieseguibile: una guardia per la tabella, per ogni colonna, per l'indice e per ogni chiave esterna (su MySQL sono istruzioni
 * distinte e il DDL non è transazionale). Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    private const TABELLA = 'richieste_dal_portale';

    private const INDICE = 'richieste_dal_portale_attesa_chiave_unique';

    /** Colonna => tabella di arrivo; tutte vanno a nullo quando la riga di arrivo si cancella. */
    private const CHIAVI = [
        'user_id' => 'users',
        'anagrafica_id' => 'anagrafiche',
        'condominio_id' => 'condomini',
        'deciso_da' => 'users',
        'evento_id' => 'eventi',
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            Schema::create(self::TABELLA, function (Blueprint $table) {
                $table->id();
                foreach ($this->colonne() as $scrivi) {
                    $scrivi($table);
                }
                $table->timestamps();
            });
        }

        foreach ($this->colonne() as $colonna => $scrivi) {
            if (! Schema::hasColumn(self::TABELLA, $colonna)) {
                Schema::table(self::TABELLA, fn (Blueprint $table) => $scrivi($table));
            }
        }

        if (! Schema::hasIndex(self::TABELLA, self::INDICE)) {
            Schema::table(self::TABELLA, fn (Blueprint $table) => $table->unique('attesa_chiave', self::INDICE));
        }

        foreach (self::CHIAVI as $colonna => $arrivo) {
            if (Schema::hasTable($arrivo) && ! $this->chiaveEsiste($colonna)) {
                Schema::table(self::TABELLA, fn (Blueprint $table) => $table->foreign($colonna, self::TABELLA . "_{$colonna}_foreign")
                    ->references('id')->on($arrivo)->nullOnDelete());
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABELLA);
    }

    /** Le colonne della tabella, oltre a `id` e alle date: colonna => come si scrive. @return array<string, \Closure> */
    private function colonne(): array
    {
        return [
            'tipo' => fn (Blueprint $t) => $t->string('tipo', 20)->default('eliminazione')->comment('eliminazione, correzione.'),
            'stato' => fn (Blueprint $t) => $t->string('stato', 20)->default('in_attesa')->comment('in_attesa, eliminata, risposta, eseguita, annullata.'),
            'user_id' => fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable()->comment('L\'account che chiede; nullo dopo l\'eliminazione.'),
            'anagrafica_id' => fn (Blueprint $t) => $t->unsignedBigInteger('anagrafica_id')->nullable(),
            'condominio_id' => fn (Blueprint $t) => $t->unsignedBigInteger('condominio_id')->nullable()->comment('Il palazzo della correzione; nullo per tutti i suoi.'),
            'nome_persona' => fn (Blueprint $t) => $t->string('nome_persona')->nullable()->comment('Il nome dell\'account quando ha chiesto.'),
            'email_persona' => fn (Blueprint $t) => $t->string('email_persona')->nullable()->comment('L\'email dell\'account quando ha chiesto: lì va la risposta.'),
            'dati' => fn (Blueprint $t) => $t->json('dati')->nullable()->comment('La correzione: i campi, i dati nuovi e la nota.'),
            'motivo_risposta' => fn (Blueprint $t) => $t->text('motivo_risposta')->nullable()->comment('Il motivo di «Non serve più» dello studio.'),
            'deciso_da' => fn (Blueprint $t) => $t->unsignedBigInteger('deciso_da')->nullable(),
            'deciso_il' => fn (Blueprint $t) => $t->dateTime('deciso_il')->nullable(),
            'evento_id' => fn (Blueprint $t) => $t->unsignedBigInteger('evento_id')->nullable()->comment('Il compito di «Da fare».'),
            'attesa_chiave' => fn (Blueprint $t) => $t->string('attesa_chiave', 60)->nullable()
                ->comment('"{user_id}:{tipo}" finché la richiesta aspetta, nulla quando è chiusa: una sola in attesa per persona e tipo.'),
        ];
    }

    /** Esiste una chiave esterna su questa colonna? */
    private function chiaveEsiste(string $colonna): bool
    {
        return collect(Schema::getForeignKeys(self::TABELLA))->contains(fn (array $k) => $k['columns'] === [$colonna]);
    }
};
