<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Console\Commands;

use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Immobile;
use App\Services\Documenti\SpazioDocumenti;
use App\Support\DiarioDellAvvio;
use App\Support\PersistenzaStorage;
use Illuminate\Console\Command;

/**
 * I numeri dell'installazione, per chi la ospita o la amministra: quanti condomini (i
 * dimostrativi a parte), quante unità, quanti documenti e quanti byte, con i tetti e il disco.
 * `--json` per gli script; senza, una tabella. Non scrive niente.
 *
 * `ultimo_avvio` (Coda 625) è l'ultimo avvio del contenitore, dal suo diario: passo ed esito, senza le righe d'errore; `null`
 * senza diario. Se i numeri non si leggono dal database, il comando dice comunque la versione e l'ultimo avvio, ed esce con
 * errore: è il caso del contenitore fermo perché il database non si raggiunge.
 */
class StatsCommand extends Command
{
    protected $signature = 'kondomanager:stats {--json : stampa un oggetto JSON invece della tabella}';

    protected $description = 'Conteggi e spazio dell\'installazione (condomini, unità, documenti, byte, tetti, disco)';

    public function handle(SpazioDocumenti $spazio, DiarioDellAvvio $diario): int
    {
        $versione = (string) config('app.version');
        $avvio = $diario->ultimoAvvio();

        try {
            $dati = [
                'versione' => $versione,
                'condomini' => Condominio::query()->where('is_demo', false)->count(),
                'condomini_dimostrativi' => Condominio::query()->where('is_demo', true)->count(),
                'unita' => Immobile::query()->count(),
                'documenti' => Documento::query()->count(),
                'byte_documenti' => $spazio->usatoByte(),
                'limite_condomini' => (int) config('kondomanager.limite_condomini', 0),
                'limite_spazio_mb' => (int) config('kondomanager.limite_spazio_mb', 0),
                'disco_documenti' => (string) config('kondomanager.disco_documenti', 'local'),
                'documenti_stato' => PersistenzaStorage::statoDocumenti(),
                'ultimo_avvio' => $avvio,
            ];
        } catch (\Throwable) {
            // Il testo del guasto non si stampa: può portare il nome del database e dell'utente.
            $this->stampa(['versione' => $versione, 'errore' => 'i numeri non si leggono dal database', 'ultimo_avvio' => $avvio]);

            return self::FAILURE;
        }

        $this->stampa($dati);

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $dati */
    private function stampa(array $dati): void
    {
        if ($this->option('json')) {
            $this->line(json_encode($dati, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return;
        }

        $this->table(['Voce', 'Valore'], array_map(fn ($k, $v) => [$k, match (true) {
            is_array($v) => implode(' · ', array_filter([$v['esito'], $v['passo'], $v['inizio']])),
            is_int($v) && $k === 'byte_documenti' => number_format($v, 0, ',', '.'),
            default => (string) $v,
        }], array_keys($dati), $dati));
    }
}
