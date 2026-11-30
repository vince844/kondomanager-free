<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Giro di sicurezza della 1.11.0-beta.39, Coda 186: `/condomini/options` era dichiarata senza
 * alcun middleware, e la copriva solo l'ordine di dichiarazione (`Route::resource('/condomini')`
 * stava prima e intercettava «options» come se fosse un `{condominio}`). Bastava che qualcuno
 * spostasse le due rotte di posto perché un ospite ricevesse l'elenco completo dei condomìni.
 * `CondominioController::options()` e `useCondominiOptions.ts` (mai importato) sono stati tolti
 * insieme alla rotta.
 */

use App\Models\Condominio;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('un ospite su condomini/options non riceve mai l\'elenco dei condomìni', function () {
    // La rotta «options» non esiste più, e nemmeno una lettura di `/condomini/{condominio}` (la
    // scheda non è mai stata scritta): l'indirizzo è quello della modifica e dell'eliminazione, che
    // a una lettura rispondono «metodo non ammesso». Il difetto che la Coda 186 correggeva è un 200
    // con l'elenco dei condomìni: qui non c'è né il 200 né il nome.
    $condominio = Condominio::factory()->create(['nome' => 'Condominio da non mostrare']);

    $this->getJson('/condomini/options')
        ->assertStatus(405)
        ->assertDontSee($condominio->nome);

    $this->get('/condomini/options')
        ->assertStatus(405)
        ->assertDontSee($condominio->nome);
});
