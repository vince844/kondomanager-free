<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Una data di confronto mandata come elenco dà un errore di convalida, mai una pagina 500 (Coda 256).
 *
 * Con le librerie di prima le regole `after:` e `after_or_equal:` con un campo di confronto mandato come elenco (`data_inizio[]=…`) lanciavano un
 * `TypeError`, e le pagine che hanno due date rispondevano 500. La versione di oggi dà un errore di convalida: la prova lo tiene, per il giorno
 * in cui la libreria cambiasse ancora.
 *
 * Cosa NON copre: le altre regole che confrontano due campi, i moduli che non passano da queste regole e il contenuto del messaggio.
 */

use App\Enums\Role;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Validator;

it('con il campo di confronto mandato come elenco il validatore dice l\'errore e non lancia', function (string $regole) {
    $validatore = Validator::make(
        ['data_inizio' => ['2026-01-01'], 'data_fine' => '2026-12-31'],
        ['data_inizio' => 'required|date', 'data_fine' => $regole],
    );

    expect($validatore->fails())->toBeTrue()
        ->and($validatore->errors()->has('data_inizio'))->toBeTrue();
})->with([
    'after' => ['required|date|after:data_inizio'],
    'after_or_equal' => ['required|date|after_or_equal:data_inizio'],
    'date_format e after' => ['required|date_format:Y-m-d|after:data_inizio'],
]);

it('l\'agenda e la modifica dell\'esercizio con la data a elenco rispondono con l\'errore sul campo, mai 500', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::AMMINISTRATORE->value);

    $this->actingAs($admin)->getJson(route('admin.eventi.index').'?date_from[]=2026-11-01&date_to=2026-11-30')
        ->assertStatus(422)
        ->assertJsonValidationErrors('date_from');

    // Fino alla decisione 1216 qui c'era «Nuovo esercizio», che non c'è più: le stesse due date le ha la modifica dell'esercizio.
    $condominio = Condominio::factory()->create();
    $esercizio = Esercizio::factory()->create(['condominio_id' => $condominio->id, 'nome' => 'Esercizio 2026', 'descrizione' => 'Anno 2026',
        'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => Esercizio::IN_CORSO]);

    $this->actingAs($admin)->putJson(route('admin.gestionale.esercizi.update', [$condominio, $esercizio]), [
        'nome' => 'Esercizio 2026 bis', 'descrizione' => 'Anno 2026', 'data_inizio' => ['2026-01-01'], 'data_fine' => '2026-12-31',
    ])->assertStatus(422)->assertJsonValidationErrors('data_inizio');

    // Niente di scritto: il nome e le date sono quelli di prima.
    expect($esercizio->fresh()->nome)->toBe('Esercizio 2026')
        ->and($esercizio->fresh()->data_inizio->toDateString())->toBe('2026-01-01');
});
