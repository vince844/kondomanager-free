<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Il registro dei giri del pianificatore (decisione 1053): i dati della scheda «Pianificatore» della dashboard, 30 giorni e non di più
 * (`RegistroDeiGiri`).
 *
 * - `pianificatore_ore`: un segno per ora, con quante volte il pianificatore ha girato in quell'ora (al più una al minuto). L'ora è in UTC.
 * - `pianificatore_esiti`: una riga per ogni volta che è partito un lavoro a orario (di ogni giorno o di ogni settimana), con l'orario che copriva,
 *   com'è finito e se è stato recuperato dopo un giro saltato. I lavori di ogni minuto non hanno righe: il loro ultimo esito sta nella cache.
 *
 * Nessuna chiave esterna. Una guardia per tabella e una per indice: su MySQL l'indice è uno statement dopo quello della tabella, e un'interruzione fra
 * i due lascerebbe `pianificatore_ore` senza il vincolo che tiene una riga per ora. Intanto il pianificatore gira (l'aggiornamento non mette il sito in
 * manutenzione) e, senza il vincolo, il battito aggiunge una riga a ogni minuto invece di contare nella riga dell'ora: alla ripresa l'indice unico non si
 * potrebbe più creare. Per questo, prima di crearlo, `pianificatore_ore` si vuota: è un registro di 31 giorni (`RegistroDeiGiri::GIORNI` più uno) che
 * si riempie da solo, e perde al più le ore di prima.
 *
 * I dati non vanno nei backup (`backup.dump_exclude_data`): dopo un ripristino il registro ricomincia, e non dice «fermo» le ore fra il backup e il
 * ripristino.
 */
return new class extends Migration
{
    private const ORA_UNICA = 'pianificatore_ore_ora_unique';

    private const PER_PARTENZA = 'pianificatore_esiti_partito_il_index';

    private const PER_LAVORO = 'pianificatore_esiti_lavoro_dovuto_il_index';

    public function up(): void
    {
        if (! Schema::hasTable('pianificatore_ore')) {
            Schema::create('pianificatore_ore', function (Blueprint $table) {
                $table->id();
                $table->dateTime('ora');
                $table->unsignedSmallInteger('giri')->default(0);
            });
        }
        if (! Schema::hasIndex('pianificatore_ore', self::ORA_UNICA)) {
            // Senza il vincolo il battito può aver scritto più righe della stessa ora: il registro si riempie da solo, e si vuota prima del vincolo.
            DB::table('pianificatore_ore')->delete();
            Schema::table('pianificatore_ore', fn (Blueprint $table) => $table->unique('ora', self::ORA_UNICA));
        }

        if (! Schema::hasTable('pianificatore_esiti')) {
            Schema::create('pianificatore_esiti', function (Blueprint $table) {
                $table->id();
                $table->string('lavoro', 64);
                $table->dateTime('dovuto_il');
                $table->dateTime('partito_il');
                $table->dateTime('finito_il')->nullable();
                $table->string('esito', 16)->nullable();
                $table->boolean('recuperato')->default(false);
                $table->string('messaggio', 300)->nullable();
            });
        }
        if (! Schema::hasIndex('pianificatore_esiti', self::PER_PARTENZA)) {
            Schema::table('pianificatore_esiti', fn (Blueprint $table) => $table->index('partito_il', self::PER_PARTENZA));
        }
        if (! Schema::hasIndex('pianificatore_esiti', self::PER_LAVORO)) {
            Schema::table('pianificatore_esiti', fn (Blueprint $table) => $table->index(['lavoro', 'dovuto_il'], self::PER_LAVORO));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pianificatore_esiti');
        Schema::dropIfExists('pianificatore_ore');
    }
};
