<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Teste in assemblea» nel pannello di una successione, con il box di chi è morto. Ugo ha solo l'appartamento e il box: se il box non è spuntato resta suo
 * e le teste diventano due (Ugo e l'erede), se è spuntato resta una sola. La riga conta i box spuntati, e non quelli lasciati senza spunta.
 */

use App\Models\Anagrafica;
use App\Models\Immobile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/Support/ScenariPassaggi.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware([\App\Http\Middleware\HandleInertiaRequests::class]);
    $ruolo = Role::firstOrCreate(['name' => 'amministratore', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo->givePermissionTo('Accesso pannello amministratore');
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

it('con il box spuntato l\'assemblea resta di una testa, senza la spunta diventa di due', function (bool $legato) {
    $s = ruScenario('prima_rata', 0);
    $erede = Anagrafica::forceCreate(['nome' => 'Anna', 'email' => 'b7tp@test.it', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'BSETTEPERTI00001']);
    $erede->condomini()->syncWithoutDetaching([$s['c']->id]);
    $box = Immobile::forceCreate(['condominio_id' => $s['c']->id, 'nome' => 'Box 12', 'descrizione' => 'Box', 'interno' => 'B12', 'pertinenza_di_immobile_id' => $s['unita']->id]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['v']->id, 'immobile_id' => $box->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    $frasi = fn (array $pertinenze) => implode("\n", $this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']]), [
        'tipo' => 'successione', 'riga_uscente_id' => $s['rigaV'], 'decorrenza' => '2026-05-01', 'quota' => 100, 'tipologia' => 'proprietario',
        'eredi' => [['anagrafica_id' => $erede->id, 'quota' => 100]], 'arretrato' => 'defunto', 'legato' => $legato, 'copia_autentica' => false, 'pertinenze' => $pertinenze,
    ])->assertOk()->json('invarianti.frasi'));

    expect($frasi([]))->toContain('oggi 1, dopo il passaggio 2.')
        ->and($frasi([$box->id]))->toContain('oggi 1, dopo il passaggio 1.');
})->with(['successione' => false, 'legato' => true]);
