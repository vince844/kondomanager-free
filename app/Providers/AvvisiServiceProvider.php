<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Providers;

use App\Support\Comunicazioni\SegnaLEmailDellaComunicazione;
use App\Support\Notifiche\FermaGliAvvisiAChiESospeso;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Le regole comuni degli avvisi (Coda 694). L'ascoltatore sta fuori da `app/Listeners` perché non lo registri due volte la scoperta automatica.
 */
class AvvisiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(NotificationSending::class, FermaGliAvvisiAChiESospeso::class);
        // Il giorno dell'email di una comunicazione per persona (1.13.0-beta.5, scelta B3).
        Event::listen(NotificationSent::class, SegnaLEmailDellaComunicazione::class);
    }
}
