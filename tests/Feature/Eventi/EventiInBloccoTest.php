<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco dell'agenda (decisione 946), dalla rotta come la pagina: «Approva» solo quelli da approvare, «Elimina»
 * solo gli eventi singoli con la riga del registro; le serie, le sedute delle assemblee e le scadenze delle rate restano fuori
 * e il messaggio dice perché.
 */

use App\Enums\Role;
use App\Models\Evento;
use App\Models\RicorrenzaEvento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $crea = fn (string $titolo, array $campi = []) => Evento::create(array_merge(['title' => $titolo, 'description' => 'x',
        'start_time' => now()->addDays(5), 'end_time' => now()->addDays(5)->addHour(), 'created_by' => $this->admin->id,
        'visibility' => 'hidden', 'is_approved' => true], $campi));
    $this->festa = $crea('Festa del palazzo', ['is_approved' => false]);
    $this->sopralluogo = $crea('Sopralluogo tetto');
    // Come la scrive `EventiRataCondomino`: privata, con il tipo e il `meta`. Una nascosta con il `meta` è un compito dell'Inbox, fuori dall'agenda.
    $this->rata = $crea('Scadenza rata 3', ['visibility' => 'private', 'tipo' => 'scadenza_rata_condomino', 'meta' => ['type' => 'scadenza_rata_condomino']]);
});

function eibMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

it('approva quello da approvare; quello già approvato resta com\'è; la scadenza della rata resta fuori', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.eventi.approva-in-blocco'), ['ids' => [$this->festa->id, $this->sopralluogo->id, $this->rata->id]]);

    expect(eibMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 evento approvato. 1 lo era già. Per 1 no: si cambia dalla sua card (una serie, una seduta d\'assemblea o una scadenza delle rate).'])
        ->and((bool) $this->festa->fresh()->is_approved)->toBeTrue()
        ->and((bool) $this->sopralluogo->fresh()->is_approved)->toBeTrue();
});

it('elimina solo gli eventi singoli: la serie resta, con il perché', function () {
    $serie = Evento::create(['title' => 'Pulizia scale', 'description' => 'x', 'start_time' => now()->addDays(2), 'end_time' => now()->addDays(2)->addHour(),
        'created_by' => $this->admin->id, 'visibility' => 'hidden', 'is_approved' => true]);
    $ricorrenza = RicorrenzaEvento::create(['frequency' => 'weekly', 'interval' => 1]);
    $serie->forceFill(['recurrence_id' => $ricorrenza->id])->save();

    $risposta = $this->actingAs($this->admin)->post(route('admin.eventi.elimina-in-blocco'), ['ids' => [$this->festa->id, $this->sopralluogo->id, $serie->id]]);

    expect(eibMessaggio($risposta)['type'])->toBe('warning')
        ->and(eibMessaggio($risposta)['message'])->toStartWith('2 eventi eliminati. Per 1 no:')
        ->and(Evento::find($this->festa->id))->toBeNull()
        ->and(Evento::find($serie->id))->not->toBeNull();
});
