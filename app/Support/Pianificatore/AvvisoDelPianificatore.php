<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Pianificatore;

use App\Enums\Permission;
use App\Models\User;
use App\Support\FunzioniInstallazione;

/**
 * L'avviso in cima alla dashboard del pannello quando il pianificatore non gira o i lavori in attesa non partono. Legge lo stato da
 * {@see StatoDelPianificatore} (la misura unica) e sceglie il rimedio secondo l'installazione:
 *
 * - `chi_gestisce`: il pianificatore lo fa girare chi gestisce l'installazione (`pianificatore_dell_installazione`);
 * - `contenitore`: nell'immagine Docker lo fanno girare i processi del contenitore;
 * - `seconda_riga`: un cron vero gira ma i lavori restano in attesa (la riga sola di `schedule:run`, come nella vecchia scheda cPanel);
 * - `alle_richieste`: gira il «Pianificatore interno» e i lavori restano in attesa: partono alle prossime pagine che si aprono (una frase, nessun pulsante);
 * - `automazione_cloud`: lo chiama cron-job.org (lo scheduler esterno acceso), o i lavori in attesa non partono con il webhook;
 * - `accendi_interno`: nessuno lo fa girare; il «Pianificatore interno» lo fa partire alle richieste di chi lavora.
 *
 * Il collegamento e il comando arrivano solo a chi gestisce le impostazioni generali: gli altri leggono «Avvisa l'amministratore dello studio».
 */
final class AvvisoDelPianificatore
{
    /**
     * @return array{tipo: string, dal: ?string, lavori_in_attesa: int, rimedio: string, puo_cambiare: bool, link: ?string, comando: ?string}|null
     */
    public static function per(?User $utente): ?array
    {
        $fermo = StatoDelPianificatore::fermo();
        $arretrato = ! $fermo && StatoDelPianificatore::arretrato();

        if (! $fermo && ! $arretrato) {
            return null;
        }

        $rimedio = self::rimedio($fermo);
        $puo = $utente !== null && rescue(fn () => $utente->can(Permission::MANAGE_GENERAL_SETTINGS->value), false, false);

        return [
            'tipo' => $fermo ? 'fermo' : 'arretrato',
            'dal' => ($fermo ? StatoDelPianificatore::ultimoBattito() : StatoDelPianificatore::lavoroPiuVecchio())?->toIso8601String(),
            'lavori_in_attesa' => StatoDelPianificatore::lavoriInAttesa(),
            'rimedio' => $rimedio,
            'puo_cambiare' => $puo,
            'link' => $puo ? self::link($rimedio) : null,
            'comando' => $puo && $rimedio === 'seconda_riga' ? self::secondaRiga() : null,
        ];
    }

    private static function rimedio(bool $fermo): string
    {
        if (FunzioniInstallazione::pianificatoreDellInstallazione()) {
            return 'chi_gestisce';
        }

        if ((bool) config('kondomanager.container', false)) {
            return 'contenitore';
        }

        if (! $fermo && StatoDelPianificatore::sorgente() === 'system') {
            return 'seconda_riga';
        }

        // Lo fa girare il pianificatore interno, alle richieste: i lavori in attesa partono alle prossime pagine, non serve cron-job.org.
        if (! $fermo && StatoDelPianificatore::sorgente() === 'richiesta') {
            return 'alle_richieste';
        }

        if (self::schedulerEsternoAcceso() || ! $fermo) {
            return 'automazione_cloud';
        }

        return 'accendi_interno';
    }

    private static function link(string $rimedio): ?string
    {
        return match ($rimedio) {
            'accendi_interno' => route('impostazioni.generali').'#pianificatore-interno',
            'automazione_cloud' => route('impostazioni.cron'),
            default => null,
        };
    }

    /** La riga che fa partire i lavori in attesa, con il percorso di questa installazione: quella del cron Plesk, ogni minuto. */
    private static function secondaRiga(): string
    {
        return '* * * * * php '.base_path('artisan').' queue:work --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1';
    }

    private static function schedulerEsternoAcceso(): bool
    {
        return (bool) rescue(fn () => app(\App\Settings\GeneralSettings::class)->external_cron_enabled, false, false);
    }
}
