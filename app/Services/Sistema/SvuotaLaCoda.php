<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Sistema;

use App\Services\Restore\RestoreMode;
use App\Support\Pianificatore\AggiornamentoNonFinito;
use App\Support\Pianificatore\StatoDelPianificatore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Il servizio unico che svuota la coda dove nessun worker gira: la chiamata del webhook di cron-job.org e il pianificatore alle richieste. Chiama
 * `queue:work --stop-when-empty` con un tetto: la chiamata intera sta in {@see TETTO_DELLA_CHIAMATA} secondi, il worker al più {@see TETTO_DEL_WORKER}.
 *
 * - **Si rifiuta** durante un ripristino (il database è a metà), durante un aggiornamento non ancora finito ({@see AggiornamentoNonFinito}: il ponte, la
 *   manutenzione, i file nuovi con il database di prima) e con una coda che non è sul database (`sync` parte già da sé; un'altra coda ha il suo worker).
 * - **Con la coda vuota torna subito**, con una lettura sola.
 * - Le email ferme da più di 72 ore non partono: le trattiene l'ascoltatore di `JobProcessing` che vale per ogni worker
 *   ({@see \App\Support\Coda\TrattieniLeEmailFerme}). Qui non si scarta niente.
 * - La memoria del worker: dentro il `memory_limit` del processo, perché dentro una richiesta il limite è quello di PHP ({@see memoriaDelWorker()}).
 *
 * Gli errori dei lavori li gestisce il worker (i tentativi, `failed_jobs`); un errore del servizio si scrive nel registro e non esce: chi chiama ha già
 * risposto o risponde come prima.
 */
final class SvuotaLaCoda
{
    public const TETTO_DELLA_CHIAMATA = 25;

    public const TETTO_DEL_WORKER = 15;

    public function __construct(private RestoreMode $ripristino) {}

    /** I secondi da dare al worker, dopo `$spesi` secondi già passati nella chiamata. */
    public static function secondiPerIlWorker(float $spesi): int
    {
        return (int) max(0, min(self::TETTO_DEL_WORKER, floor(self::TETTO_DELLA_CHIAMATA - $spesi)));
    }

    /**
     * @param float $spesi i secondi già spesi nella chiamata (il `schedule:run` prima)
     * @return array{esito: 'svuotata'|'vuota'|'ripristino'|'aggiornamento'|'non_sul_database'|'senza_tempo'|'errore', in_attesa?: int}
     */
    public function svuota(float $spesi = 0.0): array
    {
        if ($this->ripristino->active()) {
            return ['esito' => 'ripristino'];
        }
        if (AggiornamentoNonFinito::adesso()) {
            return ['esito' => 'aggiornamento'];
        }
        if (config('queue.default') !== 'database') {
            return ['esito' => 'non_sul_database'];
        }
        $inAttesa = StatoDelPianificatore::lavoriInAttesa();
        if ($inAttesa === 0) {
            return ['esito' => 'vuota'];
        }
        $secondi = self::secondiPerIlWorker($spesi);
        if ($secondi < 1) {
            return ['esito' => 'senza_tempo', 'in_attesa' => $inAttesa];
        }

        try {
            Artisan::call('queue:work', [
                'connection' => 'database',
                '--stop-when-empty' => true,
                '--max-time' => $secondi,
                '--tries' => 3,
                '--backoff' => 10,
                '--sleep' => 0,
                '--memory' => self::memoriaDelWorker(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Lo svuotamento della coda non è riuscito', ['errore' => $e->getMessage()]);

            return ['esito' => 'errore', 'in_attesa' => $inAttesa];
        }

        return ['esito' => 'svuotata', 'in_attesa' => StatoDelPianificatore::lavoriInAttesa()];
    }

    /**
     * I megabyte oltre i quali il worker si ferma: tre quarti del `memory_limit` del processo, e dentro quel tetto almeno 128 o la memoria già usata più 64
     * (dentro una richiesta il processo ha già il suo peso: con un tetto più basso il worker si fermerebbe dopo il primo lavoro).
     */
    public static function memoriaDelWorker(): int
    {
        $limite = (string) ini_get('memory_limit');
        $numero = (float) $limite;
        $limiteMb = match (true) {
            $limite === '' || $limite === '-1' => 1024.0,
            str_ends_with(strtolower($limite), 'g') => $numero * 1024,
            str_ends_with(strtolower($limite), 'm') => $numero,
            str_ends_with(strtolower($limite), 'k') => $numero / 1024,
            default => $numero / 1048576,
        };
        $usata = memory_get_usage(true) / 1048576;

        return (int) max(32, floor(min($limiteMb * 0.75, max(128, $usata + 64))));
    }
}
