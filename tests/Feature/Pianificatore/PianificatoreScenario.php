<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Settings\GeneralSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

/** Gli aiuti comuni delle prove del pianificatore: un lavoro di prova, la coda sul database, le impostazioni. */
class PsLavoroDiProva implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public bool $sbaglia = false) {}

    public function handle(): void
    {
        if ($this->sbaglia) {
            throw new RuntimeException('Il lavoro di prova non va');
        }
        Cache::increment('ps_lavori_girati');
    }
}

function psCodaSulDatabase(): void
{
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    app('mail.manager')->forgetMailers();
}

function psImpostazioni(array $valori): void
{
    $impostazioni = app(GeneralSettings::class);
    foreach ($valori as $chiave => $valore) {
        $impostazioni->{$chiave} = $valore;
    }
    $impostazioni->save();
}

/** Lo scheduler esterno acceso con un token, e l'indirizzo della prova fra quelli ammessi. */
function psWebhookAcceso(string $token = 'token-di-prova-1234'): string
{
    psImpostazioni(['external_cron_enabled' => true, 'external_cron_token' => $token]);
    Cache::put('cronjob_allowed_ips', ['127.0.0.1'], now()->addDay());

    return $token;
}
