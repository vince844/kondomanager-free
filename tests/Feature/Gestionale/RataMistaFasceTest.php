<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La rata mista (il debito di prima spalmato nella prima rata) in «Rate scadute» e nella stampa dei crediti per anzianità: la parte di prima ancora da pagare
 * sta nella fascia della sua origine, come nel § 10 del rendiconto, e il resto nella fascia della rata. Prima «Rate scadute» contava la rata intera con
 * l'età della rata, e le fasce non coincidevano con il § 10.
 *
 * Il caso a mano: Ugo deve € 300,00 del 2025 dentro la prima rata (€ 420,00 con € 120,00 del 2026); la rata scade il 05/01/2026. Al 20/02/2026 la rata è
 * in ritardo di 46 giorni (fascia 31–90): € 300,00 del 2025 (un esercizio: nessun numero di giorni) oltre i 90, € 120,00 fra 31 e 90. Dopo € 200,00 versati
 * (pagano prima il debito più vecchio): € 100,00 oltre i 90, € 120,00 fra 31 e 90.
 */

use App\Models\Esercizio;
use App\Services\Gestionale\PosizioniDeiCondomini;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/LetturaDebitiProva.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

function rmfScenario($test): array
{
    $test->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 1, 'prima_rata', [['ugo', 'A', 30000]], 12000);
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'bloccato']);
    DB::table('saldi')->where('condominio_id', $s['c']->id)->update(['origine_dichiarata' => 'esercizio', 'esercizio_origine_id' => $e2025->id]);
    lcdEmetti($test, $s, [1], '2026-01-02');

    return $s;
}

/** «Rate scadute» dalla rotta, alla data: la riga di Ugo. */
function rmfRateScadute($test, array $s, string $alla): array
{
    $props = $test->actingAs($test->user)->get(route('admin.gestionale.rate-scadute.index', ['condominio' => $s['c']->id, 'alla' => $alla]))->assertOk()->viewData('page')['props'];

    return collect($props['righe']['data'])->firstWhere('nome', 'Ugo');
}

it('«Rate scadute» mette la parte di prima della rata mista nella fascia della sua origine, come il § 10, e la rata lo dice', function () {
    $s = rmfScenario($this);
    $this->travelTo('2026-02-20 10:00:00');

    $riga = rmfRateScadute($this, $s, '2026-02-20');
    $dieci = app(PosizioniDeiCondomini::class)->crediti($s['c'], $s['e'], 'scaduto');
    expect($riga['importo'])->toBe(42000)
        ->and($riga['fasce'])->toBe(['1_30' => 0, '31_90' => 12000, 'oltre_90' => 30000])
        ->and($riga['fasce'])->toBe($dieci['totali']['fasce'])
        ->and($riga['anzianita_non_nota'])->toBeTrue()
        ->and($riga['rate'][0]['di_prima'])->toBe(['importo' => 30000, 'etichetta' => 'pregresso dell\'esercizio 2025'])
        // Il segno «la sua età è quella della rata» non vale più per la parte di prima: resta per un credito di prima, che non si divide.
        ->and($riga['rate'][0]['pregresso_nella_rata'])->toBeFalse()
        ->and($riga['con_pregresso'])->toBeTrue();

    // € 200,00 versati pagano prima il debito del 2025.
    lcdIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 20000], '2026-02-20');
    $riga = rmfRateScadute($this, $s, '2026-02-20');
    expect($riga['fasce'])->toBe(['1_30' => 0, '31_90' => 12000, 'oltre_90' => 10000])
        ->and($riga['rate'][0]['di_prima'])->toBe(['importo' => 10000, 'etichetta' => 'pregresso dell\'esercizio 2025'])
        ->and($riga['fasce'])->toBe(app(PosizioniDeiCondomini::class)->crediti($s['c'], $s['e'], 'scaduto')['totali']['fasce']);
});

it('la stampa dei crediti per anzianità dice che la riga è la parte di prima dentro la rata, pagata per prima', function () {
    $s = rmfScenario($this);
    $this->travelTo('2026-02-20 10:00:00');
    $c = app(PosizioniDeiCondomini::class)->crediti($s['c'], $s['e'], 'scaduto');
    $html = html_entity_decode(view('pdf.gestionale.rendiconto_crediti', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'crediti' => $c])->render(), ENT_QUOTES);

    expect(collect($c['righe'])->map(fn ($r) => [$r['importo'], $r['di_prima_nella_rata']])->all())->toBe([[30000, true], [12000, false]])
        ->and(substr_count($html, PosizioniDeiCondomini::NOTA_DI_PRIMA_NELLA_RATA))->toBe(1);
});

// ─── La rata mista con una successione: ogni erede ha la sua parte di prima ────────────────────────────────────────────────────────────────────────

/** Ugo muore il 01/03/2026 con la rata 1 non pagata; l'arretrato va a Elena e Marco al 50 %. La successione registrata il 02/03/2026. */
function t5b_successioneDiUgo($test, array $s): \App\Models\Gestionale\Subentro
{
    $eredi = [];
    foreach (['Elena', 'Marco'] as $nome) {
        $eredi[$nome] = tap(\App\Models\Anagrafica::forceCreate(['nome' => $nome, 'email' => strtolower($nome) . '-rmf-' . $s['c']->id . '@test.it', 'indirizzo' => 'Via Roma 1',
            'codice_fiscale' => 'RMF' . strtoupper(substr($nome, 0, 3)) . str_pad((string) $s['c']->id, 10, '0', STR_PAD_LEFT)]), fn ($a) => $a->condomini()->syncWithoutDetaching([$s['c']->id]));
    }
    $riga = (int) DB::table('anagrafica_immobile')->where('immobile_id', $s['immobili']['A']->id)->where('anagrafica_id', $s['persone']['ugo']->id)->value('id');
    $test->travelTo('2026-03-02 10:00:00');
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['A']]), [
        'tipo' => 'successione', 'riga_uscente_id' => $riga, 'decorrenza' => '2026-03-01', 'quota' => 100, 'tipologia' => 'proprietario',
        'eredi' => [['anagrafica_id' => $eredi['Elena']->id, 'quota' => 50], ['anagrafica_id' => $eredi['Marco']->id, 'quota' => 50]],
        'arretrato' => \App\Models\Gestionale\Subentro::ARRETRATO_AGLI_EREDI, 'erede_di_riferimento' => $eredi['Elena']->id, 'copia_autentica' => false,
        'estremi_titolo' => 'dichiarazione di successione n. 1', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Dichiarazione di successione letta',
    ])->assertSessionHasNoErrors();

    return \App\Models\Gestionale\Subentro::where('immobile_id', $s['immobili']['A']->id)->latest('id')->firstOrFail();
}

it('con una successione ogni erede ha la sua parte di prima della rata mista, e il suo versamento paga prima quella; la parte di prima sommata è quella del § 10', function () {
    // La rata 1 di Ugo: € 420,00 (€ 300,00 del 2025 + € 120,00 del 2026), scaduta il 05/01/2026. Ugo muore il 01/03/2026: il conguaglio dei suoi 59 giorni
    // (€ 120,00 × 306/365 = € 100,60 a credito) fa con l'arretrato un conto solo, € 50,30 a ciascun erede. Elena e Marco al 50 %: ognuno € 150,00 di prima e
    // € 60,00 − € 50,30 = € 9,70 della rata. Elena versa € 100,00 sul debito ereditato: paga prima la sua parte di prima. Al 10/03/2026 la rata è in ritardo
    // di 64 giorni (31–90): Elena € 50,00 oltre i 90 e € 9,70 fra 31 e 90; Marco € 150,00 oltre i 90 e € 9,70 fra 31 e 90. Oltre i 90, € 200,00: come il § 10,
    // che legge la rata ancora di Ugo (€ 320,00, di cui € 200,00 di prima; il conguaglio non c'è). Prima le due righe erano tutte nella fascia della rata.
    $s = rmfScenario($this);
    $p = t5b_successioneDiUgo($this, $s);
    $this->travelTo('2026-03-05 11:00:00');
    $eredi = \App\Models\Anagrafica::whereIn('nome', ['Elena', 'Marco'])->whereHas('condomini', fn ($q) => $q->where('condomini.id', $s['c']->id))->pluck('id', 'nome');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $eredi['Elena'], 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-03-05', 'importo_totale' => '100.00', 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'gestione_id' => $s['g']->id, 'dettaglio_pagamenti' => [], 'debito_ereditato' => [['subentro_id' => $p->id, 'importo' => '100.00']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->travelTo('2026-03-10 10:00:00');
    $props = $this->actingAs($this->user)->get(route('admin.gestionale.rate-scadute.index', ['condominio' => $s['c']->id, 'alla' => '2026-03-10']))->assertOk()->viewData('page')['props'];
    $righe = collect($props['righe']['data'])->keyBy('nome');
    $dieci = app(PosizioniDeiCondomini::class)->crediti($s['c'], $s['e'], 'scaduto');

    expect($righe['Elena']['fasce'])->toBe(['1_30' => 0, '31_90' => 970, 'oltre_90' => 5000])
        ->and($righe['Marco']['fasce'])->toBe(['1_30' => 0, '31_90' => 970, 'oltre_90' => 15000])
        ->and($dieci['totali']['fasce'])->toBe(['1_30' => 0, '31_90' => 12000, 'oltre_90' => 20000])
        ->and($righe['Elena']['rate'][0]['di_prima'])->toBe(['importo' => 5000, 'etichetta' => 'pregresso dell\'esercizio 2025'])
        ->and($righe['Elena']['fasce']['oltre_90'] + $righe['Marco']['fasce']['oltre_90'] + ($righe['Ugo']['fasce']['oltre_90'] ?? 0))->toBe($dieci['totali']['fasce']['oltre_90']);
});
