<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Assegnate da qui»: le righe che hanno preso la voce dalla pagina delle commissioni e degli storni senza voce. La pagina le elenca con la voce di oggi,
 * il giorno e chi l'ha data; finché l'esercizio è aperto la voce si cambia («Cambia la voce», con le regole dell'assegnazione) o si toglie («Togli la
 * voce»: la riga torna dov'era e nell'elenco di sopra). Cambiano solo la voce e il conto: stesso importo, stesso lato.
 *
 * Le cifre, a mano:
 * - la commissione di € 2,50 passa da «Spese bancarie» a «Spese postali»: la prima scende a € 0,00, la seconda sale a € 2,50;
 * - lo storno del 10/02/2027 di una regolazione del 2026 vale −€ 96,00. Su «Pulizie 2027» (tabella «Scale»: A 600, C 400) il rimborso va per
 *   96,00 × 600/1000 = € 57,60 ad A e 96,00 × 400/1000 = € 38,40 a C; su «Spese generali 2027» (tabella «Proprietà»: A 500, C 500) € 48,00 a testa.
 *   Centesimi, segno del consuntivo: −5.760 e −3.840, poi −4.800 e −4.800.
 */

use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Tabella;
use App\Services\Gestionale\CommissioniSenzaVoce;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\SintesiDelRendiconto;
use App\Services\Gestionale\SpesaPerVoceService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $this->travelTo(Carbon::parse('2026-11-07 10:00', 'Europe/Rome'));
});

/** Il condominio con «Spese bancarie» e «Spese postali», un fornitore, una fattura e `$quanti` pagamenti con € 2,50 di commissione scritti senza voce. */
function vacScenario($test, int $quanti = 1): array
{
    $s = be52Scenario($test);
    app(\App\Actions\Cassa\RegistraAperturaCassaAction::class)->execute($s['cassa']->fresh());
    $s['bancarie'] = be52Voce($test, $s, $s['pc'], 'Spese bancarie', 'spesa', '150,00');
    $s['postali'] = be52Voce($test, $s, $s['pc'], 'Spese postali', 'spesa', '50,00');
    $s['fornitore'] = be52Fornitore();
    $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['spesa']->id, 1000.00, [], 'FT-VAC'))
        ->assertSessionHasNoErrors();
    $s['fattura'] = FatturaPassiva::where('numero_documento', 'FT-VAC')->where('condominio_id', $s['c']->id)->firstOrFail();
    $s['sistema'] = (int) ContoContabile::where('condominio_id', $s['c']->id)->where('ruolo', 'spese_bancarie')->value('id');
    $s['pagamenti'] = [];
    for ($i = 1; $i <= $quanti; $i++) {
        $s['pagamenti'][] = vacPaga($test, $s, 1000 + $i);
    }

    return $s;
}

/** Un pagamento con la commissione sulla voce, poi riportato come lo scriveva la versione di prima: «Spese bancarie» di sistema, senza voce. */
function vacPaga($test, array $s, int $centesimi, bool $senzaVoce = true): PagamentoFornitore
{
    $test->actingAs($test->user)->post(route('admin.gestionale.pagamenti-fornitori.store', [$s['c']]), [
        'fornitore_id' => $s['fornitore']->id, 'esercizio_id' => $s['e']->id, 'conto_corrente_id' => $s['cassa']->conto_contabile_id, 'data_pagamento' => '2026-04-10',
        'metodo_pagamento' => 'bonifico', 'iban_beneficiario' => 'IT60X0542811101000000123456', 'importo_commissioni_cents' => 250, 'bonifico_parlante' => false,
        'voce_commissione_id' => $s['bancarie']->id,
        'allow_overdraft' => true, 'iban_confermato_manualmente' => true, 'conferma_duplicato_verificato' => true,
        'allocazioni' => [['fattura_id' => $s['fattura']->id, 'tipo' => 'pagamento', 'importo_allocato_cents' => $centesimi]],
    ])->assertSessionHasNoErrors();
    $p = PagamentoFornitore::where('condominio_id', $s['c']->id)->whereNull('pagamento_padre_id')->latest('id')->firstOrFail();
    if ($senzaVoce) {
        DB::table('righe_scritture')->where('scrittura_id', $p->scrittura_contabile_id)->where('voce_spesa_id', $s['bancarie']->id)
            ->update(['conto_contabile_id' => $s['sistema'], 'voce_spesa_id' => null]);
    }

    return $p;
}

function vacPagina($test, array $s, ?Esercizio $e = null): array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.commissioni-senza-voce.index', [$s['c'], $e ?? $s['e']]))->assertOk()->viewData('page')['props'];
}

function vacPost($test, array $s, string $gesto, array $corpo, ?Esercizio $e = null)
{
    return $test->actingAs($test->user)->post(route("admin.gestionale.esercizi.commissioni-senza-voce.{$gesto}", [$s['c'], $e ?? $s['e']]), $corpo);
}

function vacSpeso(Esercizio $e, int $voceId): int
{
    return (int) ((new SpesaPerVoceService)->perEsercizio($e->fresh())[$voceId] ?? 0);
}

/** La riga della commissione del pagamento (in dare, fuori dai debiti verso fornitori e dalla banca). */
function vacRiga(PagamentoFornitore $p): object
{
    return DB::table('righe_scritture')->where('scrittura_id', $p->scrittura_contabile_id)->where('tipo_riga', 'dare')->where('importo', 250)->first();
}

// ── 1. Cambia la voce di una commissione ──────────────────────────────────────────────────────────────────────────────────

it('la commissione assegnata a «Spese bancarie» sta in «Assegnate da qui» con il giorno e il nome; «Cambia la voce» la porta su «Spese postali»: € 0,00 e € 2,50, stessa partita doppia, la nota con le due frasi', function () {
    $s = vacScenario($this);
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertRedirect()->assertSessionHasNoErrors();

    $assegnate = vacPagina($this, $s)['assegnate'];
    expect($assegnate)->toHaveCount(1)
        ->and([$assegnate[0]['id'], $assegnate[0]['voce'], $assegnate[0]['assegnata_il'], $assegnate[0]['assegnata_da'], $assegnate[0]['importo']])
        ->toBe([$id, 'Spese bancarie', '2026-11-07', $this->user->name, 250])
        ->and($assegnate[0]['descrizione'])->toBe('Commissione · Fornitore Test Srl')
        ->and($assegnate[0]['cambiabile'])->toBeTrue()
        ->and(vacSpeso($s['e'], $s['bancarie']->id))->toBe(250);

    $this->travelTo(Carbon::parse('2026-11-14 10:00', 'Europe/Rome'));
    vacPost($this, $s, 'cambia', ['righe' => [$id], 'voce_id' => $s['postali']->id])->assertRedirect()->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => $m['type'] === 'success' && $m['message'] === '€ 2,50 passano da «Spese bancarie» a «Spese postali» (1 riga), e con loro il riparto.');

    $riga = DB::table('righe_scritture')->find($id);
    $righe = DB::table('righe_scritture')->where('scrittura_id', $riga->scrittura_id)->get();
    expect(vacSpeso($s['e'], $s['bancarie']->id))->toBe(0)
        ->and(vacSpeso($s['e'], $s['postali']->id))->toBe(250)
        ->and([(int) $riga->voce_spesa_id, (int) $riga->conto_contabile_id, $riga->tipo_riga, (int) $riga->importo])
        ->toBe([(int) $s['postali']->id, (int) $s['postali']->conto_contabile_id, 'dare', 250])
        ->and((int) $righe->where('tipo_riga', 'dare')->sum('importo'))->toBe((int) $righe->where('tipo_riga', 'avere')->sum('importo'))
        ->and($riga->note)->toContain('Voce assegnata il 07/11/2026 da '.$this->user->name)
        ->and($riga->note)->toEndWith('Voce cambiata il 14/11/2026 da '.$this->user->name.': era «Spese bancarie»')
        ->and(vacPagina($this, $s)['assegnate'][0])->toMatchArray(['voce' => 'Spese postali', 'assegnata_il' => '2026-11-14']);
});

it('la commissione e il suo storno nello stesso esercizio cambiano voce insieme: il consuntivo delle due voci resta zero', function () {
    $s = vacScenario($this);
    $p = $s['pagamenti'][0];
    $this->actingAs($this->user)->post(route('admin.gestionale.pagamenti-fornitori.storno', [$s['c'], $p]), ['motivo' => 'Bonifico respinto dalla banca'])->assertRedirect()
        ->assertSessionHasNoErrors();
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();

    $assegnate = vacPagina($this, $s)['assegnate'];
    expect($assegnate)->toHaveCount(1)->and($assegnate[0]['righe'])->toHaveCount(2)->and($assegnate[0]['importo'])->toBe(0);
    vacPost($this, $s, 'cambia', ['righe' => [$id], 'voce_id' => $s['postali']->id])->assertSessionHasNoErrors();

    expect(DB::table('righe_scritture')->whereIn('id', array_column($assegnate[0]['righe'], 'riga_id'))->pluck('voce_spesa_id')->unique()->values()->all())
        ->toBe([(int) $s['postali']->id])
        ->and(vacSpeso($s['e'], $s['postali']->id))->toBe(0)
        ->and(vacSpeso($s['e'], $s['bancarie']->id))->toBe(0);
});

// ── 2. Lo storno della regolazione: dal consuntivo al conguaglio per persona ───────────────────────────────────────────

/**
 * Il 2026 con la regolazione di € 96,00 su «Spese generali», chiuso; il 2027 aperto con l'«Ordinaria 2027», le voci «Pulizie 2027» (tabella «Scale»:
 * A 600, C 400) e «Spese generali 2027» (tabella «Proprietà»: A 500, C 500); lo storno il 10/02/2027, senza voce.
 */
function vacStornoNelDuemilaventisette($test): array
{
    $test->travelTo(Carbon::parse('2026-06-30 10:00', 'Europe/Rome'));
    $s = be52Scenario($test);
    app(\App\Actions\Cassa\RegistraAperturaCassaAction::class)->execute($s['cassa']->fresh());
    $test->actingAs($test->user)->post(route('admin.gestionale.regolazioni-immediate.store', [$s['c']]), [
        'gestione_id' => $s['g']->id, 'esercizio_id' => $s['e']->id, 'conto_id' => $s['spesa']->id, 'cassa_id' => $s['cassa']->id, 'fornitore_id' => null,
        'data_operazione' => '2026-06-30', 'causale' => 'Spese generali pagate', 'importo' => 96.00,
    ])->assertSessionHasNoErrors();
    $s['regolazione'] = ScritturaContabile::where('condominio_id', $s['c']->id)->latest('id')->firstOrFail();

    $s['e27'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $s['o27'] = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Ordinaria 2027', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    legaAEsercizio($s['e27'], $s['o27']->id);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'bloccato']);

    $s['scale'] = Tabella::create(['condominio_id' => $s['c']->id, 'nome' => 'Scale', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    foreach (['A' => 600, 'C' => 400] as $sigla => $millesimi) {
        DB::table('quote_tabella')->insert(['tabella_id' => $s['scale']->id, 'immobile_id' => $s['unita'][$sigla]->id, 'valore' => $millesimi, 'created_at' => now(), 'updated_at' => now()]);
    }
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['o27']->id, 'nome' => 'Piano dei conti Ordinaria 2027']);
    $nel27 = array_merge($s, ['e' => $s['e27']]);
    $s['pulizie'] = be52Voce($test, array_merge($nel27, ['tabella' => $s['scale']]), $pc, 'Pulizie 2027', 'spesa', '100,00');
    $s['generali'] = be52Voce($test, $nel27, $pc, 'Spese generali 2027', 'spesa', '100,00');

    $test->travelTo(Carbon::parse('2027-02-10 10:00', 'Europe/Rome'));
    $test->actingAs($test->user)->post(route('admin.gestionale.regolazioni-immediate.storno', [$s['c'], $s['regolazione']]), ['motivo' => 'Addebito annullato dalla banca'])
        ->assertSessionHasNoErrors();
    $s['storno'] = ScritturaContabile::where('scrittura_padre_id', $s['regolazione']->id)->firstOrFail();
    $s['riga'] = DB::table('righe_scritture')->where('scrittura_id', $s['storno']->id)->whereNull('voce_spesa_id')->whereNull('cassa_id')->first();

    return $s;
}

/** Il conguaglio per persona dell'«Ordinaria 2027» (gestione, persona, unità): [A, C], in centesimi, nessuna rata emessa. */
function vacPerPersona(array $s): array
{
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh());
    $di = fn (Anagrafica $a): int => (int) collect($letto['persone'][$s['o27']->id][$a->id] ?? [])->sum('conguaglio');

    return [$di($s['persone']['ugo']), $di($s['persone']['bice'])];
}

it('lo storno di € −96,00 del 2027 assegnato a «Pulizie 2027» e cambiato in «Spese generali 2027»: il conguaglio per persona passa da € −57,60 / € −38,40 a € −48,00 / € −48,00', function () {
    $s = vacStornoNelDuemilaventisette($this);
    vacPost($this, $s, 'assegna', ['commissioni' => [(int) $s['riga']->id], 'voce_id' => $s['pulizie']->id], $s['e27'])->assertSessionHasNoErrors();

    expect(vacSpeso($s['e27'], $s['pulizie']->id))->toBe(-9600)
        ->and(vacPerPersona($s))->toBe([-5760, -3840]);
    $assegnate = vacPagina($this, $s, $s['e27'])['assegnate'];
    expect($assegnate)->toHaveCount(1)
        ->and($assegnate[0])->toMatchArray(['natura' => 'registrazione', 'descrizione' => 'Storno di una regolazione immediata', 'voce' => 'Pulizie 2027', 'importo' => -9600,
            'solo_ordinarie' => true, 'cambiabile' => true])
        ->and($assegnate[0]['righe'][0]['tipo'])->toBe('storno');

    vacPost($this, $s, 'cambia', ['righe' => [(int) $s['riga']->id], 'voce_id' => $s['generali']->id], $s['e27'])->assertRedirect()->assertSessionHasNoErrors();

    expect(vacSpeso($s['e27'], $s['pulizie']->id))->toBe(0)
        ->and(vacSpeso($s['e27'], $s['generali']->id))->toBe(-9600)
        ->and(vacPerPersona($s))->toBe([-4800, -4800]);
});

it('lo storno della regolazione non si cambia su una voce che non è di un\'ordinaria del 2027: la frase è quella dello storno, e la voce resta', function () {
    $s = vacStornoNelDuemilaventisette($this);
    vacPost($this, $s, 'assegna', ['commissioni' => [(int) $s['riga']->id], 'voce_id' => $s['pulizie']->id], $s['e27'])->assertSessionHasNoErrors();

    vacPost($this, $s, 'cambia', ['righe' => [(int) $s['riga']->id], 'voce_id' => $s['spesa']->id], $s['e27'])->assertRedirect()
        ->assertSessionHasErrors(['nuova_voce' => CommissioniSenzaVoce::VOCE_DELLO_STORNO]);
    expect((int) DB::table('righe_scritture')->where('id', $s['riga']->id)->value('voce_spesa_id'))->toBe((int) $s['pulizie']->id);
});

// ── 3. Togli la voce ──────────────────────────────────────────────────────────────────────────────────────────────────

it('«Togli la voce» sulla commissione: torna sulle «Spese bancarie» di sistema, senza voce e senza le due colonne, nell\'elenco di sopra e fuori da «Assegnate da qui»', function () {
    $s = vacScenario($this);
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();

    vacPost($this, $s, 'togli', ['righe' => [$id]])->assertRedirect()->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => $m['type'] === 'success' && str_starts_with($m['message'], '€ 2,50 escono da «Spese bancarie» (1 riga)'));

    $riga = DB::table('righe_scritture')->find($id);
    $pagina = vacPagina($this, $s);
    expect([$riga->voce_spesa_id, (int) $riga->conto_contabile_id, $riga->voce_assegnata_il, $riga->voce_assegnata_da])->toBe([null, $s['sistema'], null, null])
        ->and($riga->note)->toEndWith('Voce tolta il 07/11/2026 da '.$this->user->name.': era «Spese bancarie»')
        ->and(vacSpeso($s['e'], $s['bancarie']->id))->toBe(0)
        ->and($pagina['assegnate'])->toBe([])
        ->and(array_column($pagina['commissioni'], 'id'))->toBe([$id])
        ->and($pagina['commissioni'][0]['assegnabile'])->toBeTrue();
});

it('«Togli la voce» sullo storno della regolazione: torna sul conto dell\'originale, nell\'elenco, e la fascia «storni» della Sintesi torna', function () {
    $s = vacStornoNelDuemilaventisette($this);
    $fascia = fn () => collect(app(SintesiDelRendiconto::class)->perEsercizio($s['c'], $s['e27']->fresh(), '2027-02-10')['fasce'])->firstWhere('tipo', 'storni');
    expect($fascia())->not->toBeNull();
    vacPost($this, $s, 'assegna', ['commissioni' => [(int) $s['riga']->id], 'voce_id' => $s['generali']->id], $s['e27'])->assertSessionHasNoErrors();
    expect($fascia())->toBeNull();

    vacPost($this, $s, 'togli', ['righe' => [(int) $s['riga']->id]], $s['e27'])->assertRedirect()->assertSessionHasNoErrors();

    $riga = DB::table('righe_scritture')->find($s['riga']->id);
    $elenco = app(CommissioniSenzaVoce::class)->perEsercizio($s['c'], $s['e27']->fresh());
    expect([$riga->voce_spesa_id, (int) $riga->conto_contabile_id])->toBe([null, (int) $s['riga']->conto_contabile_id])
        ->and(vacSpeso($s['e27'], $s['generali']->id))->toBe(0)
        ->and(vacPerPersona($s))->toBe([0, 0])
        ->and(collect($elenco['commissioni'])->firstWhere('id', (int) $s['riga']->id)['assegnabile'] ?? null)->toBeTrue()
        ->and($fascia())->not->toBeNull()
        ->and($fascia()['da_assegnare'])->toBe(1);
});

// ── 4. Esercizio chiuso ───────────────────────────────────────────────────────────────────────────────────────────────

it('con l\'esercizio chiuso «Cambia la voce» e «Togli la voce» sono rifiutati con la frase dell\'esercizio chiuso, e nessuna riga cambia', function () {
    $s = vacScenario($this);
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'bloccato']);
    $prima = DB::table('righe_scritture')->find($id);

    $frase = CommissioniSenzaVoce::fraseChiusoPerCambiare('Esercizio 2026');
    vacPost($this, $s, 'cambia', ['righe' => [$id], 'voce_id' => $s['postali']->id])->assertRedirect()->assertSessionHasErrors(['assegnate' => $frase]);
    vacPost($this, $s, 'togli', ['righe' => [$id]])->assertRedirect()->assertSessionHasErrors(['assegnate' => $frase]);

    expect(DB::table('righe_scritture')->find($id))->toEqual($prima)
        ->and(vacPagina($this, $s)['esercizio']['aperto'])->toBeFalse();
});

// ── 5. Sicurezza e doppio invio ───────────────────────────────────────────────────────────────────────────────────────

it('una riga di un altro condominio fra quelle scelte è un 404 per tutta la richiesta, e nessuna riga cambia', function () {
    $s = vacScenario($this);
    $altro = vacScenario($this);
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    $suo = (int) vacPagina($this, $altro)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();
    vacPost($this, $altro, 'assegna', ['commissioni' => [$suo], 'voce_id' => $altro['bancarie']->id])->assertSessionHasNoErrors();

    vacPost($this, $s, 'cambia', ['righe' => [$id, $suo], 'voce_id' => $s['postali']->id])->assertNotFound();
    vacPost($this, $s, 'togli', ['righe' => [$suo]])->assertNotFound();

    expect((int) DB::table('righe_scritture')->where('id', $id)->value('voce_spesa_id'))->toBe((int) $s['bancarie']->id)
        ->and((int) DB::table('righe_scritture')->where('id', $suo)->value('voce_spesa_id'))->toBe((int) $altro['bancarie']->id);
});

it('una commissione con la voce dalla nascita non sta in «Assegnate da qui» e la rotta la rifiuta: la voce si cambia con il pagamento', function () {
    $s = vacScenario($this, 0);
    $p = vacPaga($this, $s, 1001, senzaVoce: false);
    $riga = vacRiga($p);

    expect(vacPagina($this, $s)['assegnate'])->toBe([]);
    vacPost($this, $s, 'cambia', ['righe' => [(int) $riga->id], 'voce_id' => $s['postali']->id])->assertRedirect()
        ->assertSessionHasErrors(['assegnate' => CommissioniSenzaVoce::ERRORE_NON_PIU_ASSEGNATE]);
    vacPost($this, $s, 'togli', ['righe' => [(int) $riga->id]])->assertSessionHasErrors(['assegnate' => CommissioniSenzaVoce::ERRORE_NON_PIU_ASSEGNATE]);
    expect((int) DB::table('righe_scritture')->where('id', $riga->id)->value('voce_spesa_id'))->toBe((int) $s['bancarie']->id);
});

it('due invii uguali di «Cambia la voce»: il secondo trova la voce già cambiata, non scrive niente e non aggiunge una frase', function () {
    $s = vacScenario($this);
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();
    vacPost($this, $s, 'cambia', ['righe' => [$id], 'voce_id' => $s['postali']->id])->assertSessionHasNoErrors();
    $dopo = DB::table('righe_scritture')->find($id);

    vacPost($this, $s, 'cambia', ['righe' => [$id], 'voce_id' => $s['postali']->id])->assertRedirect()->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => $m['message'] === 'Le righe scelte hanno già la voce «Spese postali»: niente è cambiato.');

    expect(DB::table('righe_scritture')->find($id))->toEqual($dopo)
        ->and(substr_count((string) $dopo->note, 'Voce cambiata'))->toBe(1);
});

it('due invii uguali di «Togli la voce»: il secondo è rifiutato con la frase, e la nota ha una frase sola', function () {
    $s = vacScenario($this);
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();
    vacPost($this, $s, 'togli', ['righe' => [$id]])->assertSessionHasNoErrors();

    vacPost($this, $s, 'togli', ['righe' => [$id]])->assertRedirect()->assertSessionHasErrors(['assegnate' => CommissioniSenzaVoce::ERRORE_NON_PIU_ASSEGNATE]);
    expect(substr_count((string) DB::table('righe_scritture')->where('id', $id)->value('note'), 'Voce tolta'))->toBe(1);
});

it('«Cambia la voce» senza righe o senza la voce si ferma con la frase; «Togli la voce» non prende una voce', function () {
    $s = vacScenario($this);
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();

    vacPost($this, $s, 'cambia', ['righe' => [], 'voce_id' => $s['postali']->id])->assertSessionHasErrors(['righe' => CommissioniSenzaVoce::NESSUNA_RIGA_SCELTA]);
    vacPost($this, $s, 'cambia', ['righe' => [$id]])->assertSessionHasErrors(['voce_id' => 'Scegli la nuova voce delle righe scelte.']);
    vacPost($this, $s, 'togli', ['righe' => [$id], 'voce_id' => $s['postali']->id])->assertSessionHasErrors('voce_id');
    expect((int) DB::table('righe_scritture')->where('id', $id)->value('voce_spesa_id'))->toBe((int) $s['bancarie']->id);
});

it('le due rotte stanno dietro il pannello', function () {
    $s = vacScenario($this);
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    $estraneo = \App\Models\User::factory()->create();

    $this->actingAs($estraneo)->post(route('admin.gestionale.esercizi.commissioni-senza-voce.cambia', [$s['c'], $s['e']]), ['righe' => [$id], 'voce_id' => $s['postali']->id])
        ->assertForbidden();
    $this->actingAs($estraneo)->post(route('admin.gestionale.esercizi.commissioni-senza-voce.togli', [$s['c'], $s['e']]), ['righe' => [$id]])->assertForbidden();
});

// ── Il rendiconto approvato ──────────────────────────────────────────────────────────────────────────────────────────

it('con il rendiconto approvato la pagina riceve la frase per la conferma; senza versione approvata, niente frase', function () {
    $s = vacScenario($this);
    expect(vacPagina($this, $s)['rendiconto_approvato'])->toBeNull();

    RendicontoVersione::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'numero' => 1, 'stato' => RendicontoVersione::PRESENTATA,
        'forma' => RendicontoVersione::FORMA, 'cifre' => [], 'calcolato_il' => now()]);
    expect(vacPagina($this, $s)['rendiconto_approvato'])->toBeNull();

    RendicontoVersione::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'numero' => 2, 'stato' => RendicontoVersione::APPROVATA,
        'forma' => RendicontoVersione::FORMA, 'cifre' => [], 'calcolato_il' => now(), 'data_delibera' => '2027-03-15']);
    expect(vacPagina($this, $s)['rendiconto_approvato'])->toBe('Il rendiconto 2026 è approvato il 15/03/2027: il documento approvato non cambia, e da ora i conti del '
        .'programma non coincidono più con lui. Se la differenza sposta soldi fra i condòmini, va riportata in assemblea.');
});

// ── La modifica del pagamento tiene la traccia ───────────────────────────────────────────────────────────────────────

/** Il corpo della modifica come lo manda la pagina «Modifica pagamento», con i cambi. */
function vacModifica($test, array $s, PagamentoFornitore $p, array $cambi = [])
{
    $props = $test->actingAs($test->user)->get(route('admin.gestionale.pagamenti-fornitori.edit', [$s['c'], $p]))->assertOk()->viewData('page')['props'];
    $q = $props['pagamento'] instanceof \Illuminate\Http\Resources\Json\JsonResource ? $props['pagamento']->resolve() : $props['pagamento'];

    return $test->actingAs($test->user)->put(route('admin.gestionale.pagamenti-fornitori.update', [$s['c'], $p]), array_merge([
        'esercizio_id' => $s['e']->id, 'conto_corrente_id' => $q['conto_corrente']['id'], 'data_pagamento' => $q['data_pagamento'], 'metodo_pagamento' => $q['metodo_pagamento'],
        'iban_beneficiario' => '', 'importo_commissioni_cents' => $q['importo_commissione'], 'importo_lordo_cents' => $q['importo_lordo'],
        'importo_ritenuta_cents' => $q['importo_ritenuta'], 'importo_netto_cents' => $q['importo_netto'], 'bonifico_parlante' => false, 'tipo_detrazione' => null,
        'beneficiari_detrazione' => [], 'allow_overdraft' => true, 'allow_overpayment' => false, 'iban_confermato_manualmente' => false,
        'conferma_duplicato_verificato' => false, 'note_override' => $q['note_override'] ?? null, 'causale_bonifico' => '', 'riferimento_bancario' => '',
    ], $cambi))->assertRedirect();
}

it('modificata la data del pagamento con la stessa voce, la commissione resta in «Assegnate da qui» con il giorno e il nome; con un\'altra voce ne esce', function () {
    $s = vacScenario($this);
    $p = $s['pagamenti'][0];
    $id = (int) vacPagina($this, $s)['commissioni'][0]['id'];
    vacPost($this, $s, 'assegna', ['commissioni' => [$id], 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();

    vacModifica($this, $s, $p->fresh(), ['data_pagamento' => '2026-04-11', 'voce_commissione_id' => $s['bancarie']->id])->assertSessionHasNoErrors();
    $riga = vacRiga($p);
    expect($riga->voce_assegnata_il)->not->toBeNull()
        ->and((int) $riga->voce_assegnata_da)->toBe((int) $this->user->id)
        ->and(vacPagina($this, $s)['assegnate'])->toHaveCount(1)
        ->and(vacPagina($this, $s)['assegnate'][0])->toMatchArray(['assegnata_il' => '2026-11-07', 'assegnata_da' => $this->user->name]);

    vacModifica($this, $s, $p->fresh(), ['voce_commissione_id' => $s['postali']->id])->assertSessionHasNoErrors();
    $riga = vacRiga($p);
    expect([$riga->voce_assegnata_il, $riga->voce_assegnata_da, $riga->note])->toBe([null, null, null])
        ->and(vacPagina($this, $s)['assegnate'])->toBe([]);
});

// ── I dati già scritti ───────────────────────────────────────────────────────────────────────────────────────────────

it('la migrazione dà il giorno della frase «Voce assegnata il …» alle righe che hanno ancora la voce; quelle a cui la voce è stata tolta no; rieseguita non cambia niente', function () {
    $s = vacScenario($this, 2);
    $ids = array_column(vacPagina($this, $s)['commissioni'], 'id');
    vacPost($this, $s, 'assegna', ['commissioni' => $ids, 'voce_id' => $s['bancarie']->id])->assertSessionHasNoErrors();
    vacPost($this, $s, 'togli', ['righe' => [$ids[1]]])->assertSessionHasNoErrors();
    // Come le aveva lasciate la versione di prima: la frase nella nota, nessuna colonna.
    DB::table('righe_scritture')->whereIn('id', $ids)->update(['voce_assegnata_il' => null, 'voce_assegnata_da' => null]);
    DB::table('righe_scritture')->where('id', $ids[0])->update(['note' => 'Voce assegnata il 03/10/2026 da Mario (prima senza voce)']);

    $migrazione = require database_path('migrations/2026_11_28_234000_add_voce_assegnata_to_righe_scritture.php');
    $migrazione->up();
    $migrazione->up();

    expect(substr((string) DB::table('righe_scritture')->where('id', $ids[0])->value('voce_assegnata_il'), 0, 10))->toBe('2026-10-03')
        ->and(DB::table('righe_scritture')->where('id', $ids[0])->value('voce_assegnata_da'))->toBeNull()
        ->and(DB::table('righe_scritture')->where('id', $ids[1])->value('voce_assegnata_il'))->toBeNull()
        ->and(array_column(vacPagina($this, $s)['assegnate'], 'id'))->toBe([$ids[0]])
        ->and(vacPagina($this, $s)['assegnate'][0])->toMatchArray(['assegnata_il' => '2026-10-03', 'assegnata_da' => null]);
});
