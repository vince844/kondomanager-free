<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 984 (scettico M1): le letture di fine anno di una stagione a cavallo di due esercizi. Il contatore si legge una volta sola, a fine
 * stagione: valgono le letture scritte nell'esercizio in cui la stagione finisce, per tutti gli anni della stagione; le iniziali che si propongono sono quelle
 * di prima dell'inizio della stagione, non la lettura con cui si è chiuso l'esercizio di mezzo.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Tabella;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\LettureDiFineAnno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(RefreshDatabase::class);

it('M1 — due tabelle, quota fissa 40 e consumi 60, le letture scritte nel 2027 (30 e 70): valgono per tutta la stagione, Rossi € 3.840,00', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'terminato']);
    $consumi = Tabella::create(['condominio_id' => $s['c']->id, 'nome' => 'Consumi', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    foreach (['A' => 700.0, 'B' => 300.0] as $u => $v) {
        DB::table('quote_tabella')->insert(['tabella_id' => $consumi->id, 'immobile_id' => $s['immobili'][$u]->id, 'valore' => $v, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('conto_tabella_millesimale')->where('id', $s['ctm'])->update(['coefficiente' => 40]);
    $ctm2 = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $s['voce']->id, 'tabella_id' => $consumi->id, 'coefficiente' => 60, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm2, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    // Le letture di fine stagione, scritte nell'esercizio in cui la stagione finisce: 30% alla quota fissa, 70% ai consumi.
    LettureDiFineAnno::salva(Conto::find($s['voce']->id), $s['e27'], ['unita' => 'kWh', 'tabelle' => [
        ['tabella_id' => $s['tabella']->id, 'modo' => 'percentuale', 'percentuale' => 30],
        ['tabella_id' => $consumi->id, 'modo' => 'percentuale', 'percentuale' => 70],
    ]]);
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    // Rossi: 6.000,00 × (0,3 × 0,5 + 0,7 × 0,7) = 6.000,00 × 0,64 = 3.840,00; con i coefficienti del preventivo (40 e 60) sarebbero 3.720,00.
    expect(bstRiga($letto, $s, 'rossi')['a'])->toBe(384000)
        ->and(bstRiga($letto, $s, 'bianchi')['a'])->toBe(216000)
        ->and($letto['gestioni'][$s['g']->id]['letture'][$s['voce']->id]['al'])->toBe('2027-12-31');
});

it('M1 — la lettura iniziale che si propone è quella di prima della stagione, non quella con cui si è chiuso il 2026', function () {
    $s = bstCaso($this, ['esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31'], ['2027', '2027-01-01', '2027-12-31']]]);
    // Le letture finali del 2025 (prima della stagione 15/10/2026–15/04/2027) e quelle di fine 2026 (a metà stagione, che non è una chiusura del contatore).
    foreach ([['2025', 1000.0], ['2026', 1800.0]] as [$anno, $lettura]) {
        DB::table('letture_consuntivo')->insert(['conto_id' => $s['voce']->id, 'esercizio_id' => $s['es'][$anno]->id, 'tabella_id' => $s['tabella']->id, 'unita' => 'kWh',
            'lettura_iniziale' => 500.0, 'lettura' => $lettura, 'percentuale' => null, 'per_differenza' => false, 'created_at' => now(), 'updated_at' => now()]);
    }
    $proposte = (new ReflectionMethod(LettureDiFineAnno::class, 'inizialiProposte'))->invoke(null, Conto::find($s['voce']->id), $s['es']['2027']->fresh(), [(int) $s['tabella']->id]);

    expect($proposte['esercizio'])->toBe('Esercizio 2025')->and($proposte['tabelle'][$s['tabella']->id])->toBe(1000.0);
});
