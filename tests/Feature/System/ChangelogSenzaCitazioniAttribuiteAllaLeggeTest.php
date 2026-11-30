<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 234 — una frase di un saggio non si presenta come la legge. Nelle novità del programma (le tre lingue) e nel changelog «la legge vuole»
 * non introduce mai una frase fra virgolette: le parole fra virgolette sono della dottrina, e si dice così.
 */

/** «la legge vuole …: dare «…»» nelle tre lingue: la formula e, poco dopo, una citazione fra virgolette basse. */
const ATTRIBUITE_ALLA_LEGGE = '/(la legge vuole|the law wants|a lei quer)[^\n.]{0,80}«/iu';

it('nelle novità del programma nessuna citazione è attribuita alla legge', function () {
    $trovate = [];
    foreach (glob(resource_path('data/changelogs/*/*.json')) as $file) {
        if (preg_match(ATTRIBUITE_ALLA_LEGGE, file_get_contents($file))) {
            $trovate[] = str_replace(resource_path('data/changelogs/'), '', $file);
        }
    }

    expect(count(glob(resource_path('data/changelogs/*/*.json'))))->toBeGreaterThan(10)->and($trovate)->toBe([]);
});

it('nel changelog del programma nessuna citazione è attribuita alla legge', function () {
    $testo = preg_replace('/\s+/u', ' ', file_get_contents(base_path('docs/changelog.md')));

    expect(preg_match(ATTRIBUITE_ALLA_LEGGE, $testo))->toBe(0)
        ->and($testo)->toContain('È la ragione di questo registro, come scrive la dottrina: dare «un continuo e diretto controllo');
});
