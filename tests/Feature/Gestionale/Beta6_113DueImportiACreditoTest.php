<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Anagrafica;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\StampaDelRiporto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * «Due importi» in «Approva il 2026» sul credito di un inquilino senza rate (Coda 1220): l'importo ha il segno della parte, come in «Conguaglio» (Coda 865),
 * e non va oltre la parte.
 *
 * Galli int. 1 (412.35), Riva int. 2 (587.65), Neri inquilino dell'int. 1 senza rate. Preventivo € 3.000,00 tutto pagato, spese € 3.250,40: a Galli un conguaglio
 * di € 103,25. La nota di credito dell'acqua, − € 178,30 a carico dell'inquilino, dà a Neri un credito di € 73,52. Con «Due importi» e 20,00: a Neri − € 20,00,
 * a Galli 103,25 − 53,52 = € 49,73.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il caso, con la spesa dell'acqua data: negativa per la nota di credito. */
function dicCaso($test, int $acqua = -17830): array
{
    $s = chiCaso($test, ['unita' => ['1' => ['galli', 412.35], '2' => ['riva', 587.65]], 'preventivo' => 300000, 'spesa' => 325040, 'pagate' => [], 'versione' => false,
        'prima_di_terminare' => function (array $s) use ($test, $acqua) {
            foreach (['galli', 'riva'] as $chi) {
                foreach ([1, 2, 3, 4] as $n) {
                    $q = lcdQuota($s, $chi, $n);
                    lcdIncassa($test, $s, $chi, [$q => (int) DB::table('rate_quote')->where('id', $q)->value('importo')], '2026-12-10');
                }
            }
            $voce = Conto::create(['piano_conto_id' => $s['voce']->piano_conto_id, 'nome' => 'Acqua', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 0]);
            $tabella = DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id');
            $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $tabella, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'inquilino', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
            $neri = bstPersona($s['c'], 'neri', 952);
            DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $neri->id, 'immobile_id' => $s['immobili']['1']->id, 'tipologia' => 'inquilino', 'quota' => 100, 'attivo' => true,
                'data_inizio' => '2020-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
            bstSpesa($s, $s['e'], $acqua, '2026-12-10', null, $voce);
        }]);
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $s['persone']['neri'] = Anagrafica::where('nome', 'Neri')->latest('id')->first();

    return $s;
}

function dicUrl(array $s, string $rotta): string
{
    return route('admin.gestionale.' . $rotta, ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]);
}

/** La scelta di Neri come la manda la pagina: l'importo in euro, com'è scritto nel campo. */
function dicScelta(array $s, ?string $importo, string $scelta = 'due_importi'): array
{
    return ['gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['1']->id, 'anagrafica_id' => $s['persone']['neri']->id, 'scelta' => $scelta, 'importo_inquilino' => $importo, 'nota' => ''];
}

function dicPagina($test, array $s, array $altre): array
{
    app()->forgetScopedInstances();

    return $test->actingAs($test->user)->get(dicUrl($s, 'esercizi.approvazione') . '?' . http_build_query(['scelte' => json_encode(chiScelte($altre))]))->assertOk()->viewData('page')['props'];
}

function dicClic($test, array $s, array $altre)
{
    app()->forgetScopedInstances();

    return $test->actingAs($test->user)->post(dicUrl($s, 'esercizi.approvazione.store'), ['scelte' => chiScelte($altre)]);
}

/** Il saldo iniziale del 2027 di una persona. */
function dicSaldo(array $s, string $chi): int
{
    return (int) Saldo::where('esercizio_id', $s['e27']->id)->where('anagrafica_id', $s['persone'][$chi]->id)->sum('saldo_iniziale');
}

function dicSalvata(array $s): ?int
{
    return SceltaInquilinoSenzaRate::where('condominio_id', $s['c']->id)->value('importo_inquilino');
}

it('«20,00» su un credito di € 73,52: a Neri − € 20,00 e a Galli € 49,73, comunque sia scritto', function (string $scritto) {
    $s = dicCaso($this);
    $p = dicPagina($this, $s, ['inquilini' => [dicScelta($s, $scritto)]]);
    $carta = collect($p['decidere']['carte'])->firstWhere('chiave', 'inquilino');

    expect($carta['parte'])->toBe(-7352)->and($carta['importo_inquilino'])->toBe(-2000)->and($carta['da_scegliere'])->toBeFalse()
        ->and($p['conferma']['si_puo'])->toBeTrue()->and($p['conferma']['riporto']['persone'])->toBe(3)
        ->and($p['conferma']['inquilini'][0]['frase'])->toBe('Un credito di € 73,52: € 20,00 nel suo saldo, il resto compreso nel saldo di Galli, che spetta a Neri.');

    dicClic($this, $s, ['inquilini' => [dicScelta($s, $scritto)]])->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
    expect(dicSaldo($s, 'neri'))->toBe(-2000)->and(dicSaldo($s, 'galli'))->toBe(4973)->and(dicSalvata($s))->toBe(-2000);
})->with(['20,00', '20.00', '-20,00']);

it('la scelta già salvata in «Conguaglio» resta giusta se la pagina rimanda il campo senza il meno', function () {
    $s = dicCaso($this);
    $this->actingAs($this->user)->from('/x')->post(dicUrl($s, 'esercizi.rendiconto.conguaglio.inquilino-senza-rate'), dicScelta($s, '20,00'))->assertSessionHasNoErrors();
    expect(dicSalvata($s))->toBe(-2000);

    dicClic($this, $s, ['inquilini' => [dicScelta($s, '20.00')]])->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
    expect(dicSaldo($s, 'neri'))->toBe(-2000)->and(dicSaldo($s, 'galli'))->toBe(4973)->and(dicSalvata($s))->toBe(-2000);
});

it('un importo più grande della parte non approva: la scelta resta da fare, a credito e a debito', function (int $acqua, string $troppo) {
    $s = dicCaso($this, $acqua);
    $p = dicPagina($this, $s, ['inquilini' => [dicScelta($s, $troppo)]]);

    expect($p['conferma']['si_puo'])->toBeFalse()->and(collect($p['conferma']['mancano'])->firstWhere('chiave', 'inquilini'))->not->toBeNull()
        ->and(collect($p['decidere']['carte'])->firstWhere('chiave', 'inquilino')['da_scegliere'])->toBeTrue();
    dicClic($this, $s, ['inquilini' => [dicScelta($s, $troppo)]])->assertSessionHasErrors('rifiuto');
    expect(ChiusuraEsercizio::count())->toBe(0)->and(dicSalvata($s))->toBeNull();
})->with(['a credito' => [-17830, '73,53'], 'a debito' => [17830, '73,53'], 'a debito, col meno' => [17830, '-1,00']]);

it('la parte intera si può scrivere: a Neri tutto il credito, a Galli il suo conguaglio', function () {
    $s = dicCaso($this);
    dicClic($this, $s, ['inquilini' => [dicScelta($s, '73,52')]])->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));

    expect(dicSaldo($s, 'neri'))->toBe(-7352)->and(dicSaldo($s, 'galli'))->toBe(10325);
});

it('una scelta salvata col segno sbagliato da una versione di prima si corregge con «Rifai le scelte»', function () {
    $s = dicCaso($this);
    SceltaInquilinoSenzaRate::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id, 'gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['1']->id,
        'anagrafica_id' => $s['persone']['neri']->id, 'scelta' => 'due_importi', 'importo_inquilino' => 2000]);

    expect(collect(dicPagina($this, $s, [])['decidere']['carte'])->firstWhere('chiave', 'inquilino')['importo_inquilino'])->toBe(-2000);
    dicClic($this, $s, [])->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
    expect(dicSaldo($s, 'neri'))->toBe(-2000)->and(dicSaldo($s, 'galli'))->toBe(4973)->and(dicSalvata($s))->toBe(-2000);
});

it('la stampa del riporto parla di un credito, e il conto si rifà', function (string $scelta, ?string $importo, array $galli, array $neri) {
    $s = dicCaso($this);
    dicClic($this, $s, ['inquilini' => [dicScelta($s, $importo, $scelta)]])->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
    $chiusura = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    $voci = collect(StampaDelRiporto::dati($chiusura, StampaDelRiporto::persone($chiusura, 'tutte')));
    $righe = fn (string $nome) => array_map(fn (array $r) => [$r['testo'], $r['importo']], $voci->firstWhere('nome', $nome)['sezioni'][0]['righe']);

    expect($righe('Galli'))->toContain($galli)->and($righe('Neri')[0])->toBe($neri);
})->with([
    'due importi' => ['due_importi', '20,00', ['+ Il credito di Neri (inquilino), passato direttamente all\'inquilino, come concordato', 2000],
        ['Il suo credito sulle spese del 2026, concordato con il proprietario', -2000]],
    'al condominio' => ['inquilino', null, ['+ Il credito di Neri (inquilino), passato direttamente all\'inquilino', 7352], ['Il suo credito sulle spese del 2026, dal rendiconto approvato', -7352]],
]);

it('la stampa del riporto con una parte a debito resta com\'era', function () {
    $s = dicCaso($this, 17830);
    dicClic($this, $s, ['inquilini' => [dicScelta($s, '20,00')]])->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
    $chiusura = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    $voci = collect(StampaDelRiporto::dati($chiusura, StampaDelRiporto::persone($chiusura, 'tutte')));
    $righe = fn (string $nome) => array_map(fn (array $r) => [$r['testo'], $r['importo']], $voci->firstWhere('nome', $nome)['sezioni'][0]['righe']);

    expect($righe('Galli'))->toContain(['− La parte di Neri (inquilino), chiesta direttamente all\'inquilino, come concordato', 2000])
        ->and($righe('Neri')[0])->toBe(['La sua parte delle spese del 2026, concordata con il proprietario', 2000]);
});
