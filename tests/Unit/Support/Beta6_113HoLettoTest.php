<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1180: il pulsante della presa visione nel portale è «Ho letto», e lo studio lo chiama così dappertutto: nell'email «Comunicazione
 * da confermare», nell'aiuto sotto «Chiedi la presa visione», nei moduli della comunicazione («Aggiunge il tasto «Ho letto»…») e nel catalogo del registro.
 *
 * La prova legge i file del programma (`app`, `lang/it`, `resources/js` senza le prove `.test.ts`, `resources/views`, `config`, `routes`) e non vi trova più
 * la vecchia frase. Restano fuori, e per scelta: le altre lingue, che il gestionale non usa, e i changelog delle versioni uscite (`resources/data`), che
 * sono la storia come è stata pubblicata.
 */
function hl6Radice(string $percorso = ''): string
{
    return dirname(__DIR__, 3) . ($percorso === '' ? '' : '/' . $percorso);
}

/** @return list<string> */
function hl6File(string $cartella): array
{
    $file = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(hl6Radice($cartella), FilesystemIterator::SKIP_DOTS)) as $f) {
        $p = $f->getPathname();
        if ($f->isFile() && ! str_ends_with($p, '.test.ts') && preg_match('/\.(php|vue|ts|js|json)$/', $p)) {
            $file[] = $p;
        }
    }
    sort($file);

    return $file;
}

test('nessun file del programma dice ancora «Confermo di aver letto»', function () {
    $trovati = [];
    foreach (['app', 'lang/it', 'resources/js', 'resources/views', 'config', 'routes'] as $cartella) {
        foreach (hl6File($cartella) as $file) {
            if (str_contains((string) file_get_contents($file), 'Confermo di aver letto')) {
                $trovati[] = str_replace(hl6Radice() . '/', '', $file);
            }
        }
    }

    expect($trovati)->toBe([]);
});

test('il pulsante dei moduli dello studio ha la parola del pulsante del portale', function () {
    $portale = require hl6Radice('lang/it/portale.php');
    $comunicazioni = require hl6Radice('lang/it/comunicazioni.php');

    expect($portale['bacheca']['conferma']['ho_letto'])->toBe('Ho letto')
        ->and($comunicazioni['readings']['confirm_button'])->toBe($portale['bacheca']['conferma']['ho_letto']);
});

test('l\'email «Comunicazione da confermare» e l\'aiuto di «Chiedi la presa visione» nominano «Ho letto»', function () {
    $email = file_get_contents(hl6Radice('lang/it/notifications.php'));
    $aiuto = file_get_contents(hl6Radice('lang/it/comunicazioni.php'));

    expect($email)->toContain('Apri la comunicazione e premi «Ho letto».')
        ->and($aiuto)->toContain('Sotto la comunicazione il condòmino trova il pulsante «Ho letto», e nella scheda vedi chi ha confermato e chi no. Non ha valore legale.');
});
