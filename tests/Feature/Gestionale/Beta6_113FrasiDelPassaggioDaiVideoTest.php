<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__ . '/Support/ScenariPassaggi.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/*
 * Le frasi del pannello «Cosa cambierà» di una vendita, viste girando i video.
 *
 * 1. Con l'atto dopo la fine dell'anno il conguaglio legge tutte le quote del piano, anche quelle in bozza, e la frase chiamava «emesse» la somma intera:
 *    dodici rate da € 100,00, quattro emesse, e il pannello diceva «le quote emesse a Venditore Ugo (€ 1.200,00)». Le emesse sono € 400,00.
 * 2. La frase accanto alla data diceva «fino al 30 aprile 2026 compreso», il pannello la stessa cosa senza «compreso».
 */

it('l\'atto dopo la fine dell\'anno: la frase dice quante delle quote sono emesse, non chiama emesse quelle in bozza', function (bool $senzaRighe) {
    $s = ruScenario('prima_rata', 0);
    if ($senzaRighe) {
        DB::table('righe_riparto')->where('piano_rate_id', $s['piano']->id)->delete();
    }
    ruEmetti($s);
    $frasi = implode("\n", ruAnteprima($this, $s, ruPassaggio('vendita', $s['rigaV'], $s['a'], '2027-01-15', 100))['rate']['frasi']);

    expect($frasi)->toContain('Sulla gestione Ordinaria 2026: nessun conguaglio — la competenza delle quote intestate a Venditore Ugo (€ 1.200,00, di cui € 400,00 emesse) finisce prima del 15 gennaio 2027.')
        ->and($frasi)->not->toContain('quote emesse a Venditore Ugo (€ 1.200,00)');
})->with(['con le righe del riparto' => false, 'senza righe' => true]);

it('con tutte le rate emesse la frase resta «le quote emesse», con la loro somma', function () {
    $s = ruScenario('prima_rata', 0);
    ruEmetti($s, '2026-12-31');
    $frasi = implode("\n", ruAnteprima($this, $s, ruPassaggio('vendita', $s['rigaV'], $s['a'], '2027-01-15', 100))['rate']['frasi']);

    expect($frasi)->toContain('la competenza delle quote emesse a Venditore Ugo (€ 1.200,00) finisce prima del 15 gennaio 2027.');
});

it('con la scelta «come dice ogni voce» e metà delle rate in bozza la frase dice quante sono emesse', function () {
    $s = ruScenario('prima_rata', 0, soggetto: 'usufruttuario');
    ruEmetti($s);
    $frasi = implode("\n", ruAnteprima($this, $s, ruRiserva($s, extra: ['ordinaria_dopo_atto' => 'voce']))['rate']['frasi']);

    expect($frasi)->toContain('le voci delle quote intestate a Venditore Ugo (€ 1.200,00, di cui € 400,00 emesse) non passano ad Acquirente Elsa.');
});

it('la frase accanto alla data e quella del pannello dicono tutte e due «compreso»', function () {
    $s = ruScenario('prima_rata', 0);
    $a = ruAnteprima($this, $s, ruPassaggio('vendita', $s['rigaV'], $s['a'], '2026-05-01', 100));

    expect($a['riferimento']['frase'])->toBe('Venditore Ugo risulterà titolare fino al 30 aprile 2026 compreso. Acquirente Elsa dal 1 maggio 2026.')
        ->and($a['anagrafica']['frasi'][0])->toBe("Venditore Ugo risulterà titolare fino al 30 aprile 2026 compreso. Acquirente Elsa dal 1 maggio 2026, come proprietario al 100\u{00A0}%.");
});

it('nel pannello l\'articolo davanti all\'8 e all\'11 si elide, come nella frase accanto alla data', function (string $atto, string $fino, string $dal) {
    $s = ruScenario('prima_rata', 0);
    $a = ruAnteprima($this, $s, ruPassaggio('vendita', $s['rigaV'], $s['a'], $atto, 100));

    expect($a['anagrafica']['frasi'][0])->toStartWith("Venditore Ugo risulterà titolare fino {$fino} compreso. Acquirente Elsa {$dal}, come proprietario");
})->with([
    'atto il 9' => ['2026-07-09', 'all\'8 luglio 2026', 'dal 9 luglio 2026'],
    'atto l\'11' => ['2026-08-11', 'al 10 agosto 2026', 'dall\'11 agosto 2026'],
]);
