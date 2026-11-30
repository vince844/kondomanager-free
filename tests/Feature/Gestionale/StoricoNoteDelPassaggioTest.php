<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le note scritte registrando un passaggio — la nota e il «perché lo registri così» del cancello — arrivano nello storico dell'unità
 * (`StoricoTitolarita`). Nei passaggi registrati insieme la nota del cancello può stare solo sui passaggi che il cancello ha fermato: la scheda unica
 * porta la prima che c'è.
 */

use App\Models\User;
use App\Services\Subentro\StoricoTitolarita;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/Support/ScenariFineLocazione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware([\App\Http\Middleware\HandleInertiaRequests::class]);
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

it('lo storico dell\'unità porta la nota e quella del cancello di un passaggio', function () {
    $s = fclScenario([['Ugo', 'proprietario', 100]], ['inquilini' => []]);
    $elsa = fclPersona($s, 'Elsa');
    fclGenera($s);
    fclEmetti($this, $s, '2026-06-30');

    fclRegistra($this, $s, ['tipo' => 'vendita', 'tipologia' => 'proprietario', 'riga_uscente_id' => fclRiga($s, 'Ugo', 'proprietario'), 'anagrafica_entrante_id' => $elsa->id,
        'decorrenza' => '2026-05-01', 'quota' => 100, 'copia_autentica' => false, 'pertinenze' => [], 'nota' => 'rogito del notaio Bianchi, rep. 1234']);

    $passaggio = app(StoricoTitolarita::class)->perImmobile($s['unita']->fresh())['subentri'][0];

    expect($passaggio['nota'])->toBe('rogito del notaio Bianchi, rep. 1234')
        ->and($passaggio['nota_cancello'])->toBe('Disdetta letta, rate emesse controllate');
});

it('nei passaggi registrati insieme la scheda porta la nota del cancello anche quando il primo non ne ha una', function () {
    $s = fclScenario([['Cecilia', 'proprietario', 50], ['Marta', 'proprietario', 50]], ['inquilini' => []]);
    $luca = fclPersona($s, 'Luca');

    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']]), ['tipo' => 'vendita', 'tipologia' => 'proprietario',
        'righe_uscenti' => [fclRiga($s, 'Cecilia', 'proprietario'), fclRiga($s, 'Marta', 'proprietario')], 'anagrafica_entrante_id' => $luca->id,
        'decorrenza' => '2026-05-01', 'quota' => 100, 'copia_autentica' => false, 'pertinenze' => [], 'nota' => 'un atto solo',
    ] + ['impronta_del_gruppo' => fclAnteprima($this, $s, ['tipo' => 'vendita', 'tipologia' => 'proprietario',
        'righe_uscenti' => [fclRiga($s, 'Cecilia', 'proprietario'), fclRiga($s, 'Marta', 'proprietario')], 'anagrafica_entrante_id' => $luca->id,
        'decorrenza' => '2026-05-01', 'quota' => 100, 'copia_autentica' => false, 'pertinenze' => []])['impronta']])->assertSessionHasNoErrors();

    // La nota del cancello sul secondo, come quando solo quello ha le rate da toccare.
    $secondo = \App\Models\Gestionale\Subentro::where('immobile_id', $s['unita']->id)->orderByDesc('id')->firstOrFail();
    \Illuminate\Support\Facades\DB::table('subentri')->where('id', $secondo->id)->update(['nota_cancello' => 'date controllate con il notaio']);

    $scheda = app(StoricoTitolarita::class)->perImmobile($s['unita']->fresh())['subentri'][0];

    expect($scheda['insieme']['passaggi'])->toHaveCount(2)
        ->and($scheda['nota'])->toBe('un atto solo')
        ->and($scheda['nota_cancello'])->toBe('date controllate con il notaio');
});
