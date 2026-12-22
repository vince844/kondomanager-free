<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1112 (decisione 1577): dopo «Blocca», la frase che manda a scrivere un saldo a mano dice dove va quel saldo, e il messaggio dopo il
 * saldo lo dice quando il piano dell'esercizio ha rate già emesse.
 *
 * Il caso (dalla lente «decide l'amministratore» della chiusura della 1.13.0-beta.4, D4): 2026 approvato e bloccato; Bianchi ha la rata 1 del «Preventivo
 * 2027» (€ 900,00, con dentro il saldo della chiusura) emessa il 15/01/2027 e la rata 2 (€ 600,00) da emettere. A marzo si scrive un saldo di − € 50,00
 * nel 2027. Il piano ha una rata emessa e non si ricalcola: il saldo resta fra i saldi liberi, e le rate restano € 900,00 e € 600,00.
 */

use App\Http\Controllers\Gestionale\Saldi\SaldoInizialeController;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';

beforeEach(function () {
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il caso della lente: il 2026 chiuso con il saldo di Bianchi riportato nel 2027, il «Preventivo 2027» in due rate con dentro quel saldo. Oggi 20/03/2027. */
function s12Caso($test): array
{
    $test->travelTo('2026-11-20 10:00:00');
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'tutte_rate', [], 120000, '2026-02-15', 15);
    lcdEmetti($test, $s, [1, 2, 3, 4], '2026-11-20');
    foreach ([1, 2, 3] as $n) {
        lcdIncassa($test, $s, 'bianchi', [lcdQuota($s, 'bianchi', $n) => 30000], '2026-11-20');
    }
    $e27 = apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, 'terminato');
    $test->travelTo('2027-01-15 10:00:00');
    $chiusura = cdpChiusura($s['e']->fresh(), $e27);
    cdpRiporta($chiusura, lcdQuota($s, 'bianchi', 4));
    $persona = (int) $s['persone']['bianchi']->id;
    $saldo = cdpSaldo($chiusura, (int) $s['g']->id, $persona, (int) $s['immobili']['B']->id, 30000);
    $chiusura->forceFill(['righe' => ['persone' => [['anagrafica_id' => $persona, 'immobile_id' => (int) $s['immobili']['B']->id, 'gestione_id' => (int) $s['g']->id,
        'gestione_di_arrivo' => (int) $s['g']->id, 'totale' => (int) $saldo->saldo_iniziale, 'saldo_id' => (int) $saldo->id, 'letta_il' => '2027-01-15']]], 'riportata_il' => '2027-01-15 10:00:00'])->save();
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'approvato']);
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e27->id, 'nome' => 'Preventivo 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 2, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-02-15', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e27);
    $test->travelTo('2027-03-20 10:00:00');

    return $s + ['piano27' => $piano->fresh(), 'e27' => $e27, 'riga' => $saldo];
}

function s12Rata(array $s, int $n): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->where('numero_rata', $n)->value('id');
}

function s12Quote(array $s): array
{
    return DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['piano27']->id)
        ->orderBy('rate.numero_rata')->pluck('rate_quote.importo', 'rate.numero_rata')->map(fn ($v) => (int) $v)->all();
}

function s12EmettiLaPrima($test, array $s): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano27']]),
        ['rate_ids' => [s12Rata($s, 1)], 'data_emissione' => '2027-01-15', 'invia_notifiche' => false])->assertSessionHasNoErrors();
}

function s12Saldo($test, array $s, int $cents)
{
    return $test->actingAs($test->user)->from('/saldi')->post(route('admin.gestionale.saldi.store', [$s['c']]), [
        'anagrafica_id' => $s['persone']['bianchi']->id, 'immobile_id' => $s['immobili']['B']->id, 'gestione_id' => $s['g']->id, 'saldo_iniziale' => $cents,
    ]);
}

it('il caso: dopo «Blocca», con la rata 1 emessa, il saldo di − € 50,00 si scrive e il messaggio dice che il piano non lo prende e dove va; le rate restano', function () {
    $s = s12Caso($this);
    s12EmettiLaPrima($this, $s);
    ChiusuraDellEsercizio::blocca($s['c'], $s['e']->fresh(), $this->user);
    $prima = s12Quote($s);
    expect($prima)->toBe([1 => 90000, 2 => 60000]);

    // La frase della riga del riporto, che manda a scrivere il saldo, dice dove va.
    expect($s['riga']->fresh()->fraseDelRiporto())->toBe('Questa riga viene dalla chiusura del 2026, che è bloccato: non si toglie più, e una correzione si fa con un saldo '
        . 'scritto a mano nell\'esercizio in corso. Il saldo scritto a mano non cambia le rate già emesse, e un piano che ne ha non lo prende: lo prende il prossimo piano della gestione che applica i saldi.');

    s12Saldo($this, $s, -5000)->assertSessionHasNoErrors();

    expect(session('message'))->toBe(['type' => 'warning', 'message' => 'Saldo aggiunto. Il piano «Preventivo 2027» ha già rate emesse e non lo prende: il credito di € 50,00 '
        . 'resta fra i saldi liberi, e lo scala il prossimo piano della gestione «Ordinaria 2026» che applica i saldi, nelle rate che sceglie per i crediti.'])
        ->and(s12Quote($s))->toBe($prima)
        ->and((bool) Saldo::where('origine', 'manuale')->where('saldo_iniziale', -5000)->value('is_applicato'))->toBeFalse()
        ->and(session('message.message'))->not->toContain('Saldi iniziali');
});

it('un debito di + € 50,00 nello stesso caso: lo chiede il prossimo piano, o subito «Rendi incassabili questi saldi»', function () {
    $s = s12Caso($this);
    s12EmettiLaPrima($this, $s);
    ChiusuraDellEsercizio::blocca($s['c'], $s['e']->fresh(), $this->user);

    s12Saldo($this, $s, 5000)->assertSessionHasNoErrors();

    expect(session('message'))->toBe(['type' => 'warning', 'message' => 'Saldo aggiunto. Il piano «Preventivo 2027» ha già rate emesse e non lo prende: il debito di € 50,00 '
        . 'resta fra i saldi liberi, e lo chiede il prossimo piano della gestione «Ordinaria 2026» che applica i saldi; per chiederlo subito c\'è «Rendi incassabili questi saldi».']);

    // Il pulsante che il messaggio nomina c'è: la pagina dei saldi ha il debito fra quelli da rendere incassabili, e la creazione del piano lo propone.
    $this->withoutVite();
    $this->actingAs($this->user)->get(route('admin.gestionale.saldi.index', [$s['c']]))->assertOk()
        ->assertInertia(fn ($p) => $p->where('saldi_incassabili.0.gestione_id', (int) $s['g']->id)->where('saldi_incassabili.0.totale', 5000)->etc());
});

it('senza rate emesse nel piano dell\'esercizio il messaggio è solo «Saldo aggiunto.»; e così il saldo rimosso', function () {
    $s = s12Caso($this);

    s12Saldo($this, $s, -5000)->assertSessionHasNoErrors();
    expect(session('message'))->toBe(['type' => 'success', 'message' => 'Saldo aggiunto.']);

    $id = (int) Saldo::where('origine', 'manuale')->where('saldo_iniziale', -5000)->value('id');
    $this->actingAs($this->user)->from('/saldi')->delete(route('admin.gestionale.saldi.destroy', [$s['c'], $id]))->assertSessionHasNoErrors();
    expect(session('message'))->toBe(['type' => 'success', 'message' => 'Saldo rimosso.']);
});

// Scettico della tappa 3b: «lo scala il prossimo piano» non diceva tutto. Un piano già generato e senza rate emesse prende il credito scritto dopo al
// «Ricalcola»: la generazione prende i saldi liberi del suo esercizio (`SaldiDelPiano::filtra`). Il caso: il «Preventivo 2027» ha la rata 1 da € 900,00
// e la rata 2 da € 600,00, nessuna emessa; si scrive − € 50,00 a Bianchi, e al «Ricalcola» la rata 1 (la scelta del piano, «prima_rata») è € 850,00.
it('un piano generato e senza rate emesse prende al «Ricalcola» il credito scritto dopo: il saldo è del piano e la rata 1 passa da € 900,00 a € 850,00', function () {
    $s = s12Caso($this);
    expect(s12Quote($s))->toBe([1 => 90000, 2 => 60000]);

    s12Saldo($this, $s, -5000)->assertSessionHasNoErrors();
    expect(session('message'))->toBe(['type' => 'success', 'message' => 'Saldo aggiunto.']);
    $saldo = Saldo::where('origine', 'manuale')->where('saldo_iniziale', -5000)->firstOrFail();
    expect($saldo->piano_rate_id)->toBeNull()->and(s12Quote($s))->toBe([1 => 90000, 2 => 60000]);

    // Il piano dello scenario nasce senza la riga delle voci, che un piano creato dalla pagina ha sempre: senza, il ricalcolo lo rifiuta (Coda 438).
    $conto = (int) DB::table('conti')->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->where('piani_conti.gestione_id', $s['g']->id)
        ->where('conti.nome', 'Spese generali')->value('conti.id');
    $s['piano27']->capitoli()->attach($conto, ['importo' => 120000, 'note' => 'Preventivo 2027']);

    $this->actingAs($this->user)->from('/piani')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e27'], $s['piano27']]),
        ['accetta_destinatari' => true, 'nota_destinatari' => 'Ricalcolo dopo il saldo'])->assertSessionHasNoErrors();

    expect(session('message.type'))->toBe('success', (string) session('message.message'))
        ->and((int) $saldo->fresh()->piano_rate_id)->toBe((int) $s['piano27']->id)
        ->and(s12Quote($s))->toBe([1 => 85000, 2 => 60000]);
});

it('due piani della gestione con rate emesse si nominano tutti e due; un piano di un altro esercizio, o di un\'altra gestione, non conta', function () {
    $s = s12Caso($this);
    s12EmettiLaPrima($this, $s);
    $nuovo = fn (array $campi) => \App\Models\Gestionale\PianoRate::create($campi + ['condominio_id' => $s['c']->id, 'stato' => 'approvato', 'tipo' => 'straordinario',
        'numero_rate' => 1, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-02-15', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => false]);
    $conEmessa = function (\App\Models\Gestionale\PianoRate $p) use ($s) {
        $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $p->id, 'numero_rata' => 1, 'descrizione' => 'Rata n.1 - ' . $p->nome, 'data_scadenza' => '2027-02-15',
            'importo_totale' => 1000, 'stato' => 'emessa', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rate_quote')->insert(['rata_id' => $rata, 'anagrafica_id' => $s['persone']['bianchi']->id, 'immobile_id' => $s['immobili']['B']->id, 'importo' => 1000,
            'importo_pagato' => 0, 'stato' => 'da_pagare', 'scrittura_contabile_id' => DB::table('scritture_contabili')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    };
    $conEmessa($nuovo(['gestione_id' => $s['g']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Tetto 2027']));
    // Nel 2026 e su un'altra gestione: non sono il piano dove andrebbe il saldo.
    $conEmessa($nuovo(['gestione_id' => $s['g']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Vecchio 2026']));
    $altra = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Facciata', 'tipo' => 'straordinaria']);
    $conEmessa($nuovo(['gestione_id' => $altra->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Facciata 2027']));

    expect(SaldoInizialeController::doveVaIlSaldo((int) $s['e27']->id, (int) $s['g']->id, -5000))
        ->toBe('I piani «Preventivo 2027» e «Tetto 2027» hanno già rate emesse e non lo prendono: il credito di € 50,00 resta fra i saldi liberi, e lo scala il prossimo '
            . 'piano della gestione «Ordinaria 2026» che applica i saldi, nelle rate che sceglie per i crediti.')
        ->and(SaldoInizialeController::doveVaIlSaldo((int) $s['e27']->id, (int) $s['g']->id, 0))->toBeNull();
});

// Scettico della tappa 2: il messaggio diceva «lo scala la prima rata del prossimo piano», ma un piano «Spalma su tutte le rate» lo divide fra le rate
// e uno con la rata 0 lo mette lì. Il caso: dopo il saldo di − € 50,00 si crea il «Conguaglio 2027», in due rate, spalmato: prende il saldo e lo
// divide, − € 25,00 per rata. Il messaggio non nomina più una rata, e dice la scelta per i «Crediti pregressi» del piano che lo prende (PR 86: «Metodo di
// distribuzione» non è più nella pagina del nuovo piano).
it('il prossimo piano che applica i saldi prende il credito come dice la sua scelta per i «Crediti pregressi»: spalmato, − € 25,00 per rata', function () {
    $s = s12Caso($this);
    s12EmettiLaPrima($this, $s);
    ChiusuraDellEsercizio::blocca($s['c'], $s['e']->fresh(), $this->user);
    s12Saldo($this, $s, -5000)->assertSessionHasNoErrors();
    expect(session('message.message'))->not->toContain('prima rata')->toContain('nelle rate che sceglie per i crediti');

    $conguaglio = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id,
        'nome' => 'Conguaglio 2027', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 2, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-04-15',
        'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($conguaglio, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);

    $usato = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $conguaglio->id)
        ->where('rate_quote.anagrafica_id', $s['persone']['bianchi']->id)->orderBy('rate.numero_rata')->pluck('rate_quote.regole_calcolo', 'rate.numero_rata')
        ->map(fn ($r) => (int) (json_decode((string) $r, true)['importi']['saldo_usato'] ?? 0))->all();
    expect($usato)->toBe([1 => -2500, 2 => -2500])
        ->and((int) Saldo::where('origine', 'manuale')->where('saldo_iniziale', -5000)->value('piano_rate_id'))->toBe((int) $conguaglio->id);
});

// Scettico della tappa 2: la modifica del saldo non diceva niente. Il caso: − € 50,00 portato a − € 80,00, con la rata 1 emessa.
it('anche la modifica di un saldo libero dice dove va, con la cifra nuova; un saldo che resta senza rate emesse dice solo «Saldo aggiornato.»', function () {
    $s = s12Caso($this);
    s12Saldo($this, $s, -5000)->assertSessionHasNoErrors();
    $id = (int) Saldo::where('origine', 'manuale')->where('saldo_iniziale', -5000)->value('id');
    $modifica = fn (int $cents) => $this->actingAs($this->user)->from('/saldi')
        ->put(route('admin.gestionale.saldi.update', [$s['c'], $id]), ['saldo_iniziale' => $cents, 'gestione_id' => $s['g']->id])->assertSessionHasNoErrors();

    $modifica(-6000);
    expect(session('message'))->toBe(['type' => 'success', 'message' => 'Saldo aggiornato.']);

    s12EmettiLaPrima($this, $s);
    $modifica(-8000);
    expect(session('message'))->toBe(['type' => 'warning', 'message' => 'Saldo aggiornato. Il piano «Preventivo 2027» ha già rate emesse e non lo prende: il credito di € 80,00 '
        . 'resta fra i saldi liberi, e lo scala il prossimo piano della gestione «Ordinaria 2026» che applica i saldi, nelle rate che sceglie per i crediti.'])
        ->and(s12Quote($s))->toBe([1 => 90000, 2 => 60000]);
});

// Scettico della tappa 2: un piano senza esercizio (quelli di prima della Coda 75) con rate emesse non si nominava. Il suo esercizio si legge come lo
// legge il resto del programma: il «Preventivo 2027», creato il 15/01/2027, è del 2027.
it('un piano senza esercizio con rate emesse si nomina se il suo esercizio, letto dalle date, è quello del saldo', function () {
    $s = s12Caso($this);
    s12EmettiLaPrima($this, $s);
    DB::table('piani_rate')->where('id', $s['piano27']->id)->update(['esercizio_id' => null]);

    expect(SaldoInizialeController::doveVaIlSaldo((int) $s['e27']->id, (int) $s['g']->id, 5000))
        ->toStartWith('Il piano «Preventivo 2027» ha già rate emesse e non lo prende: il debito di € 50,00')
        // Nel 2026 c'è il «Preventivo 2026», con le sue rate emesse: il piano senza esercizio, che è del 2027, lì non si nomina.
        ->and(SaldoInizialeController::doveVaIlSaldo((int) $s['e']->id, (int) $s['g']->id, 5000))->toStartWith('Il piano «Preventivo 2026» ha già')->not->toContain('2027');
});
