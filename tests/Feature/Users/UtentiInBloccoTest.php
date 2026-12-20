<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco dell'elenco degli utenti (decisione 952), dalla rotta come la pagina: la regola della card per
 * ognuno, il messaggio che dice quanti sì e quanti no.
 *
 * - «Sospendi» e «Riattiva»: mai il proprio account, e chi non è amministratore solo gli account nella sua portata;
 * - «Invia l'accesso»: solo a chi non è mai entrato, con la password azzerata e l'email del primo accesso;
 * - «Esporta CSV» con «Visualizza utenti».
 *
 * Le guardie una per una (ultimo amministratore, portata, permesso) le provano già le rotte della card
 * (`ChiPuoToccareChiTest.php`, `ReinviaConLeGuardieTest.php`): qui si prova che il blocco passa da lì.
 */

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Notifications\NewUserEmailNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    $this->amministratore = uibUtente(RoleEnum::AMMINISTRATORE->value, ['name' => 'Zeno Amministratore']);
    $this->anna = uibUtente(RoleEnum::UTENTE->value, ['name' => 'Anna Bianchi', 'last_login_at' => now()->subDay()]);
    $this->bruno = uibUtente(RoleEnum::UTENTE->value, ['name' => 'Bruno Neri']);
});

function uibUtente(string $ruolo, array $dati = []): User
{
    $utente = User::factory()->create(['email_verified_at' => now(), ...$dati]);
    $utente->assignRole($ruolo);

    return $utente->fresh();
}

function uibMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

/** Le righe del CSV lette come le legge un foglio di calcolo, senza il BOM. @return list<list<string>> */
function uibRighe(string $csv): array
{
    expect($csv)->toStartWith("\xEF\xBB\xBF");
    $f = fopen('php://memory', 'r+');
    fwrite($f, substr($csv, 3));
    rewind($f);
    $righe = [];
    while (($riga = fgetcsv($f, null, ';', '"', '')) !== false) {
        $righe[] = $riga;
    }
    fclose($f);

    return $righe;
}

it('sospende gli utenti scelti e salta il proprio account; chi era già sospeso si conta', function () {
    $this->bruno->update(['suspended_at' => now()->subDay()]);

    $risposta = $this->actingAs($this->amministratore)->from(route('utenti.index'))
        ->post(route('utenti.sospendi-in-blocco'), ['ids' => [$this->amministratore->id, $this->anna->id, $this->bruno->id]]);

    $risposta->assertRedirect(route('utenti.index'));
    expect(uibMessaggio($risposta))->toBe([
        'type' => 'warning',
        'message' => 'Sospesi 2 utenti. Per 1 no: è il tuo account, l\'ultimo amministratore attivo o un account che non puoi gestire.',
    ])
        ->and($this->amministratore->fresh()->suspended_at)->toBeNull()
        ->and($this->anna->fresh()->suspended_at)->not->toBeNull();
});

it('riattiva gli utenti scelti', function () {
    $this->anna->update(['suspended_at' => now()->subDay()]);
    $this->bruno->update(['suspended_at' => now()->subDay()]);

    $risposta = $this->actingAs($this->amministratore)->post(route('utenti.riattiva-in-blocco'), ['ids' => [$this->anna->id, $this->bruno->id]]);

    expect(uibMessaggio($risposta))->toBe(['type' => 'success', 'message' => 'Riattivati 2 utenti.'])
        ->and($this->anna->fresh()->suspended_at)->toBeNull()
        ->and($this->bruno->fresh()->suspended_at)->toBeNull();
});

it('chi non è amministratore non sospende un amministratore, anche se lo sceglie insieme ad altri', function () {
    $collaboratore = uibUtente(RoleEnum::COLLABORATORE->value);
    $collaboratore->givePermissionTo(PermissionEnum::SUSPEND_USERS->value);
    $secondoAmministratore = uibUtente(RoleEnum::AMMINISTRATORE->value);

    $risposta = $this->actingAs($collaboratore->fresh())->post(route('utenti.sospendi-in-blocco'), ['ids' => [$secondoAmministratore->id, $this->anna->id]]);

    expect(uibMessaggio($risposta)['type'])->toBe('warning')
        ->and($secondoAmministratore->fresh()->suspended_at)->toBeNull()
        ->and($this->anna->fresh()->suspended_at)->not->toBeNull();
});

it('senza «Sospendi utenti» non si sospende nessuno', function () {
    Spatie\Permission\Models\Role::create(['name' => 'Segreteria'])->givePermissionTo([
        PermissionEnum::ACCESS_ADMIN_PANEL->value,
        PermissionEnum::VIEW_USERS->value,
    ]);
    $segreteria = uibUtente('Segreteria');

    $risposta = $this->actingAs($segreteria)->post(route('utenti.sospendi-in-blocco'), ['ids' => [$this->anna->id, $this->bruno->id]]);

    expect(uibMessaggio($risposta))->toBe(['type' => 'error', 'message' => 'Nessun utente cambiato. Per 2 no: il tuo account, l\'ultimo amministratore attivo o account che non puoi gestire.'])
        ->and($this->anna->fresh()->suspended_at)->toBeNull()
        ->and($this->bruno->fresh()->suspended_at)->toBeNull();
});

it('l\'accesso parte solo a chi non è mai entrato: password azzerata ed email del primo accesso', function () {
    $passwordDiAnna = $this->anna->password;

    $risposta = $this->actingAs($this->amministratore)->post(route('utenti.accesso-in-blocco'), ['ids' => [$this->anna->id, $this->bruno->id]]);

    expect(uibMessaggio($risposta))->toBe([
        'type' => 'warning',
        'message' => 'Email del primo accesso mandata a 1 utente. Per 1 no: è già entrato, l\'accesso si rimanda dalla sua card.',
    ])
        ->and($this->bruno->fresh()->password)->toBeNull()
        ->and($this->anna->fresh()->password)->toBe($passwordDiAnna);

    Notification::assertSentTo($this->bruno, NewUserEmailNotification::class);
    Notification::assertNotSentTo($this->anna, NewUserEmailNotification::class);
});

it('l\'accesso non parte per il proprio account, nemmeno se non è mai entrato', function () {
    $this->actingAs($this->amministratore)->post(route('utenti.accesso-in-blocco'), ['ids' => [$this->amministratore->id]]);

    Notification::assertNothingSent();
});

it('esporta il CSV degli utenti scelti, in ordine di nome', function () {
    $this->bruno->update(['suspended_at' => now()]);
    // 22:30 in UTC, come scrive il database: a Roma è già il primo luglio, lo stesso giorno che mostra la card.
    User::whereKey($this->anna->id)->update(['created_at' => '2026-06-30 22:30:00']);

    $csv = $this->actingAs($this->amministratore)->get(route('utenti.esporta-in-blocco', ['ids' => [$this->bruno->id, $this->anna->id]]))
        ->assertOk()->streamedContent();

    $righe = uibRighe($csv);
    expect($righe[0])->toBe(['Nome e cognome', 'Email', 'Ruolo', 'Stato', 'Email verificata', 'Ultimo accesso', 'Data di registrazione', 'Anagrafica'])
        ->and(array_column(array_slice($righe, 1), 0))->toBe(['Anna Bianchi', 'Bruno Neri'])
        ->and($righe[1][2])->toBe('Utente')
        ->and($righe[1][3])->toBe('Attivo')
        ->and($righe[2][3])->toBe('Sospeso')
        ->and($righe[2][5])->toBe('Mai entrato')
        ->and($righe[1][6])->toBe('01/07/2026');
});

it('senza «Visualizza utenti» non si arriva a nessuna azione in blocco, come all\'elenco: niente CSV e nessuno cambia', function () {
    // Anche con «Sospendi utenti» e «Modifica utenti»: il controllo dell'elenco viene prima della regola di ognuno (`RotteSoloLoginTest`).
    Spatie\Permission\Models\Role::create(['name' => 'Senza elenco'])->givePermissionTo([
        PermissionEnum::ACCESS_ADMIN_PANEL->value,
        PermissionEnum::SUSPEND_USERS->value,
        PermissionEnum::EDIT_USERS->value,
    ]);
    $chi = uibUtente('Senza elenco');
    $this->anna->update(['suspended_at' => now()]);

    $this->actingAs($chi)->get(route('utenti.esporta-in-blocco', ['ids' => [$this->anna->id]]))->assertForbidden();
    $this->actingAs($chi)->post(route('utenti.sospendi-in-blocco'), ['ids' => [$this->bruno->id]])->assertForbidden();
    $this->actingAs($chi)->post(route('utenti.riattiva-in-blocco'), ['ids' => [$this->anna->id]])->assertForbidden();
    $this->actingAs($chi)->post(route('utenti.accesso-in-blocco'), ['ids' => [$this->bruno->id]])->assertForbidden();

    expect($this->bruno->fresh()->suspended_at)->toBeNull()
        ->and($this->anna->fresh()->suspended_at)->not->toBeNull();
    Notification::assertNothingSent();
});

it('al massimo 100 utenti per volta', function () {
    $this->actingAs($this->amministratore)->from(route('utenti.index'))
        ->post(route('utenti.sospendi-in-blocco'), ['ids' => range(1, 101)])
        ->assertSessionHasErrors('ids');
});
