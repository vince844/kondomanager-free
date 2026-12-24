<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.7, Coda 1257: il conguaglio già scritto a mano nel nuovo anno come «Intero immobile (solidale)», cioè per tutta l'unità.
 *
 * Fino alla beta.6 la domanda «È già questo conguaglio» c'era solo per i saldi di una persona: quello dell'unità si contava due volte. Ora si chiede una volta
 * per unità, e la cifra esce dalla riga di ognuno con la divisione del piano rate.
 *
 * Il caso: interno 1 (412.50) di Ada, o di Ada e Dario a metà; interno 2 (587.50) di Bruno. Preventivo € 1.200,00, speso € 1.437,65, rate pagate. Il
 * conguaglio dell'interno 1 è € 98,03: in due sono € 49,02 e € 49,01.
 */

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura;
use App\Services\Gestionale\Esercizi\StampaDelRiporto;
use App\Services\Gestionale\StatoPatrimonialeService;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';
require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/** @param string $piano 'nessuno'; 'emesso', il piano del 2027 che ha preso il saldo, con la rata 1 emessa */
function b7suCaso($test, bool $inDue, string $piano = 'nessuno', int $centesimi = 9803, ?array $aMano = null, ?int $suoDiAda = null): PassaggiNelConguaglio
{
    $x = new PassaggiNelConguaglio($test);
    $x->il('2026-01-07');
    $s = $x->s = Beta51Scenario::nuovo($test);
    $x->e[2026] = $s->e;
    $s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->tabella('Proprietà', ['1' => 412.50, '2' => 587.50])->titolare('1', 'ada', 'proprietario', $inDue ? 50 : 100)->titolare('2', 'bruno');
    if ($inDue) {
        $s->titolare('1', 'dario', 'proprietario', 50);
    }
    $s->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Servizi', 120000, ['Proprietà' => 100]);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10', 2);
    $x->emette($p);
    $x->il('2026-06-12');
    foreach ($inDue ? ['ada', 'dario', 'bruno'] : ['ada', 'bruno'] as $chi) {
        $x->incassa($chi, $p);
    }
    $x->fattura(2026, 143765, '2026-06-12');
    $x->il('2027-01-15');
    $x->apri(2027);
    $x->il('2027-02-20');
    $x->ferma(2026);
    $test->actingAs($s->admin)->post(route('admin.gestionale.saldi.store', [$s->c]), ['anagrafica_id' => null, 'immobile_id' => $s->unita['1']->id, 'gestione_id' => $x->g(),
        'saldo_iniziale' => $centesimi, 'descrizione' => 'Conguaglio 2026'])->assertSessionHasNoErrors();
    if ($suoDiAda !== null) {
        $test->actingAs($s->admin)->post(route('admin.gestionale.saldi.store', [$s->c]), ['anagrafica_id' => $x->id('ada'), 'immobile_id' => $s->unita['1']->id, 'gestione_id' => $x->g(),
            'saldo_iniziale' => $suoDiAda, 'descrizione' => 'Citofono 2025'])->assertSessionHasNoErrors();
    }
    session()->flush();
    if ($piano === 'emesso') {
        $extra = $aMano === null ? [] : ['saldi_config' => [['saldo_id' => b7suSaldo($x)->id, 'ripartizioni' => array_map(fn (string $chi, string $euro) => ['anagrafica_id' => $x->id($chi), 'importo' => $euro],
            array_keys($aMano), array_values($aMano))]]];
        $x->emette($x->piano(2027, 'Rate 2027', '2027-03-10', 2, $extra), [1]);
    }

    return $x;
}

function b7suSaldo(PassaggiNelConguaglio $x): Saldo
{
    return Saldo::where('esercizio_id', $x->anno(2027)->id)->whereNull('anagrafica_id')->sole();
}

function b7suPagina($test, PassaggiNelConguaglio $x, array $scelte = []): array
{
    app()->forgetScopedInstances();

    return $test->actingAs($x->s->admin)->get(route('admin.gestionale.esercizi.approvazione', [$x->s->c, $x->anno(2026)]) . '?' . http_build_query(['scelte' => json_encode($scelte)]))
        ->assertOk()->viewData('page')['props'];
}

/** Quanto resta da chiedere per l'interno 1 nel 2027: i saldi fuori da un piano e le rate del piano. */
function b7suInterno1(PassaggiNelConguaglio $x): int
{
    $u = $x->s->unita['1']->id;

    return (int) Saldo::where('esercizio_id', $x->anno(2027)->id)->where('immobile_id', $u)->whereNull('piano_rate_id')->sum('saldo_iniziale')
        + (int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')->where('p.nome', 'Rate 2027')->where('q.immobile_id', $u)->sum('q.importo');
}

function b7suSbilancio(PassaggiNelConguaglio $x): array
{
    app()->forgetScopedInstances();

    return array_map(fn (int $anno) => app(StatoPatrimonialeService::class)->calcola($x->s->c, $x->anno($anno))['sbilancio'], [2026, 2027]);
}

/** Il conguaglio di ognuno, e quanto del saldo dell'unità è già il suo: nome => [conguaglio riportato, già scritto]. */
function b7suRiporto(PassaggiNelConguaglio $x, array $chi): array
{
    $righe = collect(ChiusuraEsercizio::dellEsercizio($x->anno(2026)->id)->righe['persone'])->where('immobile_id', $x->s->unita['1']->id);

    return collect($chi)->mapWithKeys(fn (string $c) => [$c => [$x->riportati(2026, $c, '1'), (int) $righe->where('anagrafica_id', $x->id($c))->sum(fn ($r) => (int) ($r['gia_scritto'] ?? 0))]])->all();
}

it('«È già questo conguaglio» sul saldo dell\'unità: il conguaglio non si conta due volte', function (bool $inDue, string $piano) {
    $x = b7suCaso($this, $inDue, $piano);
    $prima = b7suInterno1($x);
    $sbilancio = b7suSbilancio($x);
    // Senza una risposta il clic si ferma, e la frase nomina l'unità.
    expect(collect(b7suPagina($this, $x)['conferma']['mancano'])->pluck('frase')->implode(' '))->toContain('per tutta l\'unità Int. 1 (€ 98,03): scegli se è già questo conguaglio');

    $x->premeApprova(2026, ['saldi' => [b7suSaldo($x)->id => 'gia']]);

    expect(b7suInterno1($x))->toBe($prima)->and($x->riportati(2026, 'ada', '1'))->toBe(0)->and($x->riportati(2026, 'bruno', '2'))->toBe(13962)
        ->and(Saldo::whereNotNull('chiusura_id')->where('immobile_id', $x->s->unita['1']->id)->count())->toBe(0)
        ->and(b7suSbilancio($x))->toBe($sbilancio);
    if ($inDue) {
        expect($x->riportati(2026, 'dario', '1'))->toBe(0);
    }
    // Il prospetto dice «torna» per tutti.
    expect(collect(ProspettoChiusuraApertura::per($x->anno(2026))['condomini']['righe'])->pluck('torna', 'nome')->unique()->values()->all())->toBe([true]);

    // Annullata l'approvazione, tutto è com'era.
    $x->annullaApprovazione(2026);
    expect(b7suInterno1($x))->toBe($prima)->and((int) b7suSaldo($x)->saldo_iniziale)->toBe(9803);
})->with(['un proprietario' => [false], 'due proprietari' => [true]])->with(['nessuno', 'emesso']);

it('la divisione è quella del piano rate: € 49,02 e € 49,01', function (string $piano) {
    $x = b7suCaso($this, true, $piano);
    $id = b7suSaldo($x)->id;
    $x->premeApprova(2026, ['saldi' => [$id => 'gia']]);
    $persone = collect(\App\Models\Gestionale\ChiusuraEsercizio::dellEsercizio($x->anno(2026)->id)->righe['persone'])->where('immobile_id', $x->s->unita['1']->id)->keyBy('nome');
    expect($persone['Ada']['gia_scritti'])->toBe([['saldo_id' => $id, 'importo' => 4902]])->and($persone['Dario']['gia_scritti'])->toBe([['saldo_id' => $id, 'importo' => 4901]]);
})->with(['nessuno', 'emesso']);

it('un saldo dell\'unità da € 100,00 lascia la differenza di ognuno, e la carta la dice prima', function () {
    $x = b7suCaso($this, true, centesimi: 10000);
    $id = b7suSaldo($x)->id;
    $props = b7suPagina($this, $x);
    $carta = collect($props['decidere']['carte'])->where('chiave', 'saldo')->sole();
    expect($carta)->toMatchArray(['titolo' => 'Un saldo scritto a mano per tutta l\'unità Int. 1', 'conguaglio' => 9803, 'differenza' => -197, 'si_sostituisce' => true, 'da_scegliere' => true,
        'caso' => 'Sul 2027 c\'è già un saldo scritto a mano per tutta l\'unità Int. 1, come «Intero immobile (solidale)»: € 100,00 («Conguaglio 2026»), Ada € 50,00 e Dario € 50,00. '
            . 'Il loro conguaglio del 2026 è € 98,03: è lo stesso, o un\'altra cosa?',
        'frase_gia' => 'Resta, e del conguaglio si aggiunge solo la differenza: Ada − € 0,98 e Dario − € 0,99.',
        'frase_tieni' => 'Resta per tutta l\'unità, e il riporto si aggiunge a nome di ognuno: le due cifre si sommano.'])
        ->and($props['conferma']['dell_unita'])->toBe([]);

    $conferma = b7suPagina($this, $x, ['saldi' => [$id => 'gia']])['conferma'];
    expect($conferma['mancano'])->toBe([])->and($conferma['accordi_e_saldi'])->toBe([['chi' => 'Tutta l\'unità Int. 1',
        'frase' => 'Il saldo scritto a mano, € 100,00 («Conguaglio 2026»), è già questo conguaglio: resta, e del conguaglio si aggiunge solo la differenza: Ada − € 0,98 e Dario − € 0,99.']]);

    $x->premeApprova(2026, ['saldi' => [$id => 'gia']]);
    expect($x->riportati(2026, 'ada', '1'))->toBe(-98)->and($x->riportati(2026, 'dario', '1'))->toBe(-99)->and(b7suInterno1($x))->toBe(9803);
});

it('con un proprietario la carta lo nomina, e non divide niente', function () {
    $carta = collect(b7suPagina($this, b7suCaso($this, false))['decidere']['carte'])->where('chiave', 'saldo')->sole();
    expect($carta['caso'])->toContain('€ 98,03 («Conguaglio 2026»), tutto di Ada. Il suo conguaglio del 2026 è € 98,03')
        ->and($carta['frase_gia'])->toBe('Resta, e del conguaglio non si aggiunge niente: le due cifre sono uguali.');
});

it('«Tieni» somma le due cifre, «Sostituiscilo» toglie il saldo, e «Annulla l\'approvazione» lo rimette', function (string $scelta, int $restano) {
    $x = b7suCaso($this, true);
    $id = b7suSaldo($x)->id;
    $x->premeApprova(2026, ['saldi' => [$id => $scelta]]);
    expect(b7suInterno1($x))->toBe($restano)->and($x->riportati(2026, 'ada', '1') + $x->riportati(2026, 'dario', '1'))->toBe(9803)->and(Saldo::whereKey($id)->exists())->toBe($scelta === 'tieni');
    $x->annullaApprovazione(2026);
    expect((int) b7suSaldo($x)->saldo_iniziale)->toBe(9803)->and(b7suInterno1($x))->toBe(9803);
})->with([['tieni', 2 * 9803], ['sostituisci', 9803]]);

it('con un saldo di Ada che è già il suo conguaglio, la carta dell\'unità confronta ciò che ne resta', function () {
    $x = b7suCaso($this, true);
    $this->actingAs($x->s->admin)->post(route('admin.gestionale.saldi.store', [$x->s->c]), ['anagrafica_id' => $x->id('ada'), 'immobile_id' => $x->s->unita['1']->id, 'gestione_id' => $x->g(),
        'saldo_iniziale' => 4902, 'descrizione' => 'Conguaglio di Ada'])->assertSessionHasNoErrors();
    session()->flush();
    $suo = Saldo::where('esercizio_id', $x->anno(2027)->id)->where('anagrafica_id', $x->id('ada'))->sole()->id;
    $carta = fn (array $scelte) => collect(b7suPagina($this, $x, $scelte)['decidere']['carte'])->where('chiave', 'saldo')->firstWhere('saldo_id', b7suSaldo($x)->id);
    expect($carta([])['frase_gia'])->toBe('Resta, e del conguaglio non si aggiunge niente: le due cifre sono uguali.')
        ->and($carta(['saldi' => [$suo => 'gia']])['frase_gia'])->toBe('Resta, e del conguaglio si aggiunge solo la differenza: Ada − € 49,02.');
});

it('con il saldo in un piano «Sostituiscilo» è spento, e la scelta mandata lo stesso non vale', function () {
    $x = b7suCaso($this, true, 'emesso');
    $props = b7suPagina($this, $x, ['saldi' => [b7suSaldo($x)->id => 'sostituisci']]);
    expect(collect($props['decidere']['carte'])->where('chiave', 'saldo')->sole())->toMatchArray(['si_sostituisce' => false, 'perche' => 'è già in un piano rate che non si modifica più'])
        ->and($props['conferma']['si_puo'])->toBeFalse();
});

it('la stampa del riporto dice a ognuno la sua parte del saldo dell\'unità', function () {
    $x = b7suCaso($this, true);
    $x->premeApprova(2026, ['saldi' => [b7suSaldo($x)->id => 'gia']]);
    $chiusura = \App\Models\Gestionale\ChiusuraEsercizio::dellEsercizio($x->anno(2026)->id);
    $voci = collect(StampaDelRiporto::dati($chiusura, StampaDelRiporto::persone($chiusura, 'tutte')))->keyBy('nome');
    expect($voci['Ada']['passa'])->toBe(0)->and($voci['Ada']['nel_nuovo']['parte_da'])->toBe(4902)->and($voci['Dario']['nel_nuovo']['parte_da'])->toBe(4901)
        ->and(collect($voci['Ada']['nel_nuovo']['righe'])->firstWhere('importo', 4902))->toMatchArray(['testo' => 'Conguaglio 2026, la sua parte', 'nota' => 'è già il conguaglio del 2026, scritto a mano'])
        ->and($voci['Bruno']['nel_nuovo'])->toBeNull();
});

it('il saldo dell\'unità contato nel riporto non si modifica e non si cancella finché l\'approvazione c\'è', function () {
    $x = b7suCaso($this, true);
    $saldo = b7suSaldo($x);
    $x->premeApprova(2026, ['saldi' => [$saldo->id => 'gia']]);
    $this->actingAs($x->s->admin)->put(route('admin.gestionale.saldi.update', [$x->s->c, $saldo]), ['saldo_iniziale' => 5000, 'gestione_id' => $x->g()])->assertSessionHasErrors('saldo');
    session()->flush();
    $this->actingAs($x->s->admin)->deleteJson(route('admin.gestionale.saldi.destroy', [$x->s->c, $saldo]))->assertStatus(422);
    expect((int) $saldo->fresh()->saldo_iniziale)->toBe(9803);
});

it('dove il saldo dell\'unità non si sa dividere resta l\'avviso di prima, e non ferma', function () {
    $x = b7suCaso($this, true);
    DB::table('anagrafica_immobile')->where('immobile_id', $x->s->unita['1']->id)->delete();
    $props = b7suPagina($this, $x);
    expect(collect($props['decidere']['carte'])->where('chiave', 'saldo')->all())->toBe([])
        ->and($props['conferma']['dell_unita'])->toHaveCount(1)
        ->and(str_replace("\u{00A0}", ' ', $props['conferma']['dell_unita'][0]['frase']))->toStartWith('Nel 2027 c\'è già un saldo di € 98,03 scritto a mano per tutta l\'unità Int. 1');
});

it('riparto a mano 70,00 e 28,03: la cifra che esce dalla riga di ognuno è quella che il piano gli chiede', function () {
    $x = b7suCaso($this, true, 'emesso', aMano: ['ada' => '70,00', 'dario' => '28,03']);
    $prima = b7suInterno1($x);
    $sbilancio = b7suSbilancio($x);
    $x->premeApprova(2026, ['saldi' => [b7suSaldo($x)->id => 'gia']]);
    expect(b7suRiporto($x, ['ada', 'dario']))->toBe(['ada' => [4902 - 7000, 7000], 'dario' => [4901 - 2803, 2803]])
        ->and(b7suInterno1($x))->toBe($prima)->and(b7suSbilancio($x))->toBe($sbilancio);
});

it('riparto a mano, con Ada che nel piano ha anche un saldo suo: la parte è ancora quella scritta a mano', function () {
    $x = b7suCaso($this, true, 'emesso', aMano: ['ada' => '70,00', 'dario' => '28,03'], suoDiAda: 1500);
    $suo = Saldo::where('esercizio_id', $x->anno(2027)->id)->where('anagrafica_id', $x->id('ada'))->sole();
    $prima = b7suInterno1($x);
    $x->premeApprova(2026, ['saldi' => [b7suSaldo($x)->id => 'gia', $suo->id => 'tieni']]);
    expect(b7suRiporto($x, ['ada', 'dario']))->toBe(['ada' => [4902 - 7000, 7000], 'dario' => [4901 - 2803, 2803]])->and(b7suInterno1($x))->toBe($prima);
});

it('Ada muore nel 2027 con l\'arretrato agli eredi: il saldo dell\'unità già scritto non si conta due volte per chi eredita', function (string $quando) {
    $x = b7suCaso($this, false, $quando === 'con le rate emesse' ? 'emesso' : 'nessuno');
    if ($quando !== 'mai') {
        $x->il('2027-02-25');
        $x->successione('2027-02-22', Subentro::ARRETRATO_AGLI_EREDI, [], ['dolci' => 50, 'elsa' => 50]);
    }
    $prima = b7suInterno1($x);
    $sbilancio = b7suSbilancio($x);
    $x->premeApprova(2026, ['saldi' => [b7suSaldo($x)->id => 'gia']]);
    expect(b7suInterno1($x))->toBe($prima)->and(b7suSbilancio($x))->toBe($sbilancio)
        ->and($x->riportati(2026, 'ada', '1') + $x->riportati(2026, 'dolci', '1') + $x->riportati(2026, 'elsa', '1'))->toBe(0)
        ->and($x->riportati(2026, 'dolci', '1'))->toBe(0)
        ->and(collect(ProspettoChiusuraApertura::per($x->anno(2026))['condomini']['righe'])->pluck('torna')->unique()->values()->all())->toBe([true]);
})->with(['mai', 'prima di approvare', 'con le rate emesse']);
