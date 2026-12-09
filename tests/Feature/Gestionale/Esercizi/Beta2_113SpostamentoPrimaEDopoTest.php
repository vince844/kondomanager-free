<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: lo spostamento al clic dell'apertura (decisione 1126), letto prima e dopo dalle pagine: il rendiconto per competenza e quello per cassa del
 * 2026 e del 2027, lo stato patrimoniale al 31/12/2026 e le frasi della conferma.
 *
 * Il caso di Via Roma, come lo scriveva il programma di prima: un incasso di € 410,00 del 15/01/2027, la FT-4 di € 500,00 del 20/01/2027 pagata il
 * 05/02/2027, la FT-5 di € 300,00 del 20/01/2027 con il costo maturato a dicembre. Passano l'incasso, la FT-4 e il suo pagamento; la FT-5 resta con il
 * suo costo nel 2026.
 */

use App\Models\Esercizio;
use App\Services\Gestionale\RiepilogoFinanziarioService;
use App\Services\Gestionale\RiepilogoPerCompetenza;
use App\Services\Gestionale\RiportoDiCassa;
use App\Services\Gestionale\StatoPatrimonialeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/../GestionaleTestHelpers.php';
require_once __DIR__ . '/../RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

/** Le cifre di un esercizio come le leggono le pagine: per competenza (spese, quote, voci), per cassa (entrate, uscite, finale) e le registrazioni del giornale. */
function sped_leggi(array $s, Esercizio $e): array
{
    $r = app(RiepilogoPerCompetenza::class)->perEsercizio($s['c'], $e);
    $voci = [];
    foreach ($r['blocchi'] as $b) {
        foreach ($b['spese'] as $v) {
            $voci[$v['nome']] = (int) $v['consuntivo'];
        }
    }
    $cassa = app(RiepilogoFinanziarioService::class)->perEsercizio($e);

    return ['costi' => (int) $r['risultato']['costi'], 'quote_pagate' => (int) $r['quote']['totale']['pagate'], 'quote_emesse' => (int) $r['quote']['totale']['emesse'],
        'voci' => $voci, 'entrate' => (int) $cassa['totale']['entrate'], 'uscite' => (int) $cassa['totale']['uscite'], 'finale' => (int) $cassa['totale']['finale'],
        'giornale' => DB::table('scritture_contabili')->where('esercizio_id', $e->id)->whereNull('deleted_at')->count()];
}

it('il caso di Via Roma letto prima e dopo: le spese del 2026 scendono di € 500,00, gli incassi di € 410,00, le uscite di € 500,00; lo stato patrimoniale resta', function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    Storage::fake('local');

    $s = vrmScenario($this);
    // Le registrazioni «di prima»: scritte con la data del 2026 dalla rotta, poi portate alla data del 2027 come le scriveva il programma di prima.
    vrmGiorno($this, '2026-12-30');
    $bice = vrmQuote($s, 'bice');
    $incasso = vrmIncassa($this, $s, 'bice', [$bice[10] => 6750, $bice[11] => 17125, $bice[12] => 17125], '2026-12-30');
    $ft4 = vrmFattura($this, $s, $s['fornitore'], 'FT-4', [[$s['pulizie']->id, 500.00]], '2026-12-30');
    $ft5 = vrmFattura($this, $s, $s['fornitore'], 'FT-5', [[$s['manutenzioni']->id, 300.00]], '2026-12-30', ['competenza_dal' => '2026-12-01', 'competenza_al' => '2026-12-31']);
    vrmGiorno($this, '2026-12-31');
    $pagamento = vrmPaga($this, $s, $s['fornitore'], [[$ft4, 'pagamento', 50000]], '2026-12-31');

    DB::table('scritture_contabili')->where('id', $incasso)->update(['data_competenza' => '2027-01-15']);
    DB::table('quota_scrittura')->where('scrittura_contabile_id', $incasso)->update(['data_pagamento' => '2027-01-15']);
    DB::table('rate_quote')->whereIn('id', [$bice[10], $bice[11], $bice[12]])->update(['data_pagamento' => '2027-01-15']);
    foreach ([$ft4, $ft5] as $f) {
        DB::table('fatture_passive')->where('id', $f->id)->update(['data_documento' => '2027-01-20', 'data_scadenza' => '2027-01-20']);
        DB::table('scritture_contabili')->whereIn('id', DB::table('fattura_scrittura')->where('fattura_passiva_id', $f->id)->where('tipo', 'competenza')->pluck('scrittura_contabile_id'))
            ->update(['data_competenza' => '2027-01-20']);
    }
    DB::table('scritture_contabili')->where('id', $pagamento->scrittura_contabile_id)->update(['data_competenza' => '2027-02-05']);
    DB::table('pagamenti_fornitori')->where('id', $pagamento->id)->update(['data_pagamento' => '2027-02-05']);

    vrmGiorno($this, '2027-02-20');
    $patrimonio = fn () => app(StatoPatrimonialeService::class)->calcola($s['c'], null, '2026-12-31');
    $patrimonioPrima = $patrimonio();
    $prima = sped_leggi($s, $s['e']->fresh());

    $props = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.apertura', [$s['c']]))->assertOk()->viewData('page')['props'];
    $controlli = collect($props['controlli']);
    expect($controlli->firstWhere('chiave', 'oltre_il_confine_passano')['frase'])->toBe('Al clic passano nel 2027: 3 registrazioni (€ 1.410,00)')
        ->and($controlli->firstWhere('chiave', 'oltre_il_confine')['frase'])->toBe('1 registrazione datata nel 2027 e scritta nel 2026 (€ 300,00)')
        // Per tipo (1228): la fattura nel suo gruppo, e il perché detto una volta, perché è lo stesso per tutte.
        ->and($controlli->firstWhere('chiave', 'oltre_il_confine')['gruppi'][0]['righe'][0]['descrizione'])->toContain('Ft. FT-5')
        ->and($controlli->firstWhere('chiave', 'oltre_il_confine')['motivo'])->toBe('il costo è maturato nel 2026');
    // Le frasi della conferma dicono le stesse cifre che poi cambiano: per tipo, ciò che la pagina somma dai gruppi.
    $righe = collect($props['spostamento']['gruppi'])->filter(fn ($g) => $g['prima'] === null && ! $g['storno'] && $g['piani'] === [] && $g['maturato'] === null)
        ->flatMap(fn ($g) => $g['righe']);
    $costi = (int) $righe->sum('costi');
    $cassa = $righe->groupBy('tipo')->map(fn ($r) => (int) $r->sum('cassa'))->all();
    expect($costi)->toBe(50000)
        ->and($cassa)->toEqual(['fattura' => 0, 'incasso' => 41000, 'pagamento' => -50000]);
    // «Le casse ripartono dal saldo …»: la pagina toglie dal saldo di oggi ciò che passa, cassa per cassa; deve dire il riporto di dopo il clic.
    $passanoPerCassa = [];
    foreach ($righe as $r) {
        foreach ($r['casse'] as $id => $netto) {
            $passanoPerCassa[(int) $id] = ($passanoPerCassa[(int) $id] ?? 0) + (int) $netto;
        }
    }
    $casseDellaPagina = collect($props['conseguenze']['casse'])
        ->mapWithKeys(fn ($c) => [(int) $c['cassa_id'] => (int) $c['saldo_cents'] - ($c['da_apertura'] ? 0 : (int) ($passanoPerCassa[(int) $c['cassa_id']] ?? 0))])
        ->filter()->all();
    expect(array_sum($passanoPerCassa))->toBe(41000 - 50000);

    $this->actingAs($this->user)->from('/admin/gestionale/' . $s['c']->id . '/esercizi/apertura')
        ->post(route('admin.gestionale.esercizi.apertura.store', [$s['c']]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
            'gestioni' => [], 'preventivo' => 'importi', 'ritorno' => null])->assertSessionHasNoErrors();
    $nuovo = Esercizio::where('condominio_id', $s['c']->id)->where('nome', 'Esercizio 2027')->firstOrFail();
    $riporto = collect(app(RiportoDiCassa::class)->perCassaReale($nuovo)['per_cassa'])->mapWithKeys(fn ($c) => [(int) $c['cassa_id'] => (int) $c['riporto']])->all();
    expect($casseDellaPagina)->toBe($riporto);
    $dopo = sped_leggi($s, $s['e']->fresh());
    $nel2027 = sped_leggi($s, $nuovo);

    // Dove sono finite le registrazioni.
    expect((int) DB::table('scritture_contabili')->where('id', $incasso)->value('esercizio_id'))->toBe((int) $nuovo->id)
        ->and((int) DB::table('fatture_passive')->where('id', $ft4->id)->value('esercizio_id'))->toBe((int) $nuovo->id)
        ->and((int) DB::table('scritture_contabili')->where('id', $pagamento->scrittura_contabile_id)->value('esercizio_id'))->toBe((int) $nuovo->id)
        ->and((int) DB::table('fatture_passive')->where('id', $ft5->id)->value('esercizio_id'))->toBe((int) $s['e']->id);

    // Il 2026 senza la FT-4 (€ 500,00 di spese), senza l'incasso (€ 410,00) e senza il pagamento (€ 500,00); la FT-5 resta.
    expect($prima['costi'] - $dopo['costi'])->toBe(50000)
        ->and($prima['voci']['Pulizie'] - $dopo['voci']['Pulizie'])->toBe(50000)
        ->and($dopo['voci']['Manutenzioni'])->toBe($prima['voci']['Manutenzioni'])
        ->and($prima['entrate'] - $dopo['entrate'])->toBe(41000)
        ->and($prima['uscite'] - $dopo['uscite'])->toBe(50000)
        ->and($prima['giornale'] - $dopo['giornale'])->toBeGreaterThan(0)
        // Le quote pagate alla data e quelle emesse restano uguali: il rendiconto del 2026 le legge dalle scadenze, non dalla data del registro.
        ->and($dopo['quote_pagate'])->toBe($prima['quote_pagate'])
        ->and($dopo['quote_emesse'])->toBe($prima['quote_emesse'])
        // La cassa finale del 2026 è quella dello stato patrimoniale alla stessa data; tutto lo stato patrimoniale è lo stesso di prima.
        ->and($dopo['finale'])->toBe((int) collect($patrimonioPrima['attivo']['voci'])->firstWhere('ruolo', 'cassa')['saldo'])
        ->and($patrimonio())->toBe($patrimonioPrima)
        // Nel 2027 ci sono le tre registrazioni, con le stesse cifre che sono uscite dal 2026.
        ->and($nel2027['costi'])->toBeGreaterThanOrEqual(50000)
        ->and($nel2027['entrate'])->toBe(41000)
        ->and($nel2027['uscite'])->toBe(50000)
        ->and($nel2027['giornale'])->toBe($prima['giornale'] - $dopo['giornale']);
});
