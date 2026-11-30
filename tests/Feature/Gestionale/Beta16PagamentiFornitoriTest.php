<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I pagamenti ai fornitori:
 *
 * - la data di registrazione è il giorno in cui il pagamento si annota, non la data del pagamento: un pagamento del 29/09/2026 annotato il
 *   28/11/2026 ha la data di annotazione del 28/11 e il registro lo segna oltre i trenta giorni; la modifica della data non la tocca;
 * - la nota della voce data a una commissione dalle commissioni senza voce resta se il pagamento si modifica con la stessa voce, e si toglie con
 *   un'altra voce;
 * - il motivo scritto confermando lo scoperto o il pagamento oltre il residuo arriva al dettaglio e alla pagina di modifica;
 * - dopo lo storno lo stesso importo si rifà senza la domanda del duplicato; due pagamenti uguali veri la fanno, con il numero della fattura;
 * - il pagamento oltre il residuo (fattura € 1.000,00, pagati € 1.080,00) è un pagamento in più: la fattura è pagata, e la situazione patrimoniale
 *   ha € 80,00 fra i «pagati in più».
 */

use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
use App\Services\Gestionale\RegistroContabilitaService;
use App\Services\Gestionale\StatoPatrimonialePaginaService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Europe/Rome'));
});

/** Il condominio, le voci «Spese bancarie» e «Spese postali», un fornitore senza ritenuta e una fattura da € 1.000,00. */
function b16pfScenario($test): array
{
    $s = be52Scenario($test);
    app(\App\Actions\Cassa\RegistraAperturaCassaAction::class)->execute($s['cassa']->fresh());
    $s['bancarie'] = be52Voce($test, $s, $s['pc'], 'Spese bancarie', 'spesa', '150,00');
    $s['postali'] = be52Voce($test, $s, $s['pc'], 'Spese postali', 'spesa', '50,00');
    $s['fornitore'] = be52Fornitore();
    $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['spesa']->id, 1000.00, [], 'FT-PF'))
        ->assertSessionHasNoErrors();
    $s['fattura'] = FatturaPassiva::where('numero_documento', 'FT-PF')->where('condominio_id', $s['c']->id)->firstOrFail();
    $s['sistema'] = (int) DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->where('ruolo', 'spese_bancarie')->value('id');

    return $s;
}

function b16pfPaga($test, array $s, int $centesimi, string $data, array $extra = [])
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.pagamenti-fornitori.store', [$s['c']]), array_merge([
        'fornitore_id' => $s['fornitore']->id, 'esercizio_id' => $s['e']->id, 'conto_corrente_id' => $s['cassa']->conto_contabile_id, 'data_pagamento' => $data,
        'metodo_pagamento' => 'bonifico', 'iban_beneficiario' => 'IT60X0542811101000000123456', 'importo_commissioni_cents' => 0, 'bonifico_parlante' => false,
        'allow_overdraft' => true, 'iban_confermato_manualmente' => true, 'conferma_duplicato_verificato' => true,
        'allocazioni' => [['fattura_id' => $s['fattura']->id, 'tipo' => 'pagamento', 'importo_allocato_cents' => $centesimi]],
    ], $extra))->assertRedirect();
}

function b16pfUltimo(array $s): PagamentoFornitore
{
    return PagamentoFornitore::where('condominio_id', $s['c']->id)->whereNull('pagamento_padre_id')->latest('id')->firstOrFail();
}

/** Il corpo della modifica come lo manda la pagina «Modifica pagamento», con i cambi. */
function b16pfModifica($test, array $s, PagamentoFornitore $p, array $cambi = [])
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

// ── La data di registrazione ──────────────────────────────────────────────────────────────────────────────────────────────

it('il pagamento del 29/09/2026 annotato il 28/11/2026: la data di registrazione è il 28/11, e il registro lo segna oltre i trenta giorni', function () {
    $s = b16pfScenario($this);
    b16pfPaga($this, $s, 50000, '2026-09-29')->assertSessionHasNoErrors();
    $p = b16pfUltimo($s);
    $scrittura = DB::table('scritture_contabili')->find($p->scrittura_contabile_id);

    expect(substr((string) $scrittura->data_registrazione, 0, 10))->toBe('2026-11-28')
        ->and(substr((string) $scrittura->data_competenza, 0, 10))->toBe('2026-09-29');
    $riga = collect(app(RegistroContabilitaService::class)->registro($s['e']))->firstWhere('scrittura_id', $p->scrittura_contabile_id);
    expect($riga['data'])->toBe('2026-09-29')->and($riga['data_annotazione'])->toBe('2026-11-28')->and($riga['oltre_trenta_giorni'])->toBeTrue();
});

it('la modifica della data del pagamento cambia la data del fatto, non quella di registrazione', function () {
    $s = b16pfScenario($this);
    b16pfPaga($this, $s, 50000, '2026-11-20')->assertSessionHasNoErrors();
    $p = b16pfUltimo($s);
    $this->travelTo(Carbon::parse('2026-12-02 10:00', 'Europe/Rome'));
    b16pfModifica($this, $s, $p, ['data_pagamento' => '2026-11-18'])->assertSessionHasNoErrors();
    $scrittura = DB::table('scritture_contabili')->find($p->scrittura_contabile_id);

    expect(substr((string) $scrittura->data_registrazione, 0, 10))->toBe('2026-11-28')
        ->and(substr((string) $scrittura->data_competenza, 0, 10))->toBe('2026-11-18');
});

// ── La nota della voce data dalle commissioni senza voce ───────────────────────────────────────────────────────────────

/** Un pagamento con € 2,50 di commissione scritta senza voce, poi la voce data dall'elenco delle commissioni senza voce. */
function b16pfCommissioneAssegnata($test, array $s): PagamentoFornitore
{
    b16pfPaga($test, $s, 1000, '2026-11-20', ['importo_commissioni_cents' => 250, 'voce_commissione_id' => $s['bancarie']->id])->assertSessionHasNoErrors();
    $p = b16pfUltimo($s);
    DB::table('righe_scritture')->where('scrittura_id', $p->scrittura_contabile_id)->where('voce_spesa_id', $s['bancarie']->id)
        ->update(['conto_contabile_id' => $s['sistema'], 'voce_spesa_id' => null]);
    $test->actingAs($test->user)->post(route('admin.gestionale.esercizi.commissioni-senza-voce.assegna', [$s['c'], $s['e']]),
        ['tutte' => true, 'gestione_id' => $s['g']->id, 'voce_id' => $s['bancarie']->id])->assertRedirect()->assertSessionHasNoErrors();

    return $p->fresh();
}

function b16pfNotaCommissione(PagamentoFornitore $p): ?string
{
    return DB::table('righe_scritture')->where('scrittura_id', $p->scrittura_contabile_id)->where('importo', 250)->where('tipo_riga', 'dare')->value('note');
}

it('la commissione con la voce data dall\'elenco: modificata la data del pagamento con la stessa voce, la nota resta', function () {
    $s = b16pfScenario($this);
    $p = b16pfCommissioneAssegnata($this, $s);
    $nota = b16pfNotaCommissione($p);
    expect($nota)->toStartWith('Voce assegnata il 28/11/2026 da ');

    b16pfModifica($this, $s, $p, ['data_pagamento' => '2026-11-19', 'voce_commissione_id' => $s['bancarie']->id])->assertSessionHasNoErrors();
    expect(b16pfNotaCommissione($p))->toBe($nota);
});

it('modificato il pagamento con un\'altra voce della commissione, la nota della voce di prima non si ricopia', function () {
    $s = b16pfScenario($this);
    $p = b16pfCommissioneAssegnata($this, $s);

    b16pfModifica($this, $s, $p, ['voce_commissione_id' => $s['postali']->id])->assertSessionHasNoErrors();
    expect(DB::table('righe_scritture')->where('scrittura_id', $p->scrittura_contabile_id)->where('voce_spesa_id', $s['postali']->id)->value('note'))->toBeNull();
});

// ── Il motivo della conferma ───────────────────────────────────────────────────────────────────────────────────────────

it('il motivo scritto confermando lo scoperto arriva al dettaglio del pagamento e alla pagina di modifica', function () {
    $s = b16pfScenario($this);
    b16pfPaga($this, $s, 50000, '2026-11-20', ['nota_override' => 'Bonifico autorizzato dal consigliere: la rata arriva lunedì'])->assertSessionHasNoErrors();
    $p = b16pfUltimo($s);

    $dettaglio = $this->actingAs($this->user)->get(route('admin.gestionale.pagamenti-fornitori.show', [$s['c'], $p]))->assertOk()->viewData('page')['props']['pagamento'];
    $modifica = $this->actingAs($this->user)->get(route('admin.gestionale.pagamenti-fornitori.edit', [$s['c'], $p]))->assertOk()->viewData('page')['props']['pagamento'];
    $modifica = $modifica instanceof \Illuminate\Http\Resources\Json\JsonResource ? $modifica->resolve() : $modifica;

    expect($dettaglio['note_override'])->toBe('Bonifico autorizzato dal consigliere: la rata arriva lunedì')
        ->and($modifica['note_override'])->toBe('Bonifico autorizzato dal consigliere: la rata arriva lunedì');
});

// ── Il duplicato dopo lo storno ────────────────────────────────────────────────────────────────────────────────────────

it('pagato, stornato e rifatto con lo stesso importo: niente domanda del duplicato; due pagamenti uguali veri la fanno, con il numero della fattura', function () {
    $s = b16pfScenario($this);
    b16pfPaga($this, $s, 50000, '2026-11-20', ['conferma_duplicato_verificato' => false])->assertSessionHasNoErrors();
    $p = b16pfUltimo($s);
    $this->actingAs($this->user)->post(route('admin.gestionale.pagamenti-fornitori.storno', [$s['c'], $p]), ['motivo' => 'Data sbagliata'])->assertSessionHasNoErrors();

    b16pfPaga($this, $s, 50000, '2026-11-21', ['conferma_duplicato_verificato' => false])->assertSessionHasNoErrors();
    expect(PagamentoFornitore::where('condominio_id', $s['c']->id)->whereNull('pagamento_padre_id')->count())->toBe(2);

    b16pfPaga($this, $s, 50000, '2026-11-21', ['conferma_duplicato_verificato' => false])->assertSessionHasErrors([
        'possibile_duplicato' => 'Sulla fattura n. FT-PF c\'è già un pagamento di € 500,00 registrato nelle ultime 24 ore. Se è un pagamento diverso, conferma.',
    ]);
    expect(PagamentoFornitore::where('condominio_id', $s['c']->id)->whereNull('pagamento_padre_id')->count())->toBe(2);
});

// ── Il pagamento in più ────────────────────────────────────────────────────────────────────────────────────────────────

it('fattura € 1.000,00, pagati € 1.080,00 con il motivo: la fattura è pagata, e la situazione patrimoniale ha € 80,00 fra i pagati in più', function () {
    $s = b16pfScenario($this);
    expect((int) $s['fattura']->netto_a_pagare)->toBe(100000);
    b16pfPaga($this, $s, 108000, '2026-11-20', ['allow_overpayment' => true, 'nota_override' => 'Bonifico partito per errore: il fornitore rende la differenza'])
        ->assertSessionHasNoErrors();

    expect($s['fattura']->fresh()->stato_pagamento->value)->toBe('pagata');
    $voci = app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e'])['debiti']['scarto_voci'];
    expect(collect($voci)->firstWhere('voce', 'pagato in più a un fornitore'))->toBe(['voce' => 'pagato in più a un fornitore', 'importo' => -8000, 'fatture' => ['FT-PF']]);
});
