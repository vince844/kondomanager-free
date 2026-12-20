<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il portale di un account senza anagrafica (decisione 134.4)
 *
 * Le pagine del portale leggono i palazzi dall'anagrafica collegata all'account. Un account con il
 * ruolo di condòmino o di fornitore (o un ruolo su misura senza il pannello) e senza anagrafica — il
 * modulo degli utenti lo permette — trovava la dashboard, gli elenchi di segnalazioni, comunicazioni,
 * documenti e agenda in errore 500: dalla dashboard, la prima pagina dopo l'accesso, voleva dire non
 * entrare affatto.
 *
 * Ora il portale lo manda alla pagina dove completa i suoi dati, la stessa dove lo porta già
 * l'accesso (`RedirectHelper::userHomeRoute`), e la pagina dice perché. Chi ha il pannello e non ha
 * un'anagrafica trovava la dashboard e gli elenchi del portale nello stesso errore: va alla dashboard
 * del pannello, la sua casa, senza avvisi. Chi ha il pannello e un'anagrafica apre il portale come
 * prima.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role as RuoloSpatie;

require_once __DIR__ . '/../../Support/elenchiDelPortale.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $this->condominio = Condominio::factory()->create(['nome' => "Condominio L'Aurora"]);
    $altro = User::factory()->create();
    $this->segnalazione = Segnalazione::create([
        'subject' => 'Cancello rotto', 'description' => 'x', 'priority' => 'alta', 'stato' => 'aperta',
        'condominio_id' => $this->condominio->id, 'created_by' => $altro->id, 'is_private' => false,
        'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true,
    ]);
    $this->comunicazione = Comunicazione::create([
        'subject' => 'Turni', 'description' => 'x', 'priority' => 'media', 'created_by' => $altro->id,
        'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => false,
    ]);
    $this->comunicazione->condomini()->attach($this->condominio->id);
    $this->categoria = CategoriaDocumento::create(['name' => 'Verbali', 'description' => 'x']);
});

function senzaAnagraficaUtente(string $ruolo): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole($ruolo);

    return $user->fresh();
}

/** Le pagine del portale che chi ha un'anagrafica apre, con i loro parametri. */
function senzaAnagraficaPagine(): array
{
    return [
        'user.dashboard'                 => [],
        'user.segnalazioni.index'        => [],
        'user.segnalazioni.create'       => [],
        'user.segnalazioni.show'         => [test()->segnalazione],
        'user.comunicazioni.index'       => [],
        'user.comunicazioni.create'      => [],
        'user.comunicazioni.show'        => [test()->comunicazione],
        'user.categorie-documenti.index' => [],
        'user.categorie-documenti.show'  => [test()->categoria],
        'user.documenti.create'          => [],
        'user.eventi.index'              => [],
        'user.eventi.create'             => [],
    ];
}

test('decisione 134 — il portale di un condòmino o di un fornitore senza anagrafica non risponde con un errore: lo manda a completare i suoi dati, e la pagina dice perché', function () {
    RuoloSpatie::findOrCreate('Solo consultazione', 'web')->syncPermissions([
        Permission::VIEW_SEGNALAZIONI->value, Permission::VIEW_COMUNICAZIONI->value, Permission::VIEW_ARCHIVE_DOCUMENTS->value,
    ]);
    $frase = __('anagrafiche.account_without_anagrafica');

    foreach ([Role::UTENTE->value, Role::FORNITORE->value, 'Solo consultazione'] as $ruolo) {
        $user = senzaAnagraficaUtente($ruolo);

        foreach (senzaAnagraficaPagine() as $rotta => $parametri) {
            $this->actingAs($user)->get(route($rotta, $parametri))
                ->assertRedirect(route('user.anagrafiche.create'))
                ->assertSessionHas('message', ['type' => 'warning', 'message' => $frase]);
        }

        // La pagina dove arriva si apre (nessun giro di rimandi) e riceve la frase.
        $this->actingAs($user)->get(route('user.dashboard'));
        $pagina = $this->actingAs($user)->get(route('user.anagrafiche.create'))->assertOk();
        // «Benvenuto» di F prende il posto del modulo di prima, allo stesso indirizzo (1.13.0-beta.5, tappa 11; decisioni 986 e 987).
        expect($pagina->viewData('page')['component'])->toBe('portale/Benvenuto')
            ->and($pagina->viewData('page')['props']['flash']['message'] ?? null)->toBe(['type' => 'warning', 'message' => $frase]);
    }
});

test('decisione 134 — senza anagrafica nessun invio dal portale va in porto: la segnalazione non si crea, e la risposta è la stessa pagina', function () {
    $user = senzaAnagraficaUtente(Role::UTENTE->value);

    mandaDalPortale($user, [
        'subject' => 'Perdita in cantina', 'description' => 'x', 'priority' => 'alta', 'stato' => 'aperta',
        'condominio_id' => $this->condominio->id, 'is_private' => false,
    ])->assertRedirect(route('user.anagrafiche.create'));

    expect(Segnalazione::where('subject', 'Perdita in cantina')->exists())->toBeFalse();
});

test('decisione 134 — senza anagrafica restano aperte la pagina dei propri dati e le preferenze delle notifiche', function () {
    $user = senzaAnagraficaUtente(Role::UTENTE->value);

    $this->actingAs($user)->get(route('user.anagrafiche.create'))->assertOk();
    // Dalla tappa 11 della 1.13.0-beta.5 il condòmino trova le preferenze in «Avvisi per email» del suo profilo (punto 32 del giro): la pagina dello
    // studio lo rimanda lì, e la pagina del profilo si apre anche senza anagrafica, come le impostazioni.
    $this->actingAs($user)->get(route('user.settings.notifications.index'))->assertRedirect(route('user.profilo.avvisi'));
    $this->actingAs($user)->get(route('user.profilo.avvisi'))->assertOk();
});

test('decisione 134 — completati i dati, il portale si apre', function () {
    $user = senzaAnagraficaUtente(Role::UTENTE->value);

    $this->actingAs($user)->post(route('user.anagrafiche.store'), [
        'nome' => "Mario D'Angelo", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'DNGMRA80A01H501U',
    ]);
    expect($user->fresh()->anagrafica)->not->toBeNull();

    // Le pagine del portale si aprono. La Casa no, finché lo studio non lo collega a un condominio: chi si è registrato da solo torna su «Benvenuto»
    // con il giorno del salvataggio (1.13.0-beta.5, tappa 11; decisione 987, il `CheckHasAnagrafica` di F).
    $this->actingAs($user->fresh())->get(route('user.dashboard'))->assertRedirect(route('user.anagrafiche.create'));
    $this->actingAs($user->fresh())->get(route('user.segnalazioni.index'))->assertOk();
});

test('decisione 134 — chi ha un\'anagrafica apre il portale come prima', function () {
    $user = senzaAnagraficaUtente(Role::UTENTE->value);
    Anagrafica::factory()->create(['user_id' => $user->id])->condomini()->attach($this->condominio->id);
    $user = $user->fresh();

    foreach (['user.dashboard', 'user.segnalazioni.index', 'user.comunicazioni.index', 'user.categorie-documenti.index', 'user.eventi.index'] as $rotta) {
        $this->actingAs($user)->get(route($rotta))->assertOk();
    }
    $this->actingAs($user)->get(route('user.segnalazioni.show', $this->segnalazione))->assertOk();
});

test('chi ha il pannello e non ha un\'anagrafica non trova il portale in errore: va alla dashboard del pannello, senza avviso', function () {
    // Prima lo lasciava passare, e la dashboard e gli elenchi del portale rispondevano 500. Non va a completare i dati: la sua casa
    // è il pannello, che non chiede un'anagrafica. La frase «usa il pannello», che compariva dove si era già, è tolta
    // (decisione 838 (6), che cambia la 134.4).
    RuoloSpatie::findOrCreate('Segreteria', 'web')->syncPermissions([
        Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_SEGNALAZIONI->value, Permission::VIEW_COMUNICAZIONI->value,
    ]);

    foreach ([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value, 'Segreteria'] as $ruolo) {
        $user = senzaAnagraficaUtente($ruolo);

        foreach (senzaAnagraficaPagine() as $rotta => $parametri) {
            $this->actingAs($user)->get(route($rotta, $parametri))
                ->assertRedirect(route('admin.dashboard'))
                ->assertSessionMissing('message');
        }

        $this->actingAs($user)->get(route('user.dashboard'));
        $pagina = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();
        expect($pagina->viewData('page')['component'])->toBe('dashboard/Dashboard')
            ->and($pagina->viewData('page')['props']['flash']['message'] ?? null)->toBeNull();
    }
});

test('decisione 134 — chi ha il pannello e un\'anagrafica apre il portale come prima', function () {
    $user = senzaAnagraficaUtente(Role::COLLABORATORE->value);
    Anagrafica::factory()->create(['user_id' => $user->id])->condomini()->attach($this->condominio->id);
    $user = $user->fresh();

    foreach (['user.dashboard', 'user.segnalazioni.index', 'user.comunicazioni.index', 'user.categorie-documenti.index', 'user.eventi.index'] as $rotta) {
        $this->actingAs($user)->get(route($rotta))->assertOk();
    }
    $this->actingAs($user)->get(route('user.segnalazioni.show', $this->segnalazione))->assertOk();
    $this->actingAs($user)->get(route('user.comunicazioni.show', $this->comunicazione))->assertOk();
});

test('la frase sulla pagina dei propri dati esiste in ogni lingua; quella «usa il pannello» non c\'è più', function () {
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        expect(trans('anagrafiche.account_without_anagrafica', [], $lingua))
            ->not->toBe('anagrafiche.account_without_anagrafica', "{$lingua}: manca account_without_anagrafica")
            ->and(trans('anagrafiche.panel_without_anagrafica', [], $lingua))->toBe('anagrafiche.panel_without_anagrafica');
    }
});
