<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Console\Commands;

use App\Services\Gestionale\Inbox\CompitoPagareDellaFattura;
use Illuminate\Console\Command;

/**
 * Chiude con la frase i «Pagare» aperti di documenti che non hanno niente da pagare: le note di credito, le fatture stornate, eliminate, già pagate o a
 * zero (1.13.0-beta.1, Coda 947, decisioni 1032 e 1047 (2)). Lo fa da sé l'aggiornamento alla 1.13 (la migrazione `chiudi_i_compiti_pagare_senza_niente_da_pagare`);
 * il comando serve al supporto. Con --prova elenca e non scrive.
 */
class AllineaCompitiPagareCommand extends Command
{
    protected $signature = 'kondomanager:allinea-compiti-pagare
                            {--prova : Elenca i compiti da chiudere senza chiuderli}';

    protected $description = 'Chiude i compiti «Pagare» di note, fatture stornate, eliminate, già pagate o a zero';

    public function handle(CompitoPagareDellaFattura $compiti): int
    {
        $prova = (bool) $this->option('prova');
        $elenco = $compiti->riallinea(! $prova);

        if ($elenco === []) {
            $this->info('Nessun «Pagare» da chiudere.');

            return self::SUCCESS;
        }

        $this->info(count($elenco) . ' «Pagare» da chiudere' . ($prova ? ' (prova: nessuno è stato chiuso):' : ', chiusi:'));
        foreach ($elenco as $r) {
            $this->line("  compito {$r['compito']}, fattura {$r['fattura']}: {$r['titolo']} — {$r['frase']}");
        }

        return self::SUCCESS;
    }
}
