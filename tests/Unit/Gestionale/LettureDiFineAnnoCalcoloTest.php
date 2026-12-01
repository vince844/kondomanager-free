<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il calcolo delle letture di fine anno (`LettureDiFineAnno::calcola`): il consumo è finale meno iniziale. I casi stanno in
 * `tests/Fixtures/letture_di_fine_anno.json`, letta anche dal calcolo della pagina (`lettureDiFineAnno.test.ts`): le stesse cifre e le stesse frasi.
 */

use App\Services\Gestionale\LettureDiFineAnno;

$casi = json_decode(file_get_contents(__DIR__ . '/../../Fixtures/letture_di_fine_anno.json'), true, 512, JSON_THROW_ON_ERROR)['casi'];

it('il calcolo delle letture', function (array $caso) {
    $numero = fn ($v) => $v === null ? null : (float) $v;
    $esito = LettureDiFineAnno::calcola($numero($caso['generale']), $caso['righe'], $caso['unita'], $numero($caso['generale_iniziale']), $caso['iniziale_richiesta']);
    $attesi = $caso['attesi'];

    expect($esito['errori'])->toBe($attesi['errori'])
        ->and($esito['percentuali'])->toEqual($attesi['percentuali'])
        ->and($esito['differenza_lettura'])->toEqual($attesi['differenza_lettura'])
        ->and($esito['consumi'])->toEqual($attesi['consumi'])
        ->and($esito['consumo_generale'])->toEqual($attesi['consumo_generale']);
})->with(array_combine(array_column($casi, 'che_cosa'), array_map(fn ($c) => [$c], $casi)));

it('senza dirlo, l\'iniziale è richiesta', function () {
    $esito = LettureDiFineAnno::calcola(10000.0, [
        ['tabella_id' => 1, 'nome' => 'Ascensore', 'modo' => 'lettura', 'lettura' => 5000],
        ['tabella_id' => 2, 'nome' => 'Luci scale', 'modo' => 'differenza'],
    ]);

    expect($esito['percentuali'])->toBe([])
        ->and($esito['errori'])->toBe([
            'Manca la lettura iniziale di «Ascensore»: scrivila, 0 se hai già il consumo.',
            'Manca la lettura iniziale del contatore generale: scrivila, 0 se hai già il consumo.',
        ]);
});

it('tolta la colonna delle iniziali, le finali si leggono come consumi e le percentuali cambiano', function () {
    // Le stesse letture finali di una voce, con le iniziali e senza (com'è dopo il `down()` della migrazione `lettura_iniziale`).
    $righe = fn (?float $ascensore, ?float $termico) => [
        ['tabella_id' => 1, 'nome' => 'Ascensore', 'modo' => 'lettura', 'lettura_iniziale' => $ascensore, 'lettura' => 17000],
        ['tabella_id' => 2, 'nome' => 'Impianto termico', 'modo' => 'lettura', 'lettura_iniziale' => $termico, 'lettura' => 5000],
        ['tabella_id' => 3, 'nome' => 'Luci scale', 'modo' => 'differenza'],
    ];

    expect(LettureDiFineAnno::calcola(50000.0, $righe(12000, 3000), 'kWh', 40000.0, false)['percentuali'])->toEqual([1 => 50.0, 2 => 20.0, 3 => 30.0])
        ->and(LettureDiFineAnno::calcola(50000.0, $righe(null, null), 'kWh', null, false)['percentuali'])->toEqual([1 => 34.0, 2 => 10.0, 3 => 56.0]);
});

