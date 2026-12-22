<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La causale del bonifico del portale è scritta due volte, con la stessa regola: dal server (`PosizioneDelPortale::testoDellaCausale()`, la causale di
 * serie) e dalla pagina (`resources/js/lib/portale/bonifico.ts`, quando la persona cambia le rate scelte nella finestra «Ho fatto il bonifico»).
 * I casi stanno in un file solo, `resources/js/lib/portale/causale.casi.json`, che legge anche la prova di vitest: se una delle due regole cambia e
 * l'altra no, una delle due prove diventa rossa. (1.13.0-beta.6, tappa 5, Coda 1054.)
 */

use App\Support\Portale\PosizioneDelPortale;

test('la causale del server dice, caso per caso, la frase che la pagina rifà in TypeScript', function () {
    $casi = json_decode((string) file_get_contents(base_path('resources/js/lib/portale/causale.casi.json')), true, 512, JSON_THROW_ON_ERROR);

    expect($casi)->not->toBeEmpty();
    foreach ($casi as $caso) {
        expect(PosizioneDelPortale::testoDellaCausale($caso['nome'], $caso['interni'], $caso['sigle']))->toBe($caso['atteso'], 'il caso «' . $caso['caso'] . '»');
    }
});
