<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'annullamento di un'emissione senza un esercizio aperto si rifiuta come l'emissione, con una frase che dice perché e che cosa fare, e si
 * rifiuta per primo (prima degli altri motivi, che chiederebbero passi inutili). Niente è cancellato: la rata resta emessa e le scritture restano.
 *
 * Che cosa NON copre: l'annullamento di un'emissione di un esercizio chiuso quando ce n'è un altro aperto (le sue scritture oggi se ne vanno con
 * l'annullamento: resta al modulo di chiusura e apertura dell'esercizio); il passaggio conguagliato (`StatoDelPianoDopoPassaggioTest`).
 */

use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/SeiMesiPerAgireScenario.php';

beforeEach(function () {
    $this->user = smaUtente();
    $this->withoutVite();
    $this->travelTo('2026-01-20 10:00:00');
});

/** Il preventivo di Ugo in sei rate, con la prima emessa. */
function t4i_pianoConLaPrimaEmessa($test): array
{
    $s = lcdScenario(['A' => ['ugo', 1000]], 6, 'prima_rata', preventivo: 60000);
    lcdEmetti($test, $s, [1], '2026-01-20');

    return $s;
}

function t4i_annulla($test, array $s)
{
    return $test->actingAs($test->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$s['c'], $s['piano'], lcdRata($s, 1)]));
}

function t4i_statoDellaRata(array $s): string
{
    return (string) DB::table('rate')->where('id', lcdRata($s, 1))->value('stato');
}

function t4i_scritture(array $s): int
{
    return DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->whereNull('deleted_at')->count();
}

it('senza un esercizio aperto l\'emissione non si annulla, e la frase dice che cosa fare', function () {
    $s = t4i_pianoConLaPrimaEmessa($this);
    $s['e']->update(['stato' => 'chiuso']);
    $scritture = t4i_scritture($s);

    t4i_annulla($this, $s)->assertRedirect()->assertSessionHas('message', function (array $m) {
        expect($m['type'])->toBe('error')
            ->and($m['message'])->toBe('Il condominio non ha un esercizio aperto: l\'emissione non si annulla. Apri l\'esercizio (o riaprilo da «Esercizi»), poi annulla l\'emissione.');

        return true;
    });

    expect(t4i_statoDellaRata($s))->toBe('emessa')->and(t4i_scritture($s))->toBe($scritture);
});

it('il rifiuto per l\'esercizio viene prima degli altri: con un incasso sulla rata la frase è quella dell\'esercizio', function () {
    $s = t4i_pianoConLaPrimaEmessa($this);
    $quota = (int) DB::table('rate_quote')->where('rata_id', lcdRata($s, 1))->value('id');
    lcdIncassa($this, $s, 'ugo', [$quota => 5000], '2026-01-20');
    $s['e']->update(['stato' => 'chiuso']);

    t4i_annulla($this, $s)->assertSessionHas('message', fn (array $m) => str_contains($m['message'], 'non ha un esercizio aperto'));
});

it('controprova — con l\'esercizio aperto l\'emissione si annulla come prima', function () {
    $s = t4i_pianoConLaPrimaEmessa($this);

    t4i_annulla($this, $s)->assertRedirect()->assertSessionHas('message', fn (array $m) => $m['type'] === 'success');

    expect(t4i_statoDellaRata($s))->toBe('bozza');
});
