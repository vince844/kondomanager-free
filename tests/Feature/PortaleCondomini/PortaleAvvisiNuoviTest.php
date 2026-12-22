<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Gli avvisi nuovi del portale: «Comunicazione da confermare» e «Bonifico rivisto» (1.13.0-beta.5)
 *
 * - «Comunicazione da confermare» (`COMMUNICATION_TO_CONFIRM`) prende il posto di «Nuova comunicazione» quando lo studio chiede la conferma di lettura:
 *   uno dei due, mai insieme. È nell'essenziale (acceso di serie); chi aveva spento «Nuova comunicazione» resta senza.
 * - «Bonifico rivisto» (`TRANSFER_REVIEWED`) parte alle persone della rata quando lo studio chiude la segnalazione del bonifico: registrato o rifiutato
 *   con il motivo. È nell'essenziale.
 * - Una email per persona, all'email dell'account, anche quando l'anagrafica non ha un'email (decisione 1477); mai all'anagrafica.
 * - A portale spento il predefinito non vale: parte solo a chi ha acceso l'avviso lui. La comunicazione dello studio resta una bozza e non parte niente.
 */

use App\Enums\EventoTipo;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Listeners\Notifiche\AvvisaIDestinatari;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Notifications\Comunicazioni\ComunicazioneDaConfermareNotification;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use App\Notifications\Portale\BonificoRivistoNotification;
use App\Services\Gestionale\RispostePromemoria;
use App\Services\Gestionale\SegnalazioneDelBonifico;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../Gestionale/LetturaDebitiProva.php';
require_once __DIR__ . '/../../Support/agendaDelPortale.php';

beforeEach(function () {
    // Le cifre del portale accese: con l'interruttore spento la segnalazione del bonifico è un 404 (1505).
    cifreDelPortaleAccese();
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->admin = User::factory()->create(['name' => 'Studio Admin', 'email' => 'admin@example.com', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

/** Un condòmino con l'account; l'anagrafica senza email (importata senza indirizzo, collegata dallo studio) se `$emailAnagrafica` è null. */
function panCondomino(string $email, string $nome, Condominio $palazzo, ?string $emailAnagrafica = null): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => $emailAnagrafica])->condomini()->attach($palazzo->id);

    return $user->fresh();
}

function panAccendi(User $user, NotificationType $tipo, bool $acceso = true): void
{
    NotificationPreference::create(['user_id' => $user->id, 'type' => $tipo->value, 'enabled' => $acceso]);
}

function panSpegniIlPortale(): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->save();
}

/** La comunicazione dello studio dal pannello, pubblicata subito, al palazzo. */
function panComunicazione($test, string $titolo, bool $conferma): void
{
    $test->actingAs($test->admin)->post(route('admin.comunicazioni.store'), [
        'subject' => $titolo, 'description' => 'Martedì dalle 9 alle 13', 'priority' => 'media', 'condomini_ids' => [$test->roma->id],
        'is_private' => false, 'is_published' => true, 'can_comment' => false, 'is_featured' => false, 'chiedi_presa_visione' => $conferma,
    ])->assertSessionHasNoErrors();
}

/** Quante email di ogni classe ha ricevuto ogni persona: `email => "da confermare / nuova"`. */
function panRicevute(array $persone): array
{
    return collect($persone)->mapWithKeys(fn (User $u) => [$u->email => Notification::sent($u, ComunicazioneDaConfermareNotification::class)->count()
        . ' / ' . Notification::sent($u, NewComunicazioneNotification::class)->count()])->all();
}

// ─── «Comunicazione da confermare» ──────────────────────────────────────────────────────────────────────────────────

test('la comunicazione che chiede la conferma parte come «Comunicazione da confermare», una per persona, anche senza email nell\'anagrafica; mai insieme a «Nuova comunicazione»', function () {
    $marta = panCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = panCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    // Anna ha anche «Nuova comunicazione» accesa: riceve lo stesso una email sola, quella della conferma.
    $anna = panCondomino('anna@example.com', 'Anna Bianchi', $this->roma, 'anna.anagrafica@example.com');
    panAccendi($anna, NotificationType::NEW_COMMUNICATION);

    panComunicazione($this, 'Lavori alla rete del gas', conferma: true);

    expect(Comunicazione::where('subject', 'Lavori alla rete del gas')->value('chiedi_presa_visione'))->toBeTruthy()
        ->and(panRicevute([$marta, $luigi, $anna]))->toBe(['marta@example.com' => '1 / 0', 'luigi@example.com' => '1 / 0', 'anna@example.com' => '1 / 0']);
    Notification::assertNotSentTo([$marta->anagrafica, $luigi->anagrafica, $anna->anagrafica], ComunicazioneDaConfermareNotification::class);
    // È una «Nuova comunicazione» per il codice (la stessa email, con la riga della conferma), ma il conto per classe esatta la separa.
    expect(is_subclass_of(ComunicazioneDaConfermareNotification::class, NewComunicazioneNotification::class))->toBeTrue();
});

test('chi aveva spento «Nuova comunicazione» non riceve la richiesta di conferma; chi ha spento la conferma neanche', function () {
    $marta = panCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = panCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    $anna = panCondomino('anna@example.com', 'Anna Bianchi', $this->roma);
    panAccendi($luigi, NotificationType::NEW_COMMUNICATION, false);
    panAccendi($anna, NotificationType::COMMUNICATION_TO_CONFIRM, false);

    panComunicazione($this, 'Assemblea straordinaria', conferma: true);

    expect(panRicevute([$marta, $luigi, $anna]))->toBe(['marta@example.com' => '1 / 0', 'luigi@example.com' => '0 / 0', 'anna@example.com' => '0 / 0']);
});

test('senza la conferma resta «Nuova comunicazione», spenta di serie: parte solo a chi l\'ha accesa', function () {
    $marta = panCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = panCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    panAccendi($luigi, NotificationType::NEW_COMMUNICATION);

    panComunicazione($this, 'Turni delle pulizie', conferma: false);

    expect(panRicevute([$marta, $luigi]))->toBe(['marta@example.com' => '0 / 0', 'luigi@example.com' => '0 / 1']);
});

test('a portale spento la comunicazione dello studio resta una bozza e non parte niente; dal punto d\'invio la conferma va solo a chi l\'ha accesa lui', function () {
    panSpegniIlPortale();
    $marta = panCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = panCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    panAccendi($luigi, NotificationType::COMMUNICATION_TO_CONFIRM);

    panComunicazione($this, 'Lavori alla rete del gas', conferma: true);
    $c = Comunicazione::where('subject', 'Lavori alla rete del gas')->firstOrFail();

    expect((bool) $c->is_published)->toBeFalse()
        ->and(panRicevute([$marta, $luigi]))->toBe(['marta@example.com' => '0 / 0', 'luigi@example.com' => '0 / 0']);

    // Lo stesso avviso dal punto d'invio dei destinatari: il predefinito non vale, la scelta di Luigi sì.
    $c->forceFill(['is_published' => true, 'is_approved' => true])->save();
    app(AvvisaIDestinatari::class)->handle(new DestinatariDaAvvisare($c->fresh(), [$marta->anagrafica->id, $luigi->anagrafica->id], 'nuovo'));

    expect(panRicevute([$marta, $luigi]))->toBe(['marta@example.com' => '0 / 0', 'luigi@example.com' => '1 / 0']);
});

// ─── «Bonifico rivisto» ─────────────────────────────────────────────────────────────────────────────────────────────

/** La rata di Marta e Luigi (comproprietari), da € 100,00, e la segnalazione del bonifico di Marta dal portale: il compito della verifica. */
function panSegnalazione($test, User $chiSegnala, User ...$persone): array
{
    $rata = Evento::create([
        'title' => 'Scadenza rata 1 - Preventivo 2026', 'start_time' => now()->addDays(10), 'end_time' => now()->addDays(10)->endOfDay(),
        'created_by' => $test->admin->id, 'description' => 'Promemoria di prova', 'visibility' => VisibilityStatus::PRIVATE->value, 'is_approved' => true,
        'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO,
        'meta' => [
            'type' => EventoTipo::SCADENZA_RATA_CONDOMINO->value, 'status' => 'pending', 'importo_originale' => 10000, 'importo_pagato' => 0,
            'importo_restante' => 10000, 'condominio_nome' => $test->roma->nome, 'context' => [],
        ],
    ]);
    $rata->anagrafiche()->attach(array_map(fn (User $u) => $u->anagrafica->id, [$chiSegnala, ...$persone]));
    $rata->condomini()->attach($test->roma->id);

    $test->actingAs($chiSegnala)->post(route('user.eventi.report_payment', $rata))->assertSessionHasNoErrors();
    $compito = Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->orderByDesc('id')->firstOrFail();
    expect(RispostePromemoria::eUnBonificoSegnalato($compito))->toBeTrue()
        ->and($rata->fresh()->meta['status'])->toBe('reported');

    return [$rata->fresh(), $compito];
}

/** Gli avvisi «Bonifico rivisto» di ogni persona: `email => ["esito: nota", …]`. */
function panBonifici(array $persone): array
{
    return collect($persone)->mapWithKeys(fn (User $u) => [$u->email => Notification::sent($u, BonificoRivistoNotification::class)
        ->map(fn (BonificoRivistoNotification $n) => $n->esito . ': ' . ($n->nota ?? '-'))->values()->all()])->all();
}

test('«Non serve» sulla segnalazione del bonifico: il rifiuto con il motivo, una email per persona della rata, anche senza email nell\'anagrafica', function () {
    $marta = panCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = panCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    $vicino = panCondomino('paolo@example.com', 'Paolo Neri', $this->roma);
    [$rata, $compito] = panSegnalazione($this, $marta, $luigi);

    app(RispostePromemoria::class)->nonServeDelCompito($compito, 'Il bonifico non risulta sul conto', null);

    expect($rata->fresh()->meta['status'])->toBe('rejected')
        ->and(panBonifici([$marta, $luigi, $vicino]))->toBe([
            'marta@example.com' => ['rifiutato: Il bonifico non risulta sul conto'],
            'luigi@example.com' => ['rifiutato: Il bonifico non risulta sul conto'],
            'paolo@example.com' => [],
        ])
        ->and(Notification::sent($marta, BonificoRivistoNotification::class)->first()->rata)->toBe('Scadenza rata 1 - Preventivo 2026');
    Notification::assertNotSentTo([$marta->anagrafica, $luigi->anagrafica], BonificoRivistoNotification::class);
});

test('la segnalazione chiusa con la rata pagata: «registrato», una email per persona; chi ha spento l\'avviso non la riceve', function () {
    $marta = panCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = panCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    panAccendi($luigi, NotificationType::TRANSFER_REVIEWED, false);
    [$rata, $compito] = panSegnalazione($this, $marta, $luigi);

    // L'incasso registrato ha già allineato la rata: pagata.
    $rata->update(['meta' => ['status' => 'paid'] + $rata->meta]);
    app(SegnalazioneDelBonifico::class)->chiusa($compito);

    expect(panBonifici([$marta, $luigi]))->toBe(['marta@example.com' => ['registrato: -'], 'luigi@example.com' => []]);
});

test('la segnalazione chiusa senza incasso e con la rata ancora in verifica non manda niente', function () {
    $marta = panCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    [, $compito] = panSegnalazione($this, $marta);

    app(SegnalazioneDelBonifico::class)->chiusa($compito);

    expect(panBonifici([$marta]))->toBe(['marta@example.com' => []]);
});

test('a portale spento «Bonifico rivisto» non parte a chi non ha mai scelto; parte a chi l\'ha acceso lui', function () {
    panSpegniIlPortale();
    $marta = panCondomino('marta@example.com', 'Marta Acciaioli', $this->roma);
    $luigi = panCondomino('luigi@example.com', 'Luigi Verdi', $this->roma);
    panAccendi($luigi, NotificationType::TRANSFER_REVIEWED);
    [, $compito] = panSegnalazione($this, $marta, $luigi);

    app(RispostePromemoria::class)->nonServeDelCompito($compito, 'Importo diverso', null);

    expect(panBonifici([$marta, $luigi]))->toBe(['marta@example.com' => [], 'luigi@example.com' => ['rifiutato: Importo diverso']]);
});

test('D7 della tappa 12: «Bonifico rivisto, registrato» parte una volta sola, anche se un secondo incasso cita lo stesso compito già chiuso', function () {
    \Illuminate\Support\Facades\DB::connection()->getPdo()->sqliteCreateFunction('JSON_UNQUOTE', fn ($x) => $x);
    $this->user = $this->admin;
    $this->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 12, 'prima_rata');
    \App\Events\Gestionale\PianoRateStatusUpdated::dispatch($s['c'], $s['e'], $s['piano'], $this->admin, \App\Enums\StatoPianoRate::BOZZA,
        \App\Enums\StatoPianoRate::APPROVATO);
    lcdEmetti($this, $s, [1, 2, 3], '2026-01-02', visibili: true);
    $this->travelTo('2026-03-10 10:00:00');
    $ugo = User::factory()->create(['name' => 'Ugo Bassi', 'email' => 'ugo@example.com', 'email_verified_at' => now()]);
    $ugo->assignRole(Role::UTENTE->value);
    $s['persone']['ugo']->update(['user_id' => $ugo->id]);
    $rata = Evento::where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)->where('meta->context->rata_id', lcdRata($s, 3))->firstOrFail();
    $this->actingAs($ugo)->post(route('user.eventi.report_payment', $rata))->assertSessionHasNoErrors();
    $compito = Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->orderByDesc('id')->firstOrFail();

    // «Registra l'incasso» dal compito: metà della rata; il compito si chiude e parte «Registrato».
    $incassa = fn (int $centesimi) => $this->actingAs($this->admin)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['persone']['ugo']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-03-10',
        'importo_totale' => number_format($centesimi / 100, 2, '.', ''), 'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'gestione_id' => $s['g']->id,
        'dettaglio_pagamenti' => [['rata_id' => lcdQuota($s, 'ugo', 3), 'importo' => number_format($centesimi / 100, 2, '.', '')]],
        'related_task_id' => $compito->id,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $incassa(5000);
    $esiti = fn () => Notification::sent($ugo, BonificoRivistoNotification::class)->map(fn (BonificoRivistoNotification $n) => $n->esito)->values()->all();
    expect($compito->fresh()->is_completed)->toBeTrue()
        ->and($esiti())->toBe(['registrato']);

    // Il secondo versamento dallo stesso collegamento (la pagina riaperta): la rata si allinea, l'avviso non riparte.
    $incassa(5000);
    expect($rata->fresh()->meta['status'])->toBe('paid')
        ->and($esiti())->toBe(['registrato']);
    $this->travelBack();
});
