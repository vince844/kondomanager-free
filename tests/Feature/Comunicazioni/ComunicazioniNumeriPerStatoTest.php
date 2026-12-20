<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # I numeri delle linguette della bacheca dello studio tornano con l'elenco (1.13.0-beta.5, tappa 4)
 *
 * `conteggi_stato` conta la stessa base dell'elenco (`ComunicazioneService::baseDellElencoStudio`) con le stesse
 * condizioni del filtro: aprendo una linguetta, `meta.total` è il numero che la linguetta mostrava. Si prova per ogni
 * linguetta, con l'amministratore, il collaboratore di serie e un ruolo su misura con «Accesso pannello» e «Visualizza
 * comunicazioni». Gli altri filtri (priorità, condominio, ricerca, «Solo private») non cambiano i numeri.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();

    $this->aurora = Condominio::factory()->create();
    $this->borea = Condominio::factory()->create();
    $autore = User::factory()->create();

    $crea = function (array $campi, Condominio $condominio) use ($autore) {
        $c = Comunicazione::factory()->create(array_merge(['created_by' => $autore->id, 'is_private' => false], $campi));
        $c->condomini()->attach($condominio->id);
    };
    // 3 pubblicate (una privata), 2 programmate, 2 bozze, 1 da approvare, in due condomini.
    $crea(['is_approved' => true, 'is_published' => true, 'priority' => 'urgente'], $this->aurora);
    $crea(['is_approved' => true, 'is_published' => true, 'priority' => 'media', 'is_private' => true], $this->aurora);
    $crea(['is_approved' => true, 'is_published' => true, 'priority' => 'bassa'], $this->borea);
    $crea(['is_approved' => true, 'is_published' => false, 'programmata_per' => Carbon::now()->addDays(3)], $this->aurora);
    $crea(['is_approved' => true, 'is_published' => false, 'programmata_per' => Carbon::now()->addDays(5)], $this->borea);
    $crea(['is_approved' => true, 'is_published' => false, 'programmata_per' => null], $this->aurora);
    $crea(['is_approved' => true, 'is_published' => false, 'programmata_per' => null, 'is_private' => true], $this->borea);
    $crea(['is_approved' => false, 'is_published' => false], $this->aurora);
});

function cnpsChiGuarda(string $chi): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    if ($chi === 'su misura') {
        $ruolo = RuoloSpatie::findOrCreate('Lettura bacheca', 'web');
        $ruolo->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_COMUNICAZIONI->value]);
        $user->assignRole('Lettura bacheca');
    } else {
        $user->assignRole($chi);
    }

    return $user->fresh();
}

/** @return array{0: array<string, int>, 1: int} */
function cnpsElenco(User $chi, array $filtri = []): array
{
    $props = test()->actingAs($chi)->get(route('admin.comunicazioni.index', $filtri))->assertOk()->viewData('page')['props'];

    return [$props['conteggi_stato'], (int) $props['meta']['total']];
}

test('ogni linguetta conta quello che l\'elenco mostra aprendola', function (string $chi) {
    $user = cnpsChiGuarda($chi);
    [$conteggi, $totale] = cnpsElenco($user);

    expect($conteggi)->toBe(['tutte' => 8, 'pubblicate' => 3, 'programmate' => 2, 'bozze' => 2, 'da_approvare' => 1])
        ->and($totale)->toBe($conteggi['tutte']);

    foreach (['published' => 'pubblicate', 'scheduled' => 'programmate', 'draft' => 'bozze', 'pending' => 'da_approvare'] as $vis => $chiave) {
        [, $totaleDellaLinguetta] = cnpsElenco($user, ['visibility' => [$vis], 'per_page' => 50]);
        expect($totaleDellaLinguetta)->toBe($conteggi[$chiave], "linguetta {$vis}, {$chi}");
    }
})->with([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value, 'su misura']);

test('gli altri filtri restringono l\'elenco ma non i numeri delle linguette', function () {
    $admin = cnpsChiGuarda(Role::AMMINISTRATORE->value);
    [$senza] = cnpsElenco($admin);

    foreach ([
        ['priority' => ['urgente']],
        ['condominio_id' => [$this->borea->id]],
        ['subject' => 'nessun titolo così'],
        ['solo_private' => 1],
    ] as $filtro) {
        [$con, $totale] = cnpsElenco($admin, $filtro);
        expect($con)->toBe($senza)->and($totale)->toBeLessThan($senza['tutte']);
    }

    [, $private] = cnpsElenco($admin, ['solo_private' => 1]);
    expect($private)->toBe(2);
});

test('il giorno della bacheca è quello dello studio: alle 00:30 di Roma è già il giorno dopo', function () {
    $admin = cnpsChiGuarda(Role::AMMINISTRATORE->value);
    $c = Comunicazione::factory()->create(['created_by' => $admin->id, 'is_approved' => true, 'is_published' => true]);
    // 23:30 del 02/12 a Greenwich è 00:30 del 03/12 a Roma.
    $c->forceFill(['pubblicata_il' => Carbon::parse('2026-12-02 23:30:00', 'UTC')])->saveQuietly();

    $righe = collect(test()->actingAs($admin)->get(route('admin.comunicazioni.index', ['per_page' => 50]))->viewData('page')['props']['comunicazioni']);

    expect($righe->firstWhere('id', $c->id)['data_riferimento'])->toBe('2026-12-03');
});
