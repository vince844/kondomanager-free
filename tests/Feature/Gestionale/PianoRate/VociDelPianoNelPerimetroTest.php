<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestione;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Le voci che la pagina «Nuovo piano rate» chiede per una gestione (1.13.0-beta.1, Coda 948).
 *
 * Prima: una richiesta senza gestione o senza esercizio rispondeva 500 «Errore interno», perché la validazione stava dentro il
 * `try` e il `catch` la trasformava; l'esercizio non era controllato sul condominio, e lo speso si calcolava su un esercizio di
 * un altro condominio; la gestione di un altro condominio rispondeva in inglese.
 *
 * Cosa resta scoperto: `piano_rate_id` non è controllato sul condominio (serve solo a togliere un piano dalle somme della stessa gestione, quindi un id
 * di un altro condominio non toglie niente), e l'esercizio non è controllato sulla gestione (stesso condominio, un altro anno: cambia solo ciò che la
 * pagina mostra, la creazione del piano rifà i conti). Nessuna prova li tocca.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'amministratore', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'collaboratore', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);

    $this->condominio = Condominio::factory()->create();
    $this->esercizio = Esercizio::factory()->create(['condominio_id' => $this->condominio->id, 'stato' => 'aperto', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $this->gestione = Gestione::factory()->create(['condominio_id' => $this->condominio->id, 'tipo' => 'ordinaria', 'saldo_applicato' => 0, 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $this->gestione->esercizi()->attach($this->esercizio->id);
    $pc = PianoConto::create(['condominio_id' => $this->condominio->id, 'gestione_id' => $this->gestione->id, 'nome' => 'PC']);
    $this->pulizie = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Pulizie', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 200000]);

    $this->altro = Condominio::factory()->create();
    $this->esercizioAltro = Esercizio::factory()->create(['condominio_id' => $this->altro->id, 'stato' => 'aperto', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $this->gestioneAltra = Gestione::factory()->create(['condominio_id' => $this->altro->id, 'tipo' => 'ordinaria', 'saldo_applicato' => 0, 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $this->gestioneAltra->esercizi()->attach($this->esercizioAltro->id);
});

function vdpVoci($test, array $parametri)
{
    return $test->actingAs($test->user)->getJson(route('admin.gestionale.fetch-capitoli-gestione', ['condominio' => $test->condominio->id, ...$parametri]));
}

it('la richiesta giusta dà le voci della gestione', function () {
    vdpVoci($this, ['gestione_id' => $this->gestione->id, 'esercizio_id' => $this->esercizio->id])
        ->assertOk()
        ->assertJsonPath('0.id', $this->pulizie->id);
});

it('senza gestione e senza esercizio risponde 422 con i due campi, non 500', function () {
    vdpVoci($this, [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['gestione_id', 'esercizio_id']);
});

it('una gestione che non esiste è un errore del campo, non 500', function () {
    vdpVoci($this, ['gestione_id' => 999999, 'esercizio_id' => $this->esercizio->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['gestione_id']);
});

it('l\'esercizio di un altro condominio è rifiutato, e nessuna voce esce', function () {
    $risposta = vdpVoci($this, ['gestione_id' => $this->gestione->id, 'esercizio_id' => $this->esercizioAltro->id]);

    $risposta->assertForbidden();
    expect($risposta->json('error'))->toBe("L'esercizio non è di questo condominio.")
        ->and($risposta->json('0'))->toBeNull();
});

it('la gestione di un altro condominio è rifiutata, in italiano', function () {
    $risposta = vdpVoci($this, ['gestione_id' => $this->gestioneAltra->id, 'esercizio_id' => $this->esercizio->id]);

    $risposta->assertForbidden();
    expect($risposta->json('error'))->toBe('La gestione non è di questo condominio.');
});
