<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La registrazione di una fattura sa quali voci dividono fra «Proprietario» e «Usufruttuario» o chiedono l'«Inquilino»: per una riga assegnata a una sola
 * unità su una di queste, dopo un passaggio chi paga lo decide il passaggio, e la pagina lo dice sotto la riga. Una voce di un ruolo solo, o senza tabelle, no.
 */

use App\Models\Gestionale\Conto;
use App\Models\Tabella;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

/** Una voce di spesa nel piano dei conti dello scenario, con le percentuali date sulla tabella (vuote: nessuna tabella). */
function t5s_voce(array $s, string $nome, array $ripartizione): int
{
    $pc = DB::table('piani_conti')->where('condominio_id', $s['c']->id)->value('id');
    $conto = Conto::create(['piano_conto_id' => $pc, 'nome' => $nome, 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 10000]);
    if ($ripartizione !== []) {
        $tabella = Tabella::where('condominio_id', $s['c']->id)->firstOrFail();
        $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $conto->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($ripartizione as $soggetto => $percentuale) {
            DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => $soggetto, 'percentuale' => $percentuale, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    return (int) $conto->id;
}

it('segna le voci divise fra proprietario e usufruttuario e quelle che chiedono l\'inquilino, non le altre', function () {
    $s = fclScenario([['Ugo', 'proprietario', 100]], ['inquilini' => [], 'ripartizione' => ['proprietario' => 100]]);
    $attese = [
        t5s_voce($s, 'Balconi', ['proprietario' => 50, 'usufruttuario' => 50]) => true,
        t5s_voce($s, 'Pulizie', ['proprietario' => 30, 'inquilino' => 70]) => true,
        t5s_voce($s, 'Lastrico', ['usufruttuario' => 100]) => false,
        t5s_voce($s, 'Facciata', ['proprietario' => 100]) => false,
        t5s_voce($s, 'Varie', []) => false,
    ];

    $conti = collect($this->actingAs($this->user)->get(route('admin.gestionale.fatture.create', $s['c']->id))->assertOk()->viewData('page')['props']['conti']);

    foreach ($attese as $id => $divisa) {
        expect($conti->firstWhere('id', $id)['divisa_fra_ruoli'])->toBe($divisa, $conti->firstWhere('id', $id)['nome']);
    }
});
