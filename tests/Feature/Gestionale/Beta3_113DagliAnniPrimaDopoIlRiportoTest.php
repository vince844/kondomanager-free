<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 995: la riga «Dagli anni prima» dell'estratto conto non conta due volte le rate che «Approva il 2026» ha portato nel saldo.
 *
 * Il caso: Bianchi ha la quarta rata del 2026 da € 300,00 con € 100,00 versati, quindi € 200,00 da pagare, e un conguaglio di € 100,00. Con «Tutto nel 2027
 * come saldo» i € 200,00 passano nei saldi del 2027 con il conguaglio, € 300,00 in tutto. La quota della rata resta nel 2026 segnata con la chiusura: il suo
 * versato comprende il riportato (`RataQuote::ricalcolaStato`), quindi il residuo è zero e la regola delle rate degli anni prima
 * (`RiepilogoDellApertura::residuiDegliAnniPrima`) non la prende. La riga dice € 300,00 una volta sola, non € 200,00 di rate più € 300,00 di saldo.
 * Con «Restano sulle rate» la rata resta da pagare nel 2026 e il saldo è il solo conguaglio: la riga dice € 200,00 di rate e € 100,00 di saldo, sempre € 300,00.
 * Dopo «Annulla l'approvazione» la rata torna fra quelle da pagare.
 *
 * Non copre: la stampa del riepilogo dell'apertura (stessa regola, `rateDegliAnniPrima`), il portale.
 */

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\RiepilogoDellApertura;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
});

/** La riga rapida dell'estratto conto di una persona, con l'esercizio in corso (il 2027) in testa. */
function dapRiga($test, array $s, string $chi): ?array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone'][$chi]]))
        ->assertOk()->viewData('page')['props']['riga_rapida'];
}

/** Ciò che la riga dice in tutto: le rate degli anni prima più i saldi riportati. */
function dapTotale(?array $riga): int
{
    return $riga === null ? 0 : (int) $riga['rate_totale_cents'] + (int) array_sum(array_column($riga['saldi'], 'importo_cents'));
}

it('995 — «Tutto nel 2027 come saldo»: la rata portata non è più fra le rate del 2026, e la riga dice € 300,00 una volta sola', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);

    $riga = dapRiga($this, $s, 'bianchi');

    expect($riga['rate'])->toBe([])->and($riga['rate_totale_cents'])->toBe(0)
        ->and(array_sum(array_column($riga['saldi'], 'importo_cents')))->toBe(30000)
        ->and(dapTotale($riga))->toBe(30000)
        ->and(RiepilogoDellApertura::residuiDegliAnniPrima($s['e27']->fresh(), (int) $s['persone']['bianchi']->id))->toBe([]);
});

it('995 — «Restano sulle rate»: € 200,00 di rate del 2026 e € 100,00 di saldo, sempre € 300,00', function () {
    $s = chiCaso($this);
    chiApprova($this, $s, ['rate_non_pagate' => ChiusuraEsercizio::RESTANO]);

    $riga = dapRiga($this, $s, 'bianchi');

    expect($riga['rate'])->toHaveCount(1)->and($riga['rate'][0]['anno'])->toBe('2026')->and($riga['rate'][0]['totale_cents'])->toBe(20000)
        ->and(array_sum(array_column($riga['saldi'], 'importo_cents')))->toBe(10000)
        ->and(dapTotale($riga))->toBe(30000);
});

it('995 — prima di «Approva» la riga dice la rata del 2026; dopo «Annulla l\'approvazione» la rata torna, e il saldo del riporto non c\'è più', function () {
    $s = chiCaso($this);
    $prima = dapRiga($this, $s, 'bianchi');
    expect($prima['rate'][0]['totale_cents'])->toBe(20000)->and($prima['saldi'])->toBe([]);

    chiApprova($this, $s);
    expect(dapTotale(dapRiga($this, $s, 'bianchi')))->toBe(30000);

    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
    $dopo = dapRiga($this, $s, 'bianchi');

    expect($dopo['rate'][0]['totale_cents'])->toBe(20000)->and($dopo['saldi'])->toBe([]);
});
