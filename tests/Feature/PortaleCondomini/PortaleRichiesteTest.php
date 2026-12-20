<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Le richieste dal profilo del portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480)
 *
 * Il condòmino non elimina il suo account da solo: lo chiede, con la sua password, e lo studio decide. Allo stesso modo chiede una correzione dei dati.
 * - Una sola richiesta in attesa per persona e tipo; finché lo studio non decide la vede con il giorno e la può annullare (solo la propria).
 * - Nasce il compito in «Da fare», che legge solo chi decide (eliminazione: «Elimina utenti»; correzione: «Modifica anagrafiche»), mai un condòmino;
 *   parte l'email di sistema a chi decide, non sospeso, fuori dalle preferenze e anche a portale spento.
 * - L'eliminazione si fa dall'elenco utenti (`utenti.destroy`), che chiude la richiesta e manda l'email alla persona all'indirizzo della richiesta;
 *   «Non serve» con il motivo risponde senza eliminare, con l'email; «Fatto» non c'è. La correzione: «Fatto» o «Non serve», senza email alla persona.
 * - `profile.destroy` del condòmino è la stessa richiesta: una DELETE a mano non elimina. Lo studio elimina il suo account come prima (Q1).
 * - Le richieste sono solo dei condòmini (decisione 1483): chi ha il pannello riceve 403 sulle quattro rotte, e il suo profilo del portale non ha i
 *   due pulsanti.
 * - Quando l'account si elimina, la correzione ancora aperta si chiude «annullata», con il suo compito, senza email.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Portale\RichiestaDalPortale;
use App\Models\User;
use App\Notifications\Portale\DecisioneSullaRichiestaNotification;
use App\Notifications\Portale\RichiestaDalPortaleNotification;
use App\Services\Gestionale\Inbox\CompitoDaModerare;
use App\Services\Gestionale\Inbox\CompitoDellaRichiestaDelPortale;
use App\Services\Gestionale\Inbox\CompitoDellaSegnalazione;
use App\Services\Gestionale\RispostePromemoria;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->altro = Condominio::factory()->create(['nome' => 'Condominio Vicino']);
    $this->admin = User::factory()->create(['name' => 'Studio Admin', 'email' => 'admin@example.com', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->sospeso = User::factory()->create(['email' => 'sospeso@example.com', 'email_verified_at' => now(), 'suspended_at' => now()]);
    $this->sospeso->assignRole(Role::AMMINISTRATORE->value);
    // La collaboratrice modifica le anagrafiche ma non elimina gli utenti.
    $this->paola = User::factory()->create(['name' => 'Paola Studio', 'email' => 'paola@example.com', 'email_verified_at' => now()]);
    $this->paola->assignRole(Role::COLLABORATORE->value);
    $this->cecilia = prqCondomina('cecilia@example.com', 'Cecilia Angeli', [$this->roma->id]);
    $this->vicino = prqCondomina('vicino@example.com', 'Luigi Verdi', [$this->roma->id]);
});

function prqCondomina(string $email, string $nome, array $palazzi): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => 'anagrafica.' . $email])->condomini()->attach($palazzi);

    return $user->fresh();
}

function prqCompitiCheVede(User $chi): array
{
    return CompitoDellaSegnalazione::soloQuelliCheVede(Evento::query(), CompitoDellaSegnalazione::chiVede($chi), CompitoDaModerare::chiVede($chi))
        ->whereIn('tipo', [EventoTipo::RICHIESTA_ELIMINAZIONE_ACCOUNT->value, EventoTipo::RICHIESTA_CORREZIONE_DATI->value])
        ->orderBy('id')->pluck('id')->all();
}

function prqChiedeDiEliminare($test, User $chi, string $password = 'password')
{
    return $test->actingAs($chi)->from(route('user.profilo'))->post(route('user.profilo.eliminazione.store'), ['password' => $password]);
}

// ─── L'eliminazione ─────────────────────────────────────────────────────────────────────────────────────────────

test('con la password sbagliata la richiesta non nasce; con quella giusta nasce in attesa, con il compito e l\'email a chi elimina gli utenti', function () {
    prqChiedeDiEliminare($this, $this->cecilia, 'sbagliata')->assertSessionHasErrors('password')->assertRedirect(route('user.profilo'));
    expect(RichiestaDalPortale::count())->toBe(0);

    prqChiedeDiEliminare($this, $this->cecilia)->assertSessionHasNoErrors()->assertRedirect(route('user.profilo'));

    $r = RichiestaDalPortale::sole();
    $compito = Evento::findOrFail($r->evento_id);
    expect($r->only(['tipo', 'stato', 'user_id', 'anagrafica_id', 'nome_persona', 'email_persona', 'attesa_chiave']))->toBe([
        'tipo' => 'eliminazione', 'stato' => 'in_attesa', 'user_id' => $this->cecilia->id, 'anagrafica_id' => $this->cecilia->anagrafica->id,
        'nome_persona' => 'Cecilia Angeli', 'email_persona' => 'cecilia@example.com', 'attesa_chiave' => $this->cecilia->id . ':eliminazione',
    ])
        ->and($compito->tipo)->toBe(EventoTipo::RICHIESTA_ELIMINAZIONE_ACCOUNT)
        ->and($compito->title)->toBe('Richiesta di eliminare un account')
        ->and($compito->title)->not->toContain('Cecilia')
        ->and($compito->description)->toContain('Cecilia Angeli (cecilia@example.com)')
        ->and($compito->visibility)->toBe('hidden')
        ->and($compito->meta['action_url'])->toBe(route('utenti.index', ['name' => 'Cecilia Angeli'], false))
        ->and($compito->condomini()->pluck('condomini.id')->all())->toBe([$this->roma->id])
        ->and($compito->eventable_type)->toBe($r->getMorphClass())
        ->and($compito->eventable_id)->toBe($r->id);

    // L'email di sistema: a chi elimina gli utenti, non sospeso; non a chi non lo può fare, non a chi chiede.
    Notification::assertSentTo($this->admin, RichiestaDalPortaleNotification::class);
    Notification::assertNotSentTo($this->sospeso, RichiestaDalPortaleNotification::class);
    Notification::assertNotSentTo($this->paola, RichiestaDalPortaleNotification::class);
    Notification::assertNotSentTo($this->cecilia, RichiestaDalPortaleNotification::class);
    $mail = (new RichiestaDalPortaleNotification($r))->toMail($this->admin);
    expect($mail->subject)->toBe('Richiesta di eliminare un account: Cecilia Angeli')
        ->and(implode(' ', $mail->introLines))->toContain('Cecilia Angeli (cecilia@example.com) ha chiesto il ' . now()->setTimezone('Europe/Rome')->format('d/m/Y'))
        ->and(json_encode($mail->toArray()))->not->toContain('password');

    // Il profilo la mostra, con il giorno e «Annulla».
    $p = $this->actingAs($this->cecilia)->get(route('user.profilo'))->viewData('page')['props']['eliminazione'];
    expect($p)->toBe(['manda_url' => route('user.profilo.eliminazione.store'), 'chiesta_il' => \App\Helpers\DateHelper::oggiUtente(),
        'annulla_url' => route('user.profilo.eliminazione.destroy')]);
});

test('una sola richiesta in attesa: la seconda è rifiutata sotto la password, e la tabella non ne ha due', function () {
    prqChiedeDiEliminare($this, $this->cecilia)->assertSessionHasNoErrors();
    prqChiedeDiEliminare($this, $this->cecilia)->assertSessionHasErrors(['password' => "Hai già chiesto di eliminare l'account: lo studio ti risponde per email."]);

    expect(RichiestaDalPortale::count())->toBe(1)->and(Evento::where('tipo', EventoTipo::RICHIESTA_ELIMINAZIONE_ACCOUNT->value)->count())->toBe(1);
    // L'indice unico ferma anche il secondo di due clic che arrivassero insieme.
    expect(fn () => RichiestaDalPortale::create(['tipo' => 'eliminazione', 'stato' => 'in_attesa', 'user_id' => $this->cecilia->id,
        'nome_persona' => 'x', 'email_persona' => 'x@example.com', 'attesa_chiave' => $this->cecilia->id . ':eliminazione']))
        ->toThrow(\Illuminate\Database\QueryException::class);
});

test('«Annulla» chiude la propria richiesta in attesa e il compito; una seconda volta, o di un altro, è un 404; poi se ne può fare una nuova', function () {
    prqChiedeDiEliminare($this, $this->cecilia);
    $r = RichiestaDalPortale::sole();

    $this->actingAs($this->vicino)->delete(route('user.profilo.eliminazione.destroy'))->assertNotFound();
    expect($r->fresh()->stato)->toBe('in_attesa');

    $this->actingAs($this->cecilia)->delete(route('user.profilo.eliminazione.destroy'))->assertRedirect(route('user.profilo'));
    expect($r->fresh()->only(['stato', 'attesa_chiave', 'deciso_da']))->toBe(['stato' => 'annullata', 'attesa_chiave' => null, 'deciso_da' => null])
        ->and(Evento::find($r->evento_id)->is_completed)->toBeTrue()
        ->and($this->actingAs($this->cecilia)->get(route('user.profilo'))->viewData('page')['props']['eliminazione']['chiesta_il'])->toBeNull();

    $this->actingAs($this->cecilia)->delete(route('user.profilo.eliminazione.destroy'))->assertNotFound();
    prqChiedeDiEliminare($this, $this->cecilia)->assertSessionHasNoErrors();
    expect(RichiestaDalPortale::where('stato', 'in_attesa')->count())->toBe(1);
});

test('il compito lo legge e lo chiude solo chi elimina gli utenti: non la collaboratrice, mai un condòmino', function () {
    prqChiedeDiEliminare($this, $this->cecilia);
    $compito = Evento::findOrFail(RichiestaDalPortale::sole()->evento_id);

    expect(prqCompitiCheVede($this->admin))->toBe([$compito->id])
        ->and(prqCompitiCheVede($this->paola))->toBe([])
        ->and(prqCompitiCheVede($this->cecilia))->toBe([]);

    // La collaboratrice non risponde (non lo vede: 404), il condòmino neanche (non chiude i compiti).
    $this->actingAs($this->paola)->post(route('admin.inbox.risposta', $compito), ['tipo' => RispostePromemoria::NON_SERVE, 'motivo' => 'Non lo so'])
        ->assertNotFound();
    $this->actingAs($this->cecilia)->post(route('admin.inbox.risposta', $compito), ['tipo' => RispostePromemoria::NON_SERVE, 'motivo' => 'Ci ripenso'])
        ->assertForbidden();
    // E dalla pagina di modifica dell'agenda non se ne legge la descrizione.
    $this->actingAs($this->paola)->get(route('admin.eventi.edit', $compito))->assertForbidden();
    expect(Evento::find($compito->id)->is_completed)->toBeFalse();
});

test('«Elimina» dall\'elenco utenti chiude la richiesta, scrive l\'atto e manda l\'email alla persona, all\'indirizzo della richiesta', function () {
    prqChiedeDiEliminare($this, $this->cecilia);
    $r = RichiestaDalPortale::sole();

    $this->actingAs($this->admin)->delete(route('utenti.destroy', $this->cecilia))->assertRedirect();

    expect(User::find($this->cecilia->id))->toBeNull()
        ->and($r->fresh()->only(['stato', 'user_id', 'deciso_da', 'attesa_chiave', 'nome_persona', 'email_persona']))->toBe([
            'stato' => 'eliminata', 'user_id' => null, 'deciso_da' => $this->admin->id, 'attesa_chiave' => null,
            'nome_persona' => 'Cecilia Angeli', 'email_persona' => 'cecilia@example.com',
        ])
        ->and($r->fresh()->deciso_il)->not->toBeNull()
        ->and(Evento::find($r->evento_id)->is_completed)->toBeTrue()
        ->and(\App\Models\RegistroModifica::query()->where('azione', 'atto_utenza')->where('riepilogo', 'Utente eliminato')->exists())->toBeTrue();

    Notification::assertSentOnDemand(DecisioneSullaRichiestaNotification::class,
        fn ($notifica, $canali, $chi) => $chi->routes['mail'] === 'cecilia@example.com' && $notifica->richiesta->stato === 'eliminata');
    $mail = (new DecisioneSullaRichiestaNotification($r->fresh()))->toMail(new AnonymousNotifiable);
    expect($mail->subject)->toBe('Il tuo account è stato eliminato');
});

test('l\'eliminazione di un account senza richiesta resta quella di sempre, senza email alla persona', function () {
    $this->actingAs($this->admin)->delete(route('utenti.destroy', $this->vicino))->assertRedirect();

    expect(User::find($this->vicino->id))->toBeNull();
    Notification::assertSentOnDemandTimes(DecisioneSullaRichiestaNotification::class, 0);
});

test('«Non serve» con il motivo risponde senza eliminare: la richiesta è chiusa e la persona riceve il motivo', function () {
    prqChiedeDiEliminare($this, $this->cecilia);
    $r = RichiestaDalPortale::sole();

    $this->actingAs($this->admin)->post(route('admin.inbox.risposta', $r->evento_id), ['tipo' => RispostePromemoria::NON_SERVE, 'motivo' => 'Hai una rata aperta: ne parliamo'])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(User::find($this->cecilia->id))->not->toBeNull()
        ->and($r->fresh()->only(['stato', 'motivo_risposta', 'deciso_da', 'attesa_chiave']))->toBe([
            'stato' => 'risposta', 'motivo_risposta' => 'Hai una rata aperta: ne parliamo', 'deciso_da' => $this->admin->id, 'attesa_chiave' => null,
        ])
        ->and(Evento::find($r->evento_id)->is_completed)->toBeTrue();
    Notification::assertSentOnDemand(DecisioneSullaRichiestaNotification::class, fn ($n, $c, $chi) => $chi->routes['mail'] === 'cecilia@example.com');
    $mail = (new DecisioneSullaRichiestaNotification($r->fresh()))->toMail(new AnonymousNotifiable);
    expect($mail->subject)->toBe('La tua richiesta di eliminare l\'account')
        ->and(implode(' ', $mail->introLines))->toContain('«Hai una rata aperta: ne parliamo»');
});

test('«Fatto» e «Completa» sul compito dell\'eliminazione si rifiutano con la frase, e il menu lo dice', function () {
    prqChiedeDiEliminare($this, $this->cecilia);
    $compito = Evento::findOrFail(RichiestaDalPortale::sole()->evento_id);

    $this->actingAs($this->admin)->post(route('admin.inbox.risposta', $compito), ['tipo' => RispostePromemoria::FATTO])->assertSessionHasErrors('tipo');
    $this->actingAs($this->admin)->patch(route('admin.inbox.complete', $compito))->assertSessionHasErrors('tipo');

    expect($compito->fresh()->is_completed)->toBeFalse()
        ->and(RichiestaDalPortale::sole()->stato)->toBe('in_attesa')
        ->and(RispostePromemoria::perLeRighe([$compito->fresh()])[$compito->id]['fatto_spento'])->toBe(CompitoDellaRichiestaDelPortale::FATTO_SPENTO);
});

test('per il condòmino «Elimina l\'account» dello studio (`profile.destroy`) è la stessa richiesta: una DELETE a mano non elimina', function () {
    $this->actingAs($this->cecilia)->delete(route('profile.destroy'), ['password' => 'sbagliata'])->assertSessionHasErrors('password');
    expect(RichiestaDalPortale::count())->toBe(0);

    $this->actingAs($this->cecilia)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('user.profilo'));

    expect(User::find($this->cecilia->id))->not->toBeNull()
        ->and(RichiestaDalPortale::sole()->only(['tipo', 'stato', 'user_id']))->toBe(['tipo' => 'eliminazione', 'stato' => 'in_attesa', 'user_id' => $this->cecilia->id]);
    $this->assertAuthenticatedAs($this->cecilia);
});

test('chi ha il pannello elimina il suo account come prima (domanda Q1: «non ora»)', function () {
    $this->actingAs($this->paola)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    expect(User::find($this->paola->id))->toBeNull()->and(RichiestaDalPortale::count())->toBe(0);
});

test('a portale spento la richiesta nasce, il compito c\'è e l\'email allo studio parte; le pagine del profilo si aprono', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->save();

    foreach (['user.profilo', 'user.profilo.accesso', 'user.profilo.avvisi'] as $rotta) {
        $this->actingAs($this->cecilia)->get(route($rotta))->assertOk();
    }
    prqChiedeDiEliminare($this, $this->cecilia)->assertSessionHasNoErrors();

    expect(RichiestaDalPortale::sole()->stato)->toBe('in_attesa')->and(RichiestaDalPortale::sole()->evento_id)->not->toBeNull();
    Notification::assertSentTo($this->admin, RichiestaDalPortaleNotification::class);

    // E la risposta dello studio arriva alla persona anche a portale spento.
    $this->actingAs($this->admin)->post(route('admin.inbox.risposta', RichiestaDalPortale::sole()->evento_id),
        ['tipo' => RispostePromemoria::NON_SERVE, 'motivo' => 'Ne parliamo in assemblea']);
    Notification::assertSentOnDemand(DecisioneSullaRichiestaNotification::class);
});

// ─── La correzione ──────────────────────────────────────────────────────────────────────────────────────────────

test('la correzione segue le regole della finestra: almeno un campo, uno dei sei, un palazzo suo, un dato nuovo o una nota', function () {
    $manda = fn (array $dati) => $this->actingAs($this->cecilia)->from(route('user.profilo'))->post(route('user.profilo.correzione.store'), $dati);

    $manda([])->assertSessionHasErrors('campi');
    $manda(['campi' => []])->assertSessionHasErrors('campi');
    $manda(['campi' => ['codice_fiscale'], 'nota' => 'Il mio codice fiscale è cambiato'])->assertSessionHasErrors('campi.0');
    $manda(['campi' => ['convocazioni'], 'condominio_id' => $this->altro->id, 'nuova_pec' => 'nuova@pec.example.com'])->assertSessionHasErrors('condominio_id');
    $manda(['campi' => ['rate'], 'nuova_email_rate' => 'non-una-email'])->assertSessionHasErrors('nuova_email_rate');
    $manda(['campi' => ['telefono'], 'nuovo_telefono' => str_repeat('3', 41)])->assertSessionHasErrors('nuovo_telefono');
    $manda(['campi' => ['altro'], 'nota' => 'boh'])->assertSessionHasErrors('nota');
    expect(RichiestaDalPortale::count())->toBe(0);
});

test('la correzione nasce con il compito per chi modifica le anagrafiche, i dati nuovi nella descrizione e la riga aperta nel profilo', function () {
    $this->actingAs($this->cecilia)->post(route('user.profilo.correzione.store'), [
        'campi' => ['convocazioni', 'telefono', 'convocazioni'], 'condominio_id' => $this->roma->id,
        'nuova_pec' => ' cecilia@pec.example.com ', 'nuovo_telefono' => '+39 333 1234567', 'nota' => 'Dal mese prossimo',
    ])->assertSessionHasNoErrors()->assertRedirect(route('user.profilo'));

    $r = RichiestaDalPortale::sole();
    $compito = Evento::findOrFail($r->evento_id);
    expect($r->tipo)->toBe('correzione')
        ->and($r->condominio_id)->toBe($this->roma->id)
        ->and($r->dati)->toBe(['campi' => ['convocazioni', 'telefono'], 'nuova_pec' => 'cecilia@pec.example.com', 'nuova_email_rate' => null,
            'nuovo_telefono' => '+39 333 1234567', 'nota' => 'Dal mese prossimo'])
        ->and($compito->tipo)->toBe(EventoTipo::RICHIESTA_CORREZIONE_DATI)
        ->and($compito->description)->toContain('PEC o recapito convocazioni, Telefono o cellulare')
        ->and($compito->description)->toContain('Convocazioni: cecilia@pec.example.com · Telefono: +39 333 1234567 · Dal mese prossimo')
        ->and($compito->meta['action_url'])->toBe(route('admin.anagrafiche.edit', $this->cecilia->anagrafica->id, false))
        ->and(prqCompitiCheVede($this->paola))->toBe([$compito->id])
        ->and(prqCompitiCheVede($this->admin))->toBe([$compito->id])
        ->and(prqCompitiCheVede($this->vicino))->toBe([]);
    Notification::assertSentTo([$this->admin, $this->paola], RichiestaDalPortaleNotification::class);
    Notification::assertNotSentTo($this->sospeso, RichiestaDalPortaleNotification::class);

    expect($this->actingAs($this->cecilia)->get(route('user.profilo'))->viewData('page')['props']['correzione'])->toBe([
        'manda_url' => route('user.profilo.correzione.store'),
        'aperta' => ['chiesta_il' => \App\Helpers\DateHelper::oggiUtente(), 'campi' => ['convocazioni', 'telefono'], 'palazzo' => 'Condominio Via Roma 12',
            'riepilogo' => 'Convocazioni: cecilia@pec.example.com · Telefono: +39 333 1234567 · Dal mese prossimo', 'annulla_url' => route('user.profilo.correzione.destroy')],
        'simulazione' => false,
    ]);
    // Il vicino non vede niente della richiesta di Cecilia.
    expect(json_encode($this->actingAs($this->vicino)->get(route('user.profilo'))->viewData('page')['props']))->not->toContain('cecilia@pec.example.com');

    // Una sola aperta: la seconda va sotto «richiesta».
    $this->actingAs($this->cecilia)->post(route('user.profilo.correzione.store'), ['campi' => ['altro'], 'nota' => 'Un\'altra cosa ancora'])
        ->assertSessionHasErrors('richiesta');
    expect(RichiestaDalPortale::count())->toBe(1);
});

test('«Fatto» sulla correzione la esegue senza email alla persona; «Annulla» la chiude prima', function () {
    $this->actingAs($this->cecilia)->post(route('user.profilo.correzione.store'), ['campi' => ['rate'], 'nuova_email_rate' => 'rate@example.com']);
    $r = RichiestaDalPortale::sole();

    $this->actingAs($this->paola)->post(route('admin.inbox.risposta', $r->evento_id), ['tipo' => RispostePromemoria::FATTO, 'nota' => 'Aggiornata'])
        ->assertSessionHasNoErrors();
    expect($r->fresh()->only(['stato', 'deciso_da', 'attesa_chiave']))->toBe(['stato' => 'eseguita', 'deciso_da' => $this->paola->id, 'attesa_chiave' => null])
        ->and($this->actingAs($this->cecilia)->get(route('user.profilo'))->viewData('page')['props']['correzione']['aperta'])->toBeNull();
    Notification::assertSentOnDemandTimes(DecisioneSullaRichiestaNotification::class, 0);

    // Una nuova, annullata dalla persona.
    $this->actingAs($this->cecilia)->post(route('user.profilo.correzione.store'), ['campi' => ['altro'], 'nota' => 'Il mio nome è scritto male']);
    $nuova = RichiestaDalPortale::where('stato', 'in_attesa')->sole();
    $this->actingAs($this->cecilia)->delete(route('user.profilo.correzione.destroy'))->assertRedirect(route('user.profilo'));
    expect($nuova->fresh()->stato)->toBe('annullata')->and(Evento::find($nuova->evento_id)->is_completed)->toBeTrue();
    $this->actingAs($this->cecilia)->delete(route('user.profilo.correzione.destroy'))->assertNotFound();
});

// ─── Solo per i condòmini (decisione 1483) ──────────────────────────────────────────────────────────────────────

test('chi ha il pannello non manda richieste dal portale: 403 sulle quattro rotte, nessuna riga, e il profilo del portale non ha i pulsanti', function () {
    foreach ([$this->paola, $this->admin] as $chi) {
        $this->actingAs($chi)->post(route('user.profilo.eliminazione.store'), ['password' => 'password'])->assertForbidden();
        $this->actingAs($chi)->delete(route('user.profilo.eliminazione.destroy'))->assertForbidden();
        $this->actingAs($chi)->post(route('user.profilo.correzione.store'), ['campi' => ['telefono'], 'nuovo_telefono' => '+39 347 5550199'])->assertForbidden();
        $this->actingAs($chi)->delete(route('user.profilo.correzione.destroy'))->assertForbidden();

        $p = $this->actingAs($chi)->get(route('user.profilo'))->assertOk()->viewData('page')['props'];
        expect($p['eliminazione'], $chi->email)->toBeNull()->and($p['correzione'], $chi->email)->toBeNull();
    }
    expect(RichiestaDalPortale::count())->toBe(0)
        ->and(Evento::whereIn('tipo', [EventoTipo::RICHIESTA_ELIMINAZIONE_ACCOUNT->value, EventoTipo::RICHIESTA_CORREZIONE_DATI->value])->count())->toBe(0);
    Notification::assertNothingSentTo([$this->admin, $this->paola]);

    // Il condòmino sì, e il suo profilo ha i due pulsanti.
    $p = $this->actingAs($this->cecilia)->get(route('user.profilo'))->viewData('page')['props'];
    expect($p['eliminazione']['manda_url'])->toBe(route('user.profilo.eliminazione.store'))
        ->and($p['correzione']['manda_url'])->toBe(route('user.profilo.correzione.store'));
    prqChiedeDiEliminare($this, $this->cecilia)->assertSessionHasNoErrors();
    expect(RichiestaDalPortale::count())->toBe(1);
});

// ─── L'account eliminato ────────────────────────────────────────────────────────────────────────────────────────

test('eliminato l\'account dall\'elenco utenti, la correzione ancora aperta si chiude con il suo compito, senza email alla persona', function () {
    $this->actingAs($this->cecilia)->post(route('user.profilo.correzione.store'), ['campi' => ['telefono'], 'nuovo_telefono' => '+39 347 5550199'])
        ->assertSessionHasNoErrors();
    $r = RichiestaDalPortale::sole();

    $this->flushSession();
    $this->actingAs($this->admin)->delete(route('utenti.destroy', $this->cecilia))->assertRedirect();

    expect(User::find($this->cecilia->id))->toBeNull()
        ->and($r->fresh()->only(['stato', 'user_id', 'deciso_da', 'attesa_chiave']))->toBe([
            'stato' => 'annullata', 'user_id' => null, 'deciso_da' => $this->admin->id, 'attesa_chiave' => null,
        ])
        ->and(Evento::find($r->evento_id)?->is_completed)->toBeTrue();
    Notification::assertSentOnDemandTimes(DecisioneSullaRichiestaNotification::class, 0);
});

test('con la correzione e l\'eliminazione in attesa, «Elimina» chiude tutte e due: l\'eliminazione decisa con l\'email, la correzione annullata', function () {
    $this->actingAs($this->cecilia)->post(route('user.profilo.correzione.store'), ['campi' => ['altro'], 'nota' => 'Il mio nome è scritto male']);
    prqChiedeDiEliminare($this, $this->cecilia)->assertSessionHasNoErrors();

    $this->flushSession();
    $this->actingAs($this->admin)->delete(route('utenti.destroy', $this->cecilia))->assertRedirect();

    expect(RichiestaDalPortale::orderBy('id')->get()->map->only(['tipo', 'stato'])->all())->toBe([
        ['tipo' => 'correzione', 'stato' => 'annullata'], ['tipo' => 'eliminazione', 'stato' => 'eliminata'],
    ])
        ->and(Evento::whereIn('id', RichiestaDalPortale::pluck('evento_id'))->where('is_completed', false)->count())->toBe(0);
    Notification::assertSentOnDemandTimes(DecisioneSullaRichiestaNotification::class, 1);
});
