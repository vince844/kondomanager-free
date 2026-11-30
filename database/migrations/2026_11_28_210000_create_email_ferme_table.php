<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le email ferme: un lavoro della coda che porta un'email (o l'ascoltatore che la prepara) ed è rimasto in attesa più di 72 ore non parte e non sparisce. Si
 * trattiene qui, intatto, finché chi lavora non sceglie «Manda» o «Non mandare» dal compito nell'Action inbox ({@see \App\Services\Coda\EmailFerme}).
 *
 * - `payload`: lo stesso che stava in `jobs`, senza un carattere cambiato; «Manda» lo rimette in coda sulla sua `connessione` e `coda`.
 * - `accodata_il`: quando il lavoro è nato (il `createdAt` del payload); `ferma_dal`: quando si è trattenuto.
 * - `argomento`, `destinatari`, `righe_registro`: scritti quando si trattiene, così l'elenco non apre il payload per mostrare la riga. `righe_registro` sono gli
 *   id delle righe del registro degli invii che il messaggio porta (restano «in coda» finché non si decide).
 * - Il condominio se ne va in cascata: con il condominio non c'è più niente da mandare.
 *
 * Rieseguibile: la tabella, i due indici e la chiave esterna sono statement distinti su MySQL (il DDL non è transazionale), una guardia ciascuno. Nel dataset di
 * `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    /** Nome => colonne. */
    private const INDICI = [
        'email_ferme_condominio_id_index' => ['condominio_id'],
        'email_ferme_classe_index' => ['classe'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('email_ferme')) {
            Schema::create('email_ferme', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('condominio_id')->nullable()->comment('Il condominio del messaggio; nullo per un invito o un messaggio dello studio.');
                $table->string('classe', 255)->comment('La classe che il payload porta in displayName: l\'avviso o l\'ascoltatore.');
                $table->string('connessione', 60)->comment('La connessione della coda su cui il lavoro torna con «Manda».');
                $table->string('coda', 255)->comment('La coda su cui il lavoro torna con «Manda».');
                $table->longText('payload')->comment('Il payload del lavoro, intatto.');
                $table->timestamp('accodata_il')->nullable()->comment('Quando il lavoro è nato.');
                $table->timestamp('ferma_dal')->nullable()->comment('Quando si è trattenuto.');
                $table->json('righe_registro')->nullable()->comment('Gli id delle righe del registro degli invii che il messaggio porta.');
                $table->string('argomento', 255)->nullable()->comment('Che cosa dice la riga dell\'elenco.');
                $table->unsignedInteger('destinatari')->nullable()->comment('Quante persone, se si sa quando si trattiene.');
                $table->timestamps();
            });
        }

        foreach (self::INDICI as $nome => $colonne) {
            if (! Schema::hasIndex('email_ferme', $nome)) {
                Schema::table('email_ferme', fn (Blueprint $table) => $table->index($colonne, $nome));
            }
        }

        if (Schema::hasTable('condomini') && ! $this->foreignKeyEsiste('email_ferme', 'condominio_id')) {
            Schema::table('email_ferme', fn (Blueprint $table) => $table->foreign('condominio_id', 'email_ferme_condominio_id_foreign')
                ->references('id')->on('condomini')->cascadeOnDelete());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_ferme');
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
