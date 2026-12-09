<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punti B9 e B10. B9 (rilievo M2): con l'incasso in un esercizio approvato o bloccato lo storno non segna l'originale
 * «annullata» (decisione 1081), e i lettori che guardavano solo lo stato lo chiedono al predicato di `StornoIncassoRateAction` (`giaStornata`,
 * `stornataSql`, `stornateFra`). B10: lo storno di un rimborso, senza natura, va come l'errore: la data del rimborso, poi l'esercizio di quella data.
 *
 * Il caso di B9 (K85): Bianca, una rata da € 300,00 con scadenza 30/11/2026, versata il 10/12/2026; il 2026 bloccato, il 2027 in corso; il 15/01/2027
 * l'incasso si storna come errore di registrazione. Il caso di B10: Ugo con € 200,00 di credito; il 05/03/2026 gliene rimborsano € 50,00; il
 * 15/01/2027, con il 2026 terminato o bloccato, il rimborso si storna.
 */

use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Enums\NaturaStorno;
use App\Models\Esercizio;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\User;
use App\Notifications\Gestionale\AvvisoCompensazioneNotification;
use App\Services\Gestionale\FattiDellaNota;
use App\Services\Gestionale\Ricevute\AvvisiCompensazione;
use App\Services\Gestionale\Ricevute\RicevutaIncasso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/RicevutaIncassoScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/** Il 2027 in corso sulla stessa gestione, e il 2026 nello stato dato. */
function b2slApriIl2027(array $s, string $stato2026): Esercizio
{
    $e2027 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e2027, $s['g']->id);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => $stato2026]);

    return $e2027;
}

/** Il caso K85: l'incasso di Bianca del 10/12/2026 stornato il 15/01/2027 come errore, con il 2026 nello stato dato. */
function b2slK85($test, string $stato = 'bloccato'): array
{
    $test->travelTo('2026-10-30 09:00:00');
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000, '2026-11-30', 30);
    $test->travelTo('2026-11-01 10:00:00');
    lcdEmetti($test, $s, [1], '2026-11-01');
    $test->travelTo('2026-12-10 10:00:00');
    $s['incasso'] = lcdIncassa($test, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2026-12-10');
    $s['e2027'] = b2slApriIl2027($s, $stato);
    $test->travelTo('2027-01-15 11:00:00');
    lcdStorna($test, $s, $s['incasso'], ['natura_storno' => 'errore_registrazione']);

    return $s;
}

/** Le righe dell'estratto conto della persona che hanno il protocollo dato, con il 2026 e il 2027 scelti nel menu. */
function b2slRigheDellEstratto($test, array $s, string $chi, ?string $protocollo): array
{
    $esercizi = Esercizio::where('condominio_id', $s['c']->id)->orderBy('data_inizio')->pluck('id')->implode(',');
    $props = $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone'][$chi]]) . '?esercizi=' . $esercizi)
        ->assertOk()->viewData('page')['props'];
    $trovate = [];
    $cerca = function ($nodo) use (&$cerca, &$trovate, $protocollo) {
        if (! is_array($nodo)) {
            return;
        }
        if (array_key_exists('protocollo', $nodo) && array_key_exists('dettagli', $nodo) && $nodo['protocollo'] === $protocollo) {
            $trovate[] = $nodo;

            return;
        }
        foreach ($nodo as $figlio) {
            $cerca($figlio);
        }
    };
    $cerca($props);

    return $trovate;
}

it('B9 — la ricevuta dell\'incasso stornato nel 2027 con il 2026 bloccato dice che è annullato e dà lo storno, anche se l\'incasso resta «registrata»', function () {
    $s = b2slK85($this);
    $incasso = ScritturaContabile::findOrFail($s['incasso']);
    expect($incasso->stato)->toBe('registrata');

    $ricevuta = app(RicevutaIncasso::class)->per($incasso);
    expect($ricevuta['annullato'])->toBeTrue()->and($ricevuta['storno'])->not->toBeNull();
});

it('B9 — l\'estratto conto di Bianca segna l\'incasso del 10/12/2026 come stornato, come quando è «annullata» nel terminato', function (string $stato) {
    $s = b2slK85($this, $stato);
    $protocollo = (string) DB::table('scritture_contabili')->where('id', $s['incasso'])->value('numero_protocollo');

    $righe = b2slRigheDellEstratto($this, $s, 'bianca', $protocollo);
    $stati = collect($righe)->flatMap(fn ($r) => collect($r['dettagli'])->where('type', 'rata')->pluck('status'))->unique()->values()->all();
    expect($righe)->not->toBeEmpty()->and($stati)->toBe(['stornata']);
})->with(['terminato', 'bloccato']);

it('1141 (a) — la nota integrativa del 2026 bloccato conta l\'incasso di Bianca prima e dopo lo storno del 15/01/2027: la rettifica è del 2027, fuori dal periodo letto', function () {
    // Riscritta per la 1141 (a): prima il fatto K4 del 2026 non c'era più dopo lo storno (l'incasso «stornato» per lo stato di oggi). Un esercizio bloccato
    // non cambia lettura dopo la sua fine (I29): lo storno conta nel periodo della sua rettifica.
    $this->travelTo('2026-10-30 09:00:00');
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000, '2026-11-30', 30);
    $this->travelTo('2026-11-01 10:00:00');
    lcdEmetti($this, $s, [1], '2026-11-01');
    $this->travelTo('2026-12-10 10:00:00');
    $incasso = lcdIncassa($this, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2026-12-10');
    b2slApriIl2027($s, 'bloccato');
    $prima = FattiDellaNota::k4(Esercizio::findOrFail($s['e']->id));
    $this->travelTo('2027-01-15 11:00:00');
    lcdStorna($this, $s, $incasso, ['natura_storno' => 'errore_registrazione']);

    expect($prima)->not->toBeNull()
        ->and(FattiDellaNota::k4(Esercizio::findOrFail($s['e']->id)))->toBe($prima)
        ->and(StornoIncassoRateAction::giaStornata($incasso))->toBeTrue();
});

it('1141 (a) — nel 2026 terminato lo storno come errore ha la rettifica nel 2026, alla data dell\'incasso: il fatto K4 del 2026 non lo conta', function () {
    $s = b2slK85($this, 'terminato');
    expect(DB::table('scritture_contabili')->where('scrittura_padre_id', $s['incasso'])->value('esercizio_id'))->toBe($s['e']->id)
        ->and(FattiDellaNota::k4(Esercizio::findOrFail($s['e']->id)))->toBeNull();
});

/** I blocchi dell'estratto conto di Bianca per il 2026 e il 2027, per anno: il versato e il saldo alla fine. */
function b2slBlocchi(array $s): array
{
    $e2026 = Esercizio::findOrFail($s['e']->id);
    $blocchi = app(\App\Services\Gestionale\EstrattoContoDellaPersona::class)->perEsercizi($s['c'], collect([$e2026, $s['e2027']]), $s['e2027'], $s['persone']['bianca'])['blocchi'];

    return collect($blocchi)->mapWithKeys(fn ($b) => [$b['esercizio']['anno'] => ['versato' => $b['totale_versamenti_raw'], 'saldo' => $b['chiusura_raw']]])->all();
}

it('1141 (b) — l\'assegno di Bianca di € 300,00 del 10/12/2026 tornato insoluto il 15/01/2027, con il 2026 terminato: l\'incasso resta «registrata» nel 2026, la rettifica va nel 2027, ed è stornato', function () {
    $this->travelTo('2026-10-30 09:00:00');
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000, '2026-11-30', 30);
    $this->travelTo('2026-11-01 10:00:00');
    lcdEmetti($this, $s, [1], '2026-11-01');
    $this->travelTo('2026-12-10 10:00:00');
    $s['incasso'] = lcdIncassa($this, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2026-12-10');
    $s['e2027'] = b2slApriIl2027($s, 'terminato');
    $this->travelTo('2027-01-15 11:00:00');
    lcdStorna($this, $s, $s['incasso']);

    $rettifica = DB::table('scritture_contabili')->where('scrittura_padre_id', $s['incasso'])->first();
    expect(ScritturaContabile::findOrFail($s['incasso'])->stato)->toBe('registrata')
        ->and([(int) $rettifica->esercizio_id, substr((string) $rettifica->data_competenza, 0, 10), $rettifica->natura_storno])->toBe([$s['e2027']->id, '2027-01-15', 'versamento_tornato'])
        ->and(StornoIncassoRateAction::giaStornata($s['incasso']))->toBeTrue();
    // Il denaro è entrato nel 2026 e uscito nel 2027 (1099): il 2026 tiene l'incasso, il 2027 porta la rettifica.
    $blocchi = b2slBlocchi($s);
    expect($blocchi['2026'])->toBe(['versato' => 30000, 'saldo' => 0])
        ->and($blocchi['2027']['saldo'])->toBe(30000);
});

it('1141 (b) — lo stesso assegno tornato insoluto il 20/12/2026, nello stesso esercizio: l\'incasso è «annullata», come prima', function () {
    $this->travelTo('2026-10-30 09:00:00');
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000, '2026-11-30', 30);
    $this->travelTo('2026-11-01 10:00:00');
    lcdEmetti($this, $s, [1], '2026-11-01');
    $this->travelTo('2026-12-10 10:00:00');
    $incasso = lcdIncassa($this, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2026-12-10');
    $this->travelTo('2026-12-20 11:00:00');
    lcdStorna($this, $s, $incasso);

    expect(ScritturaContabile::findOrFail($incasso)->stato)->toBe('annullata')
        ->and(ScritturaContabile::findOrFail($incasso)->natura_storno?->value ?? ScritturaContabile::findOrFail($incasso)->natura_storno)->toBe('versamento_tornato')
        ->and((int) DB::table('scritture_contabili')->where('scrittura_padre_id', $incasso)->value('esercizio_id'))->toBe($s['e']->id);
});

it('B10 — il rimborso del 05/03/2026 stornato il 15/01/2027: nel 2026 terminato la rettifica resta nel 2026 alla data del rimborso; nel bloccato va nel 2027 al primo giorno, e l\'estratto conto non lo offre più da stornare', function (string $stato, string $esercizio, string $data, string $statoDelRimborso, string $dataFiglia) {
    $this->travelTo('2026-03-01 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 12, 'rata_zero', [['ugo', 'A', -20000]]);
    $this->travelTo('2026-03-06 10:00:00');
    $this->actingAs($this->user)->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$s['c'], $s['persone']['ugo']]),
        ['rata_quote_id' => lcdQuota($s, 'ugo', 0), 'cassa_id' => $s['cassa']->id, 'data_rimborso' => '2026-03-05', 'importo' => '50,00'])->assertSessionHasNoErrors();
    $rimborso = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'rimborso_condomino')->value('id');
    // La rata dei saldi emessa dopo il rimborso: lo storno restituisce il credito, e la figlia dell'emissione lo porta fra i crediti verso condomini.
    $this->travelTo('2026-03-10 10:00:00');
    lcdEmetti($this, $s, [0], '2026-03-10');
    $e2027 = b2slApriIl2027($s, $stato);
    $this->travelTo('2027-01-15 11:00:00');

    $this->actingAs($this->user)->from('/estratto')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $rimborso]))->assertSessionHasNoErrors();

    $rettifica = DB::table('scritture_contabili')->where('scrittura_padre_id', $rimborso)->where('tipo_movimento', 'rettifica')->first();
    expect((int) $rettifica->esercizio_id)->toBe($esercizio === '2026' ? (int) $s['e']->id : (int) $e2027->id)
        ->and(substr((string) $rettifica->data_competenza, 0, 10))->toBe($data)
        ->and(DB::table('scritture_contabili')->where('id', $rimborso)->value('stato'))->toBe($statoDelRimborso);
    // C2 (1137 (1)): la figlia segue la rettifica. Nel terminato resta nel 2026, non prima dell'emissione di cui è figlia; nel bloccato va nel 2027 al
    // primo giorno, con la rettifica.
    $figlia = DB::table('scritture_contabili')->where('tipo_movimento', 'emissione_rata')->where('causale', 'like', 'Credito riportato restituito da uno storno%')->sole();
    expect([(int) $figlia->esercizio_id, substr((string) $figlia->data_competenza, 0, 10)])->toBe([(int) $rettifica->esercizio_id, $dataFiglia]);

    $protocollo = (string) DB::table('scritture_contabili')->where('id', $rimborso)->value('numero_protocollo');
    $righe = b2slRigheDellEstratto($this, $s, 'ugo', $protocollo);
    expect($righe)->not->toBeEmpty()
        ->and(collect($righe)->pluck('stornabile')->unique()->values()->all())->toBe([false])
        ->and(collect($righe)->flatMap(fn ($r) => collect($r['dettagli'])->pluck('text'))->filter(fn ($t) => str_starts_with((string) $t, 'Rimborso del credito (stornato)'))->count())->toBeGreaterThan(0);
})->with([
    'terminato' => ['terminato', '2026', '2026-03-05', 'annullata', '2026-03-10'],
    'bloccato' => ['bloccato', '2027', '2027-01-01', 'registrata', '2027-01-01'],
]);

it('B9 — l\'avviso di compensazione di Anna: l\'incasso di solo credito del 01/03/2026, stornato nel 2027 con il 2026 bloccato, esce dalle compensazioni da avvisare e l\'avviso in coda non parte, anche se l\'incasso resta «registrata»', function () {
    Queue::fake();
    config(['mail.default' => 'array']);
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    $this->travelTo('2026-03-02 10:00:00');
    incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 170.00);
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1->fresh(), -20.00], [$s->anna2, 20.00]], '2026-03-01', 0.00);
    $compensazioni = fn () => $this->actingAs($utente)->get(route('admin.gestionale.ricevute.index', ['condominio' => $s->condominio->id, 'ricevuta' => 'tutte',
        'data_da' => '2026-01-01', 'data_a' => '2026-12-31']))->assertOk()->viewData('page')['props']['compensazioni']['righe'];
    expect($compensazioni())->toHaveCount(1);
    $this->actingAs($utente)->postJson(route('admin.gestionale.ricevute.avvisi-compensazione.invia', ['condominio' => $s->condominio->id]),
        ['avvisi' => [$incasso->id . ':' . $s->anna->id], 'indirizzi' => ['email']])->assertOk();
    $riga = RegistroInvio::where('tipo', AvvisiCompensazione::TIPO)->sole();

    $e2027 = Esercizio::create(['condominio_id' => $s->condominio->id, 'nome' => '2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e2027, $s->gestione->id);
    DB::table('esercizi')->where('id', $s->esercizio->id)->update(['stato' => 'bloccato']);
    $this->travelTo('2027-01-15 11:00:00');
    app(StornoIncassoRateAction::class)->execute($incasso->fresh(['righe', 'quotePagate', 'figlie']), $s->condominio, NaturaStorno::ERRORE_REGISTRAZIONE);

    expect(DB::table('scritture_contabili')->where('id', $incasso->id)->value('stato'))->toBe('registrata')
        ->and($compensazioni())->toBe([]);
    $notifica = new AvvisoCompensazioneNotification([$riga->id]);
    expect($notifica->shouldSend(new \Illuminate\Notifications\AnonymousNotifiable, 'mail'))->toBeFalse()
        ->and($riga->fresh()->stato)->toBe(RegistroInvio::STATO_NON_PARTITA)
        ->and($riga->fresh()->errore)->toBe(AvvisoCompensazioneNotification::ANNULLATO_PRIMA_DELL_INVIO);
});

/*
 * Domanda 27 della parte B (le prove dei lettori di B9 che non ne avevano una): la notifica della ricevuta, i versamenti per conto di altri,
 * l'emissione, l'elenco delle ricevute e la pagina delle ricevute, sul caso K85. Il riallineamento dei crediti non ha una prova sua: la compensazione
 * di un incasso in un anno approvato o bloccato resta fuori prima della transazione (G23), e il predicato conta solo se lo storno arriva mentre gira.
 */

/** Il caso K85 fino all'incasso del 10/12/2026 di € 300,00, senza lo storno. Con `$versatoDa` il versamento lo fa quella persona, per Bianca. */
function b2slcK85PrimaDelloStorno($test, ?string $versatoDa = null): array
{
    $test->travelTo('2026-10-30 09:00:00');
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000, '2026-11-30', 30);
    $test->travelTo('2026-11-01 10:00:00');
    lcdEmetti($test, $s, [1], '2026-11-01');
    $test->travelTo('2026-12-10 10:00:00');
    if ($versatoDa === null) {
        $s['incasso'] = lcdIncassa($test, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2026-12-10');

        return $s;
    }
    $s['persone'][$versatoDa] = tap(\App\Models\Anagrafica::forceCreate(['nome' => ucfirst($versatoDa), 'email' => "b2slc-{$versatoDa}-{$s['c']->id}@test.it", 'indirizzo' => 'Via Roma 2',
        'codice_fiscale' => strtoupper(str_pad($versatoDa, 6, 'X')) . str_pad((string) $s['c']->id, 10, '7', STR_PAD_LEFT)]), fn ($a) => $a->condomini()->syncWithoutDetaching([$s['c']->id]));
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['persone']['bianca']->id, 'versato_da_id' => $s['persone'][$versatoDa]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-12-10',
        'importo_totale' => '300.00', 'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'gestione_id' => $s['g']->id,
        'dettaglio_pagamenti' => [['rata_id' => lcdQuota($s, 'bianca', 1), 'importo' => '300.00']],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $s['incasso'] = (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->max('id');

    return $s;
}

/** Lo storno del caso K85: il 2027 in corso, il 2026 nello stato dato, il 15/01/2027 come errore di registrazione. */
function b2slcStorna($test, array $s, string $stato = 'bloccato'): array
{
    $s['e2027'] = b2slApriIl2027($s, $stato);
    $test->travelTo('2027-01-15 11:00:00');
    lcdStorna($test, $s, $s['incasso'], ['natura_storno' => 'errore_registrazione']);
    expect(DB::table('scritture_contabili')->where('id', $s['incasso'])->value('stato'))->toBe($stato === 'bloccato' ? 'registrata' : 'annullata');

    return $s;
}

/** La ricevuta dell'incasso di Bianca per email, dalla rotta della pagina delle ricevute: una riga del registro, in coda. */
function b2slcInviaLaRicevuta($test, array $s, $utente): RegistroInvio
{
    $test->actingAs($utente)->postJson(route('admin.gestionale.ricevute.invia', ['condominio' => $s['c']->id]), [
        'incassi' => [$s['incasso']], 'indirizzi' => ['email'], 'bollo_sopra' => 'assolta', 'modo_bollo' => 'virtuale', 'bollo_sotto' => 'non_dovuta',
    ])->assertOk()->assertJson(['in_coda' => 1]);

    return RegistroInvio::where('documentabile_id', $s['incasso'])->where('tipo', RegistroInvio::TIPO_RICEVUTA)->sole();
}

it('B9 (domanda 27) — la ricevuta di Bianca in coda per email non parte se l\'incasso si storna prima dell\'invio, anche con il 2026 bloccato e l\'incasso «registrata»', function () {
    Queue::fake();
    $utente = amministratoreRicevute();
    $s = b2slcK85PrimaDelloStorno($this);
    $riga = b2slcInviaLaRicevuta($this, $s, $utente);
    $lavori = Queue::pushed(\Illuminate\Notifications\SendQueuedNotifications::class);
    expect($lavori)->toHaveCount(1);

    b2slcStorna($this, $s);
    foreach ($lavori as $lavoro) {
        $lavoro->handle(app(\Illuminate\Notifications\ChannelManager::class));
    }

    expect(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(0)
        ->and($riga->fresh()->stato)->toBe(RegistroInvio::STATO_NON_PARTITA)
        ->and($riga->fresh()->errore)->toBe(\App\Notifications\Gestionale\RicevutaIncassoNotification::ANNULLATO_PRIMA_DELL_INVIO);
});

it('B9 (domanda 27) — i versamenti per conto di altri: Ugo ha versato i € 300,00 di Bianca; stornato il versamento con il 2026 bloccato, il riquadro di Ugo lo dice stornato', function () {
    $s = b2slcK85PrimaDelloStorno($this, 'ugo');
    $riquadro = fn () => app(\App\Services\Gestionale\VersamentiPerContoDiAltri::class)->per($s['c'], $s['persone']['ugo']);
    expect($riquadro())->toHaveCount(1)->and($riquadro()[0]['stornato'])->toBeFalse()->and($riquadro()[0]['importo_cents'])->toBe(30000);

    b2slcStorna($this, $s);

    expect($riquadro())->toHaveCount(1)->and($riquadro()[0]['stornato'])->toBeTrue();
});

it('B9 (domanda 27) — l\'emissione: la ricevuta di Bianca rimasta «non partita» non si riprova e non si rimanda dopo lo storno con il 2026 bloccato', function () {
    Queue::fake();
    $utente = amministratoreRicevute();
    $s = b2slcK85PrimaDelloStorno($this);
    $riga = b2slcInviaLaRicevuta($this, $s, $utente);
    $riga->forceFill(['stato' => RegistroInvio::STATO_NON_PARTITA, 'errore' => 'Il server di posta non ha risposto.'])->save();
    $emissione = app(\App\Services\Gestionale\Ricevute\EmissioneRicevute::class);
    expect($emissione->daRiprovare($s['c'])->pluck('id')->all())->toBe([$riga->id]);

    b2slcStorna($this, $s);

    expect($emissione->daRiprovare($s['c'])->all())->toBe([]);
    expect(fn () => $emissione->inviaDiNuovo($s['c'], $riga->fresh(), $utente))
        ->toThrow(\App\Exceptions\Gestionale\RicevutaNonEmettibileException::class, 'L\'incasso è annullato: si rimanda per email solo una ricevuta che era già partita; altrimenti si stampa.');
});

it('B9 (domanda 27) — l\'emissione: della ricevuta di Bianca già partita, dopo lo storno con il 2026 bloccato, «Non serve comunicarla» si segna', function () {
    Queue::fake();
    $utente = amministratoreRicevute();
    $s = b2slcK85PrimaDelloStorno($this);
    $riga = b2slcInviaLaRicevuta($this, $s, $utente);
    $riga->forceFill(['stato' => RegistroInvio::STATO_INVIATA])->save();

    b2slcStorna($this, $s);

    $esito = app(\App\Services\Gestionale\Ricevute\EmissioneRicevute::class)->nonServeComunicarla(ScritturaContabile::findOrFail($s['incasso']), $utente);
    expect($esito['segnata'])->toBeTrue()
        ->and(RegistroInvio::where('documentabile_id', $s['incasso'])->where('stato', RegistroInvio::STATO_NON_DA_COMUNICARE)->exists())->toBeTrue();
});

it('B9 (domanda 27) — l\'elenco delle ricevute: stornato con il 2026 bloccato, l\'incasso di Bianca non è più fra quelli da ricevere, e chiesto per numero si conta fra gli annullati', function () {
    $s = b2slcK85PrimaDelloStorno($this);
    $elenco = app(\App\Services\Gestionale\Ricevute\ElencoRicevute::class);
    expect($elenco->righe($s['c'])->pluck('id')->all())->toBe([$s['incasso']]);

    b2slcStorna($this, $s);

    expect($elenco->righe($s['c'])->all())->toBe([])
        ->and($elenco->esclusi($s['c'], [$s['incasso']]))->toBe(['annullati' => 1, 'senza_versamento' => 0, 'piu_persone' => 0]);
});

it('B9 (domanda 27) — la pagina delle ricevute e quella dell\'incasso: la ricevuta di Bianca già partita, dopo lo storno con il 2026 bloccato, è fra le annullate da comunicare, e «Invia di nuovo» la manda all\'indirizzo di allora', function () {
    Queue::fake();
    $utente = amministratoreRicevute();
    $s = b2slcK85PrimaDelloStorno($this);
    $riga = b2slcInviaLaRicevuta($this, $s, $utente);
    $riga->forceFill(['stato' => RegistroInvio::STATO_INVIATA])->save();
    $allora = (string) $riga->destinatario;
    $s['persone']['bianca']->forceFill(['email' => 'bianca.nuova@test.it'])->save();
    $annullate = fn () => collect($this->actingAs($utente)->get(route('admin.gestionale.ricevute.index', ['condominio' => $s['c']->id]))->assertOk()
        ->viewData('page')['props']['annullate_da_comunicare'])->pluck('id')->all();
    expect($annullate())->toBe([]);

    $this->travel(1)->minutes();
    b2slcStorna($this, $s);

    expect($annullate())->toBe([$s['incasso']]);
    $emissioni = \App\Http\Controllers\Gestionale\Movimenti\RicevuteIncassiController::emissioniDi(ScritturaContabile::findOrFail($s['incasso']));
    expect($emissioni[0]['manda_a'])->toBe($allora)->and($allora)->not->toBe('bianca.nuova@test.it');
});
