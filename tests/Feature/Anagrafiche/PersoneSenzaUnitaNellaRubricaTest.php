<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'avviso della rubrica: chi non ha più un'unità nel suo condominio.
 *
 * Chi è uscito prima che il passaggio chiedesse «Togli … dal condominio» è ancora fra le persone del condominio e riceve ciò che va «a tutti».
 * L'elenco delle anagrafiche lo conta (`senza_unita`) e lo mostra con il filtro `senza_unita=1`; l'amministratore lo toglie dalla scheda, come oggi.
 *
 * Chi conta: chi è fra le persone di un condominio, ha avuto almeno una riga di titolarità su un'unità di quel condominio, e oggi non ne ha nessuna in
 * corso lì (né una che comincia dopo). Chi non ha mai avuto un'unità (il figlio che paga per la madre) non conta. Con il filtro «Condominio» l'avviso
 * conta solo quei condomìni. Nessuno è tolto dall'elenco delle persone del condominio.
 *
 * Il caso: Aurora (Interno 1 di Ada fino al 2025, poi di Bruno; Carlo, il figlio, senza unità) e Platani (Interno 9 di Dora fino al 2024).
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo('2026-11-29 10:00:00');

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();

    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->platani = Condominio::factory()->create(['nome' => 'Platani']);
    $int1 = t6f_unitaDi($this->aurora, '1');
    $int9 = t6f_unitaDi($this->platani, '9');

    $this->ada = t6f_persona('Ada', [$this->aurora]);
    $this->bruno = t6f_persona('Bruno', [$this->aurora]);
    $this->carlo = t6f_persona('Carlo', [$this->aurora]);
    $this->dora = t6f_persona('Dora', [$this->platani]);
    t6f_rigaDiTitolarita($this->ada, $int1, '2015-01-01', '2025-03-31');
    t6f_rigaDiTitolarita($this->bruno, $int1, '2025-04-01', null);
    t6f_rigaDiTitolarita($this->dora, $int9, '2010-01-01', '2024-06-30');
});

function t6f_unitaDi(Condominio $c, string $interno): Immobile
{
    return Immobile::forceCreate(['condominio_id' => $c->id, 'codice_immobile' => "T6F-{$c->id}-{$interno}", 'nome' => "Interno {$interno}",
        'descrizione' => '', 'interno' => $interno]);
}

function t6f_persona(string $nome, array $condomini): Anagrafica
{
    $a = Anagrafica::forceCreate(['nome' => $nome, 'indirizzo' => 'Via della Prova 1', 'email' => strtolower($nome) . '@example.com']);
    $a->condomini()->attach(collect($condomini)->pluck('id')->all());

    return $a;
}

function t6f_rigaDiTitolarita(Anagrafica $a, Immobile $i, string $dal, ?string $al): void
{
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $a->id, 'immobile_id' => $i->id, 'tipologia' => 'proprietario', 'quota' => 100,
        'attivo' => true, 'data_inizio' => $dal, 'data_fine' => $al, 'created_at' => now(), 'updated_at' => now()]);
}

function t6f_props($test, User $chi, array $query = []): array
{
    return $test->actingAs($chi)->get(route('admin.anagrafiche.index', $query))->assertOk()->viewData('page')['props'];
}

it('l\'avviso conta chi ha avuto un\'unità e oggi non ne ha nessuna, per condominio; non chi non l\'ha mai avuta', function () {
    $p = t6f_props($this, $this->admin);

    expect($p['senza_unita'])->toBe(['totale' => 2, 'condomini' => [
        ['id' => $this->aurora->id, 'nome' => 'Aurora', 'persone' => 1],
        ['id' => $this->platani->id, 'nome' => 'Platani', 'persone' => 1],
    ]]);
    // Nessuno è tolto: le persone del condominio restano quelle di prima.
    expect(DB::table('anagrafica_condominio')->count())->toBe(4);
});

it('«Guardale» filtra l\'elenco su quelle persone, e il filtro resta fra i filtri della pagina', function () {
    $p = t6f_props($this, $this->admin, ['senza_unita' => 1]);

    expect(collect($p['anagrafiche'])->pluck('nome')->all())->toBe(['Ada', 'Dora'])
        ->and($p['meta']['total'])->toBe(2)
        ->and((string) $p['filters']['senza_unita'])->toBe('1');
});

it('con il filtro «Condominio» l\'avviso conta solo quei condomìni, e l\'elenco filtrato pure', function () {
    $p = t6f_props($this, $this->admin, ['condominio_id' => [$this->platani->id]]);
    expect($p['senza_unita'])->toBe(['totale' => 1, 'condomini' => [['id' => $this->platani->id, 'nome' => 'Platani', 'persone' => 1]]]);

    $f = t6f_props($this, $this->admin, ['condominio_id' => [$this->platani->id], 'senza_unita' => 1]);
    expect(collect($f['anagrafiche'])->pluck('nome')->all())->toBe(['Dora']);
});

it('chi ha una riga che comincia dopo oggi, o è uscito da un condominio ma ha un\'unità nell\'altro dove è persona, conta solo dove non ha niente', function () {
    // Ada ricompra in Aurora dal mese prossimo: non conta più.
    t6f_rigaDiTitolarita($this->ada, Immobile::where('condominio_id', $this->aurora->id)->firstOrFail(), '2026-12-15', null);
    // Bruno è anche persona di Platani, dove ha avuto l'Interno 9 per un anno: conta per Platani, non per Aurora.
    $this->bruno->condomini()->attach($this->platani->id);
    t6f_rigaDiTitolarita($this->bruno, Immobile::where('condominio_id', $this->platani->id)->firstOrFail(), '2024-07-01', '2025-06-30');

    expect(t6f_props($this, $this->admin)['senza_unita'])->toBe(['totale' => 2, 'condomini' => [
        ['id' => $this->platani->id, 'nome' => 'Platani', 'persone' => 2],
    ]]);
});

it('senza nessuno da contare l\'avviso non c\'è', function () {
    DB::table('anagrafica_condominio')->whereIn('anagrafica_id', [$this->ada->id, $this->dora->id])->delete();

    expect(t6f_props($this, $this->admin)['senza_unita'])->toBeNull();
});

it('il filtro è un valore solo: un elenco al posto di «1» non fa una pagina 500', function () {
    $this->actingAs($this->admin)->get(route('admin.anagrafiche.index', ['senza_unita' => ['x']]))->assertSessionHasErrors('senza_unita');
});
