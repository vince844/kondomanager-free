<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Decisione 1276 (4): la frase «Tutti i diritti riservati.» non si scrive nelle email del programma (il programma è libero, AGPL): la chiave
 * `notifications.common.copyright` è tolta dalle quattro lingue, e nessun file la usa.
 */

use Illuminate\Support\Arr;

it('la chiave notifications.common.copyright non c\'è nelle quattro lingue, e le altre chiavi comuni restano', function (string $lingua) {
    $notifiche = require lang_path("{$lingua}/notifications.php");

    expect(Arr::has($notifiche, 'common.copyright'))->toBeFalse()
        ->and(Arr::has($notifiche, 'common.regards'))->toBeTrue()
        ->and((string) file_get_contents(lang_path("{$lingua}/notifications.php")))->not->toContain("'copyright'");
})->with(['it', 'en', 'es', 'pt']);

it('nessun file del programma usa la chiave tolta', function () {
    $usi = [];
    foreach (['app', 'resources', 'routes', 'config'] as $cartella) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($cartella), FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (in_array($file->getExtension(), ['php', 'vue', 'ts'], true) && str_contains((string) file_get_contents($file->getPathname()), 'common.copyright')) {
                $usi[] = $file->getPathname();
            }
        }
    }

    expect($usi)->toBe([]);
});
