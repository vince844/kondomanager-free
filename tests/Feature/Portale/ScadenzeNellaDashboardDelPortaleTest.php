<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Le scadenze nella dashboard del portale (decisione 136.3)
 *
 * L'agenda del portale si apre solo a chi ha «Visualizza scadenze in agenda» (`EventoPolicy::viewAny`).
 * La dashboard del portale fa la stessa domanda prima di mandare le scadenze dei prossimi giorni:
 * un ruolo su misura senza l'agenda non le trova nemmeno nella prima pagina dopo l'accesso.
 *
 * Senza il permesso le scadenze non arrivano alla pagina, titoli compresi: il riquadro dell'agenda della Casa è `null` (decisione 1493). Con il
 * permesso, come prima.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $this->condominio = Condominio::factory()->create(['nome' => "Condominio L'Aurora"]);
    $staff = User::factory()->create();
    $this->evento = Evento::create([
        'title' => "Assemblea straordinaria sull'ascensore", 'start_time' => now()->addDays(5), 'end_time' => now()->addDays(5)->addHours(2),
        'created_by' => $staff->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true,
    ]);
    $this->evento->condomini()->attach($this->condominio->id);

    RuoloSpatie::findOrCreate('Senza agenda', 'web')->syncPermissions([Permission::VIEW_SEGNALAZIONI->value]);
});

function scadenzeDashboardUtente(string $ruolo): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole($ruolo);
    Anagrafica::factory()->create(['user_id' => $user->id])->condomini()->attach(test()->condominio->id);

    return $user->fresh();
}

/**
 * Le scadenze che la dashboard del portale manda alla pagina: dalla 1.13.0-beta.5 (tappa 12) il riquadro `agenda` della Casa, `null` senza il permesso
 * dell'agenda (decisione 1493).
 *
 * @return array{0: array<int, mixed>|null, 1: string}
 */
function scadenzeDashboardEventi(User $user): array
{
    $agenda = test()->actingAs($user)->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['agenda'];

    return [$agenda, (string) json_encode($agenda, JSON_UNESCAPED_UNICODE)];
}

test('decisione 136 — chi non ha «Visualizza scadenze in agenda» non trova le scadenze nella dashboard del portale, come l\'agenda gli nega', function () {
    $user = scadenzeDashboardUtente('Senza agenda');

    $this->actingAs($user)->get(route('user.eventi.index'))->assertForbidden();
    [$agenda, $testo] = scadenzeDashboardEventi($user);
    expect($testo)->not->toContain("Assemblea straordinaria sull'ascensore")
        ->and($agenda)->toBeNull();
});

test('decisione 136 — il condòmino di serie trova le scadenze nella dashboard del portale come prima', function () {
    $user = scadenzeDashboardUtente(Role::UTENTE->value);

    $this->actingAs($user)->get(route('user.eventi.index'))->assertOk();
    [$agenda, $testo] = scadenzeDashboardEventi($user);
    expect($testo)->toContain("Assemblea straordinaria sull'ascensore")
        ->and($agenda)->toBeArray()->toHaveCount(1);
});
