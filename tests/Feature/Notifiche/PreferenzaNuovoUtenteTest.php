<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La preferenza «Nuovo utente registrato» (Coda 901): l'email di una nuova registrazione va agli amministratori che l'hanno accesa. Chi l'ha spenta non la
 * riceve; chi non ha la riga della preferenza nemmeno, perché la pagina «Notifiche» gliela mostra spenta, come per le altre notifiche. Chi non è
 * amministratore non la riceve, anche con la preferenza accesa: la platea resta quella di prima.
 *
 * La migrazione `2026_11_30_223000_accendi_preferenza_nuovo_utente_agli_amministratori` (decisioni 880 (1) e 885) accende la preferenza a tutti gli
 * amministratori di oggi, con o senza la riga, anche spenta, perché continuino a ricevere l'email; non tocca chi non è amministratore. Lo fa una volta sola:
 * scrive il segno in `settings` nella stessa transazione, e rieseguita non riaccende chi l'ha spenta dopo.
 *
 * Decisione 884: chi diventa amministratore dopo (installazione, seeder, utente creato o promosso, registrazione con quel ruolo) ha la preferenza accesa, se non
 * ha già una riga sua; la pagina «Notifiche» mostra la voce solo agli amministratori e il salvataggio non la accetta dagli altri. L'installazione da riga di
 * comando è provata in `tests/Feature/Installer/InstallaCommandTest.php`, che ha il database vuoto che serve.
 */

use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Livewire\Installer\CreateAdmin;
use App\Models\User;
use App\Notifications\Users\RegisteredUserNotification;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RuoloDelDatabase;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $impostazioni = app(GeneralSettings::class);
    $impostazioni->user_frontend_registration = true;
    $impostazioni->save();
});

/**
 * Un account con il ruolo dato; con `$accesa` ha la riga della preferenza, accesa o spenta, con `null` non ha righe: è l'amministratore di prima della
 * decisione 884, a cui l'assegnazione del ruolo non l'aveva accesa.
 */
function pnuPersona(Role $ruolo, ?bool $accesa): User
{
    $persona = User::factory()->create(['email_verified_at' => now()]);
    $persona->assignRole($ruolo->value);
    $persona->notificationPreferences()->where('type', NotificationType::NEW_USER->value)->delete();
    if ($accesa !== null) {
        $persona->notificationPreferences()->create(['type' => NotificationType::NEW_USER->value, 'enabled' => $accesa]);
    }

    return $persona;
}

function pnuRegistra($test): void
{
    $test->post('/register', [
        'name' => 'Nuovo Iscritto', 'email' => 'nuovo@example.com',
        'password' => 'password-nuova', 'password_confirmation' => 'password-nuova',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(User::where('email', 'nuovo@example.com')->exists())->toBeTrue();
}

test('l\'avviso della nuova registrazione va solo agli amministratori con la preferenza accesa', function () {
    $accesa = pnuPersona(Role::AMMINISTRATORE, true);
    $spenta = pnuPersona(Role::AMMINISTRATORE, false);
    $senzaRiga = pnuPersona(Role::AMMINISTRATORE, null);
    $collaboratore = pnuPersona(Role::COLLABORATORE, true);

    pnuRegistra($this);

    Notification::assertSentToTimes($accesa, RegisteredUserNotification::class, 1);
    Notification::assertNotSentTo([$spenta, $senzaRiga, $collaboratore], RegisteredUserNotification::class);
});

test('con tutti gli amministratori che l\'hanno spenta la registrazione riesce e non parte nessun avviso', function () {
    pnuPersona(Role::AMMINISTRATORE, false);

    pnuRegistra($this);

    Notification::assertSentTimes(RegisteredUserNotification::class, 0);
});

test('accesa dalla pagina «Notifiche», l\'avviso arriva; spenta di nuovo, non più', function () {
    $admin = pnuPersona(Role::AMMINISTRATORE, null);
    // La sessione di chi si è appena registrato non resta all'amministratore che salva (la pagina lo manderebbe al login).
    $salva = function (bool $accesa) use ($admin) {
        $this->flushSession();
        $this->actingAs($admin)->put(route('admin.settings.notifications.update'), [
            'preferences' => [['type' => NotificationType::NEW_USER->value, 'enabled' => $accesa]],
        ])->assertSessionHasNoErrors();
        expect((bool) $admin->notificationPreferences()->where('type', NotificationType::NEW_USER->value)->value('enabled'))->toBe($accesa);
        auth()->logout();
    };

    $salva(true);
    pnuRegistra($this);
    Notification::assertSentToTimes($admin, RegisteredUserNotification::class, 1);

    $salva(false);
    $this->post('/register', [
        'name' => 'Secondo Iscritto', 'email' => 'secondo@example.com',
        'password' => 'password-nuova', 'password_confirmation' => 'password-nuova',
    ])->assertSessionHasNoErrors();
    expect(User::where('email', 'secondo@example.com')->exists())->toBeTrue();
    Notification::assertSentToTimes($admin, RegisteredUserNotification::class, 1);
});

/** La preferenza «Nuovo utente registrato» di ogni persona: true accesa, false spenta, assente senza riga. */
function pnuPreferenze(): array
{
    return DB::table('notification_preferences')->where('type', NotificationType::NEW_USER->value)->orderBy('user_id')
        ->pluck('enabled', 'user_id')->map(fn ($v) => (bool) $v)->all();
}

function pnuMigrazione(): object
{
    return require database_path('migrations/2026_11_30_223000_accendi_preferenza_nuovo_utente_agli_amministratori.php');
}

/** Il segno «già fatta» della migrazione, in `settings`. */
function pnuSegno(): bool
{
    return DB::table('settings')->where('group', 'una_tantum')->where('name', 'preferenza_nuovo_utente_accesa')->exists();
}

/** L'installazione che non l'ha ancora fatta: il database delle prove ha già eseguito tutta la catena, che ha scritto il segno. */
function pnuPrimaDellAggiornamento(): void
{
    expect(pnuSegno())->toBeTrue();
    DB::table('settings')->where('group', 'una_tantum')->where('name', 'preferenza_nuovo_utente_accesa')->delete();
}

test('la migrazione accende la preferenza a tutti gli amministratori di oggi, anche con la riga spenta, e non tocca chi non è amministratore', function () {
    $senzaRiga = pnuPersona(Role::AMMINISTRATORE, null);
    $conAltre = pnuPersona(Role::AMMINISTRATORE, null);
    $conAltre->notificationPreferences()->create(['type' => NotificationType::NEW_TICKET->value, 'enabled' => false]);
    $accesa = pnuPersona(Role::AMMINISTRATORE, true);
    $spenta = pnuPersona(Role::AMMINISTRATORE, false);
    $collaboratore = pnuPersona(Role::COLLABORATORE, null);
    $collaboratoreSpento = pnuPersona(Role::COLLABORATORE, false);
    $senzaRuolo = User::factory()->create();
    pnuPrimaDellAggiornamento();

    // Prima: solo le righe salvate.
    expect(pnuPreferenze())->toBe([$accesa->id => true, $spenta->id => false, $collaboratoreSpento->id => false]);

    pnuMigrazione()->up();

    expect(pnuPreferenze())->toBe([
        $senzaRiga->id => true, $conAltre->id => true, $accesa->id => true, $spenta->id => true,
    ])
        // Le altre preferenze restano come sono, e chi non è amministratore non riceve righe.
        ->and((bool) $conAltre->notificationPreferences()->where('type', NotificationType::NEW_TICKET->value)->value('enabled'))->toBeFalse()
        ->and($collaboratore->notificationPreferences()->count())->toBe(0)
        ->and($senzaRuolo->notificationPreferences()->count())->toBe(0)
        // La riga spenta del collaboratore, che non aveva effetto, è tolta.
        ->and($collaboratoreSpento->notificationPreferences()->where('type', NotificationType::NEW_USER->value)->count())->toBe(0)
        ->and(pnuSegno())->toBeTrue();

    // L'effetto: la registrazione avvisa tutti gli amministratori di prima, come faceva fino alla versione di prima.
    pnuRegistra($this);
    Notification::assertSentToTimes($senzaRiga, RegisteredUserNotification::class, 1);
    Notification::assertSentToTimes($conAltre, RegisteredUserNotification::class, 1);
    Notification::assertSentToTimes($accesa, RegisteredUserNotification::class, 1);
    Notification::assertSentToTimes($spenta, RegisteredUserNotification::class, 1);
    Notification::assertNotSentTo([$collaboratore, $collaboratoreSpento, $senzaRuolo], RegisteredUserNotification::class);

    // Promosso dopo, il collaboratore la trova accesa.
    $collaboratoreSpento->syncRoles([Role::AMMINISTRATORE->value]);
    expect((bool) $collaboratoreSpento->notificationPreferences()->where('type', NotificationType::NEW_USER->value)->value('enabled'))->toBeTrue();
});

test('rieseguita non riaccende chi l\'ha spenta dopo il primo giro, e non scrive doppioni', function () {
    $senzaRiga = pnuPersona(Role::AMMINISTRATORE, null);
    $spentaPrima = pnuPersona(Role::AMMINISTRATORE, false);
    $laTiene = pnuPersona(Role::AMMINISTRATORE, null);
    pnuPrimaDellAggiornamento();

    pnuMigrazione()->up();
    expect(pnuPreferenze())->toBe([$senzaRiga->id => true, $spentaPrima->id => true, $laTiene->id => true]);

    // Dopo l'aggiornamento due la spengono: da adesso è una scelta.
    DB::table('notification_preferences')->where('type', NotificationType::NEW_USER->value)
        ->whereIn('user_id', [$senzaRiga->id, $spentaPrima->id])->update(['enabled' => false]);
    pnuMigrazione()->up();
    pnuMigrazione()->up();

    expect(pnuPreferenze())->toBe([$senzaRiga->id => false, $spentaPrima->id => false, $laTiene->id => true])
        ->and(DB::table('notification_preferences')->where('type', NotificationType::NEW_USER->value)->count())->toBe(3)
        ->and(DB::table('settings')->where('group', 'una_tantum')->count())->toBe(1)
        // Il segno non disturba le impostazioni del programma, che si rileggono e si salvano come prima.
        ->and(app(GeneralSettings::class)->refresh()->user_frontend_registration)->toBeTrue();
});

test('un errore del database ferma la migrazione invece di passare in silenzio, e non resta niente a metà', function () {
    $spenta = pnuPersona(Role::AMMINISTRATORE, false);
    pnuPersona(Role::AMMINISTRATORE, null);
    pnuPrimaDellAggiornamento();
    // Un vincolo in più, solo per la prova: la riga che manca lo viola. Con `insertOrIgnore` sarebbe stata saltata senza dirlo.
    DB::statement('create unique index una_sola_per_prova on notification_preferences (type)');

    expect(fn () => pnuMigrazione()->up())->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class)
        // Anche la riga spenta, accesa un istante prima, torna com'era, e il segno non c'è: al giro dopo la migrazione si rifà tutta.
        ->and(pnuPreferenze())->toBe([$spenta->id => false])
        ->and(pnuSegno())->toBeFalse();
});

test('se il segno non si scrive non si accende niente; al giro dopo si rifà tutto', function () {
    $senzaRiga = pnuPersona(Role::AMMINISTRATORE, null);
    $spenta = pnuPersona(Role::AMMINISTRATORE, false);
    pnuPrimaDellAggiornamento();
    // L'interruzione fra le preferenze e il segno, simulata con un rifiuto del database sulla scrittura del segno.
    DB::statement('create trigger segno_che_non_si_scrive before insert on settings when new."group" = \'una_tantum\' begin select raise(abort, \'prova\'); end');

    expect(fn () => pnuMigrazione()->up())->toThrow(\Illuminate\Database\QueryException::class)
        ->and(pnuPreferenze())->toBe([$spenta->id => false])
        ->and(pnuSegno())->toBeFalse();

    DB::statement('drop trigger segno_che_non_si_scrive');
    pnuMigrazione()->up();

    expect(pnuPreferenze())->toBe([$senzaRiga->id => true, $spenta->id => true])
        ->and(pnuSegno())->toBeTrue();
});

test('senza amministratori non scrive preferenze ma segna di essere passata (installazione nuova, prima del primo account)', function () {
    pnuPersona(Role::COLLABORATORE, null);
    pnuPrimaDellAggiornamento();

    pnuMigrazione()->up();

    expect(pnuPreferenze())->toBe([])
        ->and(pnuSegno())->toBeTrue();
});

// ─── Decisione 884 (1): chi diventa amministratore ha la preferenza accesa ────────────────────────────

/** La preferenza di una persona: true accesa, false spenta, null senza riga. */
function pnuDi(User $persona): ?bool
{
    return pnuPreferenze()[$persona->id] ?? null;
}

/** L'amministratore che crea e modifica gli utenti, con la password ridigitata da poco (dare poteri la chiede). */
function pnuDallaScheda($test, string $metodo, string $rotta, array $dati): void
{
    $chi = pnuPersona(Role::AMMINISTRATORE, false);
    $test->actingAs($chi)->withSession(['auth.password_confirmed_at' => time()])
        ->{$metodo}($rotta, $dati)->assertSessionHasNoErrors()->assertRedirect(route('utenti.index'));
}

function pnuIdRuolo(Role $ruolo): int
{
    return RuoloDelDatabase::where('name', $ruolo->value)->firstOrFail()->id;
}

/** Il modulo di «Nuovo utente» come lo manda la pagina: il ruolo è l'id. */
function pnuNuovoUtente($test, Role $ruolo): User
{
    pnuDallaScheda($test, 'post', route('utenti.store'), [
        'name' => 'Utente Creato', 'email' => 'creato@example.com', 'roles' => pnuIdRuolo($ruolo), 'permissions' => [], 'anagrafica' => null,
    ]);

    return User::where('email', 'creato@example.com')->firstOrFail();
}

/** La scheda «Modifica utente» salvata con il ruolo dato. */
function pnuCambiaRuolo($test, User $persona, Role $ruolo): void
{
    pnuDallaScheda($test, 'put', route('utenti.update', ['utenti' => $persona->id]), [
        'name' => $persona->name, 'email' => $persona->email, 'roles' => pnuIdRuolo($ruolo), 'permissions' => [], 'anagrafica' => null,
    ]);
    expect($persona->fresh()->hasRole($ruolo->value))->toBeTrue();
}

test('installazione guidata: l\'amministratore del wizard nasce con la preferenza accesa', function () {
    Livewire::test(CreateAdmin::class)
        ->set('name', 'Mario Rossi')->set('email', 'wizard@example.com')
        ->set('password', 'password-wizard')->set('password_confirmation', 'password-wizard')
        ->call('completeStep')
        ->assertHasNoErrors();

    expect(pnuDi(User::where('email', 'wizard@example.com')->firstOrFail()))->toBeTrue();
});

test('seeder: l\'amministratore creato da `db:seed` nasce con la preferenza accesa', function () {
    Artisan::call('db:seed', ['--class' => UserSeeder::class, '--force' => true]);

    expect(pnuDi(User::where('email', 'admin@km.com')->firstOrFail()))->toBeTrue();
});

test('utente creato dalla scheda: l\'amministratore nasce con la preferenza accesa, gli altri senza righe', function (Role $ruolo, ?bool $atteso) {
    $creato = pnuNuovoUtente($this, $ruolo);

    expect($creato->hasRole($ruolo->value))->toBeTrue()
        ->and(pnuDi($creato))->toBe($atteso);
})->with([
    'amministratore' => [Role::AMMINISTRATORE, true],
    'collaboratore' => [Role::COLLABORATORE, null],
    'fornitore' => [Role::FORNITORE, null],
    'utente' => [Role::UTENTE, null],
]);

test('promosso ad amministratore dalla scheda: la preferenza si accende, e l\'avviso di una registrazione gli arriva', function () {
    $persona = pnuPersona(Role::UTENTE, null);

    pnuCambiaRuolo($this, $persona, Role::AMMINISTRATORE);
    expect(pnuDi($persona))->toBeTrue();

    $this->flushSession();
    auth()->logout();
    pnuRegistra($this);
    Notification::assertSentToTimes($persona->fresh(), RegisteredUserNotification::class, 1);
});

test('chi l\'ha spenta resta spento: promosso, o tolto e ridato il ruolo', function () {
    $promosso = pnuPersona(Role::COLLABORATORE, false);
    pnuCambiaRuolo($this, $promosso, Role::AMMINISTRATORE);
    expect(pnuDi($promosso))->toBeFalse();

    $persona = pnuPersona(Role::UTENTE, null);
    $persona->assignRole(Role::AMMINISTRATORE->value);
    $persona->notificationPreferences()->where('type', NotificationType::NEW_USER->value)->update(['enabled' => false]);
    $persona->syncRoles(Role::UTENTE->value);
    $persona->syncRoles(Role::AMMINISTRATORE->value);

    expect(pnuDi($persona))->toBeFalse()
        ->and($persona->notificationPreferences()->where('type', NotificationType::NEW_USER->value)->count())->toBe(1);
});

test('la scheda di un amministratore che l\'ha spenta, salvata senza cambiare ruolo, non la riaccende', function () {
    $admin = pnuPersona(Role::AMMINISTRATORE, false);

    pnuCambiaRuolo($this, $admin, Role::AMMINISTRATORE);

    expect(pnuDi($admin))->toBeFalse();
});

test('registrazione dal sito con «amministratore» come ruolo dei nuovi iscritti: il nuovo ha la preferenza accesa', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->default_user_role = Role::AMMINISTRATORE->value;
    $impostazioni->save();

    pnuRegistra($this);

    expect(pnuDi(User::where('email', 'nuovo@example.com')->firstOrFail()))->toBeTrue();
});

// ─── Decisione 884 (2): la voce è solo degli amministratori ───────────────────────────────────────────

/** Le voci della pagina «Notifiche» di una persona, per tipo => accesa. */
function pnuPagina($test, User $chi, string $area): array
{
    $voci = $test->actingAs($chi)->get(route("{$area}.settings.notifications.index"))->assertOk()->viewData('page')['props']['preferences'];

    return collect($voci)->pluck('enabled', 'type')->map(fn ($v) => (bool) $v)->all();
}

/** Chi ha il permesso «vede gli utenti» senza essere amministratore: il collaboratore, o un ruolo su misura. */
function pnuNonAmministratore(string $chi, ?bool $accesa = null): User
{
    if ($chi === 'collaboratore') {
        return pnuPersona(Role::COLLABORATORE, $accesa);
    }

    $ruolo = RuoloDelDatabase::create(['name' => 'segreteria', 'guard_name' => 'web', 'description' => 'Segreteria']);
    $ruolo->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_USERS->value]);
    $persona = User::factory()->create(['email_verified_at' => now()]);
    $persona->assignRole($ruolo);
    if ($accesa !== null) {
        $persona->notificationPreferences()->create(['type' => NotificationType::NEW_USER->value, 'enabled' => $accesa]);
    }

    return $persona;
}

test('la pagina «Notifiche» di un amministratore nuovo mostra la voce, accesa', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::AMMINISTRATORE->value);

    expect(pnuPagina($this, $admin, 'admin'))->toHaveKey(NotificationType::NEW_USER->value, true);
});

test('la pagina «Notifiche» di chi non è amministratore non mostra la voce, anche con il permesso di vedere gli utenti', function (string $chi) {
    $persona = pnuNonAmministratore($chi);
    expect($persona->can(Permission::VIEW_USERS->value))->toBeTrue();

    $voci = pnuPagina($this, $persona, 'admin');

    expect($voci)->not->toHaveKey(NotificationType::NEW_USER->value)
        // La pagina c'è e le altre voci restano.
        ->and($voci)->toHaveKey(NotificationType::TICKET_ASSIGNED->value)
        ->and(pnuPagina($this, $persona, 'user'))->not->toHaveKey(NotificationType::NEW_USER->value);
})->with(['collaboratore', 'ruolo su misura']);

test('il salvataggio non accetta la voce da chi non è amministratore, e salva le altre', function (string $area) {
    $persona = pnuNonAmministratore('collaboratore');

    $this->actingAs($persona)->put(route("{$area}.settings.notifications.update"), ['preferences' => [
        ['type' => NotificationType::NEW_USER->value, 'enabled' => true],
        ['type' => NotificationType::NEW_TICKET->value, 'enabled' => true],
    ]])->assertSessionHasNoErrors()->assertSessionHas('message.type', 'success');

    expect(pnuDi($persona))->toBeNull()
        ->and((bool) $persona->notificationPreferences()->where('type', NotificationType::NEW_TICKET->value)->value('enabled'))->toBeTrue();
})->with(['admin', 'user']);

test('una riga che chi non è amministratore ha già non si riscrive, nemmeno mandando solo quella voce', function () {
    $persona = pnuNonAmministratore('ruolo su misura', false);

    $this->actingAs($persona)->put(route('admin.settings.notifications.update'), ['preferences' => [
        ['type' => NotificationType::NEW_USER->value, 'enabled' => true],
    ]])->assertSessionHasNoErrors()->assertSessionHas('message.type', 'success');

    expect(pnuDi($persona))->toBeFalse();
});
