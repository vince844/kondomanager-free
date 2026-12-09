<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, la pagina «Esercizi contabili».
 *
 * Coda 988 (decisione 1193): l'elenco parte dal più nuovo. Nel condominio 248, dopo due aperture, la pagina mostrava 2024, 2025, 2026: l'ordine di
 * partenza era per nome, crescente. Ora è per data di inizio, decrescente, e le intestazioni ordinabili restano come sono.
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/../Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
    $this->c = b52tCondominio()['c'];
    // I nomi non seguono le date: per nome il «Consuntivo 2026» verrebbe prima dell'«Esercizio 2024».
    foreach ([['Esercizio 2024', '2024-01-01', '2024-12-31', 'terminato'], ['Consuntivo 2026', '2026-01-01', '2026-12-31', 'aperto'],
        ['Esercizio 2025', '2025-01-01', '2025-12-31', 'terminato']] as [$nome, $dal, $al, $stato]) {
        Esercizio::query()->where('condominio_id', $this->c->id)->where('data_inizio', $dal)->delete();
        Esercizio::factory()->create(['condominio_id' => $this->c->id, 'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $stato]);
    }
});

/** I nomi degli esercizi del condominio nell'ordine della pagina. */
function pgeNomi($test, array $parametri = []): array
{
    $nomi = [];
    $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.index', [$test->c] + $parametri))->assertOk()
        ->assertInertia(function (Assert $p) use (&$nomi) {
            $p->component('gestionale/esercizi/EserciziList');
            $nomi = collect($p->toArray()['props']['esercizi'])->pluck('nome')->filter(fn ($n) => in_array($n, ['Esercizio 2024', 'Esercizio 2025', 'Consuntivo 2026'], true))->values()->all();
        });

    return $nomi;
}

it('Coda 988 — la pagina parte dal più nuovo: il 2026 in corso sopra, poi il 2025 e il 2024, qualunque sia il nome', function () {
    expect(pgeNomi($this))->toBe(['Consuntivo 2026', 'Esercizio 2025', 'Esercizio 2024']);

    // La freccia non si accende per l'ordine di partenza, come negli altri elenchi che partono decrescenti: la pagina riceve sort e direction vuoti.
    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.index', [$this->c]))
        ->assertInertia(fn (Assert $p) => $p->where('sort', null)->where('direction', null));
});

it('Coda 988 — le intestazioni ordinabili restano: per nome crescente e per inizio crescente, quando si chiedono', function () {
    expect(pgeNomi($this, ['sort' => 'nome', 'direction' => 'asc']))->toBe(['Consuntivo 2026', 'Esercizio 2024', 'Esercizio 2025'])
        ->and(pgeNomi($this, ['sort' => 'data_inizio', 'direction' => 'asc']))->toBe(['Esercizio 2024', 'Esercizio 2025', 'Consuntivo 2026']);
});
