<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Settings\GeneralSettings;
use Illuminate\Console\Scheduling\Schedule;

/*
 * Coda 1007 (1.13.0-beta.3): il lavoro che chiede a cron-job.org la lista dei suoi indirizzi (`cronjob:update-ips`, ogni giorno alle 05:00) serve
 * solo al webhook del cron esterno. Il webhook risponde solo con il cron esterno acceso nelle impostazioni, e non esiste dove il pianificatore lo
 * gestisce chi ospita l'installazione (`CheckExternalCron`). Altrove la richiesta verso l'esterno non parte.
 */

/** Il lavoro della lista di cron-job.org passa i suoi filtri adesso? */
function rcjParte(): bool
{
    $evento = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'update-cron-ips');
    expect($evento)->not->toBeNull('Il lavoro «update-cron-ips» non è più fra quelli del pianificatore');

    return $evento->filtersPass(app());
}

function rcjCronEsterno(bool $acceso): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->external_cron_enabled = $acceso;
    $impostazioni->save();
}

it('con il cron esterno spento la richiesta a cron-job.org non parte', function () {
    rcjCronEsterno(false);

    expect(rcjParte())->toBeFalse();
});

it('con il cron esterno acceso la richiesta parte', function () {
    rcjCronEsterno(true);

    expect(rcjParte())->toBeTrue();
});

it('dove il pianificatore lo gestisce chi ospita l\'installazione non parte, anche con il cron esterno rimasto acceso nelle impostazioni', function () {
    rcjCronEsterno(true);
    config(['kondomanager.pianificatore_dell_installazione' => true]);

    expect(rcjParte())->toBeFalse();
});
