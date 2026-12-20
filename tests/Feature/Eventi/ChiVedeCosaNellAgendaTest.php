<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Chi vede che cosa nell'agenda dello studio, e che cosa può farne (1.13.0-beta.5).
 *
 * - **Le sedute delle assemblee** solo a chi vede le assemblee (`AccessoAlleAssemblee::vede()`): nell'agenda, nelle card, nel calendario e nella
 *   dashboard. Un collaboratore con l'agenda e senza le assemblee non ne sa niente.
 * - **I compiti dell'Action inbox** (nascosti, con `meta` e tipo) non sono nell'agenda; gli eventi «Solo lo studio» scritti a mano sì. Ogni punto del
 *   programma che scrive un compito gli dà il `meta` o il tipo: è ciò che li tiene separati.
 * - **Il condòmino** non vede né gli eventi «Solo lo studio» né le sedute.
 * - **Le azioni in blocco** solo fra le righe dell'agenda, con il permesso di ognuna; un compito rimandato perde solo il rinvio (Coda 1027); «Approva» fa
 *   ciò che fa il pulsante della card, con il portale acceso e spento.
 * - **Trascinare** solo un evento scritto da una persona: la scadenza di una rata e la seduta di un'assemblea no. Un promemoria «Ricordamelo» trascinato
 *   cambia il giorno in cui il compito torna, come dal modulo. Un evento alle 00:30 resta nel suo giorno.
 * - **«Solo lo studio» resta tale** (Coda 396): salvato da chi può pubblicare resta com'è, e l'autore non cambia.
 *
 * Le pagine del calendario e delle categorie arrivano con la tappa 6b: qui si guarda ciò che il server manda.
 */

use App\Enums\CategoriaEventoEnum;
use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestionale\RispostaPromemoria;
use App\Models\User;
use App\Services\Gestionale\InboxService;
use App\Services\Gestionale\RispostePromemoria;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00'));

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
    $this->condominio = Condominio::factory()->create(['nome' => 'Via Roma']);
    $this->categoria = CategoriaEvento::diSerie(CategoriaEventoEnum::GENERICHE);
});

afterEach(fn () => Carbon::setTestNow());

function cvaEvento($test, string $titolo, string $quando, array $campi = []): Evento
{
    $evento = Evento::create(array_merge([
        'title' => $titolo, 'start_time' => $quando, 'end_time' => Carbon::parse($quando)->addHour(), 'created_by' => $test->admin->id,
        'category_id' => $test->categoria->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true,
    ], $campi));
    $evento->condomini()->attach($test->condominio->id);

    return $evento;
}

/** Una seduta come la scrive `AgendaDellAssemblea`: nascosta ai condòmini, con `meta` e l'assemblea come `eventable`. */
function cvaSeduta($test, string $quando): Evento
{
    $assemblea = Assemblea::create([
        'condominio_id' => $test->condominio->id, 'ambito' => 'condominio', 'tipo' => 'ordinaria', 'origine' => 'programma', 'stato' => 'convocata',
        'modalita' => 'presenza', 'data' => substr($quando, 0, 10), 'luogo' => 'Sala condominiale', 'created_by' => $test->admin->id,
    ]);

    return cvaEvento($test, 'Assemblea ordinaria — prima convocazione', $quando, [
        'visibility' => VisibilityStatus::HIDDEN->value, 'created_by' => null, 'category_id' => CategoriaEvento::diSerie(CategoriaEventoEnum::ASSEMBLEA)->id,
        'meta' => ['seduta_id' => 1, 'requires_action' => false, 'assemblea_id' => $assemblea->id],
        'eventable_type' => $assemblea->getMorphClass(), 'eventable_id' => $assemblea->id,
    ]);
}

/** Un utente del pannello con l'agenda e i permessi dati. */
function cvaCollaboratore(Permission ...$permessi): User
{
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->givePermissionTo(array_map(fn (Permission $p) => $p->value, [Permission::ACCESS_ADMIN_PANEL, Permission::VIEW_EVENTS, ...$permessi]));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $utente->fresh();
}

/** Ciò che l'agenda dello studio manda a chi guarda: i titoli dell'elenco, le card, i titoli del calendario del mese. */
function cvaAgenda($test, User $chi): array
{
    $elenco = $test->actingAs($chi)->get(route('admin.eventi.index', ['vista' => 'elenco']))->assertOk()->viewData('page')['props'];
    $calendario = $test->actingAs($chi)->get(route('admin.eventi.index', ['vista' => 'calendario', 'giorno' => '2027-01-13']))->assertOk()->viewData('page')['props'];
    $titoli = fn ($righe) => collect(json_decode(json_encode($righe), true))->pluck('title')->sort()->values()->all();

    return ['elenco' => $titoli($elenco['eventi']), 'card' => $elenco['conteggi_card'], 'calendario' => $titoli($calendario['eventi'])];
}

/** Ciò che la dashboard dello studio manda: il numero «Scadenze imminenti» e il testo del blocco dell'agenda. */
function cvaDashboard($test, User $chi): array
{
    $props = $test->actingAs($chi)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props'];

    return [$props['stats']['scadenze_imminenti'], (string) json_encode($props['eventi'] ?? null, JSON_UNESCAPED_UNICODE)];
}

/** Il testo fra le parentesi di una chiamata, dalla parentesi aperta in `$da`. */
function cvaArgomenti(string $sorgente, int $da): string
{
    $livello = 0;
    for ($i = $da, $n = strlen($sorgente); $i < $n; $i++) {
        $livello += match ($sorgente[$i]) { '(' => 1, ')' => -1, default => 0 };
        if ($livello === 0) {
            return substr($sorgente, $da, $i - $da + 1);
        }
    }

    return substr($sorgente, $da);
}

// ── Le sedute ────────────────────────────────────────────────────────────────────────────────────────────────────────────
test('le sedute solo a chi vede le assemblee: nell\'agenda, nelle card, nel calendario e nella dashboard', function () {
    cvaEvento($this, 'Potatura', '2027-01-14 09:00:00');
    cvaSeduta($this, '2027-01-15 18:00:00');
    $seduta = 'Assemblea ordinaria — prima convocazione';

    $senza = cvaCollaboratore();
    $agenda = cvaAgenda($this, $senza);
    expect($agenda['elenco'])->toBe(['Potatura'])->and($agenda['calendario'])->toBe(['Potatura'])
        ->and($agenda['card']['sette'])->toBe(1)->and($agenda['card']['tutti'])->toBe(1);
    [$imminenti, $blocco] = cvaDashboard($this, $senza);
    expect($imminenti)->toBe(1)->and($blocco)->toContain('Potatura')->not->toContain($seduta);

    $con = cvaCollaboratore(Permission::VIEW_ASSEMBLEE);
    $agenda = cvaAgenda($this, $con);
    expect($agenda['elenco'])->toBe([$seduta, 'Potatura'])->and($agenda['calendario'])->toBe([$seduta, 'Potatura'])
        ->and($agenda['card']['sette'])->toBe(2);
    [$imminenti, $blocco] = cvaDashboard($this, $con);
    expect($imminenti)->toBe(2)->and($blocco)->toContain($seduta);
});

// ── I compiti dell'Inbox ─────────────────────────────────────────────────────────────────────────────────────────────────
test('un compito dell\'Action inbox non è nell\'agenda; un evento «Solo lo studio» sì', function () {
    // Due compiti, come li scrive il programma: con `InboxService::createTask` (il tipo e il `meta`) e come i listener delle fatture (solo il `meta`).
    InboxService::createTask(EventoTipo::SCADENZA, 'Rinnovo assicurazione', 'Un compito', Carbon::parse('2027-01-14 09:00:00'), $this->admin->id, $this->condominio->id);
    cvaEvento($this, 'Convocare l\'assemblea urgente', '2027-01-14 10:00:00', ['visibility' => VisibilityStatus::HIDDEN->value,
        'meta' => ['type' => 'convocazione_urgenza', 'requires_action' => true, 'context' => ['fattura_id' => 1]]]);
    cvaEvento($this, 'Sopralluogo del tecnico', '2027-01-14 11:00:00', ['visibility' => VisibilityStatus::HIDDEN->value]);

    $agenda = cvaAgenda($this, $this->admin);

    expect($agenda['elenco'])->toBe(['Sopralluogo del tecnico'])->and($agenda['calendario'])->toBe(['Sopralluogo del tecnico'])
        ->and($agenda['card']['sette'])->toBe(1);
});

test('ogni punto del programma che scrive un evento nascosto gli dà il `meta` o il tipo, tranne le pagine dell\'agenda', function () {
    // Qui scrive una persona dal modulo: un evento senza `meta` né tipo è suo («Solo lo studio» o pubblico).
    $dellAgenda = ['app/Http/Controllers/Eventi/EventoController.php', 'app/Http/Controllers/Eventi/Utenti/EventoController.php', 'app/Services/EventoService.php'];
    $punti = 0;
    $senza = [];
    foreach (File::allFiles(app_path()) as $file) {
        $percorso = 'app/' . str_replace('\\', '/', $file->getRelativePathname());
        $sorgente = $file->getContents();
        if (! preg_match_all('/(?<![A-Za-z_])Evento::(create|forceCreate|updateOrCreate|firstOrCreate|firstOrNew|insert)\s*\(/', $sorgente, $trovati, PREG_OFFSET_CAPTURE)) {
            continue;
        }
        foreach ($trovati[0] as [$testo, $dove]) {
            $punti++;
            $argomenti = cvaArgomenti($sorgente, $dove + strlen($testo) - 1);
            if (! in_array($percorso, $dellAgenda, true) && ! str_contains($argomenti, "'meta") && ! str_contains($argomenti, "'tipo'")) {
                $senza[] = $percorso . ':' . (substr_count(substr($sorgente, 0, $dove), "\n") + 1);
            }
        }
    }

    expect($punti)->toBeGreaterThanOrEqual(10)->and($senza)->toBe([]);
});

// ── Il condòmino ─────────────────────────────────────────────────────────────────────────────────────────────────────────
test('il condòmino non vede gli eventi «Solo lo studio» né le sedute, nell\'agenda e nella dashboard del portale', function () {
    cvaEvento($this, 'Pulizia delle scale', '2027-01-14 09:00:00');
    cvaEvento($this, 'Sopralluogo del tecnico', '2027-01-14 11:00:00', ['visibility' => VisibilityStatus::HIDDEN->value]);
    cvaSeduta($this, '2027-01-15 18:00:00');
    $condomino = User::factory()->create(['email_verified_at' => now()]);
    $condomino->assignRole(Role::UTENTE->value);
    Anagrafica::factory()->create(['user_id' => $condomino->id])->condomini()->attach($this->condominio->id);
    $condomino = $condomino->fresh();

    // L'agenda del portale (tappa 12) con tutti i mesi, e il riquadro delle date della Casa.
    $agenda = (string) json_encode($this->actingAs($condomino)->get(route('user.eventi.index', ['mesi' => 'tutti']))->assertOk()->viewData('page')['props']['voci'], JSON_UNESCAPED_UNICODE);
    $dashboard = (string) json_encode($this->actingAs($condomino)->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['agenda'], JSON_UNESCAPED_UNICODE);

    foreach ([$agenda, $dashboard] as $testo) {
        expect($testo)->toContain('Pulizia delle scale')->not->toContain('Sopralluogo del tecnico')->not->toContain('Assemblea ordinaria');
    }
});

// ── Le azioni in blocco ──────────────────────────────────────────────────────────────────────────────────────────────────
test('in blocco un compito dell\'Inbox non si tocca: è fuori dall\'agenda', function () {
    $compito = InboxService::createTask(EventoTipo::SCADENZA, 'Rinnovo assicurazione', 'Un compito', Carbon::parse('2027-01-14 09:00:00'), $this->admin->id, $this->condominio->id);
    $compito->forceFill(['is_approved' => false])->saveQuietly();

    $this->actingAs($this->admin)->post(route('admin.eventi.approva-in-blocco'), ['ids' => [$compito->id]])
        ->assertSessionHas('message', ['type' => 'error', 'message' => 'Nessun evento cambiato. Per 1 no: non hai il permesso.']);
    $this->actingAs($this->admin)->post(route('admin.eventi.elimina-in-blocco'), ['ids' => [$compito->id]])
        ->assertSessionHas('message.type', 'error');

    expect(Evento::find($compito->id))->not->toBeNull()->and((bool) $compito->fresh()->is_approved)->toBeFalse();
});

test('in blocco senza «Elimina scadenza in agenda» non si elimina niente', function () {
    $evento = cvaEvento($this, 'Potatura', '2027-01-14 09:00:00');
    $chi = cvaCollaboratore(Permission::EDIT_EVENTS, Permission::VIEW_ASSEMBLEE);

    $this->actingAs($chi)->post(route('admin.eventi.elimina-in-blocco'), ['ids' => [$evento->id]])
        ->assertSessionHas('message', ['type' => 'error', 'message' => 'Nessun evento cambiato. Per 1 no: non hai il permesso.']);

    expect(Evento::find($evento->id))->not->toBeNull();
});

test('in blocco un compito rimandato con «Ricordamelo» perde solo il rinvio, come con «Elimina» della card', function () {
    $compito = InboxService::createTask(EventoTipo::EMISSIONE_RATA, 'Emetti la rata n. 3', 'Un compito', Carbon::parse('2027-01-12 09:00:00'), $this->admin->id, $this->condominio->id);
    app(RispostePromemoria::class)->ricordameloDelCompito($compito, '2027-01-20', null, $this->admin);
    expect((string) $compito->fresh()->start_time)->toStartWith('2027-01-20');
    $potatura = cvaEvento($this, 'Potatura', '2027-01-14 09:00:00');

    $this->actingAs($this->admin)->post(route('admin.eventi.elimina-in-blocco'), ['ids' => [$compito->id, $potatura->id]])
        ->assertSessionHas('message', ['type' => 'success',
            'message' => '1 evento eliminato. Per 1 compito rimandato ho tolto solo il rinvio: è tornato in «Da fare».']);

    $compito = Evento::find($compito->id);
    expect($compito)->not->toBeNull()
        ->and((string) $compito->start_time)->toBe('2027-01-12 09:00:00')
        ->and((bool) $compito->is_completed)->toBeFalse()
        ->and(RispostaPromemoria::where('evento_id', $compito->id)->where('argomento', 'compito')->sole()->promemoria_evento_id)->toBeNull()
        ->and(Evento::find($potatura->id))->toBeNull();
});

test('«Approva» in blocco fa ciò che fa il pulsante della card: niente email, e il compito «da moderare» si chiude', function (bool $portale) {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = $portale;
    $impostazioni->save();
    Notification::fake();
    Mail::fake();
    $unaAllaVolta = cvaEvento($this, 'Festa del palazzo', '2027-01-14 18:00:00', ['is_approved' => false]);
    $inBlocco = cvaEvento($this, 'Mercatino', '2027-01-15 18:00:00', ['is_approved' => false]);
    // Il compito «da moderare» di ognuno (`CompitoDaModerare`), ancora aperto.
    $daModerare = fn (Evento $e) => Evento::where('tipo', EventoTipo::DA_MODERARE)->where('eventable_type', $e->getMorphClass())
        ->where('eventable_id', $e->id)->where('is_completed', false)->count();
    expect([$daModerare($unaAllaVolta), $daModerare($inBlocco)])->toBe([1, 1]);

    $this->actingAs($this->admin)->put(route('admin.eventi.toggle-approval', $unaAllaVolta))->assertSessionHas('message.type', 'success');
    $this->actingAs($this->admin)->post(route('admin.eventi.approva-in-blocco'), ['ids' => [$inBlocco->id]])
        ->assertSessionHas('message', ['type' => 'success', 'message' => '1 evento approvato.']);

    expect((bool) $unaAllaVolta->fresh()->is_approved)->toBeTrue()->and((bool) $inBlocco->fresh()->is_approved)->toBeTrue()
        ->and([$daModerare($unaAllaVolta), $daModerare($inBlocco)])->toBe([0, 0]);
    Notification::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
})->with(['portale acceso' => [true], 'portale spento' => [false]]);

// ── Trascinare ───────────────────────────────────────────────────────────────────────────────────────────────────────────
test('la scadenza di una rata e la seduta di un\'assemblea non si trascinano; chi non modifica non trascina', function () {
    $rata = cvaEvento($this, 'Scadenza rata 3', '2027-01-14 00:00:00', ['visibility' => VisibilityStatus::PRIVATE->value,
        'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO, 'meta' => ['type' => 'scadenza_rata_condomino', 'status' => 'pending']]);
    $seduta = cvaSeduta($this, '2027-01-15 18:00:00');
    $potatura = cvaEvento($this, 'Potatura', '2027-01-14 09:00:00');
    $sposta = fn (Evento $e, ?User $chi = null) => $this->actingAs($chi ?? $this->admin)->put(route('admin.eventi.sposta', $e), ['start_time' => '2027-01-20T09:00', 'end_time' => '2027-01-20T10:00']);

    $sposta($rata)->assertForbidden();
    $sposta($seduta)->assertForbidden();
    $sposta($potatura, cvaCollaboratore(Permission::VIEW_ASSEMBLEE))->assertForbidden();

    expect((string) $rata->fresh()->start_time)->toBe('2027-01-14 00:00:00')->and((string) $seduta->fresh()->start_time)->toBe('2027-01-15 18:00:00')
        ->and((string) $potatura->fresh()->start_time)->toBe('2027-01-14 09:00:00');
});

test('un promemoria «Ricordamelo» trascinato cambia il giorno in cui il compito torna, come dal modulo', function (string $come) {
    $compito = InboxService::createTask(EventoTipo::PAGAMENTO_FORNITORE, 'Pagare la fattura 12', 'Un compito', Carbon::parse('2027-01-12 09:00:00'), $this->admin->id, $this->condominio->id);
    $r = app(RispostePromemoria::class)->ricordameloDelCompito($compito, '2027-01-20', null, $this->admin);
    $promemoria = Evento::findOrFail($r->promemoria_evento_id);
    expect($promemoria->tipo)->toBe(EventoTipo::PROMEMORIA);
    $aperti = function (string $quando) use ($compito): bool {
        Carbon::setTestNow(Carbon::parse($quando));

        return Evento::query()->compitiAperti()->whereKey($compito->id)->exists();
    };

    if ($come === 'trascinato') {
        $this->actingAs($this->admin)->put(route('admin.eventi.sposta', $promemoria), ['start_time' => '2027-01-25T09:00', 'end_time' => '2027-01-25T10:00'])
            ->assertSessionHasNoErrors();
    } else {
        $pagina = $this->actingAs($this->admin)->get(route('admin.eventi.edit', $promemoria))->assertOk()->viewData('page')['props']['evento'];
        $this->actingAs($this->admin)->put(route('admin.eventi.update', $promemoria), [
            'title' => $pagina['title'], 'description' => $pagina['description'], 'note' => $pagina['note'], 'category_id' => $pagina['category_id'],
            'condomini_ids' => $pagina['condomini_ids'], 'visibility' => $pagina['visibility'], 'mode' => 'all',
            'start_time' => '2027-01-25T09:00', 'end_time' => '2027-01-25T10:00',
        ])->assertSessionHasNoErrors();
    }

    expect((string) $promemoria->fresh()->start_time)->toBe('2027-01-25 09:00:00')
        // Il giorno scritto nella risposta è la copia per la storia del compito: il giorno vero è quello del promemoria.
        ->and((string) $r->fresh()->ricordami_il)->toStartWith('2027-01-20')
        ->and($aperti('2027-01-21 10:00:00'))->toBeFalse()
        ->and($aperti('2027-01-25 10:00:00'))->toBeTrue();
})->with(['trascinato' => ['trascinato'], 'dal modulo' => ['modulo']]);

test('un evento trascinato alle 00:30 resta in quel giorno, nel calendario e nell\'elenco', function () {
    $evento = cvaEvento($this, 'Spurgo', '2027-01-14 09:00:00');

    $this->actingAs($this->admin)->put(route('admin.eventi.sposta', $evento), ['start_time' => '2027-01-15T00:30', 'end_time' => '2027-01-15T01:30'])
        ->assertSessionHasNoErrors();

    expect((string) $evento->fresh()->start_time)->toBe('2027-01-15 00:30:00');
    $this->actingAs($this->admin)->get(route('admin.eventi.index', ['vista' => 'calendario', 'giorno' => '2027-01-13']))
        ->assertInertia(fn (Assert $p) => $p->where('eventi.0.giorno', '2027-01-15')->where('eventi.0.ora', '00:30')->where('eventi.0.giorno_fine', '2027-01-15'));
    $this->actingAs($this->admin)->get(route('admin.eventi.index', ['vista' => 'elenco']))
        ->assertInertia(fn (Assert $p) => $p->where('eventi.0.giorno', '2027-01-15')->where('eventi.0.ora', '00:30'));
});

// ── «Solo lo studio» resta tale (Coda 396) ───────────────────────────────────────────────────────────────────────────────
test('«Solo lo studio» scelto da chi può pubblicare resta tale salvando, e l\'autore non cambia', function () {
    $chi = cvaCollaboratore(Permission::CREATE_EVENTS, Permission::EDIT_EVENTS, Permission::PUBLISH_EVENTS);
    $dati = ['title' => 'Sopralluogo del tecnico', 'description' => 'Solo per lo studio', 'start_time' => '2027-01-14T11:00', 'end_time' => '2027-01-14T12:00',
        'category_id' => $this->categoria->id, 'condomini_ids' => [$this->condominio->id], 'visibility' => 'hidden'];
    $this->actingAs($chi)->post(route('admin.eventi.store'), $dati)->assertSessionHasNoErrors();
    $evento = Evento::where('title', 'Sopralluogo del tecnico')->sole();
    expect($evento->visibility)->toBe('hidden')->and($evento->created_by)->toBe($chi->id)
        ->and(cvaAgenda($this, $chi)['elenco'])->toBe(['Sopralluogo del tecnico']);

    // Lo studio lo salva con un titolo nuovo: «Chi lo vede» resta «Solo lo studio», l'autore resta chi l'ha scritto.
    $this->actingAs($this->admin)->put(route('admin.eventi.update', $evento), ['title' => 'Sopralluogo del tetto', 'mode' => 'all'] + $dati)->assertSessionHasNoErrors();
    // Chi non può pubblicare lo salva mandando «Pubblica»: non conta.
    $senza = cvaCollaboratore(Permission::EDIT_EVENTS);
    $this->actingAs($senza)->put(route('admin.eventi.update', $evento), ['title' => 'Sopralluogo del tetto', 'mode' => 'all', 'visibility' => 'public'] + $dati)
        ->assertSessionHasNoErrors();

    $evento->refresh();
    expect($evento->title)->toBe('Sopralluogo del tetto')->and($evento->visibility)->toBe('hidden')->and($evento->created_by)->toBe($chi->id);
});
