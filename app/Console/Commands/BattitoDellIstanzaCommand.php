<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Console\Commands;

use App\Models\Immobile;
use App\Services\Documenti\SpazioDocumenti;
use App\Services\System\StatoDiSalute;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Lo stato dell'installazione, in soli numeri, a chi la ospita.
 *
 * Parte **solo** con le due variabili che chi ospita mette nell'ambiente (`KM_SAAS_URL` e `KM_FLEET_TOKEN`): chi si installa il
 * programma da sé non manda niente. Solo in https, perché il token non viaggi in chiaro, con tempi brevi e senza seguire
 * reindirizzamenti. Della risposta si guarda solo se è andata: niente di ciò che porta entra nel programma. Non fallisce mai (esce
 * sempre con 0), e un guasto si scrive nel registro al massimo una volta all'ora, senza il token e senza il testo dell'errore.
 *
 * I dati sono sette: versione, commit (non noto), lavori in coda e falliti, migrazioni da applicare, unità immobiliari, byte dei
 * documenti. Nessun nome, indirizzo, email o dominio.
 */
class BattitoDellIstanzaCommand extends Command
{
    protected $signature = 'kondomanager:battito';

    protected $description = 'Manda lo stato dell\'installazione, in soli numeri, all\'indirizzo dell\'ambiente; senza le due variabili non manda niente';

    private const PERCORSO = '/api/v1/fleet/heartbeat';

    public function handle(): int
    {
        $indirizzo = trim((string) config('kondomanager.battito_url', ''));
        $token = trim((string) config('kondomanager.battito_token', ''));

        if ($indirizzo === '' || $token === '') {
            return self::SUCCESS;
        }

        if (strtolower((string) parse_url($indirizzo, PHP_URL_SCHEME)) !== 'https' || ! parse_url($indirizzo, PHP_URL_HOST)) {
            $this->segnala('l\'indirizzo non è https');

            return self::SUCCESS;
        }

        try {
            $risposta = Http::connectTimeout(2)
                ->timeout(3)
                ->withoutRedirecting()
                ->withToken($token)
                ->acceptJson()
                ->post(rtrim($indirizzo, '/').self::PERCORSO, $this->dati());

            if (! $risposta->successful()) {
                $this->segnala('risposta '.$risposta->status());
            }
        } catch (\Throwable $e) {
            // Solo il tipo dell'errore: il suo testo può portare l'indirizzo e le intestazioni.
            $this->segnala(class_basename($e));
        }

        return self::SUCCESS;
    }

    /** @return array{versione: string, commit: null, code_in_attesa: ?int, code_fallite: ?int, migrazioni_pendenti: ?bool, unita_immobiliari: ?int, storage_bytes: ?int} */
    private function dati(): array
    {
        return [
            'versione' => Str::limit((string) config('app.version'), 50, ''),
            'commit' => null,
            'code_in_attesa' => $this->numero(fn () => DB::table(config('queue.connections.database.table', 'jobs'))->count()),
            'code_fallite' => $this->numero(fn () => DB::table(config('queue.failed.table', 'failed_jobs'))->count()),
            'migrazioni_pendenti' => $this->migrazioniPendenti(),
            'unita_immobiliari' => $this->numero(fn () => Immobile::query()->count()),
            'storage_bytes' => $this->numero(fn () => app(SpazioDocumenti::class)->usatoByte()),
        ];
    }

    /** Un conteggio, o `null` se non si può leggere: un numero mancante non ferma il battito. */
    private function numero(Closure $conta): ?int
    {
        try {
            return (int) $conta();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Ci sono migrazioni da applicare? Si guardano i file una volta all'ora: il battito parte molto più spesso. */
    private function migrazioniPendenti(): ?bool
    {
        try {
            return Cache::remember('battito.migrazioni_pendenti', now()->addHour(), function () {
                $pendenti = app(StatoDiSalute::class)->rileva()['migrazioni_pendenti'];

                return $pendenti === null ? null : $pendenti > 0;
            });
        } catch (\Throwable) {
            return null;
        }
    }

    private function segnala(string $errore): void
    {
        try {
            if (! Cache::add('battito.segnalato', true, now()->addHour())) {
                return;
            }
        } catch (\Throwable) {
            // Senza cache non si può ricordare di averlo già scritto: si scrive.
        }

        Log::warning('Battito dell\'installazione non riuscito', ['errore' => $errore]);
    }
}
