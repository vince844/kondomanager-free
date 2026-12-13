<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # L'importo di un incasso con interessi, nell'elenco delle scritture (1.13.0-beta.3, Coda 1059)
 *
 * Un condòmino versa la rata e € 10,00 di interessi (nello scenario: Bice, € 67,50 di rata, € 77,50 in tutto; lo stesso conto di Rossi con € 100,00 e € 110,00).
 * Le righe sono due coppie: banca in dare e il credito della rata in avere, «Accessori da incassare» in dare e la voce degli interessi in avere (€ 10,00, con la
 * voce). L'elenco sommava tutto il dare e diceva € 10,00 in più (€ 87,50, e € 120,00 nel caso di Rossi). Deve dire il versato, come la banca, uguale alla somma delle gestioni (`GestioniDellaScrittura`: il lato dove sono andati i soldi, senza le righe di una voce). Lo
 * stesso per lo storno, dove il lato è il dare. Nel dettaglio i totali di dare e avere restano quelli interi, perché lì servono alla quadratura.
 *
 * Il caso è lo scenario di Via Roma: € 10,00 di interessi di mora addebitati a Bice sulla voce «Interessi di mora», versati insieme alla rata.
 *
 * Anche il «Registro delle modifiche» («Scrittura registrata: Incasso rata, € …») dice il denaro versato.
 *
 * Con gli interessi pagati dal solo credito l'incasso non ha denaro: l'elenco degli incassi e il giornale dicono € 0,00, e la compensazione ha la sua riga.
 *
 * Cosa NON copre: la pagina a video; la voce degli interessi cancellata dopo uno storno, che toglie la voce dalle righe.
 */

use App\Models\Gestionale\RataQuote;
use App\Services\Gestionale\Addebiti\AddebitiIndividuali;
use App\Services\Gestionale\GestioniDellaScrittura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
});

/** Bice con € 10,00 di interessi di mora addebitati il 20/12 (la quota dell'accessorio). */
function ivrInteressiDiBice($test): array
{
    $s = vrmScenario($test);
    vrmGiorno($test, '2026-12-20');
    $voce = be52Voce($test, $s, $s['pc'], 'Interessi di mora', 'entrata', '0,00');
    $rata = app(AddebitiIndividuali::class)->registra($s['c'], $s['g'], $s['e'], [[
        'anagrafica_id' => $s['persone']['bice']->id, 'immobile_id' => $s['unita']['C']->id, 'importo' => 1000, 'causale' => 'Interessi di mora al 20/12/2026',
        'scadenza' => '2026-12-20', 'natura' => 'accessorio', 'tipo_accessorio' => 'interessi', 'base' => 'legge', 'riferimento' => 'artt. 1224 e 1284 c.c.', 'conto_id' => $voce->id,
    ]], $test->user->id, '2026-12-20')[0];
    $s['quotaInteressi'] = RataQuote::where('rata_id', $rata->id)->firstOrFail();

    return $s;
}

/** La rata di Bice ancora da pagare (la prima che ha un residuo, fuori dagli interessi) e quanto manca. */
function ivrRataDiBice(array $s): RataQuote
{
    return RataQuote::where('anagrafica_id', $s['persone']['bice']->id)->where('immobile_id', $s['unita']['C']->id)->where('id', '!=', $s['quotaInteressi']->id)
        ->whereRaw('importo > importo_pagato')->orderBy('id')->firstOrFail();
}

/** La riga dell'elenco delle scritture per una scrittura: `importo`, `gestioni`, e i totali del dettaglio. */
function ivrElenco($test, array $s, int $scrittura): array
{
    $risposta = $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.scritture.index', [$s['c'], $s['e'], 'per_page' => 100]))->assertOk();
    $righe = collect(json_decode(json_encode($risposta->viewData('page')['props']['scritture']['data']), true));

    return $righe->firstWhere('id', $scrittura) ?? throw new RuntimeException("la scrittura {$scrittura} non è nell'elenco");
}

it('la rata e € 10,00 di interessi versati insieme: l\'elenco dice il versato, non € 10,00 in più', function () {
    $s = ivrInteressiDiBice($this);
    $rataBice = ivrRataDiBice($s);
    $residuo = (int) $rataBice->importo - (int) $rataBice->importo_pagato;

    vrmGiorno($this, '2026-12-28');
    $incasso = vrmIncassa($this, $s, 'bice', [$rataBice->id => $residuo, $s['quotaInteressi']->id => 1000], '2026-12-28');

    $riga = ivrElenco($this, $s, $incasso);
    $dare = (int) DB::table('righe_scritture')->where('scrittura_id', $incasso)->where('tipo_riga', 'dare')->sum('importo');
    $avere = (int) DB::table('righe_scritture')->where('scrittura_id', $incasso)->where('tipo_riga', 'avere')->sum('importo');

    // Le righe sono quelle di sempre: due coppie, e il dare intero è € 120,00.
    expect($dare)->toBe($residuo + 2000)->and($avere)->toBe($residuo + 2000);
    // L'importo dell'elenco è il denaro versato, uguale alla banca.
    expect($riga['importo'])->toBe($residuo + 1000);
    // Il dettaglio tiene i totali interi: servono alla quadratura.
    $dettaglio = $this->actingAs($this->user)->get(route('admin.gestionale.scritture.show', [$s['c'], $incasso]))->assertOk()->viewData('page')['props']['scrittura'];
    expect([(int) $dettaglio['totale_dare'], (int) $dettaglio['totale_avere'], (bool) $dettaglio['is_quadrata']])->toBe([$residuo + 2000, $residuo + 2000, true]);
    // E alla somma delle gestioni (un'unica gestione: la lista c'è se si chiede, e vale lo stesso).
    $scrittura = \App\Models\Gestionale\ScritturaContabile::with(['righe.rata.pianoRate.gestione', 'gestione'])->findOrFail($incasso);
    expect(array_sum(array_column(GestioniDellaScrittura::elenco($scrittura), 'importo')))->toBe($residuo + 1000);
});

it('lo storno dell\'incasso con interessi dice lo stesso importo', function () {
    $s = ivrInteressiDiBice($this);
    $rataBice = ivrRataDiBice($s);
    $residuo = (int) $rataBice->importo - (int) $rataBice->importo_pagato;
    vrmGiorno($this, '2026-12-28');
    $incasso = vrmIncassa($this, $s, 'bice', [$rataBice->id => $residuo, $s['quotaInteressi']->id => 1000], '2026-12-28');

    vrmGiorno($this, '2026-12-30');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $incasso]), stornoVersamentoTornato())->assertSessionHasNoErrors();
    $storno = (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'rettifica')->where('scrittura_padre_id', $incasso)->value('id');
    expect($storno)->toBeGreaterThan(0);

    expect(ivrElenco($this, $s, $storno)['importo'])->toBe($residuo + 1000);
    // L'incasso stornato resta a € 110,00.
    expect(ivrElenco($this, $s, $incasso)['importo'])->toBe($residuo + 1000);
});

it('senza interessi l\'importo è il dare di sempre', function () {
    $s = ivrInteressiDiBice($this);
    $rataBice = ivrRataDiBice($s);
    $residuo = (int) $rataBice->importo - (int) $rataBice->importo_pagato;
    vrmGiorno($this, '2026-12-28');
    $incasso = vrmIncassa($this, $s, 'bice', [$rataBice->id => $residuo], '2026-12-28');

    expect(ivrElenco($this, $s, $incasso)['importo'])->toBe($residuo);
});

it('il registro delle modifiche dice lo stesso importo dell\'elenco: il versato, non € 10,00 in più', function () {
    $s = ivrInteressiDiBice($this);
    $rataBice = ivrRataDiBice($s);
    $residuo = (int) $rataBice->importo - (int) $rataBice->importo_pagato;
    vrmGiorno($this, '2026-12-28');
    $incasso = vrmIncassa($this, $s, 'bice', [$rataBice->id => $residuo, $s['quotaInteressi']->id => 1000], '2026-12-28');

    $riga = \App\Models\RegistroModifica::query()->where('oggetto_tipo', 'scrittura_contabile')->where('oggetto_id', $incasso)->orderBy('id')->firstOrFail();

    expect($riga->riepilogo)->toEndWith(', ' . \App\Helpers\MoneyHelper::format($residuo + 1000));
});

it('un incasso senza denaro che chiude gli interessi con il credito: l\'elenco degli incassi dice € 0,00, non i € 10,00 della riga degli interessi', function () {
    $s = ivrInteressiDiBice($this);
    $rataBice = ivrRataDiBice($s);
    $residuo = (int) $rataBice->importo - (int) $rataBice->importo_pagato;
    vrmGiorno($this, '2026-12-28');
    $incasso = vrmIncassa($this, $s, 'bice', [$rataBice->id => $residuo, $s['quotaInteressi']->id => 1000], '2026-12-28');
    $movimento = \App\Models\Gestionale\ScritturaContabile::with(['righe', 'figlie.righe', 'gestione'])->findOrFail($incasso);
    $elenco = app(\App\Services\Gestionale\IncassoRateService::class);
    expect($elenco->formatMovimentoForFrontend($movimento)['importo_totale_cents'])->toBe($residuo + 1000);

    // La stessa scrittura quando paga il credito: del denaro non c'è la riga, restano le due degli interessi.
    $movimento->setRelation('righe', $movimento->righe->filter(fn ($r) => $r->voce_spesa_id !== null || ($r->tipo_riga === 'dare' && $r->cassa_id === null))->values());
    expect($movimento->righe)->toHaveCount(2)
        ->and($elenco->formatMovimentoForFrontend($movimento)['importo_totale_cents'])->toBe(0);
});
