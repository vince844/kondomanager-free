<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La causale di una riga di fattura arriva a 1000 caratteri, come `<Descrizione>` di `DettaglioLinee` nella fattura elettronica (1.13.0-beta.4, Coda 1093,
 * decisione 1414). Prima la colonna era da 255: con MySQL in modo `strict` una causale più lunga faceva fallire il salvataggio con «Data too long», un
 * errore del database e non un messaggio.
 *
 * Due colonne, perché la causale si copia: `righe_fattura.descrizione` e `righe_riparto.riga_descrizione`, dove il piano rate scrive la spesa di una sola
 * unità. Allungata solo la prima, l'errore si sarebbe spostato alla generazione del piano.
 *
 * Nessuna riga cambia. Rieseguibile: ogni colonna ha la sua guardia, sulla lunghezza che ha. SQLite non ha un limite sulla lunghezza (la colonna non dice
 * quanti caratteri tiene), e lì non si fa niente.
 */
return new class extends Migration
{
    private const LUNGHEZZA = 1000;

    private const PRIMA = 255;

    /** @var list<array{0: string, 1: string, 2: bool}> tabella, colonna, se può essere vuota */
    private const COLONNE = [
        ['righe_fattura', 'descrizione', false],
        ['righe_riparto', 'riga_descrizione', true],
    ];

    public function up(): void
    {
        foreach (self::COLONNE as [$tabella, $colonna, $vuota]) {
            $lunghezza = $this->lunghezza($tabella, $colonna);
            if ($lunghezza === null || $lunghezza >= self::LUNGHEZZA) {
                continue;
            }
            Schema::table($tabella, fn (Blueprint $t) => $t->string($colonna, self::LUNGHEZZA)->nullable($vuota)->change());
        }
    }

    public function down(): void
    {
        foreach (self::COLONNE as [$tabella, $colonna, $vuota]) {
            $lunghezza = $this->lunghezza($tabella, $colonna);
            if ($lunghezza === null || $lunghezza <= self::PRIMA) {
                continue;
            }
            // Una causale già più lunga di 255 non si taglia: la colonna resta com'è.
            if (DB::table($tabella)->whereRaw('CHAR_LENGTH(' . $colonna . ') > ?', [self::PRIMA])->exists()) {
                continue;
            }
            Schema::table($tabella, fn (Blueprint $t) => $t->string($colonna, self::PRIMA)->nullable($vuota)->change());
        }
    }

    /** I caratteri che la colonna tiene, letti dal suo tipo («varchar(255)»); nulla se la tabella o la colonna non c'è, o se il tipo non lo dice (SQLite). */
    private function lunghezza(string $tabella, string $colonna): ?int
    {
        if (! Schema::hasTable($tabella) || ! Schema::hasColumn($tabella, $colonna)) {
            return null;
        }
        $tipo = collect(Schema::getColumns($tabella))->firstWhere('name', $colonna)['type'] ?? '';

        return preg_match('/\((\d+)\)/', (string) $tipo, $m) ? (int) $m[1] : null;
    }
};
