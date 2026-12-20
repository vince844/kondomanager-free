<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Il giorno in cui è partita l'email di una comunicazione a una persona (1.13.0-beta.5, scelta delegata B3): `comunicazione_letture.email_il`, nulla.
 * La tabella delle letture è già una riga per comunicazione e account: l'email parte all'account (decisione 1477), e la scheda del portale scrive
 * «Per email · mandata il 23/11». Nessuna altra tabella lo diceva: `anagrafica_comunicazione` ha le sole persone a cui la comunicazione è indirizzata,
 * `mail_logs` non sa di quale comunicazione è l'email.
 *
 * Il caso: lo studio pubblica la 306 il 23/11 con «Avvisa»; partono le email di Marta e di Luigi, e le loro righe hanno `email_il` del 23/11. Luigi
 * aveva spento l'avviso: niente email, niente giorno, e la riga «Per email» non c'è. Le comunicazioni di prima restano senza giorno.
 *
 * Nessun dato riscritto. Rieseguibile: una guardia sulla colonna. Nel dataset di `UpgradeMigrationsRerunTest`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('comunicazione_letture', 'email_il')) {
            Schema::table('comunicazione_letture', fn (Blueprint $table) => $table->dateTime('email_il')->nullable()->after('presa_visione_il')
                ->comment('Quando è partita l\'email della comunicazione a questo account; nulla se non è partita.'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('comunicazione_letture', 'email_il')) {
            Schema::table('comunicazione_letture', fn (Blueprint $table) => $table->dropColumn('email_il'));
        }
    }
};
