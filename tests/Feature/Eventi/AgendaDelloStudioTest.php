<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'agenda dello studio (decisione 935).
 *
 * - I promemoria di una stessa rata (uno per condòmino) sono una riga sola, con le persone in ordine, il totale e la
 *   strada al piano rate.
 * - Le card contano a giorni interi e con le stesse righe dell'elenco che aprono: le attività nascoste dello studio non
 *   entrano in «Scaduti negli ultimi 7 giorni», il trentesimo giorno sì in «Entro 30 giorni», il trentunesimo no.
 * - Il periodo comprende tutto l'ultimo giorno; con «Prossimi 60 giorni» ne prende il posto, anche nel passato.
 * - «Chi lo vede» conta: lo studio sceglie «Solo lo studio» e resta tale, e lo vede nella sua agenda; senza scelta resta
 *   «Pubblica»; chi non può pubblicare crea eventi solo per lo studio, e in modifica lascia la visibilità com'è.
 * - «Fino al» comprende l'ultimo giorno; le card contano con il giorno di Roma anche dopo la mezzanotte.
 * - Le sedute delle assemblee, nascoste al portale, sono nell'agenda dello studio di chi vede le assemblee: non si cambiano
 *   da qui, portano all'assemblea. Chi non vede le assemblee non le ha nell'agenda.
 */

use App\Enums\Assemblee\AmbitoAssemblea;
use App\Enums\Assemblee\ModalitaAssemblea;
use App\Enums\Assemblee\OrigineAssemblea;
use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Assemblee\TipoAssemblea;
use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00'));

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->actingAs($this->admin);

    $this->condominio = Condominio::factory()->create(['nome' => 'Via roma']);
    $this->categoria = CategoriaEvento::create(['name' => 'Scadenze rate', 'description' => 'Rate']);
    $this->esercizio = Esercizio::factory()->create(['condominio_id' => $this->condominio->id]);
    $this->piano = PianoRate::factory()->create(['condominio_id' => $this->condominio->id, 'esercizio_id' => $this->esercizio->id]);

    $this->evento = function (string $titolo, string $quando, array $dati = []): Evento {
        $evento = Evento::create(array_merge([
            'title' => $titolo,
            'start_time' => Carbon::parse($quando),
            'end_time' => Carbon::parse($quando)->endOfDay(),
            'created_by' => $this->admin->id,
            'category_id' => $this->categoria->id,
            'visibility' => VisibilityStatus::PUBLIC->value,
            'is_approved' => true,
        ], $dati));
        $evento->condomini()->attach($this->condominio->id);

        return $evento;
    };

    $this->rata = function (string $nome, int $centesimi, string $quando = '2026-12-05 00:00:00', int $numero = 12): Evento {
        $evento = ($this->evento)("Scadenza rata {$numero} - Piano", $quando, [
            'visibility' => VisibilityStatus::PRIVATE->value,
            'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO,
            'meta' => ['type' => 'scadenza_rata_condomino', 'status' => 'pending', 'numero_rata' => $numero,
                'importo_originale' => $centesimi, 'context' => ['piano_rate_id' => $this->piano->id, 'rata_id' => 400 + $numero]],
        ]);
        $evento->anagrafiche()->attach(Anagrafica::factory()->create(['nome' => $nome])->id);

        return $evento;
    };
});

test('i promemoria di una stessa rata sono una riga sola, con le persone in ordine, il totale e il piano', function () {
    ($this->rata)('Marta Acciaioli', 12454);
    ($this->rata)('Cecilia Angeli', 15335);
    ($this->rata)('Tobia Cecchino', 4494);
    ($this->rata)('Ugo Venditore', 1500, '2027-01-05 00:00:00', 13);
    ($this->evento)("Verifica dell'ascensore", '2026-12-04 09:00:00');

    $this->get(route('admin.eventi.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->component('eventi/EventiList')
            ->where('meta.total', 3)
            ->where('eventi.0.title', "Verifica dell'ascensore")
            ->where('eventi.0.gruppo', null)
            ->where('eventi.1.gruppo.persone.0.nome', 'Cecilia Angeli')
            ->where('eventi.1.gruppo.persone.1.nome', 'Marta Acciaioli')
            ->where('eventi.1.gruppo.persone.2.nome', 'Tobia Cecchino')
            ->where('eventi.1.gruppo.totale', 15335 + 12454 + 4494)
            ->where('eventi.1.gruppo.numero_rata', 12)
            ->where('eventi.1.gruppo.piano_url', route('admin.gestionale.esercizi.piani-rate.show', [
                'condominio' => $this->condominio->id, 'esercizio' => $this->esercizio->id, 'pianoRate' => $this->piano->id,
            ]))
            ->where('eventi.2.gruppo.numero_rata', 13)
            ->has('eventi.2.gruppo.persone', 1));
});

test('le card contano a giorni interi e come l\'elenco che aprono', function () {
    ($this->evento)('Tre giorni fa', '2026-11-30 09:00:00');
    ($this->evento)('Otto giorni fa, fuori', '2026-11-25 09:00:00');
    // Un'attività nascosta dello studio: l'elenco non la mostra, e la card non la conta più.
    ($this->evento)('Controllo incassi', '2026-12-01 09:00:00', ['visibility' => VisibilityStatus::HIDDEN->value,
        'meta' => ['type' => 'controllo_incassi', 'requires_action' => true]]);
    // Oggi alle 00:00, già passata come ora: è di oggi, quindi «Entro 7 giorni» e non «Scaduti».
    ($this->evento)('Scadenza di oggi', '2026-12-03 00:00:00');
    ($this->evento)('Fra trenta giorni', '2027-01-02 18:00:00');
    ($this->evento)('Fra trentun giorni', '2027-01-03 09:00:00');

    $this->get(route('admin.eventi.index'))
        ->assertInertia(fn (Assert $p) => $p
            ->where('conteggi_card', ['tutti' => 3, 'scaduti' => 1, 'sette' => 1, 'trenta' => 2])
            // Il numero accanto alla categoria nel menu: le righe dei prossimi 60 giorni.
            ->where('conteggi_categorie.'.$this->categoria->id, 3)
            ->where('filters.card', 'tutti')
            ->where('eventi.0.puo', ['modificare' => true, 'eliminare' => true, 'approvare' => true]));

    $this->get(route('admin.eventi.index', ['card' => 'scaduti']))
        ->assertInertia(fn (Assert $p) => $p->where('meta.total', 1)->where('eventi.0.title', 'Tre giorni fa'));

    $this->get(route('admin.eventi.index', ['card' => 'trenta']))
        ->assertInertia(fn (Assert $p) => $p->where('meta.total', 2)->where('eventi.1.title', 'Fra trenta giorni'));
});

test('il periodo comprende tutto l\'ultimo giorno, sostituisce i 60 giorni e restringe le altre card', function () {
    ($this->evento)('Sera del 10', '2026-12-10 21:00:00');
    ($this->evento)('Il 20', '2026-12-20 09:00:00');

    $this->get(route('admin.eventi.index', ['date_from' => '2026-12-03', 'date_to' => '2026-12-10']))
        ->assertInertia(fn (Assert $p) => $p->where('meta.total', 1)->where('eventi.0.title', 'Sera del 10'));

    $this->get(route('admin.eventi.index', ['card' => 'sette', 'date_from' => '2026-12-15', 'date_to' => '2026-12-31']))
        ->assertInertia(fn (Assert $p) => $p->where('meta.total', 0));

    // Con «Prossimi 60 giorni» il periodo può andare nel passato.
    ($this->evento)('Il mese scorso', '2026-11-10 09:00:00');
    $this->get(route('admin.eventi.index', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
        ->assertInertia(fn (Assert $p) => $p->where('meta.total', 1)->where('eventi.0.title', 'Il mese scorso'));
});

test('«Chi lo vede» conta: lo studio sceglie, senza scelta resta pubblica, chi non può pubblicare resta allo studio', function () {
    $dati = fn (string $titolo, ?string $vede) => array_filter([
        'title' => $titolo, 'start_time' => '2026-12-09 18:30', 'end_time' => '2026-12-09 20:30',
        'category_id' => $this->categoria->id, 'condomini_ids' => [$this->condominio->id], 'visibility' => $vede,
    ], fn ($v) => $v !== null);

    $this->post(route('admin.eventi.store'), $dati('Solo per lo studio', 'hidden'))->assertSessionHasNoErrors();
    $this->post(route('admin.eventi.store'), $dati('Senza scelta', null))->assertSessionHasNoErrors();

    expect(Evento::where('title', 'Solo per lo studio')->value('visibility'))->toBe('hidden')
        ->and(Evento::where('title', 'Senza scelta')->value('visibility'))->toBe('public');

    // «Solo lo studio» resta nell'agenda dello studio: nascosto al portale, non a chi l'ha scritto. I compiti dell'Inbox
    // (nascosti, con il loro `meta`) restano fuori come prima.
    ($this->evento)('Controllo incassi', '2026-12-09 09:00:00', ['visibility' => VisibilityStatus::HIDDEN->value,
        'meta' => ['type' => 'controllo_incassi', 'requires_action' => true]]);
    $this->get(route('admin.eventi.index'))
        ->assertInertia(fn (Assert $p) => $p->where('meta.total', 2)
            ->where('eventi.0.title', 'Solo per lo studio')
            ->where('eventi.0.visibility', 'hidden')
            ->where('eventi.1.title', 'Senza scelta'));

    $collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $collaboratore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_EVENTS->value, Permission::CREATE_EVENTS->value]);
    $this->actingAs($collaboratore)->post(route('admin.eventi.store'), $dati('Senza permesso di pubblicare', 'public'));

    expect(Evento::where('title', 'Senza permesso di pubblicare')->value('visibility'))->toBe('hidden');

    // In modifica chi non può pubblicare lascia la visibilità com'è, come il core dalla Coda 396.
    $collaboratore->givePermissionTo([Permission::EDIT_EVENTS->value]);
    $pubblico = Evento::where('title', 'Senza scelta')->firstOrFail();
    $this->actingAs($collaboratore)->put(route('admin.eventi.update', $pubblico), $dati('Senza scelta, modificato', 'hidden') + ['mode' => 'only_this'])
        ->assertSessionHasNoErrors();
    expect($pubblico->fresh()->title)->toBe('Senza scelta, modificato')
        ->and($pubblico->fresh()->visibility)->toBe('public');
});

test('una serie creata dal modulo torna con i giorni come elenco, in «Modifica» e nell\'elenco', function () {
    $this->post(route('admin.eventi.store'), [
        'title' => 'Lettura dei contatori', 'start_time' => '2026-12-14 09:00', 'end_time' => '2026-12-14 10:00',
        'category_id' => $this->categoria->id, 'condomini_ids' => [$this->condominio->id], 'visibility' => 'public',
        'recurrence_frequency' => 'weekly', 'recurrence_interval' => 2, 'recurrence_by_day' => ['MO', 'TH'],
    ])->assertSessionHasNoErrors();

    $serie = Evento::where('title', 'Lettura dei contatori')->firstOrFail();
    // Chi crea la serie la scrive ancora codificata due volte: la lettura la riporta a un elenco.
    expect($serie->ricorrenza->giorni())->toBe(['MO', 'TH']);

    $this->get(route('admin.eventi.edit', ['evento' => $serie->id, 'mode' => 'all']))
        ->assertInertia(fn (Assert $p) => $p->component('eventi/EventiEdit')
            ->where('evento.recurrence.by_day', ['MO', 'TH'])
            ->where('evento.recurrence.interval', 2)
            ->where('mode', 'all'));

    $this->get(route('admin.eventi.index'))
        ->assertInertia(fn (Assert $p) => $p->where('eventi.0.title', 'Lettura dei contatori')
            ->where('eventi.0.ricorrenza.by_day', ['MO', 'TH']));
});

test('«Fino al» come lo manda il modulo comprende l\'ultimo giorno', function () {
    // Il modulo manda il giorno con le 23:59: alla mezzanotte la regola lascerebbe fuori la data del 28/12 alle 9.
    $this->post(route('admin.eventi.store'), [
        'title' => 'Pulizia delle scale', 'start_time' => '2026-12-14 09:00', 'end_time' => '2026-12-14 10:00',
        'category_id' => $this->categoria->id, 'condomini_ids' => [$this->condominio->id], 'visibility' => 'public',
        'recurrence_frequency' => 'weekly', 'recurrence_interval' => 1, 'recurrence_by_day' => ['MO'],
        'recurrence_until' => '2026-12-28T23:59',
    ])->assertSessionHasNoErrors();

    $this->get(route('admin.eventi.index', ['date_from' => '2026-12-01', 'date_to' => '2027-01-31']))
        ->assertInertia(fn (Assert $p) => $p->where('eventi', fn ($eventi) => collect($eventi)
            ->where('title', 'Pulizia delle scale')->pluck('giorno')->values()->all() === ['2026-12-14', '2026-12-21', '2026-12-28']));
});

test('dopo la mezzanotte di Roma le card contano con il giorno di Roma', function () {
    // Le 23:30 UTC del 02/12 sono le 00:30 del 03/12 a Roma: l'evento del 02/12 è di ieri, quindi «Scaduti».
    Carbon::setTestNow(Carbon::parse('2026-12-02 23:30:00'));
    ($this->evento)('Sopralluogo del tetto', '2026-12-02 09:00:00');

    $this->get(route('admin.eventi.index'))
        ->assertInertia(fn (Assert $p) => $p->where('conteggi_card.scaduti', 1)->where('conteggi_card.sette', 0));
});

test('la seduta di un\'assemblea è nell\'agenda dello studio, non si cambia da qui e porta all\'assemblea', function () {
    $assemblea = Assemblea::create([
        'condominio_id' => $this->condominio->id, 'ambito' => AmbitoAssemblea::CONDOMINIO->value, 'tipo' => TipoAssemblea::ORDINARIA->value,
        'origine' => OrigineAssemblea::PROGRAMMA->value, 'stato' => StatoAssemblea::CONVOCATA->value, 'modalita' => ModalitaAssemblea::PRESENZA->value,
        'data' => '2026-12-15', 'luogo' => 'Sala condominiale', 'created_by' => $this->admin->id,
    ]);
    // Come la scrive `AgendaDellAssemblea`: nascosta ai condòmini, con `meta` e l'assemblea come `eventable`.
    ($this->evento)('Assemblea ordinaria — prima convocazione', '2026-12-15 18:00:00', [
        'visibility' => VisibilityStatus::HIDDEN->value, 'created_by' => null,
        'meta' => ['seduta_id' => 1, 'requires_action' => false, 'assemblea_id' => $assemblea->id],
        'eventable_type' => $assemblea->getMorphClass(), 'eventable_id' => $assemblea->id,
    ]);
    $url = route('admin.gestionale.assemblee.show', ['condominio' => $this->condominio->id, 'assemblea' => $assemblea->id]);

    $this->get(route('admin.eventi.index'))
        ->assertInertia(fn (Assert $p) => $p->where('eventi.0.title', 'Assemblea ordinaria — prima convocazione')
            ->where('eventi.0.visibility', 'hidden')
            ->where('eventi.0.puo', ['modificare' => false, 'eliminare' => false, 'approvare' => false])
            ->where('eventi.0.apri', ['etichetta' => 'Apri l’assemblea', 'url' => $url]));

    // Chi non vede le assemblee non vede nemmeno la seduta (1.13.0-beta.5): né nell'elenco né nei numeri delle card. Con «Visualizza assemblee» sì.
    $collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $collaboratore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_EVENTS->value]);
    $this->actingAs($collaboratore)->get(route('admin.eventi.index'))
        ->assertInertia(fn (Assert $p) => $p->has('eventi', 0)->where('conteggi_card.trenta', 0));
    $collaboratore->givePermissionTo(Permission::VIEW_ASSEMBLEE->value);
    $this->actingAs($collaboratore->fresh())->get(route('admin.eventi.index'))
        ->assertInertia(fn (Assert $p) => $p->where('eventi.0.title', 'Assemblea ordinaria — prima convocazione')->where('conteggi_card.trenta', 1)
            ->where('eventi.0.apri', ['etichetta' => 'Apri l’assemblea', 'url' => $url]));
});
