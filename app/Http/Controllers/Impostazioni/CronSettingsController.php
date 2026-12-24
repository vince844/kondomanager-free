<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Impostazioni;

use App\Http\Controllers\Controller;
use App\Settings\GeneralSettings; 
use App\Traits\HandleFlashMessages;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class CronSettingsController extends Controller
{
    use HandleFlashMessages;

    /**
     * Dove il pianificatore lo gestisce chi ospita l'installazione la pagina non c'è: lettura e scrittura rispondono 404. Le impostazioni già salvate
     * restano nel database e non si usano.
     */
    private static function soloSeLaGestisceLoStudio(): void
    {
        abort_if((bool) config('kondomanager.pianificatore_dell_installazione', false), 404);
    }

    /**
     * Mostra la pagina di configurazione.
     * Laravel inietta automaticamente l'istanza di GeneralSettings con i dati caricati.
     */
    public function edit(GeneralSettings $settings)
    {
        self::soloSeLaGestisceLoStudio();

        // Genera URL completo solo se abilitato e token esiste
        $webhookUrl = null;
        
        if ($settings->external_cron_enabled && !empty($settings->external_cron_token)) {
            $webhookUrl = url('/system/run-scheduler?token=' . $settings->external_cron_token);
        }

        // Recuperiamo gli IP dalla cache o usiamo i fallback
        $ips = Cache::get('cronjob_allowed_ips', [
            '116.203.134.67', 
            '116.203.129.16', 
            '23.88.105.37', 
            '128.140.8.200', 
            '91.99.23.109'
        ]);

        $lastHeartbeat = Cache::get('system_cron_heartbeat');
        $lastHeartbeatSource = Cache::get('system_cron_source');

        return Inertia::render('impostazioni/impostazioniCron', [
            'enabled' => (bool) $settings->external_cron_enabled,
            'webhookUrl' => $webhookUrl,
            'allowedIps' => $ips,
            'lastHeartbeat' => $lastHeartbeat,
            'lastHeartbeatSource' => $lastHeartbeatSource,
            // Lo stato dal lettore unico (vivo sotto i 10 minuti, l'arretrato della coda, le email ferme): la stessa misura della dashboard e
            // delle comunicazioni programmate.
            'stato' => \App\Support\Pianificatore\StatoDelPianificatore::perLaPagina(),
        ]);
    }

    /**
     * Aggiorna lo stato abilitato/disabilitato.
     */
    public function update(Request $request, GeneralSettings $settings)
    {
        self::soloSeLaGestisceLoStudio();

        $validated = $request->validate([
            'enabled' => 'required|boolean'
        ]);
        
        // 1. Aggiorna la proprietà nella classe settings
        $settings->external_cron_enabled = $validated['enabled'];
        
        // 2. Se abilitiamo per la prima volta e non c'è token, generiamolo
        if ($settings->external_cron_enabled && empty($settings->external_cron_token)) {
            $settings->external_cron_token = Str::uuid()->toString();
        }

        // 3. Salva le modifiche nel DB (metodo di Spatie)
        $settings->save();

        return back()->with($this->flashSuccess('Impostazioni di automazione aggiornate.'));
    }

    /**
     * Rigenera il token di sicurezza.
     */
    public function regenerateToken(GeneralSettings $settings)
    {
        self::soloSeLaGestisceLoStudio();

        $settings->external_cron_token = Str::uuid()->toString();
        $settings->save();

        return back()->with($this->flashSuccess('Token di sicurezza rigenerato con successo.'));
    }
}