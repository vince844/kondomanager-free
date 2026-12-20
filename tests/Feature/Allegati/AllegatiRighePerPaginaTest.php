<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Allegati: le righe per pagina che il menu offre
 *
 * Il menu della pagina offre i valori di `config('pagination.consentite')`, 10, 15, 20, 30, 40, 50 e 100, ma la
 * richiesta accettava solo 10, 15, 25, 50 e 100, scritti a mano: scegliendo 20, 30 o 40 la validazione rifiutava e
 * la pagina tornava all'inizio senza i filtri. Ora la richiesta legge la stessa lista del menu, come la pagina dei
 * commenti. Un valore fuori lista resta rifiutato: la lista è anche il tetto (vedi config/pagination.php).
 */

use Illuminate\Support\Carbon;

require_once __DIR__ . '/AllegatiScenario.php';

beforeEach(function () {
    Carbon::setTestNow('2026-12-03 10:00:00');
    algPrepara($this);
    $this->withoutVite();
});

afterEach(function () {
    Carbon::setTestNow();
});

test('ogni valore del menu apre la pagina con quelle righe e tiene i filtri', function () {
    $segnalazione = algSegnalazione($this->aurora, $this->admin);
    algAllegatoSalvato($segnalazione, $this->admin, 'foto-cancello.jpg');

    foreach (config('pagination.consentite') as $righe) {
        $risposta = $this->actingAs($this->admin)->get(route('admin.allegati.index', [
            'per_page' => $righe, 'tipo' => 'segnalazioni', 'condominio_id' => $this->aurora->id,
        ]));
        $risposta->assertOk();
        $props = $risposta->viewData('page')['props'];

        expect($props['allegati']['per_page'])->toBe($righe, "{$righe} righe per pagina")
            // Nella pagina nuova (decisione 940) il tipo senza un elemento diventa la voce del menu dei filtri.
            ->and($props['filtri']['filtri'])->toBe(['segnalazioni'])
            ->and($props['filtri']['condominio_id'])->toBe($this->aurora->id)
            ->and(collect($props['allegati']['data'])->pluck('nome')->all())->toBe(['foto-cancello.jpg']);
    }
});

test('un valore fuori dal menu resta rifiutato', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.allegati.index', ['per_page' => 1000000]))
        ->assertRedirect(route('admin.allegati.index'))
        ->assertSessionHasErrors('per_page');
});
