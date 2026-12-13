<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\SpesePersonaliPortate;
use Illuminate\Support\Facades\DB;

/**
 * Le spese personali già portate dalla chiusura (1.13.0-beta.3, tappa 4a, 3.8): il consuntivo dell'esercizio chiuso non cambia, chi propone una spesa a rate
 * sa quanto della fattura è già nel nuovo esercizio, e la chiusura annullata o con il riporto rinviato non porta niente.
 */

require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

it('la fattura portata in parte dalla chiusura dice quanto e con quale anno; una annullata non porta niente', function () {
    $s = bstCaso($this);
    $f = bstSpesaPersonale($s, $s['e26'], 8000, '2026-03-10');
    $riga = (int) DB::table('righe_fattura')->where('fattura_passiva_id', $f)->value('id');
    expect(SpesePersonaliPortate::perFatture($s['c']->id, [$f]))->toBe([]);

    $this->travelTo('2027-01-10 10:00:00');
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'terminato']);
    $chiusura = cdpChiusura($s['e26'], $s['e27'], ['righe' => ['persone' => [[
        'anagrafica_id' => $s['persone']['rossi']->id, 'immobile_id' => $s['immobili']['A']->id, 'gestione_id' => $s['g']->id,
        'personali' => [['riga_fattura_id' => $riga, 'gestione_id' => $s['g']->id, 'importo' => 5000]]]], 'fuori' => []]]);

    $p = SpesePersonaliPortate::perFatture($s['c']->id, [$f]);
    expect($p[$f]['importo'])->toBe(5000)->and($p[$f]['frase'])->toContain('2026')->and($p[$f]['frase'])->toContain('2027');

    $chiusura->forceFill(['stato' => ChiusuraEsercizio::ANNULLATA])->save();
    expect(SpesePersonaliPortate::perFatture($s['c']->id, [$f]))->toBe([]);
});

it('il consuntivo dell\'esercizio chiuso non cambia per le portate: le toglie solo il nuovo', function () {
    $s = bstCaso($this);
    $f = bstSpesaPersonale($s, $s['e26'], 8000, '2026-03-10');
    $riga = (int) DB::table('righe_fattura')->where('fattura_passiva_id', $f)->value('id');
    $prima = app(ConsuntivoPerPersona::class)->perEsercizio($s['e26']->fresh())['personali'] ?? null;

    $this->travelTo('2027-01-10 10:00:00');
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'terminato']);
    cdpChiusura($s['e26'], $s['e27'], ['righe' => ['persone' => [[
        'anagrafica_id' => $s['persone']['rossi']->id, 'immobile_id' => $s['immobili']['A']->id, 'gestione_id' => $s['g']->id,
        'personali' => [['riga_fattura_id' => $riga, 'gestione_id' => $s['g']->id, 'importo' => 8000]]]], 'fuori' => []]]);

    $dopo = app(ConsuntivoPerPersona::class)->perEsercizio($s['e26']->fresh())['personali'] ?? null;
    expect($dopo)->toBe($prima);
});
