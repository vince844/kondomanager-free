<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scudo dell'approvazione vale solo per gli eventi dell'agenda (Coda 931). Una rata, un compito e la seduta di un'assemblea li scrive il programma, già
 * approvati: con lo scudo tolto la rata spariva dal portale del condòmino, e il messaggio diceva «approvato con successo».
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Models\CategoriaEvento;
use App\Models\Evento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
});

function aslEvento(User $autore, array $campi): Evento
{
    return Evento::create($campi + ['title' => 'Prova', 'start_time' => now()->addDay(), 'end_time' => now()->addDay()->addHour(), 'created_by' => $autore->id,
        'category_id' => CategoriaEvento::firstOrCreate(['name' => 'Manutenzione'], ['description' => 'x'])->id, 'visibility' => 'public', 'is_approved' => true]);
}

/** @return array{0: bool, 1: string, 2: string} approvato dopo il clic, tono e testo del messaggio */
function aslClic($test, Evento $e): array
{
    $test->actingAs($test->admin)->put(route('admin.eventi.toggle-approval', $e))->assertRedirect();

    return [(bool) $e->fresh()->is_approved, session('message')['type'], session('message')['message']];
}

it('a una rata e a un compito l\'approvazione non si toglie, e il messaggio lo dice', function (array $campi) {
    expect(aslClic($this, aslEvento($this->admin, $campi)))->toBe([true, 'warning', __('eventi.unapprove_event_not_allowed')]);
})->with([
    'rata' => [['tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO, 'visibility' => 'private', 'meta' => ['type' => 'scadenza_rata_condomino', 'status' => 'pending']]],
    'compito' => [['visibility' => 'hidden', 'meta' => ['type' => 'verifica_pagamento']]],
    'compito con il solo tipo' => [['tipo' => EventoTipo::F24, 'visibility' => 'hidden', 'meta' => ['requires_action' => true]]],
    'seduta di un\'assemblea' => [['created_by' => null, 'visibility' => 'hidden', 'meta' => ['seduta_id' => 7, 'requires_action' => false, 'assemblea_id' => 3],
        'eventable_type' => (new \App\Models\Assemblee\Assemblea)->getMorphClass(), 'eventable_id' => 3]],
]);

it('una rata rimasta senza approvazione si approva ancora', function () {
    $rata = aslEvento($this->admin, ['tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO, 'visibility' => 'private', 'is_approved' => false,
        'meta' => ['type' => 'scadenza_rata_condomino', 'status' => 'pending']]);
    expect(aslClic($this, $rata))->toBe([true, 'success', __('eventi.success_approve_event')]);
});

it('a un evento dell\'agenda si toglie e si rimette, e ogni volta il messaggio dice che cosa è successo', function () {
    $evento = aslEvento($this->admin, []);
    expect(aslClic($this, $evento))->toBe([false, 'warning', __('eventi.success_unapprove_event')])
        ->and(aslClic($this, $evento))->toBe([true, 'success', __('eventi.success_approve_event')]);
});
