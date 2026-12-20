<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # I numeri delle linguette dell'elenco delle segnalazioni tornano con l'elenco (1.13.0-beta.5, tappa 4)
 *
 * `conteggi_stato` conta la stessa base dell'elenco (`SegnalazioneService::baseDellElencoStudio`) con le stesse
 * condizioni dei filtri «stato» e «visibility» che la pagina manda aprendo una linguetta: `meta.total` è il numero che
 * la linguetta mostrava. Con l'amministratore, il collaboratore di serie e un ruolo su misura con «Accesso pannello» e
 * «Visualizza segnalazioni». Gli altri filtri non cambiano i numeri.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();

    $this->aurora = Condominio::factory()->create();
    $this->borea = Condominio::factory()->create();
    $autore = User::factory()->create();

    $crea = fn (array $campi, Condominio $condominio) => Segnalazione::create(array_merge([
        'subject' => 'Guasto', 'description' => 'x', 'created_by' => $autore->id, 'condominio_id' => $condominio->id,
        'priority' => 'media', 'stato' => 'aperta', 'is_published' => true, 'is_approved' => true, 'is_private' => false, 'can_comment' => true,
    ], $campi));
    // 3 aperte, 2 in lavorazione, 1 chiusa; fra queste 1 da approvare e 2 bozze; una privata.
    $crea(['priority' => 'urgente'], $this->aurora);
    $crea(['is_approved' => false, 'is_published' => false], $this->aurora);
    $crea(['is_published' => false], $this->borea);
    $crea(['stato' => 'in lavorazione', 'is_private' => true], $this->aurora);
    $crea(['stato' => 'in lavorazione', 'is_published' => false], $this->borea);
    $crea(['stato' => 'chiusa'], $this->borea);
});

function snpsChiGuarda(string $chi): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    if ($chi === 'su misura') {
        $ruolo = RuoloSpatie::findOrCreate('Lettura segnalazioni', 'web');
        $ruolo->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_SEGNALAZIONI->value]);
        $user->assignRole('Lettura segnalazioni');
    } else {
        $user->assignRole($chi);
    }

    return $user->fresh();
}

/** @return array{0: array<string, int>, 1: int} */
function snpsElenco(User $chi, array $filtri = []): array
{
    $props = test()->actingAs($chi)->get(route('admin.segnalazioni.index', $filtri))->assertOk()->viewData('page')['props'];

    return [$props['conteggi_stato'], (int) $props['meta']['total']];
}

test('ogni linguetta conta quello che l\'elenco mostra aprendola', function (string $chi) {
    $user = snpsChiGuarda($chi);
    [$conteggi, $totale] = snpsElenco($user);

    expect($conteggi)->toBe(['tutte' => 6, 'aperte' => 3, 'in_lavorazione' => 2, 'chiuse' => 1, 'da_approvare' => 1, 'bozze' => 2])
        ->and($totale)->toBe($conteggi['tutte']);

    // I parametri che la pagina manda per ogni linguetta (`SegnalazioniList.vue`, `parametriRichiesta`).
    foreach ([
        'aperte' => ['stato' => ['aperta']],
        'in_lavorazione' => ['stato' => ['in lavorazione']],
        'chiuse' => ['stato' => ['chiusa']],
        'da_approvare' => ['visibility' => ['pending']],
        'bozze' => ['visibility' => ['draft']],
    ] as $chiave => $filtro) {
        [, $totaleDellaLinguetta] = snpsElenco($user, $filtro + ['per_page' => 50]);
        expect($totaleDellaLinguetta)->toBe($conteggi[$chiave], "linguetta {$chiave}, {$chi}");
    }
})->with([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value, 'su misura']);

test('gli altri filtri restringono l\'elenco ma non i numeri delle linguette', function () {
    $admin = snpsChiGuarda(Role::AMMINISTRATORE->value);
    [$senza] = snpsElenco($admin);

    foreach ([
        ['priority' => ['urgente']],
        ['condominio_id' => [$this->borea->id]],
        ['subject' => 'nessun titolo così'],
        ['solo_private' => 1],
        ['assegnazione' => ['nessuno'], 'stato' => ['chiusa']],
    ] as $filtro) {
        [$con, $totale] = snpsElenco($admin, $filtro);
        expect($con)->toBe($senza)->and($totale)->toBeLessThan($senza['tutte']);
    }

    [, $private] = snpsElenco($admin, ['solo_private' => 1]);
    expect($private)->toBe(1);
});
