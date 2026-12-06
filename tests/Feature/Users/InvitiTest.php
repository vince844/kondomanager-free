<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Chi può invitare qualcuno dentro l'installazione.
 *
 * ## Perché questo file esiste
 *
 * `Route::resource('/inviti')` monta solo `auth` e `verified`, e fino alla 1.10.0-beta.55
 * `InvitoController` non conteneva **nessun** `Gate::authorize`. Un invito non dà poteri — chi accetta riceve
 * il ruolo predefinito dei nuovi iscritti solo se è «utente» o «fornitore», altrimenti «utente» (Coda 258,
 * `RuoloDiChiAccettaUnInvitoTest.php`), e la tabella `inviti` non ha nemmeno una colonna per il ruolo — ma
 * restano tre azioni di governo alla portata di chiunque:
 *
 * 1. **leggere** l'elenco degli invitati, cioè gli indirizzi email di persone in ingresso;
 * 2. **spedire** email di invito a indirizzi scelti da chi vuole, con il nostro dominio;
 * 3. **cancellare** un invito in sospeso, che è sabotaggio dell'accoglienza.
 *
 * Dalla 1.11.0-beta.45 copre anche come nasce un invito: dura tre giorni e il link della mail non
 * ha una scadenza sua, l'email si salva in minuscolo, e un indirizzo già invitato è un errore di
 * validazione che nomina l'indirizzo, non un «errore durante l'invio». Dalla Coda 945 (decisione 991)
 * ogni indirizzo ha il suo esito: chi ha già un account e chi ha un invito che aspetta restano fuori, gli
 * altri partono, un invito scaduto si rinnova; la frase del `message` dice com'è andata, e la sessione porta anche `inviti_esito`, indirizzo per
 * indirizzo, per il cassetto dell'elenco nella grafica nuova (decisione 992: oggi nessuna pagina del core lo legge).
 *
 * ## Cosa questo file NON copre
 *
 * Non copre la registrazione via invito (`/invito/register`), che ha il suo file,
 * `tests/Feature/Auth/RegistrazioneDaInvitoTest.php`. *(Fino alla
 * 1.11.0-beta.44 questa riga diceva che la registrazione «passa da un link firmato»: era firmato
 * solo il link che apre il modulo, non il salvataggio — Coda 223.)*
 */

use App\Enums\Role as RoleEnum;
use App\Models\Invito;
use App\Models\User;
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

it('un condòmino non può leggere l\'elenco degli invitati', function () {
    $this->actingAs($this->condomino)
        ->get(route('inviti.index'))
        ->assertForbidden();
});

it('un condòmino non può spedire un invito', function () {
    $this->actingAs($this->condomino)
        ->post(route('inviti.store'), [
            'email'          => 'estraneo@example.test',
            'building_codes' => [],
        ])
        ->assertForbidden();

    expect(Invito::where('email', 'estraneo@example.test')->exists())->toBeFalse();
});

it('un condòmino non può cancellare un invito in sospeso', function () {
    $invito = Invito::create([
        'email'          => 'in.arrivo@example.test',
        'building_codes' => [],
        'expires_at'     => now()->addWeek(),
    ]);

    $this->actingAs($this->condomino)
        ->delete(route('inviti.destroy', ['inviti' => $invito->id]))
        ->assertForbidden();

    expect(Invito::find($invito->id))->not->toBeNull();
});

it('l\'amministratore continua a vedere l\'elenco', function () {
    $this->actingAs($this->amministratore)
        ->get(route('inviti.index'))
        ->assertOk();
});

it('l\'invito vale tre giorni, e il link della mail non ha una scadenza sua', function () {
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'TRE123']);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['tre.giorni@example.test'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertSessionHasNoErrors();

    $invito = Invito::where('email', 'tre.giorni@example.test')->firstOrFail();
    expect((int) round(now()->diffInHours($invito->expires_at)))->toBe(72);

    // La scadenza è una sola, quella dell'invito, che il controller controlla e spiega: un link con
    // una scadenza sua farebbe rispondere la firma prima, con il 403 generico.
    Notification::assertSentTo($invito, \App\Notifications\InviteUserNotification::class, function ($notifica) use ($invito) {
        parse_str((string) parse_url($notifica->toMail($invito)->actionUrl, PHP_URL_QUERY), $query);

        return ! isset($query['expires']) && isset($query['signature']);
    });
});

it('l\'email dell\'invito si salva in minuscolo', function () {
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'MIN123']);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['Anna.Bianchi@Example.test'], 'buildings' => [$condominio->codice_identificativo]]);

    expect(Invito::where('email', 'anna.bianchi@example.test')->exists())->toBeTrue();
});

it('Coda 945 — un indirizzo con un invito che aspetta resta fuori e gli altri partono; l\'esito lo dice con la scadenza', function () {
    // Fino alla decisione 991 un indirizzo già invitato era un errore del campo, e fermava anche gli altri della lista.
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'DUE123']);
    $scadenza = now()->addDays(2)->startOfMinute();
    Invito::create(['email' => 'gia.invitato@example.test', 'building_codes' => ['DUE123'], 'expires_at' => $scadenza]);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['gia.invitato@example.test', 'nuova@example.test'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('inviti.index'))
        ->assertSessionHas('inviti_esito', [
            'partiti' => [['email' => 'nuova@example.test', 'rinnovato' => false, 'scade_il' => now()->addDays(Invito::GIORNI_DI_VALIDITA)->toDateString()]],
            'fuori'   => [['email' => 'gia.invitato@example.test', 'motivo' => 'invitato', 'scheda_href' => null, 'scade_il' => $scadenza->toDateString()]],
        ])
        ->assertSessionHas('message', ['type' => 'warning', 'message' => 'Un invito partito. Rimasti fuori: gia.invitato@example.test ha già un invito che aspetta: scade il ' . $scadenza->format('d/m/Y') . '.']);

    expect(Invito::where('email', 'gia.invitato@example.test')->count())->toBe(1)
        ->and(Invito::where('email', 'gia.invitato@example.test')->value('expires_at')->equalTo($scadenza))->toBeTrue();
    Notification::assertSentTo(Invito::where('email', 'nuova@example.test')->first(), \App\Notifications\InviteUserNotification::class);
    Notification::assertCount(1);
});

it('Coda 945 — un indirizzo che ha già un account resta fuori: con la scheda in Rubrica l\'esito porta lì, senza dice che i dati non ci sono ancora', function () {
    // Il link dell'invito non collega un account che esiste già (la registrazione lo rifiuta), e l'invio diceva «inviato con
    // successo». Ora l'invito non nasce e non parte nessuna mail per quell'indirizzo; gli altri della lista partono.
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'TRE123']);
    $conScheda = User::factory()->create(['email' => 'Gia.Registrata@Example.test']);
    $anagrafica = \App\Models\Anagrafica::factory()->create(['user_id' => $conScheda->id]);
    User::factory()->create(['email' => 'senza.dati@example.test']);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['nuova@example.test', 'gia.registrata@example.test', 'senza.dati@example.test'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('inviti.index'))
        ->assertSessionHas('inviti_esito', [
            'partiti' => [['email' => 'nuova@example.test', 'rinnovato' => false, 'scade_il' => now()->addDays(Invito::GIORNI_DI_VALIDITA)->toDateString()]],
            'fuori'   => [
                ['email' => 'gia.registrata@example.test', 'motivo' => 'account', 'scheda_href' => route('admin.anagrafiche.show', $anagrafica), 'scade_il' => null],
                ['email' => 'senza.dati@example.test', 'motivo' => 'account_senza_dati', 'scheda_href' => null, 'scade_il' => null],
            ],
        ]);

    expect(Invito::pluck('email')->all())->toBe(['nuova@example.test']);
    Notification::assertCount(1);
    expect(session('message.message'))
        ->toContain('gia.registrata@example.test ha già un account: non serve un invito. Collegalo ai condomini dalla sua scheda, in Rubrica.')
        ->toContain('senza.dati@example.test ha già un account, ma non ha ancora salvato i suoi dati');
});

it('Coda 945 — quando non parte nessun invito si torna lo stesso all\'elenco, e l\'esito dice perché', function () {
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'QUA123']);
    User::factory()->create(['email' => 'registrata@example.test']);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['registrata@example.test'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertRedirect(route('inviti.index'))
        ->assertSessionHas('message', ['type' => 'warning', 'message' => 'Nessun invito partito. Rimasti fuori: registrata@example.test ha già un account, ma non ha ancora salvato i suoi dati: quando li salva lo trovi in Rubrica e lo colleghi dalla sua scheda.']);

    expect(Invito::count())->toBe(0);
    Notification::assertNothingSent();
});

it('Coda 945 — un invito scaduto e mai accettato si rinnova: il vecchio lascia il posto a uno nuovo di tre giorni', function () {
    // Prima un invito scaduto fermava quell'indirizzo per sempre («già invitato»), finché lo studio non lo eliminava a mano.
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'CIN123']);
    $vecchio = Invito::create(['email' => 'scaduto@example.test', 'building_codes' => ['ALTRO1'], 'expires_at' => now()->subDays(5)]);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['scaduto@example.test'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertRedirect(route('inviti.index'))
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('users.success_send_user_invite')])
        ->assertSessionHas('inviti_esito', ['partiti' => [['email' => 'scaduto@example.test', 'rinnovato' => true, 'scade_il' => now()->addDays(Invito::GIORNI_DI_VALIDITA)->toDateString()]], 'fuori' => []]);

    $nuovo = Invito::where('email', 'scaduto@example.test')->sole();
    expect(Invito::find($vecchio->id))->toBeNull()
        ->and($nuovo->id)->not->toBe($vecchio->id)
        ->and($nuovo->building_codes)->toBe(['CIN123'])
        ->and((int) round(now()->diffInHours($nuovo->expires_at)))->toBe(72);
    Notification::assertSentTo($nuovo, \App\Notifications\InviteUserNotification::class);
});

it('Coda 945 — un invito accettato da un account che non c\'è più si rinnova anche lui, anche se non è ancora scaduto', function () {
    // Accettato ieri e ancora nei tre giorni: si rinnova perché è accettato, non perché è scaduto (Fase 1-bis, RC-8).
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'SEI123']);
    Invito::create(['email' => 'tornata@example.test', 'building_codes' => ['SEI123'], 'expires_at' => now()->addDays(2), 'accepted_at' => now()->subDay()]);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['tornata@example.test'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertSessionHas('inviti_esito', ['partiti' => [['email' => 'tornata@example.test', 'rinnovato' => true, 'scade_il' => now()->addDays(Invito::GIORNI_DI_VALIDITA)->toDateString()]], 'fuori' => []]);

    expect(Invito::where('email', 'tornata@example.test')->sole()->accepted_at)->toBeNull();
});

it('Coda 945 — un invito scaduto scritto con le maiuscole (prima della 1.11.0-beta.45) lascia il posto al nuovo', function () {
    // Su MySQL la collation nasconde la differenza; su SQLite, senza il confronto in minuscolo, ne resterebbero due (Fase 1-bis, RC-9).
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'DIE123']);
    Invito::create(['email' => 'Vecchio@Example.test', 'building_codes' => ['DIE123'], 'expires_at' => now()->subDays(30)]);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['vecchio@example.test'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertSessionHas('inviti_esito.partiti.0.rinnovato', true);

    expect(Invito::count())->toBe(1)->and(Invito::sole()->email)->toBe('vecchio@example.test');
});

it('Coda 945 — lo stesso indirizzo scritto due volte nella lista riceve un invito solo', function () {
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'SET123']);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['doppio@example.test', 'Doppio@Example.test'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inviti_esito', ['partiti' => [['email' => 'doppio@example.test', 'rinnovato' => false, 'scade_il' => now()->addDays(Invito::GIORNI_DI_VALIDITA)->toDateString()]], 'fuori' => []]);

    expect(Invito::count())->toBe(1);
    Notification::assertCount(1);
});

it('Coda 945 — un indirizzo scritto male resta un errore del campo, e non parte niente', function () {
    $condominio = \App\Models\Condominio::factory()->create(['codice_identificativo' => 'OTT123']);

    $this->actingAs($this->amministratore)
        ->post(route('inviti.store'), ['emails' => ['buona@example.test', 'non-un-indirizzo'], 'buildings' => [$condominio->codice_identificativo]])
        ->assertSessionHasErrors(['emails.1' => __('users.indirizzo_non_valido', ['input' => 'non-un-indirizzo'])]);

    expect(Invito::count())->toBe(0);
});

it('Coda 945 — le frasi dell\'esito ci sono in ogni lingua e nominano l\'indirizzo', function () {
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        foreach (['account', 'account_senza_dati', 'invitato'] as $motivo) {
            expect(trans("users.esito_invio.{$motivo}", ['email' => 'x@example.test', 'data' => '07/12/2026'], $lingua))
                ->toContain('x@example.test');
        }
        expect(trans('users.esito_invio.invitato', ['email' => 'x', 'data' => '07/12/2026'], $lingua))->toContain('07/12/2026')
            ->and(trans_choice('users.esito_invio.partiti', 3, ['count' => 3], $lingua))->toContain('3')
            ->and(trans('users.esito_invio.rimasti_fuori', [], $lingua))->not->toBe('users.esito_invio.rimasti_fuori');
    }
});
