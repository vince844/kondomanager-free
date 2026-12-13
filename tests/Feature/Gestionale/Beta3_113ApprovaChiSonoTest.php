<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * «Chi sono» del passo «Rate non pagate» di «Approva il 2026» (1.13.0-beta.3, tappa 5): la prop `rate_non_pagate.chi`, letta dal riporto.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('«Chi sono»: le rate non pagate per persona, con gestione, rata, scadenza e residuo, e il collegamento all\'estratto conto, dal totale più alto', function () {
    $s = chiCaso($this, ['pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 10000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 25000]]]);
    $p = (function () use ($s) {
        $r = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]));
        $r->assertOk();

        return $r->viewData('page')['props'];
    })();
    $chi = $p['rate_non_pagate']['chi'];

    expect($chi)->toHaveCount(2)->and($chi[0]['nome'])->toBe('Bianchi')->and($chi[0]['totale'])->toBe(20000)->and($chi[1]['nome'])->toBe('Rossi')->and($chi[1]['totale'])->toBe(5000)
        ->and($chi[0]['rate'])->toHaveCount(1)->and($chi[0]['rate'][0])->toMatchArray(['numero' => 4, 'residuo' => 20000])
        ->and($chi[0]['rate'][0]['gestione'])->toBeString()->and($chi[0]['rate'][0]['scadenza'])->toMatch('/^\d{4}-\d{2}-\d{2}$/')
        ->and($chi[0]['href'])->toBe(route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $s['c']->id, 'anagrafica' => $chi[0]['anagrafica_id']], false))
        // La somma delle persone è il totale della frase: stessa lettura, niente altra.
        ->and(array_sum(array_column($chi, 'totale')))->toBe($p['rate_non_pagate']['totale']);
});
