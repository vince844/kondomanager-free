<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Due fatture dello stesso fornitore con lo stesso numero e date diverse, stornate lo stesso giorno: le due note «STORNO-<numero>» hanno la stessa
 * data, e la seconda si rifiutava sull'indice unico (riprovando collideva sempre, fino al giorno dopo). Dal 28/11/2026 la nota dello storno non
 * occupa il suo numero (`chiave_storno` = il suo id), quindi il secondo storno passa. Il test fissava prima il solo messaggio di dominio al posto
 * dell'errore SQL grezzo; il messaggio resta per l'unico caso che collide ancora, un documento vivo registrato con il numero «STORNO-<numero>».
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[PermissionRegistrar::class]->forgetCachedPermissions();

    $permessoAdmin = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruoloAdmin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruoloAdmin->givePermissionTo($permessoAdmin);

    $this->user = User::factory()->create();
    $this->user->assignRole($ruoloAdmin);
});

test('stornare due fatture gemelle lo stesso giorno: il secondo storno passa, con la sua nota', function () {
    $ctx = setupContabile();
    [$condominio, $esercizio, $gestione, $fornitore, $capitolo] = $ctx;

    // Due fatture dello stesso fornitore, stesso numero, date DIVERSE: la creazione non
    // collide (l'indice include data_documento). Sono le "gemelle" che D4 lascia registrare.
    $fatturaA = registraFatturaServiceTest($ctx, [
        'numero_documento' => 'FT-STORNO-DUP',
        'data_documento'   => '2026-03-01',
        'righe' => [[
            'descrizione' => 'Servizio Test', 'importo_imponibile' => 1000, 'aliquota_iva' => 22,
            'conto_id' => $capitolo->id, 'is_sopravvenienza' => false,
        ]],
    ]);
    $fatturaB = registraFatturaServiceTest($ctx, [
        'numero_documento' => 'FT-STORNO-DUP',
        'data_documento'   => '2026-04-01',
        'righe' => [[
            'descrizione' => 'Servizio Test', 'importo_imponibile' => 1000, 'aliquota_iva' => 22,
            'conto_id' => $capitolo->id, 'is_sopravvenienza' => false,
        ]],
    ]);

    $this->actingAs($this->user)
        ->post(route('admin.gestionale.fatture.storno', [$condominio, $fatturaA]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    expect(session('message')['type'] ?? null)->toBe('success');

    // Secondo storno: stesso fornitore, stesso numero originale, stesso giorno.
    $this->actingAs($this->user)
        ->post(route('admin.gestionale.fatture.storno', [$condominio, $fatturaB]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    expect(session('message')['type'] ?? null)->toBe('success');

    expect($fatturaB->fresh()->dati_extra['is_stornata'] ?? false)->toBeTrue();
    expect(DB::table('fatture_passive')
        ->where('numero_documento', 'STORNO-FT-STORNO-DUP')
        ->count())->toBe(2);
});

test('un documento vivo con il numero della nota dello storno e la data di oggi ferma lo storno con un messaggio di dominio, non con l\'errore SQL grezzo', function () {
    $ctx = setupContabile();
    [$condominio, $esercizio, $gestione, $fornitore, $capitolo] = $ctx;
    $riga = [['descrizione' => 'Servizio Test', 'importo_imponibile' => 1000, 'aliquota_iva' => 22, 'conto_id' => $capitolo->id, 'is_sopravvenienza' => false]];

    $fattura = registraFatturaServiceTest($ctx, ['numero_documento' => 'FT-77', 'data_documento' => '2026-03-01', 'righe' => $riga]);
    registraFatturaServiceTest($ctx, ['numero_documento' => 'STORNO-FT-77', 'data_documento' => \App\Helpers\DateHelper::oggiUtente(), 'righe' => $riga]);

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$condominio, $fattura]))->assertRedirect();

    $messaggio = session('message');
    expect($messaggio['type'])->toBe('error');
    expect($messaggio['message'])
        ->toContain('«STORNO-FT-77»')
        ->not->toContain('Riprova')
        ->not->toContain('SQLSTATE')
        ->not->toContain('Duplicate entry')
        ->not->toContain('UNIQUE constraint')
        ->not->toContain('mysql');

    // Il rollback ha funzionato: la fattura non risulta stornata e nessuna nota è rimasta a metà.
    expect($fattura->fresh()->dati_extra['is_stornata'] ?? false)->toBeFalse();
    expect(DB::table('fatture_passive')->where('numero_documento', 'STORNO-FT-77')->count())->toBe(1);
});
