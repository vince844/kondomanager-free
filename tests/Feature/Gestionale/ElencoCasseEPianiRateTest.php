<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Due elenchi del gestionale: le casse dicono quante righe per pagina mostrano (il menu in fondo alla tabella scriveva
 * «undefined»), e la ricerca dei piani rate filtra davvero per nome.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

it('l\'elenco delle casse manda le righe per pagina', function () {
    $s = b52tScenario($this);

    $r = $this->actingAs($this->user)->get(route('admin.gestionale.casse.index', $s['c']))->assertOk();

    expect($r->viewData('page')['props']['meta']['per_page'] ?? null)->toBeInt()->toBeGreaterThan(0);
});

it('la ricerca dei piani rate filtra per nome, e il filtro resta nella pagina', function () {
    $s = b52tScenario($this);
    // Un secondo piano nello stesso esercizio, copiato dal primo: la rotta di creazione non ne accetta due sulle stesse voci.
    b52tPiano($this, $s)->replicate()->fill(['nome' => 'Straordinaria tetto'])->save();

    $nomi = fn (array $query) => collect($this->actingAs($this->user)
        ->get(route('admin.gestionale.esercizi.piani-rate.index', array_merge(['condominio' => $s['c'], 'esercizio' => $s['e']], $query)))
        ->assertOk()->viewData('page')['props']['pianiRate'])->pluck('nome')->sort()->values()->all();

    expect($nomi([]))->toBe(['Preventivo 2026', 'Straordinaria tetto'])
        ->and($nomi(['nome' => 'straord']))->toBe(['Straordinaria tetto'])
        ->and($nomi(['nome' => 'niente di simile']))->toBe([]);
});
