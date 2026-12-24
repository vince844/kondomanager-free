<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # «Avvisi per email» del portale (1.13.0-beta.5, tappa 11; decisioni 1477, 1478, 1479)
 *
 * - Dieci voci in quattro gruppi; ogni voce accende o spegne i tipi del core che le appartengono (1478), e la persona vede solo le voci di cui ha il
 *   permesso. Mai un tipo «solo amministratori». Una voce governa solo i suoi tipi: toccarne una non cambia un'altra voce.
 * - Chi non ha mai scelto ha l'essenziale (1479): il predefinito sta nella configurazione, senza righe, e tutti i lettori lo leggono uguale. A portale
 *   spento il predefinito non vale: parte solo ciò che la persona ha acceso lei.
 * - Il commento dello studio su una segnalazione è «Lo studio risponde», quello di un vicino «Commento di un vicino».
 * - Gli avvisi che la pagina governa partono all'email dell'account (1477), anche quando l'anagrafica non ha un'email, da tutti e dieci i punti
 *   d'invio; chi non ha l'account non li riceve, come prima; le ricevute restano all'anagrafica.
 * - La nota della pagina dice i quattro modi in cui la convocazione dell'assemblea vale, fax compreso (art. 66 disp. att. c.c.; 19/12/2026), in ogni
 *   lingua.
 */

use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Events\Comunicazioni\NotifyAdminOfCreatedComunicazione;
use App\Events\Comunicazioni\NotifyUserOfApprovedComunicazione;
use App\Events\Comunicazioni\NotifyUserOfCreatedComunicazione;
use App\Events\Documenti\NotifyAdminOfCreatedDocumento;
use App\Events\Documenti\NotifyUserOfApprovedDocumento;
use App\Events\Documenti\NotifyUserOfCreatedDocumento;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Events\Segnalazioni\NotifyAdminOfCreatedSegnalazione;
use App\Events\Segnalazioni\NotifyUserOfApprovedSegnalazione;
use App\Events\Segnalazioni\NotifyUserOfCreatedSegnalazione;
use App\Listeners\Comunicazioni\SendApprovedComunicazioneNotificationToUser;
use App\Listeners\Comunicazioni\SendNewComunicazioneNotificationToAdmin;
use App\Listeners\Comunicazioni\SendNewComunicazioneNotificationToUser;
use App\Listeners\Documenti\SendApprovedDocumentoNotificationToUser;
use App\Listeners\Documenti\SendNewDocumentoNotificationToAdmin;
use App\Listeners\Documenti\SendNewDocumentoNotificationToUser;
use App\Listeners\Notifiche\AvvisaIDestinatari;
use App\Listeners\Segnalazioni\SendApprovedSegnalazioneNotificationToUser;
use App\Listeners\Segnalazioni\SendNewSegnalazioneNotificationToAdmin;
use App\Listeners\Segnalazioni\SendNewSegnalazioneNotificationToUser;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\NotificationPreference;
use App\Models\Segnalazione;
use App\Models\User;
use App\Notifications\Commenti\NuovoCommentoNotification;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use App\Notifications\Documenti\NewDocumentoNotification;
use App\Notifications\Gestionale\RicevutaIncassoNotification;
use App\Notifications\Segnalazioni\NewSegnalazioneNotification;
use App\Services\CommentoNotificationService;
use App\Settings\GeneralSettings;
use App\Support\Notifiche\PreferenzeDegliAvvisi;
use App\Support\Portale\AvvisiDelPortale;
use App\Traits\FilterByNotificationPreference;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role as RuoloSpatie;

require_once __DIR__ . '/../Gestionale/RicevutaIncassoScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
});

function pavCondomino(string $email, string $nome, ?Condominio $palazzo, ?string $emailAnagrafica = null): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    if ($palazzo !== null) {
        Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => $emailAnagrafica ?? $email])
            ->condomini()->attach($palazzo->id);
    }

    return $user->fresh();
}

function pavPagina($test, User $user): array
{
    return $test->actingAs($user)->get(route('user.profilo.avvisi'))->assertOk()->viewData('page')['props']['avvisi'];
}

/** Le voci della pagina, `voce => acceso`. */
function pavVoci(array $avvisi): array
{
    return collect($avvisi['gruppi'])->flatMap(fn ($g) => collect($g['voci'])->mapWithKeys(fn ($v) => [$v['voce'] => $v['acceso']]))->all();
}

test('chi non ha mai scelto ha l\'essenziale: quattro voci accese, le altre spente, senza nessuna riga scritta', function () {
    $user = pavCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);

    $avvisi = pavPagina($this, $user);

    expect($avvisi['scelta'])->toBe('essenziale')
        ->and($avvisi['email'])->toBe('marta@example.com')
        ->and($avvisi['cambia_url'])->toBe(route('user.profilo.avvisi.update'))
        ->and(array_column($avvisi['gruppi'], 'gruppo'))->toBe(['bacheca', 'segnalazioni', 'assemblee', 'rate'])
        ->and(pavVoci($avvisi))->toBe([
            'comunicazione_nuova' => false, 'comunicazione_da_confermare' => true, 'commento_comunicazione' => false,
            'studio_risponde' => true, 'a_che_punto' => false, 'commento_vicino' => false,
            'assemblea_nel_portale' => false, 'delega' => true, 'verbale' => false,
            'bonifico' => true,
        ])
        ->and(NotificationPreference::where('user_id', $user->id)->count())->toBe(0);
});

test('un interruttore accende tutti i tipi della sua voce; la scelta veloce li mette tutti; il server dice «su misura»', function () {
    $user = pavCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);

    $this->actingAs($user)->patch(route('user.profilo.avvisi.update'), ['voce' => 'commento_vicino', 'acceso' => true])
        ->assertSessionHasNoErrors()->assertRedirect(route('user.profilo.avvisi'));
    $righe = NotificationPreference::where('user_id', $user->id)->pluck('enabled', 'type')->map(fn ($v) => (bool) $v)->all();
    // I quattro tipi della voce; e «Lo studio risponde», che eredita da «nuovo commento», riceve la sua riga con il valore di prima (acceso di
    // serie), così non segue la voce toccata.
    expect($righe)->toEqualCanonicalizing([
        NotificationType::NEW_COMMENT->value => true, NotificationType::COMMENT_APPROVED->value => true,
        NotificationType::COMMENT_HIDDEN->value => true, NotificationType::COMMENT_REMOVED->value => true,
        NotificationType::NEW_COMMENT_FROM_STUDIO->value => true,
    ])
        ->and(pavPagina($this, $user)['scelta'])->toBe('su_misura')
        ->and(pavVoci(pavPagina($this, $user))['commento_vicino'])->toBeTrue();

    $this->actingAs($user)->patch(route('user.profilo.avvisi.update'), ['scelta' => 'tutti'])->assertSessionHasNoErrors();
    expect(pavPagina($this, $user)['scelta'])->toBe('tutti')
        ->and(array_unique(array_values(pavVoci(pavPagina($this, $user)))))->toBe([true]);

    $this->actingAs($user)->patch(route('user.profilo.avvisi.update'), ['scelta' => 'nessuno'])->assertSessionHasNoErrors();
    expect(pavPagina($this, $user)['scelta'])->toBe('nessuno');

    $this->actingAs($user)->patch(route('user.profilo.avvisi.update'), ['scelta' => 'essenziale'])->assertSessionHasNoErrors();
    expect(pavPagina($this, $user)['scelta'])->toBe('essenziale');

    // Mai un tipo dello studio: né «solo amministratori» né i tipi del gruppo dello studio.
    $tipiDelloStudio = array_keys((array) config('notifications.types.admin', []));
    expect(NotificationPreference::where('user_id', $user->id)->whereIn('type', [NotificationType::NEW_USER->value, ...$tipiDelloStudio])->count())->toBe(0);
});

test('una voce che la persona non vede, o che non c\'è, è un 422; una scelta sconosciuta anche', function () {
    $ruolo = RuoloSpatie::create(['name' => 'Solo agenda', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::VIEW_EVENTS->value);
    $user = User::factory()->create(['email' => 'solo.agenda@example.com', 'email_verified_at' => now()]);
    $user->assignRole('Solo agenda');

    // Vede solo le voci senza permesso: le assemblee e il bonifico.
    expect(array_keys(pavVoci(pavPagina($this, $user->fresh()))))->toBe(['assemblea_nel_portale', 'delega', 'verbale', 'bonifico']);

    foreach ([['voce' => 'comunicazione_nuova', 'acceso' => true], ['voce' => 'nuovo_utente', 'acceso' => true], ['voce' => 'delega']] as $dati) {
        $this->actingAs($user)->patchJson(route('user.profilo.avvisi.update'), $dati)->assertStatus(422);
    }
    $this->actingAs($user)->patchJson(route('user.profilo.avvisi.update'), ['scelta' => 'su_misura'])->assertStatus(422)->assertJsonValidationErrors('scelta');
    expect(NotificationPreference::where('user_id', $user->id)->count())->toBe(0);
});

test('i lettori dicono la stessa cosa: la pagina, la regola in SQL, il filtro delle anagrafiche e il commento (decisione 1479)', function () {
    $nuova = pavCondomino('nuova@example.com', 'Nuova Arrivata', $this->roma);
    // Chi aveva spento «nuovo commento» prima della tappa 11: «Lo studio risponde» eredita la sua scelta.
    $spento = pavCondomino('spento@example.com', 'Ha Spento', $this->roma);
    NotificationPreference::create(['user_id' => $spento->id, 'type' => NotificationType::NEW_COMMENT->value, 'enabled' => false]);
    $filtro = new class {
        use FilterByNotificationPreference;
    };

    foreach ([
        [$nuova, NotificationType::NEW_COMMENT_FROM_STUDIO->value, true],
        [$nuova, NotificationType::NEW_COMMENT->value, false],
        [$nuova, NotificationType::COMMUNICATION_TO_CONFIRM->value, true],
        [$spento, NotificationType::NEW_COMMENT_FROM_STUDIO->value, false],
        [$spento, NotificationType::NEW_COMMENT->value, false],
    ] as [$chi, $tipo, $atteso]) {
        $caso = "{$chi->email} {$tipo}";
        expect(PreferenzeDegliAvvisi::accesa($chi, $tipo))->toBe($atteso, $caso)
            ->and(PreferenzeDegliAvvisi::soloAccesi(User::query()->whereKey($chi->id), $tipo)->exists())->toBe($atteso, $caso)
            ->and($filtro->filterByNotificationPreference(Anagrafica::query()->where('user_id', $chi->id), $tipo)->exists())->toBe($atteso, $caso);
    }
    // La pagina: «Lo studio risponde» acceso per la nuova, spento per chi aveva spento i commenti.
    expect(pavVoci(pavPagina($this, $nuova))['studio_risponde'])->toBeTrue()
        ->and(pavVoci(pavPagina($this, $spento))['studio_risponde'])->toBeFalse();
});

test('il commento dello studio sulla segnalazione è «Lo studio risponde»: arriva di serie; quello di un vicino segue «Commento di un vicino»', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::AMMINISTRATORE->value);
    $marta = pavCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = pavCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    $s = Segnalazione::create([
        'subject' => 'Infiltrazione dal tetto', 'description' => 'Macchia sul soffitto', 'priority' => 'media', 'stato' => 'aperta',
        'condominio_id' => $this->roma->id, 'created_by' => $marta->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true,
        'is_featured' => false, 'can_comment' => true,
    ]);

    expect(CommentoNotificationService::tipoPerChiRiceve('nuovo', false, $marta, $admin))->toBe(NotificationType::NEW_COMMENT_FROM_STUDIO->value)
        ->and(CommentoNotificationService::tipoPerChiRiceve('nuovo', false, $marta, $luigi))->toBe(NotificationType::NEW_COMMENT->value)
        ->and(CommentoNotificationService::tipoPerChiRiceve('nuovo', false, $admin, $luigi))->toBe(NotificationType::NEW_COMMENT->value)
        ->and(CommentoNotificationService::tipoPerChiRiceve('nuovo', true, $marta, $admin))->toBe(NotificationType::NEW_COMMUNICATION_COMMENT->value);

    // Marta non ha mai scelto: lo studio le arriva, il vicino no.
    $this->actingAs($admin)->post(route('admin.segnalazioni.commenti.store', $s), ['corpo' => 'Mandiamo il tecnico giovedì'])->assertSessionHasNoErrors();
    Notification::assertSentTo($marta, NuovoCommentoNotification::class);

    Notification::fake();
    $this->actingAs($luigi)->post(route('user.segnalazioni.commenti.store', $s), ['corpo' => 'Anche da me'])->assertSessionHasNoErrors();
    Notification::assertNotSentTo($marta, NuovoCommentoNotification::class);

    // Con «Commento di un vicino» acceso, sì.
    $this->actingAs($marta)->patch(route('user.profilo.avvisi.update'), ['voce' => 'commento_vicino', 'acceso' => true]);
    Notification::fake();
    $this->actingAs($luigi)->post(route('user.segnalazioni.commenti.store', $s), ['corpo' => 'Ancora da me'])->assertSessionHasNoErrors();
    Notification::assertSentTo($marta, NuovoCommentoNotification::class);
});

test('1477: l\'avviso della bacheca parte all\'email dell\'account, non a quella dell\'anagrafica; chi non ha l\'account non lo riceve, come prima', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::AMMINISTRATORE->value);
    $marta = pavCondomino('marta.accesso@example.com', 'Marta Acciaioli', $this->roma, 'marta.anagrafica@example.com');
    NotificationPreference::create(['user_id' => $marta->id, 'type' => NotificationType::NEW_COMMUNICATION->value, 'enabled' => true]);
    $senzaAccount = Anagrafica::create(['nome' => 'Senza Account', 'indirizzo' => 'Via Roma 12', 'email' => 'senza.account@example.com']);
    $senzaAccount->condomini()->attach($this->roma->id);

    $this->actingAs($admin)->post(route('admin.comunicazioni.store'), [
        'subject' => 'Lavori alla rete del gas', 'description' => 'Martedì dalle 9', 'priority' => 'media', 'condomini_ids' => [$this->roma->id],
        'is_private' => false, 'is_published' => true, 'can_comment' => false, 'is_featured' => false,
    ])->assertSessionHasNoErrors();
    expect(Comunicazione::where('subject', 'Lavori alla rete del gas')->exists())->toBeTrue();

    Notification::assertSentTo($marta, NewComunicazioneNotification::class);
    Notification::assertNotSentTo($marta->anagrafica, NewComunicazioneNotification::class);
    Notification::assertNotSentTo($senzaAccount, NewComunicazioneNotification::class);
    // L'indirizzo è quello dell'account.
    expect($marta->routeNotificationFor('mail'))->toBe('marta.accesso@example.com');
});

test('1477: due anagrafiche dello stesso account ricevono una volta sola, all\'account', function () {
    $marta = pavCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $seconda = Anagrafica::create(['user_id' => $marta->id, 'nome' => 'Marta Acciaioli (box)', 'indirizzo' => 'Via Roma 12', 'email' => 'altra@example.com']);

    $destinatari = \App\Support\Notifiche\DestinatariDelPortale::degliAccount([$marta->anagrafica, $seconda]);

    expect($destinatari)->toHaveCount(1)->and($destinatari->first())->toBeInstanceOf(User::class)->and($destinatari->first()->id)->toBe($marta->id);
});

test('1477: la ricevuta di un versamento resta agli indirizzi dell\'anagrafica, anche quando l\'account ha un\'altra email', function () {
    $s = scenarioRicevutaIncasso();
    $account = User::factory()->create(['email' => 'anna.accesso@example.com', 'email_verified_at' => now()]);
    $account->assignRole(Role::UTENTE->value);
    $s->anna->update(['user_id' => $account->id]);
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);

    $this->actingAs(amministratoreRicevute())
        ->postJson(route('admin.gestionale.ricevute.invia-una', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]),
            ['destinatari' => [$s->anna->id], 'bollo' => 'assolta'])
        ->assertOk();

    expect(notificheRicevutaA($s->anna->email))->toHaveCount(1)
        ->and(notificheRicevutaA('anna.accesso@example.com'))->toHaveCount(0);
    Notification::assertNotSentTo($account, RicevutaIncassoNotification::class);
});

test('le voci e i tipi: ogni tipo del portale ha la sua voce, e ogni voce ha almeno un tipo', function () {
    $tipiDelleVoci = collect(AvvisiDelPortale::VOCI)->flatten()->map(fn (NotificationType $t) => $t->value)->all();
    foreach (array_keys((array) config('notifications.types.portale')) as $tipo) {
        expect($tipiDelleVoci)->toContain($tipo);
    }
    expect(collect(AvvisiDelPortale::GRUPPI)->flatten()->sort()->values()->all())->toBe(collect(array_keys(AvvisiDelPortale::VOCI))->sort()->values()->all())
        ->and(AvvisiDelPortale::ESSENZIALE)->toBe(['comunicazione_da_confermare', 'studio_risponde', 'delega', 'bonifico']);
});

// ─── Una voce governa solo i suoi tipi ───────────────────────────────────────────────────────────────────────────

test('chi non ha mai scelto accende e poi spegne «Il commento di un vicino»: «Lo studio risponde» resta acceso', function () {
    $marta = pavCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    expect(pavVoci(pavPagina($this, $marta))['studio_risponde'])->toBeTrue();

    foreach ([true, false] as $acceso) {
        $this->actingAs($marta)->patch(route('user.profilo.avvisi.update'), ['voce' => 'commento_vicino', 'acceso' => $acceso])->assertSessionHasNoErrors();
        expect(pavVoci(pavPagina($this, $marta)))->toMatchArray(['commento_vicino' => $acceso, 'studio_risponde' => true]);
    }
    expect(PreferenzeDegliAvvisi::accesa($marta, NotificationType::NEW_COMMENT_FROM_STUDIO->value))->toBeTrue()
        ->and(pavPagina($this, $marta)['scelta'])->toBe('essenziale');
});

test('chi aveva spento «nuovo commento» prima della pagina nuova accende «Il commento di un vicino»: «Lo studio risponde» resta spento', function () {
    $spento = pavCondomino('spento@example.com', 'Ha Spento', $this->roma);
    NotificationPreference::create(['user_id' => $spento->id, 'type' => NotificationType::NEW_COMMENT->value, 'enabled' => false]);

    $this->actingAs($spento)->patch(route('user.profilo.avvisi.update'), ['voce' => 'commento_vicino', 'acceso' => true])->assertSessionHasNoErrors();

    expect(pavVoci(pavPagina($this, $spento)))->toMatchArray(['commento_vicino' => true, 'studio_risponde' => false]);
});

test('chi non ha mai scelto accende e poi spegne «Nuova comunicazione»: «Comunicazione da confermare» resta accesa', function () {
    $marta = pavCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);

    foreach ([true, false] as $acceso) {
        $this->actingAs($marta)->patch(route('user.profilo.avvisi.update'), ['voce' => 'comunicazione_nuova', 'acceso' => $acceso])->assertSessionHasNoErrors();
        expect(pavVoci(pavPagina($this, $marta)))->toMatchArray(['comunicazione_nuova' => $acceso, 'comunicazione_da_confermare' => true]);
    }
    // La scelta veloce cambia ancora tutte le voci.
    $this->actingAs($marta)->patch(route('user.profilo.avvisi.update'), ['scelta' => 'nessuno'])->assertSessionHasNoErrors();
    expect(pavPagina($this, $marta)['scelta'])->toBe('nessuno');
    $this->actingAs($marta)->patch(route('user.profilo.avvisi.update'), ['scelta' => 'essenziale'])->assertSessionHasNoErrors();
    expect(pavPagina($this, $marta)['scelta'])->toBe('essenziale');
});

// ─── 1477: l'anagrafica senza email ──────────────────────────────────────────────────────────────────────────────

/** Un condòmino con l'account e l'anagrafica senza email (un'anagrafica importata senza indirizzo, collegata dallo studio). */
function pavSenzaEmailNellAnagrafica(string $email, string $nome, Condominio $palazzo): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => null])->condomini()->attach($palazzo->id);

    return $user->fresh();
}

test('1477: due condòmini con l\'account e l\'anagrafica senza email ricevono tutti e due la comunicazione, all\'email dell\'account', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::AMMINISTRATORE->value);
    $marta = pavSenzaEmailNellAnagrafica('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = pavSenzaEmailNellAnagrafica('luigi@example.com', 'Luigi Verdi', $this->roma);
    foreach ([$marta, $luigi] as $u) {
        NotificationPreference::create(['user_id' => $u->id, 'type' => NotificationType::NEW_COMMUNICATION->value, 'enabled' => true]);
    }

    $this->actingAs($admin)->post(route('admin.comunicazioni.store'), [
        'subject' => 'Lavori alla rete del gas', 'description' => 'Martedì dalle 9', 'priority' => 'media', 'condomini_ids' => [$this->roma->id],
        'is_private' => false, 'is_published' => true, 'can_comment' => false, 'is_featured' => false,
    ])->assertSessionHasNoErrors();
    expect(Comunicazione::where('subject', 'Lavori alla rete del gas')->exists())->toBeTrue();

    $ricevuti = collect([$marta, $luigi])->mapWithKeys(fn ($u) => [$u->email => Notification::sent($u, NewComunicazioneNotification::class)->count()])->all();
    expect($ricevuti)->toBe(['marta@example.com' => 1, 'luigi@example.com' => 1]);
});

test('1477: senza email nell\'anagrafica ricevono tutti, una volta, da ognuno dei dieci punti d\'invio', function () {
    $admin = User::factory()->create(['name' => 'Studio Admin', 'email' => 'admin@example.com', 'email_verified_at' => now()]);
    $admin->assignRole(Role::AMMINISTRATORE->value);
    $marta = pavSenzaEmailNellAnagrafica('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = pavSenzaEmailNellAnagrafica('luigi@example.com', 'Luigi Verdi', $this->roma);
    $anna = pavCondomino('anna@example.com', 'Anna Bianchi', $this->roma, 'anna.anagrafica@example.com');
    $persone = [$marta, $luigi, $anna];
    foreach ($persone as $u) {
        foreach (NotificationType::cases() as $tipo) {
            NotificationPreference::create(['user_id' => $u->id, 'type' => $tipo->value, 'enabled' => true]);
        }
    }
    $pubblica = ['is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => false];
    $c = Comunicazione::create(['subject' => 'Assemblea', 'description' => 'Il 12 alle 18', 'priority' => 'media', 'created_by' => $admin->id] + $pubblica);
    $c->condomini()->attach($this->roma->id);
    $d = Documento::create(['name' => 'Verbale', 'description' => 'Dell\'assemblea', 'created_by' => $admin->id, 'is_published' => true, 'is_approved' => true,
        'path' => 'documenti/prova.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10]);
    $d->condomini()->attach($this->roma->id);
    $s = Segnalazione::create(['subject' => 'Ascensore fermo', 'description' => 'Al terzo piano', 'priority' => 'alta', 'stato' => 'aperta',
        'condominio_id' => $this->roma->id, 'created_by' => $admin->id] + $pubblica);
    [$c, $d, $s] = [$c->fresh(), $d->fresh(), $s->fresh()];
    $anagrafiche = collect($persone)->map(fn (User $u) => $u->anagrafica->id)->all();

    $casi = [
        'AvvisaIDestinatari' => [fn () => app(AvvisaIDestinatari::class)->handle(new DestinatariDaAvvisare($c, $anagrafiche, 'nuovo')), NewComunicazioneNotification::class],
        'SendNewComunicazioneNotificationToUser' => [fn () => app(SendNewComunicazioneNotificationToUser::class)->handle(new NotifyUserOfCreatedComunicazione([], $c)), NewComunicazioneNotification::class],
        'SendApprovedComunicazioneNotificationToUser' => [fn () => app(SendApprovedComunicazioneNotificationToUser::class)->handle(new NotifyUserOfApprovedComunicazione($c, $admin)), NewComunicazioneNotification::class],
        'SendNewComunicazioneNotificationToAdmin' => [fn () => app(SendNewComunicazioneNotificationToAdmin::class)->handle(new NotifyAdminOfCreatedComunicazione(['created_by' => $admin->id], $c)), NewComunicazioneNotification::class],
        'SendNewDocumentoNotificationToUser' => [fn () => app(SendNewDocumentoNotificationToUser::class)->handle(new NotifyUserOfCreatedDocumento([], $d)), NewDocumentoNotification::class],
        'SendApprovedDocumentoNotificationToUser' => [fn () => app(SendApprovedDocumentoNotificationToUser::class)->handle(new NotifyUserOfApprovedDocumento($d, $admin)), NewDocumentoNotification::class],
        'SendNewDocumentoNotificationToAdmin' => [fn () => app(SendNewDocumentoNotificationToAdmin::class)->handle(new NotifyAdminOfCreatedDocumento(['created_by' => $admin->id], $d)), NewDocumentoNotification::class],
        'SendNewSegnalazioneNotificationToUser' => [fn () => app(SendNewSegnalazioneNotificationToUser::class)->handle(new NotifyUserOfCreatedSegnalazione($s)), NewSegnalazioneNotification::class],
        'SendApprovedSegnalazioneNotificationToUser' => [fn () => app(SendApprovedSegnalazioneNotificationToUser::class)->handle(new NotifyUserOfApprovedSegnalazione($s, $admin)), NewSegnalazioneNotification::class],
        'SendNewSegnalazioneNotificationToAdmin' => [fn () => app(SendNewSegnalazioneNotificationToAdmin::class)->handle(new NotifyAdminOfCreatedSegnalazione($s)), NewSegnalazioneNotification::class],
    ];

    $ricevuti = [];
    foreach ($casi as $punto => [$manda, $classe]) {
        Notification::fake();
        $manda();
        $ricevuti[$punto] = collect($persone)->map(fn (User $u) => Notification::sent($u, $classe)->count())->implode(' ');
        Notification::assertNotSentTo(collect($persone)->map(fn (User $u) => $u->anagrafica)->all(), $classe);
    }
    // Marta, Luigi e Anna: una volta ciascuno, a ogni punto d'invio.
    expect($ricevuti)->toBe(array_fill_keys(array_keys($casi), '1 1 1'));
});

// ─── A portale spento ────────────────────────────────────────────────────────────────────────────────────────────

test('a portale spento il predefinito non vale: il commento dello studio non parte a chi non ha mai scelto, parte a chi l\'ha acceso lui', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->save();
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::AMMINISTRATORE->value);
    $marta = pavCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = pavCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    NotificationPreference::create(['user_id' => $luigi->id, 'type' => NotificationType::NEW_COMMENT_FROM_STUDIO->value, 'enabled' => true]);
    $segnalazione = fn (User $autore) => Segnalazione::create([
        'subject' => 'Infiltrazione dal tetto', 'description' => 'Macchia sul soffitto', 'priority' => 'media', 'stato' => 'aperta',
        'condominio_id' => $this->roma->id, 'created_by' => $autore->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true,
        'is_featured' => false, 'can_comment' => true,
    ]);

    $this->actingAs($admin)->post(route('admin.segnalazioni.commenti.store', $segnalazione($marta)), ['corpo' => 'Mandiamo il tecnico giovedì'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.segnalazioni.commenti.store', $segnalazione($luigi)), ['corpo' => 'Mandiamo il tecnico venerdì'])->assertSessionHasNoErrors();

    Notification::assertNotSentTo($marta, NuovoCommentoNotification::class);
    Notification::assertSentTo($luigi, NuovoCommentoNotification::class);
    // La pagina dice ancora ciò che Marta riceve a portale acceso: la sua scelta non cambia.
    expect(pavVoci(pavPagina($this, $marta))['studio_risponde'])->toBeTrue()
        ->and(PreferenzeDegliAvvisi::accesa($marta, NotificationType::NEW_COMMENT_FROM_STUDIO->value))->toBeFalse()
        ->and(PreferenzeDegliAvvisi::soloAccesi(User::query()->whereKey($marta->id), NotificationType::NEW_COMMENT_FROM_STUDIO->value)->exists())->toBeFalse();
});

test('«Aggiornamento segnalazione» governa anche l\'avviso per la segnalazione di un vicino, e la frase lo dice in ogni lingua (Coda 1282)', function (string $lingua, string $vicino) {
    // `NEW_TICKET` è il tipo con cui il vicino riceve la segnalazione approvata (`SendApprovedSegnalazioneNotificationToUser`).
    expect(AvvisiDelPortale::VOCI['a_che_punto'])->toContain(NotificationType::NEW_TICKET)
        ->and(trans('portale.avvisi_email.voci.a_che_punto.testo', [], $lingua))->toContain($vicino);
})->with([
    'it' => ['it', 'pubblica la segnalazione di un altro condòmino'],
    'en' => ['en', 'publishes another owner\'s report'],
    'es' => ['es', 'publica la incidencia de otro vecino'],
    'pt' => ['pt', 'publica a ocorrência de outro condómino'],
]);

test('la nota della pagina dice i quattro modi in cui la convocazione vale, anche il fax (art. 66 disp. att. c.c.), in ogni lingua', function (string $lingua, array $modi) {
    $frase = (require lang_path("{$lingua}/portale.php"))['avvisi_email']['nota_grassetto_vale'];

    foreach ($modi as $modo) {
        expect($frase)->toContain($modo);
    }
    if ($lingua === 'it') {
        expect($frase)->toBe('la convocazione dell\'assemblea vale solo se arriva per PEC, raccomandata, fax o a mano');
    }
})->with([
    'italiano' => ['it', ['PEC', 'raccomandata', 'fax', 'a mano']],
    'inglese' => ['en', ['certified email', 'registered mail', 'fax', 'by hand']],
    'spagnolo' => ['es', ['correo electrónico certificado', 'carta certificada', 'fax', 'en mano']],
    'portoghese' => ['pt', ['correio eletrónico certificado', 'carta registada', 'fax', 'em mão']],
]);
