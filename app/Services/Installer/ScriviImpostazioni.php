<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Installer;

use App\Settings\GeneralSettings;
use App\Support\RilevatoreDelLocale;

/**
 * Nome dell'applicazione e lingua scelti all'installazione. Il wizard li fa arrivare a
 * `GeneralSettings` dal file di progresso tramite il listener `MigrationsEnded` (perché li
 * raccoglie PRIMA che la tabella delle impostazioni esista); un'installazione senza wizard li
 * conosce già dopo le migrazioni e li scrive direttamente. Stesso approdo, `GeneralSettings`,
 * che è ciò che `SetLocaleMiddleware`/`SetAppNameMiddleware` leggono a ogni richiesta.
 */
class ScriviImpostazioni
{
    public function esegui(?string $appName, ?string $locale): void
    {
        $settings = app(GeneralSettings::class);
        $cambiato = false;

        if (filled($appName)) {
            $settings->app_name = $appName;
            $cambiato = true;
        }

        if (filled($locale) && in_array($locale, array_keys((array) config('installer.available_locales', [])), true)) {
            $settings->language = $locale;
            $cambiato = true;
        }

        if ($cambiato) {
            $settings->save();
        }
    }

    /**
     * «Dove installi KondoManager?»: «su questo computer» spegne il portale dei condòmini e accende il pianificatore interno; «su un
     * server» lascia il portale acceso e il pianificatore spento, come di serie. Senza una risposta (o con un valore che non è
     * una delle due) non cambia niente. Si cambiano dopo, in Impostazioni generali. La chiamano il wizard e `km:install`.
     */
    public function dove(?string $dove): void
    {
        if (! in_array($dove, [RilevatoreDelLocale::SU_QUESTO_COMPUTER, RilevatoreDelLocale::SU_UN_SERVER], true)) {
            return;
        }

        // Le impostazioni possono essere state risolte prima che la loro tabella esistesse: si rileggono.
        app()->forgetInstance(GeneralSettings::class);
        $impostazioni = app(GeneralSettings::class);
        $impostazioni->portale_condomini = $dove === RilevatoreDelLocale::SU_UN_SERVER;
        $impostazioni->pianificatore_interno = $dove === RilevatoreDelLocale::SU_QUESTO_COMPUTER;
        $impostazioni->save();
    }
}
