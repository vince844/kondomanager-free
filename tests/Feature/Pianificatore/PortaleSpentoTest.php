<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il portale dei condòmini spento
 *
 * Con «Portale dei condòmini» spento (`GeneralSettings::$portale_condomini`) l'installazione lavora senza accessi da fuori:
 *
 * - **le comunicazioni** si scrivono e si salvano come bozze, anche quelle chieste «pubblicate» o programmate; non parte nessun
 *   avviso, né alla creazione né alla modifica né all'approvazione; quelle già pubblicate restano come sono;
 * - **gli inviti** non partono, e la risposta dice perché; **il reinvito** di un condòmino nemmeno (chi ha il pannello sì);
 * - **la registrazione** dei condòmini è chiusa, anche con «Abilita registrazione utenti» acceso.
 *
 * Le pagine del portale restano leggibili a chi ha già un account, come prima: dalla 1.13.0-beta.5 (tappa 12) la Casa con i suoi riquadri, i documenti,
 * le cartelle, l'agenda e il suo `.ics`; aprirle non manda niente.
 *
 * Accendere il portale non pubblica le bozze e non manda niente: si pubblicano una per una, con il percorso normale.
 * Le pagine leggono lo stato da `portale` (acceso, la riga che spiega, il collegamento all'interruttore).
 *
 * La catena: modulo del pannello, salvataggio, avviso ai destinatari, bacheca del portale.
 */

use App\Enums\VisibilityStatus;
use App\Events\Comunicazioni\NotifyUserOfApprovedComunicazione;
use App\Events\Comunicazioni\NotifyUserOfCreatedComunicazione;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Models\CategoriaDocumento;
use App\Models\Comunicazione;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\Invito;
use App\Models\User;
use App\Notifications\InviteUserNotification;
use App\Notifications\NewUserEmailNotification;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../ComunicazioniProgrammate/ProgrammateScenario.php';

const PSP_CLASSE = 'App\\Support\\PortaleCondomini';

beforeEach(function () {
    cprPrepara($this);
});

/** Accende o spegne il portale dei condòmini, come lo salva la pagina delle impostazioni. */
function pspPortale(bool $acceso): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = $acceso;
    $impostazioni->save();
}

/** I tre eventi da cui partono gli avvisi delle comunicazioni, finti: si contano senza farli partire. */
function pspFingiGliAvvisi(): void
{
    Event::fake([NotifyUserOfCreatedComunicazione::class, DestinatariDaAvvisare::class, NotifyUserOfApprovedComunicazione::class]);
}

function pspNessunAvviso(): void
{
    Event::assertNotDispatched(NotifyUserOfCreatedComunicazione::class);
    Event::assertNotDispatched(DestinatariDaAvvisare::class);
    Event::assertNotDispatched(NotifyUserOfApprovedComunicazione::class);
    Notification::assertNothingSent();
}

function pspMessaggio(): string
{
    return (string) (session('message')['message'] ?? '');
}

// ── Le comunicazioni ─────────────────────────────────────────────────────────────────────────────

it('a portale spento «Pubblica» salva una bozza, non avvisa nessuno e il messaggio dice perché', function () {
    pspPortale(false);
    pspFingiGliAvvisi();

    cprCrea($this, $this->admin, cprModulo([$this->aurora], ['is_published' => true]))
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.comunicazioni.index'));

    $riga = cprRiga(cprUltima());
    expect((bool) $riga->is_published)->toBeFalse()->and($riga->pubblicata_il)->toBeNull();
    pspNessunAvviso();
    expect(pspMessaggio())->toBe(constant(PSP_CLASSE.'::COMUNICAZIONE_IN_BOZZA'));
    // La catena: il condòmino non la trova in bacheca.
    expect(json_encode(cprProps($this->actingAs($this->mario)->get(route('user.comunicazioni.index')))))->not->toContain('Chiusura dell');
});

it('a portale spento una comunicazione programmata dal modulo resta bozza, senza ora di pubblicazione', function () {
    pspPortale(false);
    pspFingiGliAvvisi();

    cprCrea($this, $this->admin, cprModulo([$this->aurora], ['data_programmata' => '2026-11-20T09:00']))->assertSessionHasNoErrors();

    $riga = cprRiga(cprUltima());
    expect((bool) $riga->is_published)->toBeFalse()->and($riga->programmata_per)->toBeNull()->and($riga->programmata_da)->toBeNull();
    pspNessunAvviso();
    expect(pspMessaggio())->toBe(constant(PSP_CLASSE.'::COMUNICAZIONE_IN_BOZZA'));
});

it('a portale spento la modifica non toglie la bozza, non programma e non avvisa i destinatari nuovi', function () {
    pspPortale(false);
    pspFingiGliAvvisi();
    $c = ccmComunicazione([$this->aurora], $this->admin, ['is_published' => false, 'subject' => 'Lavori al portone']);

    cprModifica($this, $this->admin, $c, [
        'subject' => 'Lavori al portone', 'description' => 'Da lunedì.', 'priority' => 'media', 'can_comment' => true, 'is_featured' => false,
        'is_published' => true, 'condomini_ids' => [$this->aurora->id, $this->borea->id], 'data_programmata' => null,
    ])->assertSessionHasNoErrors();
    expect((bool) cprRiga($c)->is_published)->toBeFalse();

    cprModifica($this, $this->admin, $c, [
        'subject' => 'Lavori al portone', 'description' => 'Da lunedì.', 'priority' => 'media', 'can_comment' => true, 'is_featured' => false,
        'is_published' => false, 'condomini_ids' => [$this->aurora->id], 'data_programmata' => '2026-11-20T09:00',
    ])->assertSessionHasNoErrors();

    expect((bool) cprRiga($c)->is_published)->toBeFalse()->and(cprRiga($c)->programmata_per)->toBeNull();
    pspNessunAvviso();
    expect(pspMessaggio())->toBe(constant(PSP_CLASSE.'::COMUNICAZIONE_IN_BOZZA'));
});

it('a portale spento una comunicazione già pubblicata resta pubblicata e la modifica non avvisa nessuno', function () {
    pspPortale(false);
    pspFingiGliAvvisi();
    $c = ccmComunicazione([$this->aurora], $this->admin, ['subject' => 'Assemblea di dicembre']);

    cprModifica($this, $this->admin, $c, [
        'subject' => 'Assemblea di dicembre', 'description' => 'Il 12 alle 18.', 'priority' => 'media', 'can_comment' => true, 'is_featured' => false,
        'is_published' => true, 'condomini_ids' => [$this->aurora->id, $this->borea->id], 'avvisa_destinatari' => true,
    ])->assertSessionHasNoErrors();

    expect((bool) cprRiga($c)->is_published)->toBeTrue();
    pspNessunAvviso();
});

it('a portale spento l\'approvazione di una comunicazione di un condòmino la lascia in bozza e non avvisa nessuno', function () {
    pspPortale(false);
    pspFingiGliAvvisi();
    $c = ccmComunicazione([$this->aurora], $this->mario, ['is_published' => false, 'is_approved' => false, 'subject' => 'Perdita in cantina']);

    $this->actingAs($this->admin)->put(route('admin.comunicazioni.toggle-approval', $c))->assertRedirect();

    expect((bool) cprRiga($c)->is_approved)->toBeTrue()->and((bool) cprRiga($c)->is_published)->toBeFalse();
    pspNessunAvviso();
    expect(pspMessaggio())->toBe(constant(PSP_CLASSE.'::COMUNICAZIONE_APPROVATA_IN_BOZZA'));
});

it('le pagine del modulo ricevono lo stato del portale con la riga e il collegamento all\'interruttore', function () {
    pspPortale(false);
    $c = ccmComunicazione([$this->aurora], $this->admin, ['is_published' => false]);

    foreach ([route('admin.comunicazioni.create'), route('admin.comunicazioni.edit', $c)] as $url) {
        $portale = cprProps($this->actingAs($this->admin)->get($url))['portale'] ?? null;
        expect($portale)->toBe([
            'acceso' => false,
            'riga' => constant(PSP_CLASSE.'::COMUNICAZIONE_IN_BOZZA'),
            'url_interruttore' => route('impostazioni.generali'),
        ]);
    }

    pspPortale(true);
    expect(cprProps($this->actingAs($this->admin)->get(route('admin.comunicazioni.create')))['portale']['acceso'] ?? null)->toBeTrue();
});

it('accendere il portale non pubblica le bozze e non manda niente; dopo, «Pubblica» pubblica e avvisa', function () {
    pspPortale(false);
    cprCrea($this, $this->admin, cprModulo([$this->aurora], ['is_published' => true]))->assertSessionHasNoErrors();
    $bozza = cprUltima();

    pspPortale(true);

    expect((bool) cprRiga($bozza)->is_published)->toBeFalse();
    Notification::assertNothingSent();

    cprCrea($this, $this->admin, cprModulo([$this->aurora], ['is_published' => true, 'subject' => 'Pulizia scale']))->assertSessionHasNoErrors();
    expect((bool) cprRiga(cprUltima())->is_published)->toBeTrue()
        ->and(cprAvvisati(CPR_MAIL_NUOVA))->toContain($this->mario->id)
        ->and((bool) cprRiga($bozza)->is_published)->toBeFalse();
});

// ── Gli inviti e il reinvito ────────────────────────────────────────────────────────────────────────

it('a portale spento l\'invito non parte e la risposta dice perché', function () {
    pspPortale(false);

    $this->actingAs($this->admin)->post(route('inviti.store'), [
        'emails' => ['nuovo.condomino@esempio.invalid'], 'buildings' => [$this->aurora->codice_identificativo],
    ])->assertRedirect(route('inviti.index'));

    expect(Invito::count())->toBe(0);
    Notification::assertNothingSent();
    expect(pspMessaggio())->toBe(constant(PSP_CLASSE.'::INVITI_SPENTI'));

    foreach ([route('inviti.index'), route('inviti.create')] as $url) {
        expect(cprProps($this->actingAs($this->admin)->get($url))['portale']['acceso'] ?? null)->toBeFalse();
    }
});

it('a portale acceso l\'invito parte come prima', function () {
    $this->actingAs($this->admin)->post(route('inviti.store'), [
        'emails' => ['nuovo.condomino@esempio.invalid'], 'buildings' => [$this->aurora->codice_identificativo],
    ])->assertSessionHasNoErrors()->assertRedirect(route('inviti.index'));

    expect(Invito::count())->toBe(1);
    Notification::assertSentTo(Invito::first(), InviteUserNotification::class);
});

it('a portale spento il reinvito di un condòmino non parte e non gli azzera la password; quello di chi ha il pannello sì', function () {
    pspPortale(false);
    $impronta = $this->mario->password;

    $this->actingAs($this->admin)->post(route('utenti.reinvite', $this->mario->email))->assertRedirect(route('utenti.index'));

    expect(User::find($this->mario->id)->password)->toBe($impronta);
    Notification::assertNotSentTo($this->mario, NewUserEmailNotification::class);
    expect(pspMessaggio())->toBe(constant(PSP_CLASSE.'::REINVITO_SPENTO'));

    $this->actingAs($this->admin)->post(route('utenti.reinvite', $this->collaboratrice->email))->assertRedirect(route('utenti.index'));
    Notification::assertSentTo($this->collaboratrice, NewUserEmailNotification::class);
});

it('a portale spento creare un condòmino dal pannello crea l\'utente ma non manda l\'email del primo accesso, e il messaggio lo dice', function () {
    pspPortale(false);
    $idUtente = \Spatie\Permission\Models\Role::where('name', \App\Enums\Role::UTENTE->value)->firstOrFail()->id;

    $this->actingAs($this->admin)->from(route('utenti.create'))->post(route('utenti.store'), [
        'name' => 'Anna Nuova', 'email' => 'anna.nuova@esempio.invalid', 'roles' => $idUtente, 'permissions' => [], 'anagrafica' => null,
    ])->assertSessionHasNoErrors()->assertRedirect(route('utenti.index'));

    $anna = User::where('email', 'anna.nuova@esempio.invalid')->firstOrFail();
    Notification::assertNotSentTo($anna, NewUserEmailNotification::class);
    expect(pspMessaggio())->toBe(constant(PSP_CLASSE.'::UTENTE_CREATO_SENZA_EMAIL'));
});

// ── La registrazione ───────────────────────────────────────────────────────────────────────────────

it('a portale spento la registrazione è chiusa anche con «Abilita registrazione utenti» acceso, e il login lo dice', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->user_frontend_registration = true;
    $impostazioni->portale_condomini = false;
    $impostazioni->save();

    $this->get('/register')->assertRedirect(route('login'));
    expect(session('avviso'))->toBe(constant(PSP_CLASSE.'::REGISTRAZIONE_CHIUSA'));

    $prima = User::count();
    $this->post('/register', ['name' => 'Nuovo', 'email' => 'nuovo@esempio.invalid', 'password' => 'password-nuova', 'password_confirmation' => 'password-nuova'])
        ->assertRedirect(route('login'));
    expect(User::count())->toBe($prima);
    $this->assertGuest();

    expect(cprProps($this->get(route('login')))['can_register'])->toBeFalse();
    expect(cprProps($this->get('/'))['can_register'] ?? null)->toBeFalse();
});

it('a portale acceso la registrazione segue «Abilita registrazione utenti», come prima', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->user_frontend_registration = true;
    $impostazioni->save();

    $this->get('/register')->assertOk();
    expect(cprProps($this->get(route('login')))['can_register'])->toBeTrue();
});

// ── Le pagine del portale (1.13.0-beta.5, tappa 12) ────────────────────────────────────────────────────────────────

it('a portale spento le pagine nuove del portale si leggono come prima: la Casa, i documenti, la cartella, l\'agenda e il .ics, senza nessun avviso', function () {
    pspPortale(false);
    pspFingiGliAvvisi();
    $this->withoutVite();
    $verbali = CategoriaDocumento::where('name', 'Verbali')->firstOrFail();
    $documento = Documento::create(['name' => 'Verbale di novembre', 'description' => null, 'path' => 'documenti/verbale-novembre.pdf',
        'mime_type' => 'application/pdf', 'file_size' => 10, 'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true]);
    $documento->categorie()->attach($verbali->id);
    $documento->condomini()->attach($this->aurora->id);
    $evento = Evento::create(['title' => 'Pulizia delle scale', 'start_time' => '2026-11-14 09:00:00', 'end_time' => '2026-11-14 12:00:00',
        'created_by' => $this->admin->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true]);
    $evento->condomini()->attach($this->aurora->id);
    // Una comunicazione pubblicata prima di spegnere il portale, con la conferma di lettura.
    $comunicazione = Comunicazione::create(['subject' => 'Convocazione assemblea', 'description' => 'Il 3 dicembre alle 18.', 'priority' => 'media',
        'created_by' => $this->admin->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false,
        'can_comment' => false, 'chiedi_presa_visione' => true]);
    $comunicazione->condomini()->attach($this->aurora->id);
    $comunicazione->forceFill(['pubblicata_il' => now()->subDay()])->saveQuietly();

    $casa = $this->actingAs($this->mario)->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];
    expect(collect($casa['da_fare'])->pluck('id')->all())->toBe(['conferma-' . $comunicazione->id])
        ->and(collect($casa['bacheca'])->pluck('id')->all())->toBe([$comunicazione->id])
        ->and(collect($casa['agenda'])->pluck('titolo')->all())->toBe(['Pulizia delle scale'])
        ->and(collect($casa['documenti'])->pluck('id')->all())->toBe([$documento->id])
        ->and($casa['conteggi']['documenti'])->toBe(1);

    $documenti = $this->actingAs($this->mario)->get(route('user.categorie-documenti.index'))->assertOk()->viewData('page')['props'];
    expect(collect($documenti['nuovi'])->pluck('id')->all())->toBe([$documento->id]);
    $cartella = $this->actingAs($this->mario)->get(route('user.categorie-documenti.show', $verbali))->assertOk()->viewData('page')['props'];
    expect(collect($cartella['documenti'])->pluck('id')->all())->toBe([$documento->id]);
    $agenda = $this->actingAs($this->mario)->get(route('user.eventi.index'))->assertOk()->viewData('page')['props'];
    expect(collect($agenda['voci'])->pluck('titolo')->all())->toBe(['Pulizia delle scale'])
        ->and($agenda['calendario_url'])->not->toBeNull();
    expect($this->actingAs($this->mario)->get($agenda['calendario_url'])->assertOk()->getContent())->toContain('SUMMARY:Pulizia delle scale');

    pspNessunAvviso();
});
