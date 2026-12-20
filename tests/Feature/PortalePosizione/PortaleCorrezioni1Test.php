<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il giro di correzioni 1 di «La mia posizione»: i colori degli stati stanno in un posto solo, e le regole chiedono i tipi
 * del contratto.
 */

/**
 * I componenti e le pagine della sezione, senza i test. `RigaDelPortaleSpento.vue` sta nella stessa cartella ma è del core della 1.12.0: è la riga che lo
 * studio vede negli inviti e nelle comunicazioni quando il portale è spento, non una pagina del condòmino.
 */
function portaleCorrezioni1Sorgenti(): array
{
    $file = [];
    foreach ([resource_path('js/pages/portale'), resource_path('js/components/portale')] as $cartella) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cartella, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (str_ends_with($f->getFilename(), '.vue') && $f->getFilename() !== 'RigaDelPortaleSpento.vue') {
                $file[] = $f->getPathname();
            }
        }
    }

    return $file;
}

const PORTALE_COLORI_FISSI = '/\b(?:text|bg|border|ring|divide|fill|stroke)-(?:red|rose|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink)-\d{2,3}\b/';

// I grigi (`slate`) sono quelli delle pagine del rendiconto, il modello grafico: sono ammessi. I colori degli stati no.
test('nei componenti e nella pagina i colori degli stati non sono scritti a mano', function () {
    $trovati = [];
    foreach (portaleCorrezioni1Sorgenti() as $f) {
        if (preg_match_all(PORTALE_COLORI_FISSI, file_get_contents($f), $m)) {
            $trovati[] = basename($f) . ': ' . implode(', ', array_unique($m[0]));
        }
    }

    expect($trovati)->toBe([], 'I colori degli stati si chiedono a classiDelTono; per il resto ci sono i colori del tema: ' . implode('; ', $trovati));
});

test('i colori dei toni sono scritti in posizione.ts, e solo lì', function () {
    expect(preg_match(PORTALE_COLORI_FISSI, file_get_contents(resource_path('js/lib/portale/posizione.ts'))))->toBe(1);
});

test('le regole chiedono i tipi del contratto, non una stringa qualunque', function () {
    $sorgente = file_get_contents(resource_path('js/lib/portale/posizione.ts'));

    expect($sorgente)->not->toContain('| string)');
    expect($sorgente)->toContain('StatoRata');
});
