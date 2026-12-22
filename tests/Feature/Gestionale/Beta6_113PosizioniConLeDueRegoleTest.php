<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Posizioni dei condòmini» (§ 9 e § 10 del rendiconto) con le due regole dei saldi degli anni prima, una per i debiti e una per i crediti (PR 86,
 * Coda 782). Un credito di prima che ha ridotto una rata ordinaria si segna come con il metodo «prima rata» di una volta. Con i debiti nella rata 0 e i
 * crediti «A esaurimento», `metodo_distribuzione` è «rata 0», e la lettura comune dei debiti (`LetturaDebiti`) non cercava la parte di prima nelle rate.
 * Le cifre: un preventivo di € 240,00 in due rate da € 120,00, il credito di Ugo di − € 50,00. Centesimi; positivo = debito, negativo = credito.
 */

use App\Services\Gestionale\PosizioniDeiCondomini;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/LetturaDebitiProva.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

it('debiti nella rata 0 e crediti «A esaurimento»: il credito di € 50,00 nella rata 1 si segna come credito di prima, e l\'importo non si divide', function () {
    $this->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 2, 'rata_zero', [['ugo', 'A', -5000]], 24000,
        pregresso: ['debiti' => ['modo' => 'rata_zero'], 'crediti' => ['modo' => 'esaurimento']]);
    lcdEmetti($this, $s, [1, 2], '2026-01-02');
    $this->travelTo('2027-03-01 10:00:00');

    $r = app(PosizioniDeiCondomini::class)->posizioni($s['c'], $s['e'])['righe'][0];
    $crediti = app(PosizioniDeiCondomini::class)->crediti($s['c'], $s['e'], 'scaduto')['righe'];

    expect([$r['ordinarie'], $r['precedenti'], $r['totale'], $r['pregresso_nella_rata']])->toBe([19000, 0, 19000, true])
        ->and(collect($crediti)->map(fn ($x) => [$x['numero_rata'], $x['importo'], $x['pregresso_nella_rata']])->all())->toBe([[1, 7000, true], [2, 12000, false]]);
});

it('debiti nella rata 0 e crediti nella rata 0, con la chiave delle regole: nessuna rata ordinaria ha una parte di prima', function () {
    $this->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 2, 'rata_zero', [['ugo', 'A', -5000]], 24000,
        pregresso: ['debiti' => ['modo' => 'rata_zero'], 'crediti' => ['modo' => 'rata_zero']]);
    lcdEmetti($this, $s, [1, 2], '2026-01-02');
    $this->travelTo('2027-03-01 10:00:00');

    $crediti = app(PosizioniDeiCondomini::class)->crediti($s['c'], $s['e'], 'scaduto')['righe'];
    expect(collect($crediti)->map(fn ($x) => [$x['numero_rata'], $x['importo'], $x['pregresso_nella_rata']])->all())->toBe([[1, 12000, false], [2, 12000, false]]);
});
