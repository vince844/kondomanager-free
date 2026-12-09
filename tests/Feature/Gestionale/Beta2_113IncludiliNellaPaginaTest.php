<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: la riga «includili» della creazione del piano (decisione 1106) toglie dalla card dei saldi quelli degli esercizi senza spunta.
 * Per farlo la pagina deve sapere di che esercizio è ogni saldo: l'elenco dei saldi da ripartire (`fetchSaldiAnalitici`) lo dice.
 *
 * Il caso: la vendita Ugo → Elsa del 01/07/2026 ha lasciato nel 2026 terminato la coppia −€ 100,00 (Ugo) / +€ 100,00 (Elsa); Rossi ha € 50,00 di saldo
 * del 2027. Il 12/01/2027 si crea il piano 2027 della stessa gestione: l'elenco dà le tre righe, ognuna con il suo esercizio.
 *
 * Che cosa non copre: che cosa il piano prende con o senza la spunta, che prova `Beta2_113SaldiDellAnnoPrimaTest.php`.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

it('1106 — l\'elenco dei saldi da ripartire dice l\'esercizio di ogni saldo: la coppia del 2026, Rossi del 2027', function () {
    $this->travelTo('2027-01-12 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 500, '5' => 500])
        ->titolare('4', 'ugo', dal: '2019-01-01')->titolare('4', 'elsa', dal: '2026-07-01')->titolare('5', 'rossi')->gestione('Ordinaria');
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s->persona('ugo')->id)->update(['data_fine' => '2026-06-30', 'attivo' => false]);
    $ugo = $s->saldo('ugo', '4', 'Ordinaria', -10000);
    $elsa = $s->saldo('elsa', '4', 'Ordinaria', 10000);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $rossi = $s->saldo('rossi', '5', 'Ordinaria', 5000);
    DB::table('saldi')->where('id', $rossi->id)->update(['esercizio_id' => $e2027->id]);

    $righe = collect($this->actingAs($s->admin)->getJson(route('admin.gestionale.fetch-saldi-analitici', [$s->c, $e2027, $s->gestioni['Ordinaria']['g']]))
        ->assertOk()->json())->mapWithKeys(fn ($r) => [$r['id'] => [$r['importo'], $r['esercizio_id'] ?? null]])->all();

    expect($righe)->toBe([
        $ugo->id => [-10000, (int) $s->e->id],
        $elsa->id => [10000, (int) $s->e->id],
        $rossi->id => [5000, (int) $e2027->id],
    ]);
});

it('1106 — la frase della riga «includili» nomina l\'esercizio come le altre frasi: mai «dell\'esercizio «Esercizio 2026»»', function (string $nome, string $detto) {
    $this->travelTo('2027-01-12 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'ugo')->gestione('Ordinaria');
    $s->saldo('ugo', '4', 'Ordinaria', 10000);
    DB::table('esercizi')->where('id', $s->e->id)->update(['nome' => $nome]);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');

    $altri = \App\Services\Gestionale\SaldiDelPiano::liberiDiAltriEsercizi((int) $s->gestioni['Ordinaria']['g']->id, (int) $e2027->id);

    expect($altri[0]['frase'])->toBe('€ 100,00 a debito di saldi ' . $detto . ', terminato: includili nel piano');
})->with([
    'il nome con «Esercizio»' => ['Esercizio 2026', 'dell\'«Esercizio 2026»'],
    'il nome senza' => ['2026', 'dell\'esercizio «2026»'],
]);
