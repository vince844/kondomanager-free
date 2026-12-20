<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Support\Coda\ClassiInCoda;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Ogni classe che passa dalla coda è in uno dei due elenchi di `ClassiInCoda`: quelle che si trattengono dopo 72 ore (con chi decide) e quelle che girano
 * sempre. Una classe nuova non nasce senza che qualcuno scelga dove sta; un elenco non porta una classe che non c'è più.
 *
 * Che cosa NON copre: le classi dei plugin (fuori da `app/`), che non si trattengono.
 */

/** Le classi di `app/` che implementano `ShouldQueue`. @return list<class-string> */
function cicClassiInCoda(): array
{
    $classi = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $classe = 'App\\' . str_replace('/', '\\', substr($file->getPathname(), strlen(app_path()) + 1, -4));
        if (class_exists($classe) && is_subclass_of($classe, ShouldQueue::class) && ! (new ReflectionClass($classe))->isAbstract()) {
            $classi[] = $classe;
        }
    }
    sort($classi);

    return $classi;
}

it('ogni classe ShouldQueue di app/ è in un elenco solo: si trattiene o gira sempre', function () {
    $classi = cicClassiInCoda();
    $senza = array_values(array_filter($classi, fn ($c) => ! isset(ClassiInCoda::TRATTENUTE[$c]) && ! isset(ClassiInCoda::MAI_TRATTENUTE[$c])));
    $doppie = array_values(array_intersect(array_keys(ClassiInCoda::TRATTENUTE), array_keys(ClassiInCoda::MAI_TRATTENUTE)));
    $sparite = array_values(array_diff([...array_keys(ClassiInCoda::TRATTENUTE), ...array_keys(ClassiInCoda::MAI_TRATTENUTE)], $classi));

    expect($senza)->toBe([], 'Classi in coda senza un elenco: ' . implode(', ', $senza))
        ->and($doppie)->toBe([])
        ->and($sparite)->toBe([], 'Classi negli elenchi che non ci sono più: ' . implode(', ', $sparite))
        // 53 dalla 1.13.0-beta.5: «Comunicazione da confermare» (ComunicazioneDaConfermareNotification); 55 dalla tappa 16 (decisione 1554 (3)):
        // «Nuova assemblea nel portale» e «Verbale pubblicato».
        ->and(count($classi))->toBe(55);
});

it('gli ascoltatori del gestionale e l\'avviso di sicurezza non si trattengono mai; ogni trattenuta ha una famiglia che dice chi decide', function () {
    $gestionale = array_values(array_filter(cicClassiInCoda(), fn ($c) => str_starts_with($c, 'App\\Listeners\\Gestionale\\')));

    expect($gestionale)->toHaveCount(6);
    foreach ($gestionale as $classe) {
        expect(ClassiInCoda::siTrattiene($classe), $classe)->toBeFalse();
    }
    expect(ClassiInCoda::siTrattiene(\App\Notifications\Users\AvvisoDiSicurezzaNotification::class))->toBeFalse()
        ->and(ClassiInCoda::TRATTENUTE)->toHaveCount(48);
    foreach (ClassiInCoda::TRATTENUTE as $classe => $famiglia) {
        expect(in_array($famiglia, ['gestionale', 'comunicazioni', 'documenti', 'segnalazioni', 'commenti', 'allegati', 'utenti', 'portale'], true), $classe)->toBeTrue();
    }
});
