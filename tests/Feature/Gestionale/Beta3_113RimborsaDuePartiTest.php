<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, decisione 1365 (2): «Rimborsa» su un acconto fatto di due parti. La finestra propone la divisione (prima l'acconto utile, poi quello per
 * l'anno dopo) e l'amministratore la può cambiare: il server riceve «di cui per il 2027» e non sceglie al posto suo.
 *
 * Il caso: Bianchi ha € 150,00 di acconto nella «Gestione ordinaria», € 100,00 utili (versati il 10/06/2026) e € 50,00 per le rate del 2027 (versati il
 * 10/12/2026). Oggi è il 12/12/2026.
 */

use App\Services\Gestionale\AccontiDellePersone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il caso. `utile` e `anno_dopo` sono i due versamenti di Bianchi nell'ordinaria, in euro; vuoto per nessuno. */
function rdpCaso($test, string $utile = '100.00', string $annoDopo = '50.00'): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'esercizi' => [['2026', '2026-01-01', '2026-12-31']], 'rate' => 4, 'prima_scadenza' => '2026-02-15',
        'preventivo' => 72000, 'oggi' => '2026-01-10 10:00:00']);
    $test->travelTo('2026-12-12 10:00:00');
    if ($utile !== '') {
        rdpVersa($test, $s, $utile, '2026-06-10')->assertSessionHasNoErrors();
    }
    if ($annoDopo !== '') {
        rdpVersa($test, $s, $annoDopo, '2026-12-10', ['acconto_anno_dopo' => true])->assertSessionHasNoErrors();
    }
    AccontiDellePersone::dimentica();

    return $s;
}

function rdpVersa($test, array $s, string $importo, string $data, array $in = [])
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), $in + [
        'acconto' => true, 'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $data, 'importo_totale' => $importo,
        'descrizione' => 'Bonifico', 'gestione_id' => $s['ordinaria']->id, 'dettaglio_pagamenti' => [],
    ]);
}

/** Il rimborso dalla rotta della finestra. `$diCui` null: il campo non parte. */
function rdpRimborsa($test, array $s, string $importo, ?string $diCui)
{
    $campi = ['cassa_id' => $s['cassa']->id, 'importo' => $importo, 'data' => '2026-12-12', 'nota' => null];
    if ($diCui !== null) {
        $campi['di_cui_anno_dopo'] = $diCui;
    }

    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.anagrafiche.acconti.rimborsa', [$s['c'], $s['persone']['bianchi']->id, $s['ordinaria']->id]), $campi);
}

/** Le scritture del rimborso, dalla più vecchia: [quanto esce dall'acconto, con il segno «per l'anno dopo»]. */
function rdpRimborsi(): array
{
    return DB::table('scritture_contabili as sc')->join('righe_scritture as rs', 'rs.scrittura_id', '=', 'sc.id')->where('sc.tipo_movimento', 'rimborso_condomino')
        ->where('rs.tipo_riga', 'dare')->whereNull('sc.deleted_at')->orderBy('sc.id')->get(['rs.importo', 'sc.acconto_anno_dopo'])
        ->map(fn ($r) => [(int) $r->importo, (bool) $r->acconto_anno_dopo])->all();
}

function rdpLettura(array $s): array
{
    AccontiDellePersone::dimentica();
    $l = app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id)[0] ?? null;

    return $l === null ? [] : array_intersect_key($l, array_flip(['saldo', 'anno_dopo', 'utile']));
}

/** Quante righe hanno le tabelle che un rimborso scrive. */
function rdpConta(): array
{
    return ['scritture' => DB::table('scritture_contabili')->count(), 'righe' => DB::table('righe_scritture')->count()];
}

it('il GET della finestra dice l\'anno della parte per l\'anno dopo; senza quella parte niente anno', function () {
    $s = rdpCaso($this);
    $finestra = fn () => $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $s['persone']['bianchi']->id, $s['ordinaria']->id]))
        ->assertOk()->json('acconto');

    expect($finestra())->toMatchArray(['saldo' => 15000, 'anno_dopo' => 5000, 'utile' => 10000, 'anno_seguente' => '2027']);

    $solo = rdpCaso($this, '80.00', '');
    $json = $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$solo['c'], $solo['persone']['bianchi']->id, $solo['ordinaria']->id]))->json('acconto');
    expect($json)->toMatchArray(['saldo' => 8000, 'anno_dopo' => 0, 'utile' => 8000, 'anno_seguente' => null]);
});

it('la divisione proposta: € 120,00 sono € 100,00 dall\'acconto utile e € 20,00 da quello per il 2027, due scritture, la seconda con il segno', function () {
    $s = rdpCaso($this);

    rdpRimborsa($this, $s, '120,00', '20,00')->assertSessionHasNoErrors()->assertRedirect();

    expect(rdpRimborsi())->toBe([[10000, false], [2000, true]])
        ->and(rdpLettura($s))->toBe(['saldo' => 3000, 'anno_dopo' => 3000, 'utile' => 0]);
});

it('la divisione cambiata: tutti i € 50,00 dall\'acconto per il 2027 e € 70,00 da quello utile', function () {
    $s = rdpCaso($this);

    rdpRimborsa($this, $s, '120,00', '50,00')->assertSessionHasNoErrors();

    expect(rdpRimborsi())->toBe([[7000, false], [5000, true]])
        // Resta l'acconto utile, € 30,00, che la prima rata del 2026 può scalare.
        ->and(rdpLettura($s))->toBe(['saldo' => 3000, 'anno_dopo' => 0, 'utile' => 3000]);
});

it('la divisione cambiata anche sotto l\'acconto utile: € 60,00 tutti dall\'acconto per il 2027 fino a € 50,00, il resto dall\'utile', function () {
    $s = rdpCaso($this);

    rdpRimborsa($this, $s, '60,00', '50,00')->assertSessionHasNoErrors();

    expect(rdpRimborsi())->toBe([[1000, false], [5000, true]])
        ->and(rdpLettura($s))->toBe(['saldo' => 9000, 'anno_dopo' => 0, 'utile' => 9000]);
});

it('con tutte e due le parti, senza il campo: rifiuto con la frase, e niente di scritto', function () {
    $s = rdpCaso($this);
    $prima = rdpConta();

    rdpRimborsa($this, $s, '120,00', null)
        ->assertSessionHasErrors(['di_cui_anno_dopo' => 'Scegli quanto del rimborso viene dall\'acconto per il 2027: Bianchi ha € 100,00 di acconto utile e € 50,00 per il 2027.']);

    expect(rdpConta())->toBe($prima)->and(rdpRimborsi())->toBe([])
        ->and(rdpLettura($s))->toBe(['saldo' => 15000, 'anno_dopo' => 5000, 'utile' => 10000]);
});

it('una divisione fuori dai limiti si rifiuta con la frase che dice che cosa fare, e non scrive niente', function (string $importo, string $diCui, string $frase) {
    $s = rdpCaso($this);
    $prima = rdpConta();

    rdpRimborsa($this, $s, $importo, $diCui)->assertSessionHasErrors(['di_cui_anno_dopo' => $frase]);

    expect(rdpConta())->toBe($prima)->and(rdpRimborsi())->toBe([]);
})->with([
    'oltre l\'acconto per il 2027' => ['120,00', '60,00', 'Dall\'acconto per il 2027 puoi rimborsare al massimo € 50,00: è quanto ne resta.'],
    'sotto zero'                   => ['120,00', '-10,00', 'Quanto viene dall\'acconto per il 2027 non può essere sotto zero.'],
    'più del rimborso'             => ['30,00', '40,00', 'Quanto viene dall\'acconto per il 2027 non può superare il rimborso, € 30,00.'],
    'oltre l\'acconto utile'       => ['120,00', '10,00', 'Dall\'acconto utile puoi rimborsare al massimo € 100,00: scrivi almeno € 20,00 da quello per il 2027.'],
]);

it('con una parte sola il campo non serve e tutto va come prima', function (string $utile, string $annoDopo, string $importo, array $scritture) {
    $s = rdpCaso($this, $utile, $annoDopo);

    rdpRimborsa($this, $s, $importo, null)->assertSessionHasNoErrors();

    expect(rdpRimborsi())->toBe($scritture);
})->with([
    'solo l\'acconto utile'          => ['150.00', '', '60,00', [[6000, false]]],
    'solo quello per l\'anno dopo'   => ['', '50.00', '20,00', [[2000, true]]],
]);
