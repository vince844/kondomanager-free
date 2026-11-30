<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Eliminare un utente non cancella più ciò che ha scritto.
 *
 * Le chiavi di `eventi.created_by`, `comunicazioni.created_by`, `segnalazioni.created_by`, `commenti.user_id` e `commenti.discussione_user_id` erano
 * in cascata: eliminare un collaboratore cancellava le scadenze delle rate che aveva emesso nell'agenda di tutti i condòmini e i compiti dello studio,
 * e un condòmino che cancellava l'account si portava via le sue segnalazioni, le comunicazioni e la discussione privata intera, risposte dello studio
 * comprese. Qui le quattro colonne dell'autore diventano vuotabili e la chiave «lascia vuoto», come `documenti.created_by`: si perde il nome, resta la
 * riga, e le pagine dicono «utente eliminato». `comunicazione_letture` resta in cascata: senza la persona la conferma di lettura non dice niente.
 *
 * `commenti.discussione_user_id` no: vuota vuol dire «la discussione di tutto il palazzo», e una discussione privata con la persona eliminata, svuotata,
 * diventerebbe leggibile ai condòmini del palazzo appena la comunicazione passa ai palazzi. Lì la chiave in cascata si toglie e non se ne mette
 * un'altra: il numero resta, non corrisponde più a nessuno, e la discussione resta chiusa per tutti.
 *
 * Nessun riempimento: le righe di oggi hanno tutte un autore, e lo tengono.
 *
 * Per ogni colonna dell'autore tre passi, ognuno con la sua guardia, perché su MySQL sono tre statement e il DDL non è transazionale: la chiave in cascata si
 * toglie, la colonna diventa vuotabile, la chiave nuova si mette. Un'interruzione dopo un passo qualsiasi lascia uno stato che le guardie riconoscono,
 * e la ripresa fa solo ciò che manca. L'ordine non è libero: MySQL rifiuta una chiave «lascia vuoto» su una colonna `NOT NULL` (errore 1830).
 */
return new class extends Migration
{
    /**
     * Tabella, colonna, nome della chiave, e se la colonna era obbligatoria prima di questa migrazione (il ritorno indietro la rimette così).
     *
     * @var list<array{0: string, 1: string, 2: string, 3: bool}>
     */
    private const COLONNE = [
        ['eventi', 'created_by', 'eventi_created_by_foreign', false],
        ['comunicazioni', 'created_by', 'comunicazioni_created_by_foreign', true],
        ['segnalazioni', 'created_by', 'segnalazioni_created_by_foreign', true],
        ['commenti', 'user_id', 'commenti_user_id_foreign', true],
    ];

    /** La colonna che perde la chiave senza averne un'altra (vedi in testa). */
    private const DISCUSSIONE = ['commenti', 'discussione_user_id', 'commenti_discussione_user_id_foreign'];

    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        foreach (self::COLONNE as [$tabella, $colonna, $nome]) {
            if (! Schema::hasTable($tabella) || ! Schema::hasColumn($tabella, $colonna)) {
                continue;
            }

            $chiave = $this->chiave($tabella, $colonna);
            if ($chiave !== null && $chiave['regola'] !== 'set null') {
                $this->togliChiave($tabella, $colonna, $chiave);
            }

            if (! $this->vuotabile($tabella, $colonna)) {
                Schema::table($tabella, fn (Blueprint $table) => $table->unsignedBigInteger($colonna)->nullable()->change());
            }

            if ($this->chiave($tabella, $colonna) === null) {
                Schema::table($tabella, fn (Blueprint $table) => $table->foreign($colonna, $nome)->references('id')->on('users')->nullOnDelete());
            }
        }

        [$tabella, $colonna] = self::DISCUSSIONE;
        if (Schema::hasTable($tabella) && Schema::hasColumn($tabella, $colonna) && ($chiave = $this->chiave($tabella, $colonna)) !== null) {
            $this->togliChiave($tabella, $colonna, $chiave);
        }
    }

    /**
     * Torna alla cascata. Una colonna che era obbligatoria torna `NOT NULL` solo se nessuna riga ha perso l'autore: una riga con l'autore vuoto non ha
     * un valore da rimettere, e cancellarla per tornare indietro sarebbe il difetto che questa migrazione toglie.
     */
    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        foreach (self::COLONNE as [$tabella, $colonna, $nome, $obbligatoria]) {
            if (! Schema::hasTable($tabella) || ! Schema::hasColumn($tabella, $colonna)) {
                continue;
            }

            $chiave = $this->chiave($tabella, $colonna);
            if ($chiave !== null && $chiave['regola'] !== 'cascade') {
                $this->togliChiave($tabella, $colonna, $chiave);
            }

            if ($obbligatoria && $this->vuotabile($tabella, $colonna) && ! DB::table($tabella)->whereNull($colonna)->exists()) {
                Schema::table($tabella, fn (Blueprint $table) => $table->unsignedBigInteger($colonna)->nullable(false)->change());
            }

            if ($this->chiave($tabella, $colonna) === null) {
                Schema::table($tabella, fn (Blueprint $table) => $table->foreign($colonna, $nome)->references('id')->on('users')->cascadeOnDelete());
            }
        }

        // La chiave in cascata torna solo se ogni discussione è ancora con una persona che c'è: con un numero che non corrisponde più a nessuno,
        // MySQL la rifiuta, e cancellare la discussione per rimetterla sarebbe il difetto che questa migrazione toglie.
        [$tabella, $colonna, $nome] = self::DISCUSSIONE;
        if (Schema::hasTable($tabella) && Schema::hasColumn($tabella, $colonna) && $this->chiave($tabella, $colonna) === null
            && ! DB::table($tabella)->whereNotNull($colonna)->whereNotExists(fn ($s) => $s->selectRaw('1')->from('users')->whereColumn('users.id', "{$tabella}.{$colonna}"))->exists()) {
            Schema::table($tabella, fn (Blueprint $table) => $table->foreign($colonna, $nome)->references('id')->on('users')->cascadeOnDelete());
        }
    }

    /**
     * La chiave esterna sulla colonna, con il suo nome e la regola alla cancellazione in minuscolo («cascade», «set null»), o null se non c'è. Si
     * legge dallo schema: la colonna può esserci senza la chiave, ed è lo stato che un'interruzione a metà lascia.
     *
     * @return array{nome: ?string, regola: string}|null
     */
    private function chiave(string $tabella, string $colonna): ?array
    {
        foreach (Schema::getForeignKeys($tabella) as $k) {
            if ($k['columns'] === [$colonna]) {
                return ['nome' => $k['name'] ?? null, 'regola' => strtolower((string) ($k['on_delete'] ?? ''))];
            }
        }

        return null;
    }

    /** Su MySQL la chiave si toglie per nome; su SQLite per colonna (la tabella si riscrive senza). */
    private function togliChiave(string $tabella, string $colonna, array $chiave): void
    {
        Schema::table($tabella, function (Blueprint $table) use ($colonna, $chiave) {
            DB::getDriverName() === 'mysql' && $chiave['nome'] !== null ? $table->dropForeign($chiave['nome']) : $table->dropForeign([$colonna]);
        });
    }

    private function vuotabile(string $tabella, string $colonna): bool
    {
        foreach (Schema::getColumns($tabella) as $c) {
            if ($c['name'] === $colonna) {
                return (bool) $c['nullable'];
            }
        }

        return false;
    }
};
