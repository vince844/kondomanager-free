<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il tasso legale del 2027 nel programma (Coda 1090): 3,40 % dal 1° gennaio 2027, D.M. Economia e finanze 14/12/2026, G.U. Serie generale n. 291 del
 * 15/12/2026, art. 1. Il caso è Via Verdi: Neri, € 300,00 della rata 1 scaduta il 31/03/2026, mai versati.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/AccessoriScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    adbAdmin($this);
    $this->withoutVite();
});

it('gli interessi a cavallo del 2026 e del 2027 usano 1,60 % e 3,40 %, senza chiedere un tasso scritto a mano', function () {
    $s = accViaVerdi($this);
    $this->travelTo('2027-01-31 10:00:00');

    $r = accProposta($this, $s, ['Neri'])->assertOk()->json();
    $riga = accDi($r, $s, 'Neri')['righe'][0];

    // 300,00 × 1,60 % × 275/365 = 3,616438 (dal 01/04 al 31/12/2026) + 300,00 × 3,40 % × 31/365 = 0,866301 (gennaio 2027) = 4,482739 → € 4,48.
    expect($riga['interessi'])->toBe(448)
        ->and(array_map(fn ($t) => [$t['dal'], $t['al'], str_replace("\u{00A0}", ' ', (string) ($t['etichetta'] ?? $t['tasso'] ?? ''))], $riga['tratti']))
        ->toBe([['2026-04-01', '2026-12-31', '1,60 %'], ['2027-01-01', '2027-01-31', '3,40 %']])
        ->and($r['tassi_a_mano'])->toBe([]);
});
