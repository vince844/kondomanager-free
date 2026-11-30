<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le prove aprono le pagine anche senza il frontend compilato (Coda 549).
 *
 * `resources/views/app.blade.php` chiede a Vite i file compilati: senza `public/build/manifest.json` (un clone appena scaricato, la verifica
 * automatica che lancia solo le prove PHP, un `vite build` interrotto) centinaia di prove che aprono una pagina fallivano con
 * `ViteManifestNotFoundException`, e non per colpa del programma. La classe base di tutte le prove toglie Vite (`Tests\TestCase`).
 *
 * Cosa NON copre: che il manifest compilato sia giusto, completo o aggiornato (è la build a dirlo). Chi vuole il vero Vite in una prova chiama
 * `$this->withVite()`.
 */

use Illuminate\Support\Facades\Vite;

it('una pagina si apre anche senza il manifest compilato', function () {
    // Un nome che non esiste, e niente server di sviluppo: è la situazione di chi non ha mai compilato.
    Vite::useManifestFilename('non-esiste.json');
    Vite::useHotFile(base_path('non-esiste.hot'));

    $this->get('/login')->assertOk();
    expect((string) app(\Illuminate\Foundation\Vite::class)(['resources/js/app.ts']))->toBe('');
});
