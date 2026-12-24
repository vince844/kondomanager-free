<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La quota di una persona scritta con la virgola, in «Associa soggetto» e in «Modifica associazione».
 *
 * Tre fratelli possiedono un appartamento: «33,33» era rifiutato, e solo «33.33» passava. Ora la virgola vale come il punto, e la somma per ruolo si guarda
 * sul numero: 33,33 + 33,33 + 33,34 fa 100, e un quarto proprietario allo 0,01 % è di troppo.
 */

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoConto;
use App\Models\Immobile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->condominio = Condominio::factory()->create();
    Esercizio::factory()->create(['condominio_id' => $this->condominio->id]);
    PianoConto::factory()->create(['condominio_id' => $this->condominio->id]);
    $this->immobile = Immobile::query()->create(['condominio_id' => $this->condominio->id, 'nome' => 'Appartamento', 'interno' => '7']);
});

function b7qvPersona(string $nome, int $n): Anagrafica
{
    return Anagrafica::query()->create(['nome' => $nome, 'indirizzo' => 'Via Roma 12', 'codice_fiscale' => 'RSSMRA70A01H50' . $n . 'U']);
}

function b7qvAssocia($test, Anagrafica $chi, mixed $quota)
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.immobili.anagrafiche.store', [$test->condominio, $test->immobile]),
        ['anagrafica_id' => $chi->id, 'tipologia' => 'proprietario', 'quota' => $quota, 'data_inizio' => '2026-01-01']);
}

/** Le quote salvate, per persona. */
function b7qvQuote($test): array
{
    return DB::table('anagrafica_immobile')->join('anagrafiche', 'anagrafiche.id', '=', 'anagrafica_immobile.anagrafica_id')->where('immobile_id', $test->immobile->id)
        ->orderBy('anagrafiche.nome')->pluck('quota', 'nome')->map(fn ($q) => (float) $q)->all();
}

it('tre fratelli con «33,33», «33,33» e «33,34», e un quarto è di troppo', function () {
    [$ada, $bruno, $carlo, $dina] = [b7qvPersona('Ada', 1), b7qvPersona('Bruno', 2), b7qvPersona('Carlo', 3), b7qvPersona('Dina', 4)];

    b7qvAssocia($this, $ada, '33,33')->assertSessionHasNoErrors();
    b7qvAssocia($this, $bruno, '33,33')->assertSessionHasNoErrors();
    b7qvAssocia($this, $carlo, '33,34')->assertSessionHasNoErrors();
    expect(b7qvQuote($this))->toBe(['Ada' => 33.33, 'Bruno' => 33.33, 'Carlo' => 33.34]);

    b7qvAssocia($this, $dina, '0,01')->assertSessionHasErrors('quota');
    expect(b7qvQuote($this))->toHaveCount(3);
});

it('in modifica la virgola passa, e il punto come prima', function (string $scritta, float $salvata) {
    $ada = b7qvPersona('Ada', 1);
    b7qvAssocia($this, $ada, '100,00')->assertSessionHasNoErrors();
    $riga = DB::table('anagrafica_immobile')->where('immobile_id', $this->immobile->id)->value('id');

    $this->actingAs($this->user)->put(route('admin.gestionale.immobili.anagrafiche.update', [$this->condominio, $this->immobile, $riga]),
        ['anagrafica_id' => $ada->id, 'tipologia' => 'proprietario', 'quota' => $scritta, 'data_inizio' => '2026-01-01', 'data_fine' => '', 'note' => ''])->assertSessionHasNoErrors();
    expect(b7qvQuote($this))->toBe(['Ada' => $salvata]);
})->with([['66,67', 66.67], ['66.67', 66.67], ['50', 50.0]]);

it('ciò che non è un numero fra 0 e 100 resta rifiutato', function (string $scritta) {
    b7qvAssocia($this, b7qvPersona('Ada', 1), $scritta)->assertSessionHasErrors('quota');
    expect(b7qvQuote($this))->toBe([]);
})->with(['3,3,3', 'metà', '100,01', '-1,5', '']);
