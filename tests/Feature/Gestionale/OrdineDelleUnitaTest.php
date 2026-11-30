<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'elenco delle unità si apre per ubicazione: palazzina, scala, interno «a numero» (Coda 745, decisione 860). Prima
 * si ordinava per nome, in ordine di testo: «Interno 10» prima di «Interno 2», e le palazzine mescolate.
 *
 * Gli interni che non cominciano con una cifra («B3») vengono dopo quelli che cominciano; chi non ha una palazzina viene
 * prima (i valori vuoti in testa, come fanno le basi di dati). La prova scrive solo ciò che SQLite e MySQL fanno uguale:
 * lettere maiuscole, e nessun caso che dipenda dalle regole di confronto dei testi.
 */

use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Palazzina;
use App\Models\Scala;
use App\Models\TipologiaImmobile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);

    $this->condominio = Condominio::factory()->create();
    $tipologia = TipologiaImmobile::firstOrCreate(['nome' => 'Appartamento'], ['categoria' => 'unita_abitativa']);

    $a = Palazzina::create(['condominio_id' => $this->condominio->id, 'name' => 'PALAZZINA A']);
    $b = Palazzina::create(['condominio_id' => $this->condominio->id, 'name' => 'PALAZZINA B']);
    $scala1 = Scala::create(['condominio_id' => $this->condominio->id, 'palazzina_id' => $b->id, 'name' => 'SCALA 1']);
    $scala2 = Scala::create(['condominio_id' => $this->condominio->id, 'palazzina_id' => $b->id, 'name' => 'SCALA 2']);

    // Inserite in ordine sparso, e con nomi che in ordine di testo direbbero un'altra cosa.
    $unita = [
        ['A-10', $a, null, '10'], ['B-S2-1', $b, $scala2, '1'], ['A-B3', $a, null, 'B3'], ['A-2', $a, null, '2'],
        ['Senza palazzina', null, null, '5'], ['B-S1-4', $b, $scala1, '4'], ['A-7/A', $a, null, '7/A'], ['A-1', $a, null, '1'],
    ];
    foreach ($unita as [$nome, $palazzina, $scala, $interno]) {
        Immobile::create([
            'condominio_id' => $this->condominio->id, 'nome' => $nome, 'interno' => $interno, 'descrizione' => 'Unità di prova',
            'palazzina_id' => $palazzina?->id, 'scala_id' => $scala?->id, 'tipologia_id' => $tipologia->id,
        ]);
    }
});

function ordineUnita(array $query = []): array
{
    $r = test()->actingAs(test()->user)
        ->get(route('admin.gestionale.immobili.index', array_merge(['condominio' => test()->condominio, 'per_page' => 25], $query)))
        ->assertOk();

    return collect($r->viewData('page')['props']['immobili'])->pluck('nome')->all();
}

const ORDINE_PER_UBICAZIONE = ['Senza palazzina', 'A-1', 'A-2', 'A-7/A', 'A-10', 'A-B3', 'B-S1-4', 'B-S2-1'];

it('per ubicazione: palazzina, scala e interno a numero', function () {
    expect(ordineUnita(['sort' => 'ubicazione', 'direction' => 'asc']))->toBe(ORDINE_PER_UBICAZIONE);
});

it('al contrario, tutto al contrario', function () {
    expect(ordineUnita(['sort' => 'ubicazione', 'direction' => 'desc']))->toBe(array_reverse(ORDINE_PER_UBICAZIONE));
});

it('senza una scelta, l\'elenco si apre per ubicazione', function () {
    expect(ordineUnita())->toBe(ORDINE_PER_UBICAZIONE);
});

it('il nome resta ordinabile', function () {
    expect(ordineUnita(['sort' => 'nome', 'direction' => 'asc']))->toBe(['A-1', 'A-10', 'A-2', 'A-7/A', 'A-B3', 'B-S1-4', 'B-S2-1', 'Senza palazzina']);
});

it('un interno vuoto e uno nullo stanno nello stesso posto', function () {
    $palazzina = Palazzina::where('condominio_id', $this->condominio->id)->where('name', 'PALAZZINA A')->firstOrFail();
    $tipologia = TipologiaImmobile::where('nome', 'Appartamento')->value('id');
    foreach (['A-nullo' => null, 'A-vuoto' => ''] as $nome => $interno) {
        Immobile::create(['condominio_id' => $this->condominio->id, 'nome' => $nome, 'interno' => $interno, 'descrizione' => 'Unità di prova',
            'palazzina_id' => $palazzina->id, 'tipologia_id' => $tipologia]);
    }

    // Dopo i numeri, prima di «B3»: fra loro l'ordine non è detto.
    $ordine = ordineUnita(['sort' => 'ubicazione', 'direction' => 'asc']);
    expect(array_slice($ordine, 5, 2))->toEqualCanonicalizing(['A-nullo', 'A-vuoto'])
        ->and(array_slice($ordine, 0, 5))->toBe(['Senza palazzina', 'A-1', 'A-2', 'A-7/A', 'A-10'])
        ->and($ordine[7])->toBe('A-B3');
});
