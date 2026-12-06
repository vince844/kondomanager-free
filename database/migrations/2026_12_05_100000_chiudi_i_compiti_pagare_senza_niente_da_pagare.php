<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Gestionale\Inbox\CompitoPagareDellaFattura;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * I «Pagare» aperti nati prima della 1.13 per documenti che non hanno niente da pagare (1.13.0-beta.1, Coda 947, decisione 1032 (3)): dopo uno storno
 * restavano aperti quello della fattura stornata e quello della nota, con l'importo negativo; restavano aperti anche quelli di una fattura eliminata, e quelli
 * di una fattura già pagata con un pagamento che la coda non aveva ancora lavorato (decisione 1047 (2)).
 *
 * Si **chiudono** con la frase («Chiuso con l'aggiornamento: la fattura è stornata.»), non si cancellano: restano fra i compiti chiusi, e ognuno va nel
 * log. Solo i compiti aperti: un «Fatto» o un «Non serve» restano come sono. Solo dati, nessuna struttura. Rieseguibile: la seconda volta non trova
 * niente. Nel dataset di `UpgradeMigrationsRerunTest`. Tornando indietro non si riaprono. Lo stesso lavoro, senza aggiornare: il comando
 * `kondomanager:allinea-compiti-pagare` (con `--prova` elenca e non scrive).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('eventi') || ! Schema::hasTable('fatture_passive') || ! Schema::hasTable('risposte_promemoria')
            || ! class_exists(CompitoPagareDellaFattura::class)) {
            return;
        }

        $chiusi = app(CompitoPagareDellaFattura::class)->riallinea(true);
        if ($chiusi !== []) {
            Log::info('Migrazione dei «Pagare» senza niente da pagare: ' . count($chiusi) . ' compiti chiusi.');
        }
    }

    public function down(): void
    {
        // Non si riaprono: erano compiti sbagliati.
    }
};
