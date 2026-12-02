<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Actions\PianoRate\GenerateRateQuotesAction;

it('distribuisce i centesimi residui sulle prime rate', function (int $totale, int $numeroRate, array $atteso) {
    $quote = array_map(fn ($rata) => GenerateRateQuotesAction::fettina($totale, $numeroRate, $rata), range(1, $numeroRate));
    expect($quote)->toBe($atteso);
})->with([
    [1000, 3, [334, 333, 333]],
    [-1000, 3, [-334, -333, -333]],
    [120000, 3, [40000, 40000, 40000]],
    [2, 3, [1, 1, 0]],
    [1001, 3, [334, 334, 333]],
    [-7, 3, [-3, -2, -2]],
    [100, 4, [25, 25, 25, 25]],
    [7, 1, [7]],
    [0, 3, [0, 0, 0]],
]);

it('ripartisce la quota individuale al centesimo secondo i pesi', function (int $totale, array $pesi, array $atteso) {
    expect(GenerateRateQuotesAction::ripartisci($totale, $pesi))->toBe($atteso);
})->with([
    [35001, [5000, 3000, 2000], [17501, 10500, 7000]],
    [65000, [5000, 3000, 2000], [32500, 19500, 13000]],
    [-35001, [5000, 3000, 2000], [-17501, -10500, -7000]],
    [120000, [3334, 3333, 3333], [40008, 39996, 39996]],
    [120000, [600000, 300000, 300000], [60000, 30000, 30000]],
    [1000, [1, 1, 1], [334, 333, 333]],
]);
