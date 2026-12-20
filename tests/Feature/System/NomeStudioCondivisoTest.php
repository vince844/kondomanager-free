<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il nome dello studio (`studio_nome`) arriva anche alle pagine del profilo, che dalla 1.13.0-beta.5 stanno nel telaio secondo chi entra
 * (`TelaioSecondoIlRuolo`), a chiunque sia entrato, anche senza un ruolo. Il resto della prop (gli spazi ai lati, il vuoto, l'ospite, la dashboard dello
 * studio e quella del portale) lo prova `tests/Feature/Cornice/PropsDellaCorniceTest.php`.
 */

use App\Models\User;
use App\Settings\PrintSettings;
use Inertia\Testing\AssertableInertia as Assert;

it('il profilo riceve il nome dello studio senza gli spazi ai lati, e null quando è fatto di soli spazi', function () {
    $stampe = app(PrintSettings::class);
    $stampe->studio_nome = '  Studio Vecchio  ';
    $stampe->save();

    // Dalla 1.13.0-beta.5 la pagina è dello studio: un account senza ruolo è del portale e va al suo profilo (`portale.rimanda`). Qui l'account è di
    // una collaboratrice.
    $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole(\App\Enums\Role::COLLABORATORE->value);

    $this->actingAs($utente)->get('/settings/profile')->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('settings/Profile')->where('studio_nome', 'Studio Vecchio'));

    $stampe->studio_nome = '   ';
    $stampe->save();

    $this->actingAs($utente)->get('/settings/profile')->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->where('studio_nome', null));
});
