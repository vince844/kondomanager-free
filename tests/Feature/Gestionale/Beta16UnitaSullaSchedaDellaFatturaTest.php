<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La scheda della fattura passa, sulla riga addebitata a una sola unità, l'unità con il nome che le dà ogni altra pagina («Int. 3»): la scheda la scrive
 * accanto alla voce, anche quando la voce non c'è. La riga comune non ha un'unità.
 */

use App\Models\Gestionale\FatturaPassiva;
use App\Models\Immobile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

it('la riga di un\'unità porta l\'unità con il suo nome; la riga comune no', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();
    $unita = Immobile::findOrFail($s['unita']['A']->id);
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 120.00, [
        'righe' => [
            be52Riga($s['spesa']->id, 120.00, ['immobile_id' => $unita->id, 'is_sopravvenienza' => false, 'descrizione' => 'Serratura']),
            be52Riga($s['spesa']->id, 80.00, ['is_sopravvenienza' => false, 'descrizione' => 'Pulizia']),
        ],
    ], 'FT-UNITA'))->assertSessionHasNoErrors();
    $ft = FatturaPassiva::where('numero_documento', 'FT-UNITA')->firstOrFail();

    $righe = collect($this->actingAs($this->user)->get(route('admin.gestionale.fatture.show', [$s['c'], $ft]))->assertOk()->viewData('page')['props']['fattura']['righe'])
        ->keyBy('descrizione');

    expect($righe['Serratura']['immobile']['etichetta'])->toBe($unita->etichetta)
        ->and($unita->etichetta)->not->toBe('')
        ->and($righe['Pulizia']['immobile'] ?? null)->toBeNull();
});
