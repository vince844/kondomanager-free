<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2 (C4, decisioni 1138 e 1140): la pagina del piano dei conti di un esercizio terminato sa che l'importo delle voci è fermo, e
 * con quale frase: il modale della voce spegne il campo prima del salvataggio, invece di rifiutare dopo.
 *
 * Il caso: Pulizie € 1.200,00 nel 2026 terminato, 2027 in corso. Dalla pagina del 2026 la prop porta la frase della 1138; dalla pagina del 2027 è null, e
 * il campo si scrive come prima. Il rifiuto al salvataggio resta (`Beta2_113FotografiaDelPreventivoTest.php`).
 */

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

it('C4 — la pagina del 2026 terminato porta la frase della 1138; quella del 2027 in corso no', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $this->travelTo('2027-01-20 10:00:00');
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $pagina = fn ($esercizio) => $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-conti.show', [$s->c, $esercizio, $s->gestioni['Ordinaria']['pc']]))
        ->assertOk()->viewData('page')['props'];

    expect($pagina($s->e->fresh()))->toHaveKey('importoFermo')
        ->and($pagina($s->e->fresh())['importoFermo'])->toBe('Il preventivo dell\'esercizio «' . $s->e->nome . '», terminato, è fermato all\'apertura del 2027: lo cambia solo la rata '
            . 'integrativa di una fattura del 2026. L\'importo di oggi si cambia dalla pagina dell\'esercizio in corso.')
        ->and($pagina($e2027))->toHaveKey('importoFermo')
        ->and($pagina($e2027)['importoFermo'])->toBeNull();
});
