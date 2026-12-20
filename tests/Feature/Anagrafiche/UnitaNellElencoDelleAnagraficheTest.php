<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'elenco delle anagrafiche manda le unità di ogni persona della pagina (`unita_delle_persone`, decisione 1544): «N unità» nel piede della
 * card e il cassetto che si apre lì. Sono le righe della card «Unità immobiliari» della scheda, tutte, in più condomìni, con `in_corso` dalla
 * regola della card «Senza unità»: attiva, senza fine o con la fine da oggi in poi, nel giorno dello studio.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\User;
use App\Services\Anagrafiche\UnitaDellePersone;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    ContestoDelRegistro::azzera();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-19 10:00:00', 'Europe/Rome'));

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();

    $this->roma = Condominio::factory()->create(['nome' => 'Via roma']);
    $this->test = Condominio::factory()->create(['nome' => 'Condominio test']);
});

function unedUnita(Condominio $condominio, string $codice, string $interno): Immobile
{
    return Immobile::forceCreate(['condominio_id' => $condominio->id, 'codice_immobile' => $codice, 'nome' => 'Immobile ' . $interno, 'descrizione' => '', 'interno' => $interno]);
}

function unedTitolarita(Anagrafica $persona, Immobile $unita, array $altro = []): void
{
    DB::table('anagrafica_immobile')->insert(array_merge([
        'anagrafica_id' => $persona->id, 'immobile_id' => $unita->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2026-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now(),
    ], $altro));
}

test('le unità di ogni persona della pagina, anche in più condomìni; chi non ne ha non c\'è', function () {
    $ada = Anagrafica::query()->create(['nome' => 'Ada Conti', 'indirizzo' => 'Via Roma 1']);
    $bruno = Anagrafica::query()->create(['nome' => 'Bruno Neri', 'indirizzo' => 'Via Roma 1']);
    $ada->condomini()->attach([$this->roma->id, $this->test->id]);
    unedTitolarita($ada, unedUnita($this->roma, 'UNED-1C', '1C'));
    unedTitolarita($ada, unedUnita($this->roma, 'UNED-1B', '1B'), ['tipologia' => 'inquilino']);
    unedTitolarita($ada, unedUnita($this->test, 'UNED-T1B', '1B'), ['attivo' => false, 'data_inizio' => '2024-01-01', 'data_fine' => '2025-12-31']);

    $this->actingAs($this->admin)->get(route('admin.anagrafiche.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('anagrafiche/AnagraficheList')
            ->has('unita_delle_persone.' . $ada->id, 3)
            ->missing('unita_delle_persone.' . $bruno->id)
            ->where('unita_delle_persone.' . $ada->id, fn ($righe) => collect($righe)->pluck('condominio')->sort()->values()->all() === ['Condominio test', 'Via roma', 'Via roma']
                && collect($righe)->firstWhere('tipologia', 'inquilino')['in_corso'] === true
                && collect($righe)->firstWhere('condominio', 'Condominio test')['in_corso'] === false
                && collect($righe)->firstWhere('condominio', 'Condominio test')['data_fine'] === '2025-12-31'));
});

test('una riga: l\'etichetta della scheda, il condominio, il ruolo, la quota e le date', function () {
    $ada = Anagrafica::query()->create(['nome' => 'Ada Conti', 'indirizzo' => 'Via Roma 1']);
    $unita = unedUnita($this->roma, 'UNED-1C', '1C');
    unedTitolarita($ada, $unita, ['quota' => 33.33]);

    $riga = UnitaDellePersone::perLElenco([(int) $ada->id])[$ada->id][0];

    expect($riga)->toMatchArray([
        'id' => (int) $unita->id, 'etichetta' => $unita->fresh()->etichetta_estesa, 'condominio_id' => (int) $this->roma->id, 'condominio' => 'Via roma',
        'tipologia' => 'proprietario', 'attivo' => true, 'in_corso' => true, 'data_inizio' => '2026-01-01', 'data_fine' => null,
    ])->and((float) $riga['quota'])->toBe(33.33);
});

test('in corso nel giorno dello studio: la fine oggi è ancora in corso, ieri no; una riga spenta non è in corso', function () {
    $ada = Anagrafica::query()->create(['nome' => 'Ada Conti', 'indirizzo' => 'Via Roma 1']);
    unedTitolarita($ada, unedUnita($this->roma, 'UNED-OGGI', '1'), ['data_fine' => '2026-12-19']);
    unedTitolarita($ada, unedUnita($this->roma, 'UNED-IERI', '2'), ['data_fine' => '2026-12-18']);
    unedTitolarita($ada, unedUnita($this->roma, 'UNED-SPENTA', '3'), ['attivo' => false]);

    $righe = collect(UnitaDellePersone::perLElenco([(int) $ada->id])[$ada->id]);

    expect($righe->firstWhere('data_fine', '2026-12-19')['in_corso'])->toBeTrue()
        ->and($righe->firstWhere('data_fine', '2026-12-18')['in_corso'])->toBeFalse()
        ->and($righe->firstWhere('attivo', false)['in_corso'])->toBeFalse();
});

test('senza persone nessuna query e niente', function () {
    expect(UnitaDellePersone::perLElenco([]))->toBe([]);
});
