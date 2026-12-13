<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 984 (riga 7 del progetto, scettico M2 e M3): la cifra «a oggi» di una stagione, in una classe a parte che il consuntivo conservato non
 * chiama mai. Spese con la competenza fino a oggi contro rate emesse a oggi, per persona e unità; con un passaggio nella stagione la cifra non c'è e c'è il perché.
 */

use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\StagioneAOggi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = \App\Models\User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

it('riga 7 — a oggi 28/02/2027: spesi € 6.000,00 contro rate emesse € 5.000,00 (cinque su sei), a testa € 3.000,00 contro € 2.500,00: Rossi e Bianchi + € 500,00', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-02-20');
    // Una spesa di marzo: non c'è ancora a fine febbraio.
    bstSpesa($s, $s['e27'], 100000, '2027-03-20');
    $this->travelTo('2027-02-28 10:00:00');
    bstEmettiEIncassa($this, $s, range(1, 5), ['rossi' => 5, 'bianchi' => 5]);
    $r = (new StagioneAOggi())->per($s['g']->fresh(), $s['e27']->fresh(), '2027-02-28');

    expect($r['al'])->toBe('2027-02-28')->and($r['speso'])->toBe(600000)
        ->and($r['persone'][$s['persone']['rossi']->id][$s['immobili']['A']->id])->toMatchArray(['spese' => 300000, 'emesse' => 250000, 'differenza' => 50000, 'perche' => null])
        ->and($r['persone'][$s['persone']['bianchi']->id][$s['immobili']['B']->id])->toMatchArray(['spese' => 300000, 'emesse' => 250000, 'differenza' => 50000]);
});

it('M3 — un passaggio dentro la stagione: la cifra non c\'è e c\'è il perché, per l\'unità che cambia; l\'altra ha la sua cifra', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    $this->travelTo('2027-01-10 10:00:00');
    bstEmettiEIncassa($this, $s, range(1, 3), ['rossi' => 3, 'bianchi' => 3]);
    bstVendita($this, $s, 'verdi', '2027-01-01');
    $r = (new StagioneAOggi())->per($s['g']->fresh(), $s['e26']->fresh(), '2027-01-10');

    expect($r['persone'][$s['persone']['rossi']->id][$s['immobili']['A']->id])->toMatchArray(['differenza' => null, 'perche' => 'passaggio'])
        ->and($r['persone'][$s['persone']['bianchi']->id][$s['immobili']['B']->id]['perche'])->toBeNull();
});

it('la cifra a oggi non entra mai nel consuntivo conservato: la lettura normale non ha né il campo né la classe', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    $this->travelTo('2027-01-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e26']->fresh());

    expect(json_encode($letto))->not->toContain('a_oggi')
        ->and(file_get_contents(base_path('app/Services/Gestionale/ConsuntivoPerPersona.php')))->not->toContain('StagioneAOggi');
});

it('una stagione finita prima, o una gestione annuale, non ha la cifra a oggi', function () {
    $s = bstCaso($this);
    expect((new StagioneAOggi())->per($s['ordinaria']->fresh(), $s['e26']->fresh(), '2027-01-10'))->toBeNull();
    DB::table('gestioni')->where('id', $s['g']->id)->update(['stagione_per_anno' => true]);
    expect((new StagioneAOggi())->per($s['g']->fresh(), $s['e26']->fresh(), '2027-01-10'))->toBeNull();
});

it('la bozza approvata — gasolio fino al 28/02/2027 € 4.800,00, cinque rate emesse da € 1.000,00 su sei, Rossi e Bianchi a metà: € 2.400,00 contro € 2.500,00, € 100,00 di credito a testa', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 300000, '2027-02-20');
    $this->travelTo('2027-02-28 10:00:00');
    bstEmettiEIncassa($this, $s, range(1, 5), ['rossi' => 5, 'bianchi' => 5]);
    $r = (new StagioneAOggi())->per($s['g']->fresh(), $s['e27']->fresh(), '2027-02-28');

    expect($r['speso'])->toBe(480000)
        ->and($r['persone'][$s['persone']['rossi']->id][$s['immobili']['A']->id])->toMatchArray(['spese' => 240000, 'emesse' => 250000, 'differenza' => -10000, 'perche' => null])
        ->and($r['persone'][$s['persone']['bianchi']->id][$s['immobili']['B']->id])->toMatchArray(['spese' => 240000, 'emesse' => 250000, 'differenza' => -10000]);
});
