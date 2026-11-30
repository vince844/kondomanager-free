<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Ogni variabile d'ambiente che `config/kondomanager.php` e `config/installer.php` leggono sta in `.env.example`, anche
 * commentata, oppure nell'elenco qui sotto con il perché: altrimenti chi installa dai sorgenti non sa che esiste.
 */

/** Le variabili che l'esempio non deve avere, e perché. */
const VARIABILI_FUORI_DALL_ESEMPIO = [
    'KM_CONTAINER' => 'la mette il Dockerfile dell\'immagine: scritta a mano fuori dal contenitore direbbe il falso',
    'KM_SAAS_URL' => 'la mette nell\'ambiente chi gestisce l\'installazione, con il gettone del battito',
    'KM_FLEET_TOKEN' => 'la mette nell\'ambiente chi gestisce l\'installazione: è un segreto, non un\'impostazione di chi installa',
];

it('ogni env() di config/kondomanager.php e config/installer.php è in .env.example o nell\'elenco delle eccezioni', function () {
    $lette = [];
    foreach (['config/kondomanager.php', 'config/installer.php'] as $file) {
        preg_match_all('/\benv\(\s*\'([A-Z0-9_]+)\'/', file_get_contents(base_path($file)), $trovate);
        $lette = array_merge($lette, $trovate[1]);
    }
    $lette = array_values(array_unique($lette));
    $esempio = file_get_contents(base_path('.env.example'));
    // Anche le variabili che l'installazione senza wizard legge.
    $lette = array_merge($lette, ['INSTALL_ADMIN_NAME', 'INSTALL_ADMIN_EMAIL', 'INSTALL_ADMIN_PASSWORD', 'INSTALL_DOVE']);

    $mancano = array_values(array_filter($lette, fn ($v) => ! preg_match('/^#?\s*'.$v.'=/m', $esempio) && ! isset(VARIABILI_FUORI_DALL_ESEMPIO[$v])));

    expect($lette)->toContain('IS_DEMO', 'INSTALLER_ENABLED')->and($mancano)->toBe([]);
});

it('le eccezioni sono variabili che il programma legge davvero, e non stanno nell\'esempio', function () {
    $configurazione = file_get_contents(base_path('config/kondomanager.php'));
    $esempio = file_get_contents(base_path('.env.example'));

    foreach (array_keys(VARIABILI_FUORI_DALL_ESEMPIO) as $variabile) {
        expect($configurazione)->toContain("env('{$variabile}'")
            ->and($esempio)->not->toMatch('/^#?\s*'.$variabile.'=/m');
    }
});
