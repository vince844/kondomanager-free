<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco dell'elenco degli inviti e «Rinnova» della card (decisione 994), dalla rotta come la pagina.
 *
 * - «Elimina»: ogni invito scelto si toglie, con l'atto nella storia, come «Elimina» della card;
 * - «Rinnova»: solo gli inviti scaduti e mai accettati, a un indirizzo che non ha intanto un account; allo stesso
 *   indirizzo, con gli stessi condomini, parte un invito nuovo di tre giorni. Gli altri restano fuori, e il messaggio dice
 *   quanti;
 * - tutte e tre chiedono «Crea utenti», il permesso con cui si invita.
 */

use App\Enums\Role as RoleEnum;
use App\Models\Anagrafica;
use App\Models\Invito;
use App\Models\User;
use App\Notifications\InviteUserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    $this->amministratore = User::factory()->create(['email_verified_at' => now()]);
    $this->amministratore->assignRole(RoleEnum::AMMINISTRATORE->value);

    $this->condomino = User::factory()->create(['email_verified_at' => now()]);
    $this->condomino->assignRole(RoleEnum::UTENTE->value);
});

function iibInvito(string $email, array $dati = []): Invito
{
    return Invito::create(['email' => $email, 'building_codes' => ['CIN123'], 'expires_at' => now()->addDays(2), ...$dati]);
}

it('elimina gli inviti scelti; uno che non c\'è più lo dice il messaggio', function () {
    $primo = iibInvito('primo@example.test');
    $secondo = iibInvito('secondo@example.test', ['expires_at' => now()->subDay()]);
    $resta = iibInvito('resta@example.test');

    $risposta = $this->actingAs($this->amministratore)->from(route('inviti.index'))
        ->post(route('inviti.elimina-in-blocco'), ['ids' => [$primo->id, $secondo->id, 999999]]);

    $risposta->assertRedirect(route('inviti.index'))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => 'Eliminati 2 inviti. Per 1 no: l\'invito non c\'è più.']);
    expect(Invito::pluck('email')->all())->toBe(['resta@example.test']);
});

it('rinnova solo gli inviti scaduti e mai accettati: allo stesso indirizzo, con gli stessi condomini, un invito nuovo di tre giorni', function () {
    $scaduto = iibInvito('scaduto@example.test', ['expires_at' => now()->subDays(4), 'building_codes' => ['ABC123', 'DEF456']]);
    $aspetta = iibInvito('aspetta@example.test');
    $accettato = iibInvito('accettato@example.test', ['expires_at' => now()->subDays(9), 'accepted_at' => now()->subDays(10)]);

    $risposta = $this->actingAs($this->amministratore)->from(route('inviti.index'))
        ->post(route('inviti.rinnova-in-blocco'), ['ids' => [$scaduto->id, $aspetta->id, $accettato->id]]);

    $risposta->assertRedirect(route('inviti.index'))
        ->assertSessionHas('message', [
            'type' => 'warning',
            'message' => 'Rinnovato 1 invito: ne è partito uno nuovo, che vale tre giorni. Per 2 no: non sono scaduti, sono già accettati o gli indirizzi hanno già un account.',
        ]);

    $nuovo = Invito::where('email', 'scaduto@example.test')->sole();
    expect(Invito::find($scaduto->id))->toBeNull()
        ->and($nuovo->building_codes)->toBe(['ABC123', 'DEF456'])
        ->and((int) round(now()->diffInHours($nuovo->expires_at)))->toBe(72)
        ->and(Invito::find($aspetta->id))->not->toBeNull()
        ->and(Invito::find($accettato->id))->not->toBeNull();
    Notification::assertSentTo($nuovo, InviteUserNotification::class);
    Notification::assertCount(1);
});

it('un invito scaduto a un indirizzo che intanto ha un account non si rinnova', function () {
    $scaduto = iibInvito('Gia.Registrata@example.test', ['expires_at' => now()->subDay()]);
    User::factory()->create(['email' => 'gia.registrata@example.test']);

    $this->actingAs($this->amministratore)->from(route('inviti.index'))
        ->post(route('inviti.rinnova-in-blocco'), ['ids' => [$scaduto->id]])
        ->assertSessionHas('message', [
            'type' => 'error',
            'message' => 'Nessun invito cambiato. Per 1 no: non è scaduto, è già accettato o l\'indirizzo ha già un account.',
        ]);

    expect(Invito::find($scaduto->id))->not->toBeNull();
    Notification::assertNothingSent();
});

it('«Rinnova» della card rinnova un invito scaduto e dice quando scade il nuovo', function () {
    $scaduto = iibInvito('scaduto@example.test', ['expires_at' => now()->subDays(4)]);

    $this->actingAs($this->amministratore)->from(route('inviti.index'))
        ->post(route('inviti.rinnova', ['inviti' => $scaduto->id]))
        ->assertRedirect(route('inviti.index'))
        ->assertSessionHas('message', [
            'type' => 'success',
            'message' => 'Invito rinnovato: a scaduto@example.test ne è partito uno nuovo, che scade il ' . now()->addDays(Invito::GIORNI_DI_VALIDITA)->format('d/m/Y') . '.',
        ]);

    expect(Invito::where('email', 'scaduto@example.test')->sole()->id)->not->toBe($scaduto->id);
});

it('«Rinnova» della card dice perché un invito non si rinnova', function () {
    $aspetta = iibInvito('aspetta@example.test');
    $accettato = iibInvito('accettato@example.test', ['expires_at' => now()->subDays(9), 'accepted_at' => now()->subDays(10)]);
    $conScheda = iibInvito('con.scheda@example.test', ['expires_at' => now()->subDay()]);
    $utente = User::factory()->create(['email' => 'con.scheda@example.test']);
    Anagrafica::factory()->create(['user_id' => $utente->id]);

    $amministratore = $this->actingAs($this->amministratore)->from(route('inviti.index'));

    $amministratore->post(route('inviti.rinnova', ['inviti' => $aspetta->id]))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => 'L\'invito a aspetta@example.test non è scaduto: aspetta ancora.']);
    $amministratore->post(route('inviti.rinnova', ['inviti' => $accettato->id]))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => 'L\'invito a accettato@example.test è già stato accettato: non si rinnova.']);
    $amministratore->post(route('inviti.rinnova', ['inviti' => $conScheda->id]))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => __('users.esito_invio.account', ['email' => 'con.scheda@example.test'])]);

    expect(Invito::count())->toBe(3);
    Notification::assertNothingSent();
});

it('chi non può invitare non elimina né rinnova, nemmeno in blocco', function () {
    $scaduto = iibInvito('scaduto@example.test', ['expires_at' => now()->subDay()]);

    $this->actingAs($this->condomino)->post(route('inviti.elimina-in-blocco'), ['ids' => [$scaduto->id]])->assertForbidden();
    $this->actingAs($this->condomino)->post(route('inviti.rinnova-in-blocco'), ['ids' => [$scaduto->id]])->assertForbidden();
    $this->actingAs($this->condomino)->post(route('inviti.rinnova', ['inviti' => $scaduto->id]))->assertForbidden();

    expect(Invito::find($scaduto->id))->not->toBeNull();
    Notification::assertNothingSent();
});

it('le frasi di «Rinnova» e delle azioni in blocco ci sono in ogni lingua', function () {
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        foreach (['rinnovo.fatto', 'rinnovo.non_scaduto', 'rinnovo.accettato', 'rinnovo.errore', 'inviti_in_blocco.nessuna'] as $chiave) {
            expect(trans("users.{$chiave}", ['email' => 'x@example.test', 'data' => '07/12/2026'], $lingua))->not->toBe("users.{$chiave}");
        }
        foreach (['eliminati', 'rinnovati', 'escluse', 'rifiutate'] as $chiave) {
            expect(trans_choice("users.inviti_in_blocco.{$chiave}", 2, ['count' => 2], $lingua))->toContain('2');
        }
    }
});
