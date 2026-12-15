<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * 1.13.0-beta.4, lenti della chiusura: la causale del giornale tiene 255 caratteri. La rettifica dello storno («Storno: » davanti a una causale di
 * incasso che ne ha già 255) e la compensazione con il credito si tagliano nei 255 (lente sicurezza, R1): su MySQL una più lunga era un errore del
 * database dentro lo storno e «Rimetti in ordine». La causale di un addebito arriva a 245, perché la scrittura le mette davanti «Addebito: » (lente
 * «decide l'amministratore», R3): niente si taglia in silenzio. SQLite non applica la lunghezza delle colonne: le prove misurano ciò che si scrive.
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/AddebitiScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(RefreshDatabase::class);

function lcgUtente($test): void
{
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $test->user = User::factory()->create();
    $test->user->assignRole($ruolo);
}

function lcgCorpo(array $a, string $descrizione, string $data): array
{
    return [
        'pagante_id' => $a['persone']['ugo']->id, 'cassa_id' => $a['cassa']->id, 'data_pagamento' => $data, 'importo_totale' => '100.00', 'descrizione' => $descrizione, 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => [['rata_id' => lcdQuota($a, 'ugo', 1), 'importo' => '100.00']],
    ];
}

it('lo storno di un incasso con la causale di 255 caratteri e «Rimetti in ordine» scrivono la rettifica nei 255', function () {
    lcgUtente($this);
    $this->travelTo('2026-03-20 10:00:00');
    $a = lcdScenario(['A' => ['ugo', 500], 'B' => ['mara', 500]], 3, 'prima_rata', [], 60000, '2026-01-05');
    lcdEmetti($this, $a, [1, 2, 3], '2026-01-01');
    $u = $this->actingAs($this->user);
    $u->post(route('admin.gestionale.movimenti-rate.store', [$a['c']]), lcgCorpo($a, str_repeat('x', 255), '2026-02-25'))->assertSessionHasNoErrors();
    $vecchio = (int) DB::table('scritture_contabili')->where('condominio_id', $a['c']->id)->where('tipo_movimento', 'incasso_rata')->max('id');

    // Il versamento del 20/01 sulla rata 1 sposta quello del 25/02 sulla rata 2: il 25/02 si storna e si registra di nuovo.
    $impronta = $u->postJson(route('admin.gestionale.movimenti-rate.rimetti-in-ordine.anteprima-incasso', [$a['c']]), lcgCorpo($a, 'Bonifico', '2026-01-20'))->json('impronta');
    $u->post(route('admin.gestionale.movimenti-rate.store', [$a['c']]), lcgCorpo($a, 'Bonifico', '2026-01-20') + ['rimetti_in_ordine' => true, 'impronta_ordine' => $impronta])
        ->assertSessionHasNoErrors();

    $rettifica = (string) DB::table('scritture_contabili')->where('scrittura_padre_id', $vecchio)->where('tipo_movimento', 'rettifica')->value('causale');
    expect(mb_strlen($rettifica))->toBe(255)->and($rettifica)->toStartWith('Storno: xxx');
});

it('la causale di un addebito arriva a 245 caratteri, entra intera dopo «Addebito: », e una di 246 si rifiuta con la frase del limite', function () {
    adbAdmin($this);
    $this->withoutVite();
    $s = adbVerdiFinoANovembre($this);
    $this->travelTo('2026-11-02 10:00:00');

    $r = adbRegistra($this, $s, [['chi' => 'Verdi', 'unita' => 'U3', 'euro' => '10,00', 'causale' => str_repeat('y', 246)]])->assertStatus(422);
    expect($r->json('errors')['voci.0.causale'][0])->toBe('La causale può avere al massimo 245 caratteri.');

    $causale = str_repeat('x', 240) . 'FINE.';
    adbRegistra($this, $s, [['chi' => 'Verdi', 'unita' => 'U3', 'euro' => '10,00', 'causale' => $causale]])->assertCreated();
    expect((string) DB::table('scritture_contabili')->where('causale', 'like', 'Addebito: %')->orderByDesc('id')->value('causale'))->toBe('Addebito: ' . $causale);
});
