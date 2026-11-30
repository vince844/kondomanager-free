<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La finestra «A chi va il pregresso» quando le quote dell'unità non fanno 100. Ugo ha la piena proprietà al 50 %, Carla la nuda proprietà al 100 %: sulla
 * straordinaria il pregresso di € 180,00 va tutto a Carla, perché la piena proprietà di Ugo non si unisce (le quote insieme fanno 150). Prima la finestra non
 * lo diceva. Lo stesso con un ruolo solo che non fa 100 (Ugo al 50 % da solo: tutto a Ugo). Con Ugo 50 e Carla 50 le quote fanno 100: niente avviso.
 *
 * Il pregresso non cambia: decide l'amministratore, correggendo le quote o con «Divido a mano».
 *
 * Cosa NON copre: la frase a video (`AChiVaIlPregresso.test.ts`).
 */

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Saldo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Un'unità con le righe date (`nome => [ruolo, quota]`, dal 2020) e un pregresso solidale sulla gestione del tipo dato. */
function t5b_pregresso(array $righe, int $cents, string $tipo = 'straordinaria'): array
{
    static $seq = 0;
    $seq++;
    $c = Condominio::create(['nome' => "Condominio Quote {$seq}", 'uuid' => (string) Str::uuid(), 'indirizzo' => 'Via Roma 1', 'citta' => 'Milano', 'cap' => '20100', 'provincia' => 'MI']);
    $e = Esercizio::create(['condominio_id' => $c->id, 'nome' => '2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    $g = Gestione::create(['condominio_id' => $c->id, 'nome' => "Gestione {$seq}", 'data_inizio' => '2026-01-01', 'tipo' => $tipo, 'saldo_applicato' => false]);
    $g->esercizi()->attach($e->id, ['attiva' => true]);
    $u = Immobile::forceCreate(['condominio_id' => $c->id, 'nome' => "Int {$seq}", 'descrizione' => 'Appartamento', 'interno' => (string) $seq]);
    foreach ($righe as $nome => [$ruolo, $quota]) {
        $a = Anagrafica::forceCreate(['nome' => $nome, 'email' => strtolower($nome) . "-t5b{$seq}@test.it", 'indirizzo' => 'Via Verdi 1',
            'codice_fiscale' => 'TBQ' . strtoupper(substr($nome, 0, 3)) . str_pad((string) $seq, 10, '0', STR_PAD_LEFT)]);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $a->id, 'immobile_id' => $u->id, 'tipologia' => $ruolo, 'quota' => $quota, 'attivo' => true, 'data_inizio' => '2020-01-01']);
    }
    Saldo::forceCreate(['condominio_id' => $c->id, 'esercizio_id' => $e->id, 'gestione_id' => $g->id, 'immobile_id' => $u->id, 'anagrafica_id' => null,
        'saldo_iniziale' => $cents, 'descrizione' => 'Pregresso solidale', 'is_applicato' => false]);

    return compact('c', 'e', 'g');
}

/** La risposta della rotta della finestra dei saldi: l'anteprima del saldo solidale. */
function t5b_anteprima($test, array $s): array
{
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $utente = \App\Models\User::factory()->create();
    $utente->givePermissionTo('Accesso pannello amministratore');
    $r = $test->actingAs($utente)->getJson(route('admin.gestionale.fetch-saldi-analitici', ['condominio' => $s['c']->id, 'esercizio' => $s['e']->id, 'gestione' => $s['g']->id]))
        ->assertOk();

    return collect($r->json())->firstWhere('tipo', 'solidale')['riparto_previsto'];
}

it('le quote non fanno 100: l\'anteprima dice a chi va il pregresso di € 180,00, Carla con la nuda proprietà al 100 %; Ugo al 50 % resta fuori', function () {
    $a = t5b_anteprima($this, t5b_pregresso(['Ugo' => ['proprietario', 50], 'Carla' => ['nuda_proprietario', 100]], 18000));

    expect(collect($a['quote'])->map(fn ($q) => [$q['nome'], $q['importo']])->all())->toBe([['Carla', 18000]])
        ->and($a['avviso_quote'])->toBe(['importo' => 18000, 'a_chi' => ['Carla']]);
});

it('un ruolo solo al 50 %: tutto il pregresso a Ugo, e l\'anteprima lo dice', function () {
    $a = t5b_anteprima($this, t5b_pregresso(['Ugo' => ['proprietario', 50]], 18000, 'ordinaria'));

    expect($a['avviso_quote'])->toBe(['importo' => 18000, 'a_chi' => ['Ugo']]);
});

it('con le quote che fanno 100 niente avviso: Ugo e Carla al 50 % dividono', function () {
    $a = t5b_anteprima($this, t5b_pregresso(['Ugo' => ['proprietario', 50], 'Carla' => ['nuda_proprietario', 50]], 18000));

    expect(collect($a['quote'])->map(fn ($q) => [$q['nome'], $q['importo']])->sortBy(0)->values()->all())->toBe([['Carla', 9000], ['Ugo', 9000]])
        ->and($a['avviso_quote'])->toBeNull();
});
