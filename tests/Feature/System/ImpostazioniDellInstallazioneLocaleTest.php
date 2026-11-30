<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le due impostazioni delle installazioni sul proprio computer: «Portale dei condòmini» (acceso di serie, come è sempre stato)
 * e «Pianificatore interno» (spento di serie). Chi aggiorna non vede cambiare niente.
 */

use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('di serie il portale dei condòmini è acceso e il pianificatore interno è spento', function () {
    $impostazioni = app(GeneralSettings::class);

    expect($impostazioni->portale_condomini)->toBeTrue()
        ->and($impostazioni->pianificatore_interno)->toBeFalse();
});

it('rieseguire la migrazione non cambia le scelte già fatte', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->pianificatore_interno = true;
    $impostazioni->save();

    $migrazione = require database_path('settings/2026_11_28_200000_add_portale_e_pianificatore_to_general_settings.php');
    $migrazione->up();

    app()->forgetInstance(GeneralSettings::class);
    $dopo = app(GeneralSettings::class);

    expect($dopo->portale_condomini)->toBeFalse()
        ->and($dopo->pianificatore_interno)->toBeTrue()
        ->and(DB::table('settings')->where('group', 'general')->whereIn('name', ['portale_condomini', 'pianificatore_interno'])->count())->toBe(2);
});
