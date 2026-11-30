<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Registra passaggio» sa se il condominio ha un fondo (una cassa di tipo fondo): nella vendita la pagina dice allora che i fondi restano al condominio.
 * Una cassa di un altro condominio, o una banca, non conta.
 */

use App\Models\Gestionale\Cassa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/Support/ScenariFineLocazione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

function t5s_cassa(int $condominioId, string $tipo): Cassa
{
    $conto = \Illuminate\Support\Facades\DB::table('conti_contabili')->insertGetId(['condominio_id' => $condominioId, 'ruolo' => 'conto_bancario', 'codice' => '1010.'.uniqid(),
        'nome' => 'Conto '.uniqid(), 'tipo' => 'attivo', 'categoria' => 'liquidita', 'created_at' => now(), 'updated_at' => now()]);

    return Cassa::create(['condominio_id' => $condominioId, 'nome' => ucfirst($tipo), 'tipo' => $tipo, 'conto_contabile_id' => $conto, 'saldo_iniziale' => 0, 'attiva' => true]);
}

function t5s_haFondi($test, array $s): bool
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.immobili.passaggi.create', [$s['c'], $s['unita'], 'tipo' => 'vendita']))
        ->assertOk()->viewData('page')['props']['haFondi'];
}

it('con un fondo di riserva la pagina del passaggio lo sa; con la sola banca, o col fondo di un altro condominio, no', function () {
    $s = fclScenario([['Ugo', 'proprietario', 100]], ['inquilini' => []]);
    $altro = fclScenario([['Ada', 'proprietario', 100]], ['inquilini' => []]);
    t5s_cassa($s['c']->id, 'banca');
    t5s_cassa($altro['c']->id, 'fondo');

    expect(t5s_haFondi($this, $s))->toBeFalse();

    t5s_cassa($s['c']->id, 'fondo');

    expect(t5s_haFondi($this, $s))->toBeTrue();
});
