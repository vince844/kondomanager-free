<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Providers;

use App\Support\Coda\TrattieniLeEmailFerme;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Le email ferme da più di 72 ore: l'ascoltatore che le trattiene prima che partano, in ogni worker ({@see TrattieniLeEmailFerme}).
 */
class EmailFermeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(JobProcessing::class, [TrattieniLeEmailFerme::class, 'handle']);
    }
}
