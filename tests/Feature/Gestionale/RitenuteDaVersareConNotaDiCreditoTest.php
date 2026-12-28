<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1367: nel Riepilogo finanziario del rendiconto «di cui ritenute da versare» toglie la ritenuta della nota di credito.
 *
 * Il caso: fattura dell'idraulico € 732,00 con la ritenuta di € 24,00 (netto € 708,00), nota di credito € 183,00 con la ritenuta di € 6,00 (netto € 177,00), pagate
 * insieme con un bonifico di € 531,00 che trattiene € 18,00. Il riepilogo diceva € 24,00; l'F24 e il conto dell'Erario dicevano € 18,00.
 *
 * La regola che le prove tengono ferma: per ogni documento il da pagare è il debito verso il fornitore più la ritenuta, e la somma delle ritenute da versare è il
 * saldo del conto dell'Erario. Le registrazioni passano dalle rotte delle pagine. Non copre: l'aspetto della pagina e del PDF (prova a video). Centesimi.
 */

use App\Models\Gestionale\FatturaPassiva;
use App\Services\Gestionale\RiepilogoPerCompetenza;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/** Il condominio con la fattura e la nota dell'idraulico: la nota su `$voceNota` («manutenzioni», la voce della fattura, o «pulizie»). */
function rncCaso($test, string $voceNota = 'manutenzioni', array $extraNota = []): array
{
    $s = vrmBase($test);
    vrmGiorno($test, '2026-05-10');
    $s['ft'] = vrmFattura($test, $s, $s['idraulico'], 'FT-1', [[$s['manutenzioni']->id, 600.00, 22]], '2026-05-10');
    $s['nc'] = vrmFattura($test, $s, $s['idraulico'], 'NC-1', [[$s[$voceNota]->id, 150.00, 22]], '2026-05-10', ['tipo_documento' => 'nota_credito'] + $extraNota);

    return $s;
}

/** Il bonifico sui due documenti insieme: € 531,00, con la nota usata tutta. */
function rncPagaInsieme($test, array $s): \App\Models\Gestionale\PagamentoFornitore
{
    return vrmPaga($test, $s, $s['idraulico'], [[$s['ft'], 'pagamento', 53100], [$s['ft'], 'compensazione', 17700], [$s['nc'], 'compensazione', 17700]], '2026-05-10');
}

/** [consuntivo, pagato, da pagare, ritenute da versare] della voce; senza la voce, il totale delle spese. */
function rncColonne(array $s, ?string $voce = null): array
{
    $r = app(RiepilogoPerCompetenza::class)->perEsercizio($s['c'], $s['e']);
    $spese = collect($r['blocchi'])->flatMap(fn ($b) => $b['spese']);
    $riga = $voce === null ? null : $spese->flatMap(fn ($v) => [$v, ...($v['voci'] ?? [])])->firstWhere('voce_id', $s[$voce]->id);

    return array_map(fn ($k) => $voce === null ? (int) $spese->sum($k) : $riga[$k], ['consuntivo', 'pagato', 'da_pagare', 'ritenute_da_versare']);
}

/** Il saldo del conto dell'Erario: quanto c'è ancora da versare per le scritture. */
function rncErario(array $s): int
{
    return (int) DB::table('righe_scritture as r')->join('scritture_contabili as sc', fn ($j) => $j->on('sc.id', '=', 'r.scrittura_id')->whereNull('sc.deleted_at'))
        ->join('conti_contabili as cc', 'cc.id', '=', 'r.conto_contabile_id')->where('sc.condominio_id', $s['c']->id)->where('cc.ruolo', 'debiti_erario_ritenute')
        ->selectRaw("COALESCE(SUM(CASE WHEN r.tipo_riga = 'avere' THEN r.importo ELSE -r.importo END), 0) as saldo")->value('saldo');
}

it('fattura e nota pagate insieme sulla stessa voce: da versare € 18,00, come l\'F24; versato l\'F24, niente', function () {
    $s = rncCaso($this);
    expect([(int) $s['ft']->importo_ritenuta, (int) $s['nc']->importo_ritenuta])->toBe([2400, -600]);
    $p = rncPagaInsieme($this, $s);

    expect((int) $p->importo_ritenuta)->toBe(1800)
        ->and(rncColonne($s, 'manutenzioni'))->toBe([54900, 53100, 1800, 1800])
        ->and(rncErario($s))->toBe(1800);

    vrmGiorno($this, '2026-06-16');
    vrmVersaF24($s, '2026-06-16');
    expect(rncColonne($s, 'manutenzioni'))->toBe([54900, 54900, 0, 0])
        ->and(rncErario($s))->toBe(0);
});

it('con la nota su un\'altra voce ogni voce porta la sua parte, e la somma è € 18,00; versato l\'F24, la somma è zero', function () {
    $s = rncCaso($this, 'pulizie');
    rncPagaInsieme($this, $s);

    expect(rncColonne($s, 'manutenzioni'))->toBe([73200, 70800, 2400, 2400])
        ->and(rncColonne($s, 'pulizie'))->toBe([-18300, -17700, -600, -600])
        ->and(rncColonne($s))->toBe([54900, 53100, 1800, 1800]);

    vrmGiorno($this, '2026-06-16');
    vrmVersaF24($s, '2026-06-16');
    expect(array_slice(rncColonne($s), 2))->toBe([0, 0])->and(rncErario($s))->toBe(0);
});

it('la nota non ancora usata: niente di pagato, da pagare € 549,00 di cui € 18,00 di ritenute; pagata la sola fattura restano € 24,00 meno € 6,00', function () {
    $s = rncCaso($this);
    expect(rncColonne($s, 'manutenzioni'))->toBe([54900, 0, 54900, 1800])->and(rncErario($s))->toBe(1800);

    // La fattura intera, € 708,00: la nota resta un credito di € 177,00 verso l'idraulico, e la sua ritenuta un credito di € 6,00 verso l'Erario.
    vrmPaga($this, $s, $s['idraulico'], [[$s['ft'], 'pagamento', 70800]], '2026-05-10');
    expect(rncColonne($s, 'manutenzioni'))->toBe([54900, 70800, -15900, 1800])->and(rncErario($s))->toBe(1800);
});

it('la nota usata a metà toglie lo stesso la sua ritenuta intera', function () {
    $s = rncCaso($this);
    vrmPaga($this, $s, $s['idraulico'], [[$s['ft'], 'pagamento', 61950], [$s['ft'], 'compensazione', 8850], [$s['nc'], 'compensazione', 8850]], '2026-05-10');

    // Pagato € 708,00 meno € 88,50; da pagare la ritenuta di € 24,00, meno ciò che resta della nota: € 88,50 di netto e € 6,00 di ritenuta.
    expect(rncColonne($s, 'manutenzioni'))->toBe([54900, 61950, -7050, 1800])->and(rncErario($s))->toBe(1800);
});

it('la nota su due voci divide la sua ritenuta come il suo costo', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-05-10');
    $s['ft'] = vrmFattura($this, $s, $s['idraulico'], 'FT-1', [[$s['manutenzioni']->id, 600.00, 22]], '2026-05-10');
    $s['nc'] = vrmFattura($this, $s, $s['idraulico'], 'NC-1', [[$s['manutenzioni']->id, 100.00, 22], [$s['pulizie']->id, 50.00, 22]], '2026-05-10', ['tipo_documento' => 'nota_credito']);
    rncPagaInsieme($this, $s);

    expect(rncColonne($s, 'manutenzioni')[3])->toBe(2000)->and(rncColonne($s, 'pulizie')[3])->toBe(-200)
        ->and(rncColonne($s)[3])->toBe(1800);
});

it('una nota senza la ritenuta non toglie niente: resta la ritenuta della fattura', function () {
    $s = rncCaso($this, 'manutenzioni', ['applica_ritenuta' => false, 'dati_extra' => ['fiscal' => ['motivo_esclusione_ritenuta' => 'fuori_campo'], 'competenza' => null,
        'override_budget' => null]]);
    expect((int) $s['nc']->importo_ritenuta)->toBe(0)
        ->and(rncColonne($s, 'manutenzioni'))->toBe([54900, 0, 54900, 2400])
        ->and(rncErario($s))->toBe(2400);
});

it('la fattura stornata e la sua nota di storno non hanno ritenute da versare, nessuna delle due', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-05-10');
    $s['ft'] = vrmFattura($this, $s, $s['idraulico'], 'FT-1', [[$s['manutenzioni']->id, 600.00, 22]], '2026-05-10');
    vrmFattura($this, $s, $s['idraulico'], 'FT-2', [[$s['manutenzioni']->id, 100.00, 22]], '2026-05-10');
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c'], $s['ft']]), ['motivo' => 'Fattura registrata due volte'])->assertSessionHasNoErrors();
    expect(FatturaPassiva::where('condominio_id', $s['c']->id)->where('importo_ritenuta', -2400)->count())->toBe(1);

    // Resta la sola FT-2: € 122,00, con la ritenuta di € 4,00.
    expect(rncColonne($s, 'manutenzioni'))->toBe([12200, 0, 12200, 400])->and(rncErario($s))->toBe(400);
});

it('nel PDF per i condòmini si legge «di cui ritenute da versare € 18,00», e versato l\'F24 la riga non c\'è più', function () {
    $s = rncCaso($this);
    rncPagaInsieme($this, $s);
    $testo = fn () => vrmTestiDelFascicolo($s, $s['e']->fresh())['riepilogo']['testo'];

    expect($testo())->toContain('€ 18,00 di cui ritenute da versare € 18,00')->not->toContain('ritenute da versare € 24,00');
    vrmGiorno($this, '2026-06-16');
    vrmVersaF24($s, '2026-06-16');
    expect($testo())->not->toContain('di cui ritenute da versare');
});
