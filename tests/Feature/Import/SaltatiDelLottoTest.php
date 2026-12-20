<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\ImportBatch;
use App\Models\ImportBatchItem;
use App\Services\Import\SaltatiDelLotto;

/**
 * «Saltati» nell'esito erano tre fatti diversi sotto un numero solo, e la spiegazione («identici a quello che c'era») in un condominio appena
 * nato era falsa. Qui si provano i tre conti, con il registro come lo scrivono i livelli.
 */
function lottoCheSalta(array $livelli, array $registro = []): ImportBatch
{
    $lotto = ImportBatch::create([
        'sorgente' => 'danea', 'stato' => ImportBatch::STATO_COMPLETATO, 'condominio_id' => Condominio::factory()->create()->id,
        'rapporto' => ['livelli' => array_map(fn (array $l) => $l + ['creati' => 0, 'uniti' => 0, 'saltati' => 0, 'avvisi' => []], $livelli)],
    ]);

    foreach ($registro as [$livello, $azione, $tipo, $id]) {
        ImportBatchItem::create(['import_batch_id' => $lotto->id, 'livello' => $livello, 'azione' => $azione, 'importabile_type' => $tipo, 'importabile_id' => $id]);
    }

    return $lotto;
}

it('la stessa unità scritta in due file è «ripetuta»; quella che c\'era prima è «già in archivio», contata una volta', function () {
    $lotto = lottoCheSalta(
        [['livello' => 'condominio', 'uniti' => 1], ['livello' => 'unita', 'creati' => 1, 'saltati' => 4]],
        [
            ['unita', 'creato', Immobile::class, 10],
            ['unita', 'saltato', Immobile::class, 10],   // la stessa, dal secondo file
            ['unita', 'saltato', Immobile::class, 7],
            ['unita', 'saltato', Immobile::class, 7],    // c'era, e sta in due file
            ['unita', 'saltato', Immobile::class, 8],
        ],
    );

    expect(SaltatiDelLotto::perLivello($lotto))->toBe(['unita' => ['gia' => 2, 'ripetuti' => 2, 'fuori' => 0]]);
});

it('in un condominio nuovo una persona può esserci già: è in rubrica per un altro condominio', function () {
    $lotto = lottoCheSalta(
        [['livello' => 'condominio', 'creati' => 1], ['livello' => 'soggetti', 'creati' => 1, 'saltati' => 1]],
        [['soggetti', 'creato', Anagrafica::class, 1], ['soggetti', 'saltato', Anagrafica::class, 2]],
    );

    expect(SaltatiDelLotto::perLivello($lotto)['soggetti'])->toBe(['gia' => 1, 'ripetuti' => 0, 'fuori' => 0]);
});

it('ciò che non è entrato, e un avviso dice perché, non passa per «c\'era già»', function () {
    $lotto = lottoCheSalta(
        [
            ['livello' => 'condominio', 'uniti' => 1],
            ['livello' => 'capitoli', 'creati' => 3, 'saltati' => 3, 'avvisi' => [['codice' => 'capitoli.senza_voci', 'messaggio' => '«Varie» non ha nessuna voce.']]],
            ['livello' => 'titolarita', 'creati' => 2, 'saltati' => 3],
        ],
        // Le righe in conflitto si registrano senza entità; quelle che esistono già non si registrano.
        [['titolarita', 'saltato', null, null], ['titolarita', 'saltato', null, null]],
    );

    expect(SaltatiDelLotto::perLivello($lotto))->toBe([
        'capitoli' => ['gia' => 2, 'ripetuti' => 0, 'fuori' => 1],
        'titolarita' => ['gia' => 1, 'ripetuti' => 0, 'fuori' => 2],
    ]);
});

it('in un condominio nuovo i legami e i saldi saltati senza registro sono ripetuti nei file: niente poteva esserci già', function () {
    $lotto = lottoCheSalta([['livello' => 'condominio', 'creati' => 1], ['livello' => 'titolarita', 'creati' => 5, 'saltati' => 2], ['livello' => 'saldi', 'creati' => 5, 'saltati' => 1]]);

    expect(SaltatiDelLotto::perLivello($lotto))->toBe([
        'titolarita' => ['gia' => 0, 'ripetuti' => 2, 'fuori' => 0],
        'saldi' => ['gia' => 0, 'ripetuti' => 1, 'fuori' => 0],
    ]);
});

it('dopo «Riprendi» conta solo l\'ultima conferma: ciò che era entrato nella prima «c\'era già», e i numeri non raddoppiano', function () {
    $conferma = fn (string $azione) => [
        ['condominio', $azione, Condominio::class, 1],
        ['soggetti', $azione, Anagrafica::class, 1],
        ['soggetti', $azione, Anagrafica::class, 2],
        ['unita', $azione, Immobile::class, 10],
        ['unita', 'saltato', Immobile::class, 10],   // la stessa, dal secondo file
    ];
    // Creati alla prima, poi due riprese con «Lascia com'è»: il rapporto è quello dell'ultima.
    $lotto = lottoCheSalta(
        [['livello' => 'condominio', 'saltati' => 1], ['livello' => 'soggetti', 'saltati' => 2], ['livello' => 'unita', 'saltati' => 2]],
        [...$conferma('creato'), ...$conferma('saltato'), ...$conferma('saltato')],
    );

    expect(SaltatiDelLotto::perLivello($lotto))->toBe([
        'condominio' => ['gia' => 1, 'ripetuti' => 0, 'fuori' => 0],
        'soggetti' => ['gia' => 2, 'ripetuti' => 0, 'fuori' => 0],
        'unita' => ['gia' => 1, 'ripetuti' => 1, 'fuori' => 0],
    ]);
});

it('senza niente di saltato, e senza rapporto, non c\'è niente da spiegare', function () {
    expect(SaltatiDelLotto::perLivello(lottoCheSalta([['livello' => 'unita', 'creati' => 4]])))->toBe([])
        ->and(SaltatiDelLotto::perLivello(new ImportBatch(['sorgente' => 'danea'])))->toBe([]);
});
