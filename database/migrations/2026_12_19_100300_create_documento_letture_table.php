<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le aperture dei documenti dal portale (1.13.0-beta.5, decisione 1545): una riga per documento e per persona, con la prima apertura. Serve solo al
 * «nuovo» della persona (il numero del menu e della Casa, «Nuovi» nella pagina dei documenti): un documento che ha aperto non è più nuovo per lei.
 * Lo studio non le vede. Si cancellano con il documento e con l'utente.
 */
return new class extends Migration
{
    private const INDICE = 'documento_letture_documento_id_user_id_unique';

    /** Colonna => tabella di arrivo; tutte e due si cancellano a cascata. */
    private const CHIAVI = [
        'documento_id' => 'documenti',
        'user_id'      => 'users',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('documento_letture')) {
            Schema::create('documento_letture', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('documento_id');
                $table->unsignedBigInteger('user_id');
                $table->dateTime('aperto_il');
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('documento_letture', self::INDICE)) {
            Schema::table('documento_letture', fn (Blueprint $table) => $table->unique(['documento_id', 'user_id'], self::INDICE));
        }

        foreach (self::CHIAVI as $colonna => $arrivo) {
            if (Schema::hasTable($arrivo) && ! $this->foreignKeyEsiste('documento_letture', $colonna)) {
                Schema::table('documento_letture', function (Blueprint $table) use ($colonna, $arrivo) {
                    $table->foreign($colonna, "documento_letture_{$colonna}_foreign")->references('id')->on($arrivo)->cascadeOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('documento_letture');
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
