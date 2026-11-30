<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'elenco dei piani rate, con una riga dentro, per chi vede le assemblee: la riga di un piano legato a una delibera di un altro giorno dice la differenza
 * («La delibera è del 22/10/2026, il piano dice 20/10/2026»). I collegamenti si leggono dai piani, non dalle righe che la risorsa ha già trasformato.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

require_once __DIR__ . '/../Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

function t4mDeliberaDelPiano(array $s, $piano, string $giorno): void
{
    DB::statement('PRAGMA defer_foreign_keys = ON');
    $id = DB::table('delibere')->insertGetId(['condominio_id' => $s['c']->id, 'assemblea_id' => 1, 'punto_id' => 1, 'testo' => 'Approvazione del preventivo',
        'esito' => 'approvata', 'deliberata_il' => $giorno, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('delibere_collegamenti')->insert(['delibera_id' => $id, 'condominio_id' => $s['c']->id, 'oggetto_tipo' => 'piano_rate', 'oggetto_id' => $piano->id,
        'ruolo' => 'delibera', 'created_at' => now(), 'updated_at' => now()]);
}

it('con «Vede le assemblee» l\'elenco risponde e la riga del piano dice la differenza con la delibera', function () {
    $s = b52tScenario($this);
    $piano = b52tPiano($this, $s);
    DB::table('piani_rate')->where('id', $piano->id)->update(['data_delibera_assemblea' => '2026-10-20']);
    t4mDeliberaDelPiano($s, $piano, '2026-10-22');
    Permission::firstOrCreate(['name' => 'Vede le assemblee', 'guard_name' => 'web']);
    $this->user->givePermissionTo('Vede le assemblee');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

    $righe = $this->actingAs($this->user->fresh())->get(route('admin.gestionale.esercizi.piani-rate.index', [$s['c'], $s['e']]))->assertOk()
        ->viewData('page')['props']['pianiRate'];

    expect($righe)->toHaveCount(1)
        ->and($righe[0]['differenza_delibera'] ?? null)->toBe('La delibera è del 22/10/2026, il piano dice 20/10/2026');
});

it('senza il permesso la riga resta com\'è, senza la chiave', function () {
    $s = b52tScenario($this);
    $piano = b52tPiano($this, $s);
    DB::table('piani_rate')->where('id', $piano->id)->update(['data_delibera_assemblea' => '2026-10-20']);
    t4mDeliberaDelPiano($s, $piano, '2026-10-22');

    $righe = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.piani-rate.index', [$s['c'], $s['e']]))->assertOk()
        ->viewData('page')['props']['pianiRate'];

    expect($righe)->toHaveCount(1)->and(array_key_exists('differenza_delibera', $righe[0]))->toBeFalse();
});
