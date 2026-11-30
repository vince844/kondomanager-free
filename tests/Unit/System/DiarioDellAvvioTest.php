<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La lettura del diario dell'avvio (Coda 625): lo legge chi mostra l'ultimo avvio. Un file assente o rotto vuol dire «non so»,
 * mai un errore.
 */

use App\Support\DiarioDellAvvio;

function ddaFile(string $contenuto): string
{
    // Ogni file ha il prefisso di questo processo, così la pulizia non tocca quelli di altri.
    $file = ddaPrefisso().uniqid('', true).'.json';
    file_put_contents($file, $contenuto);

    return $file;
}

function ddaPrefisso(): string
{
    return sys_get_temp_dir().'/km-diario-letto-'.getmypid().'-';
}

afterEach(function () {
    array_map('unlink', glob(ddaPrefisso().'*') ?: []);
});

function ddaAvvio(array $passi, ?string $esito = null, ?string $fine = null): string
{
    return ddaFile(json_encode(['avvii' => [
        ['versione' => '1.0.0', 'inizio' => '2026-11-29T10:00:00+00:00', 'fine' => '2026-11-29T10:00:30+00:00', 'esito' => 'riuscito', 'passi' => []],
        ['versione' => '1.1.0', 'inizio' => '2026-11-30T02:12:00+00:00', 'fine' => $fine, 'esito' => $esito, 'passi' => $passi],
    ]]));
}

it('un passo con l\'inizio e senza la fine è un avvio interrotto lì', function () {
    $diario = new DiarioDellAvvio(ddaAvvio([
        ['nome' => 'Cartelle', 'inizio' => '2026-11-30T02:12:00+00:00', 'fine' => '2026-11-30T02:12:01+00:00', 'esito' => 'fatto'],
        ['nome' => 'Cache', 'inizio' => '2026-11-30T02:12:40+00:00', 'fine' => null, 'esito' => null],
    ]));

    expect($diario->ultimoPasso())->toBe(['nome' => 'Cache', 'esito' => 'interrotto', 'codice' => null])
        ->and($diario->ultimoAvvio())->toBe([
            'versione' => '1.1.0', 'inizio' => '2026-11-30T02:12:00+00:00', 'fine' => null, 'esito' => 'interrotto',
            'passo' => 'Cache', 'codice' => null, 'secondi' => null,
        ]);
});

it('un avvio riuscito dice quanto è durato, e l\'ultimo passo è fatto', function () {
    $diario = new DiarioDellAvvio(ddaAvvio(
        [['nome' => 'Processi', 'inizio' => '2026-11-30T02:12:48+00:00', 'fine' => null, 'esito' => null]],
        'riuscito',
        '2026-11-30T02:12:48+00:00',
    ));

    expect($diario->ultimoPasso()['esito'])->toBe('fatto')
        ->and($diario->ultimoAvvio()['esito'])->toBe('riuscito')
        ->and($diario->ultimoAvvio()['secondi'])->toBe(48);
});

it('un avvio fallito dice il passo e il codice, senza le righe dell\'uscita', function () {
    $diario = new DiarioDellAvvio(ddaAvvio(
        [['nome' => 'Aggiornamento del database', 'inizio' => '2026-11-30T02:12:10+00:00', 'fine' => '2026-11-30T02:12:20+00:00', 'esito' => 'fallito', 'codice' => 1, 'uscita' => ['SQLSTATE riga riservata']]],
        'fallito',
        '2026-11-30T02:12:20+00:00',
    ));

    $avvio = $diario->ultimoAvvio();
    expect($avvio['esito'])->toBe('fallito')->and($avvio['codice'])->toBe(1)->and($avvio['passo'])->toBe('Aggiornamento del database')
        ->and(json_encode($avvio))->not->toContain('riservata');
});

it('senza file, o con un file che non si capisce, non sa e non si rompe', function (?string $contenuto) {
    $file = $contenuto === null ? sys_get_temp_dir().'/km-diario-che-non-c-e-'.uniqid() : ddaFile($contenuto);
    $diario = new DiarioDellAvvio($file);

    expect($diario->ultimoAvvio())->toBeNull()->and($diario->ultimoPasso())->toBeNull();
})->with([
    'assente' => null,
    'JSON rotto' => '{"avvii": [',
    'senza avvii' => '{"avvii": []}',
    'altra forma' => '["ciao"]',
    'un avvio che non è un oggetto' => '{"avvii": ["x"]}',
]);
