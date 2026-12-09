<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: l'importo di «Sposta spesa» accetta la virgola, come le altre finestre del denaro, e il campo si chiama «importo» nei messaggi
 * (prova a video finale della 3a: «200,00» dava «amount deve essere un numero.»). Il numero con il punto («200.00») e l'intero restano accettati: li
 * mandano le prove di prima e chi chiama la rotta senza la finestra.
 */

use App\Models\Gestionale\BudgetMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Pulizie € 1.230,00 e Giardino € 400,00, il piano 2026 dell'ordinaria con le due voci, generato. */
function a3bsScenario($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Ordinaria', 'Giardino', 40000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');

    return $s;
}

function a3bsSposta($test, Beta51Scenario $s, array $campi)
{
    return $test->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.piani-rate.move-budget', [$s->c, $s->piano('Preventivo 2026')]), array_merge([
        'source_id' => $s->voci['Pulizie']['conto']->id, 'destination_id' => $s->voci['Giardino']['conto']->id, 'reason' => 'Il giardino costa di più',
    ], $campi));
}

it('l\'importo con la virgola, come lo manda la finestra: «200,00» sposta € 200,00, «1.000,50» sposta € 1.000,50', function (string $importo, int $centesimi) {
    $s = a3bsScenario($this);

    a3bsSposta($this, $s, ['amount' => $importo])->assertSessionHasNoErrors();

    expect(BudgetMovement::sole()->amount)->toBe($centesimi);
})->with([
    'la virgola' => ['200,00', 20000],
    'le migliaia' => ['1.000,50', 100050],
    'un decimale' => ['200,5', 20050],
    'il punto, come prima' => ['200.00', 20000],
    'l\'intero, come prima' => ['200', 20000],
]);

it('un importo che non è una cifra, o zero, si rifiuta sotto il campo con il suo nome, «importo»; senza motivazione, «motivazione»', function () {
    $s = a3bsScenario($this);

    a3bsSposta($this, $s, ['amount' => 'duecento'])->assertSessionHasErrors(['amount' => 'L\'importo non è valido: scrivilo come 200,00.']);
    a3bsSposta($this, $s, ['amount' => '0,00'])->assertSessionHasErrors(['amount' => 'L\'importo da spostare deve essere maggiore di zero.']);
    a3bsSposta($this, $s, ['amount' => ''])->assertSessionHasErrors(['amount' => 'Il campo importo è richiesto']);
    a3bsSposta($this, $s, ['amount' => '200,00', 'reason' => ''])->assertSessionHasErrors(['reason' => 'Il campo motivazione è richiesto']);
    // «1.200» senza i decimali si legge in due modi (mille e duecento, o uno virgola due): si rifiuta, e la finestra manda sempre i decimali.
    a3bsSposta($this, $s, ['amount' => '1.200'])->assertSessionHasErrors(['amount' => 'L\'importo non è valido: scrivilo come 200,00.']);

    expect(BudgetMovement::count())->toBe(0);
});
