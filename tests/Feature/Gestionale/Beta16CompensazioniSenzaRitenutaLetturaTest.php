<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le compensazioni già fatte di una fattura con la ritenuta e di una nota di credito dello stesso fornitore senza ritenuta: la situazione
 * patrimoniale le elenca sotto i debiti verso l'Erario, con la cifra rimasta.
 *
 * Il caso: idraulico in appalto al 4 %, fattura € 1.000,00 + IVA = € 1.220,00, ritenuta € 40,00, netto € 1.180,00; nota € 200,00 + IVA = € 244,00
 * registrata senza ritenuta, compensata per intero. Il bonifico è € 936,00 (€ 1.180,00 − € 244,00) e il pagamento trattiene
 * € 40,00 × 936 / 1.180 = € 31,73: dopo l'F24 € 8,27 restano sui debiti verso l'Erario, e nessun F24 li verserà. Al fornitore spettavano € 944,00
 * e all'Erario € 32,00 (la nota con la sua ritenuta di € 8,00). La distinta della stessa forma: fattura € 600,00 + IVA, ritenuta € 24,00, nota
 * € 150,00 + IVA senza ritenuta, bonifico € 525,00, ritenuta del pagamento € 24,00 × 525 / 708 = € 17,80, rimasti € 6,20.
 */

use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PagamentoFornitore;
use App\Services\Gestionale\StatoPatrimonialePaginaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/** Il motivo con cui si paga compensando la nota senza ritenuta: il pagamento lo chiede, e queste prove leggono le compensazioni già fatte. */
const CSR_MOTIVO = ['motivo_nota_senza_ritenuta' => 'La nota del fornitore non dichiara la ritenuta'];

function csrErario(array $s): int
{
    $erario = ContoContabile::where('condominio_id', $s['c']->id)->where('ruolo', 'debiti_erario_ritenute')->firstOrFail();

    return (int) DB::table('righe_scritture')->where('conto_contabile_id', $erario->id)
        ->selectRaw("COALESCE(SUM(CASE WHEN tipo_riga = 'avere' THEN importo ELSE -importo END), 0) AS s")->value('s');
}

/** La fattura e la nota dell'idraulico; la nota con o senza la sua ritenuta. */
function csrDocumenti($test, array $s, bool $notaConRitenuta, float $ft, float $nc, $fornitore = null): array
{
    $fornitore ??= $s['idraulico'];
    vrmGiorno($test, '2026-04-10');
    $fattura = vrmFattura($test, $s, $fornitore, 'FT-R', [[$s['manutenzioni']->id, $ft, 22]], '2026-04-10');
    $nota = vrmFattura($test, $s, $fornitore, 'NC-R', [[$s['manutenzioni']->id, $nc, 22]], '2026-04-11',
        ['tipo_documento' => 'nota_credito', 'applica_ritenuta' => $notaConRitenuta]
        + ($notaConRitenuta ? [] : ['dati_extra' => ['fiscal' => ['motivo_esclusione_ritenuta' => 'override_manuale',
            'motivo_esclusione_ritenuta_note' => 'La nota del fornitore non dichiara la ritenuta'], 'competenza' => null, 'override_budget' => null]]));

    return [$fattura->fresh(), $nota->fresh()];
}

function csrLettura(array $s): array
{
    return app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e'])['debiti']['erario_da_compensazioni'];
}

it('la nota senza ritenuta compensata per intero: «€ 8,27 restano da una compensazione con una nota senza ritenuta (FT-R con NC-R)», la cifra che resta sull\'Erario', function () {
    $s = vrmBase($this);
    [$ft, $nc] = csrDocumenti($this, $s, false, 1000.00, 200.00);
    expect((int) $ft->importo_ritenuta)->toBe(4000)->and((int) $nc->importo_ritenuta)->toBe(0);
    vrmGiorno($this, '2026-05-10');
    vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 93600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]], '2026-05-10', extra: CSR_MOTIVO);
    $pagamento = PagamentoFornitore::where('condominio_id', $s['c']->id)->latest('id')->firstOrFail();
    expect((int) $pagamento->importo_ritenuta)->toBe(3173)
        // Sull'Erario la ritenuta della fattura; dopo l'F24 della ritenuta del pagamento restano € 8,27.
        ->and(csrErario($s) - (int) $pagamento->importo_ritenuta)->toBe(827);

    expect(csrLettura($s))->toBe([[
        'fattura_id' => $ft->id, 'fattura' => 'FT-R', 'note' => ['NC-R'], 'fornitore' => $s['idraulico']->ragione_sociale, 'importo' => 827,
        'frase' => '€ 8,27 restano da una compensazione con una nota senza ritenuta (FT-R con NC-R)',
    ]]);
});

it('la nota con la sua ritenuta: niente da elencare', function () {
    $s = vrmBase($this);
    [$ft, $nc] = csrDocumenti($this, $s, true, 1000.00, 200.00);
    expect((int) $nc->importo_ritenuta)->toBe(-800);
    vrmGiorno($this, '2026-05-10');
    vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 94400], [$ft, 'compensazione', 23600], [$nc, 'compensazione', 23600]], '2026-05-10');

    expect(csrLettura($s))->toBe([]);
});

it('le cifre della distinta: fattura € 600,00 + IVA, nota € 150,00 + IVA senza ritenuta, bonifico € 525,00: restano € 6,20', function () {
    $s = vrmBase($this);
    [$ft, $nc] = csrDocumenti($this, $s, false, 600.00, 150.00);
    expect((int) $ft->importo_ritenuta)->toBe(2400)->and((int) $ft->netto_a_pagare)->toBe(70800);
    vrmGiorno($this, '2026-05-10');
    vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 52500], [$ft, 'compensazione', 18300], [$nc, 'compensazione', 18300]], '2026-05-10', extra: CSR_MOTIVO);
    expect((int) PagamentoFornitore::where('condominio_id', $s['c']->id)->latest('id')->firstOrFail()->importo_ritenuta)->toBe(1780);

    expect(array_column(csrLettura($s), 'importo'))->toBe([620])
        ->and(csrLettura($s)[0]['frase'])->toBe('€ 6,20 restano da una compensazione con una nota senza ritenuta (FT-R con NC-R)');
});

it('la nota usata in parte (€ 122,00 di € 244,00): resta la ritenuta della parte compensata, € 4,14', function () {
    $s = vrmBase($this);
    [$ft, $nc] = csrDocumenti($this, $s, false, 1000.00, 200.00);
    vrmGiorno($this, '2026-05-10');
    vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 105800], [$ft, 'compensazione', 12200], [$nc, 'compensazione', 12200]], '2026-05-10', extra: CSR_MOTIVO);

    // € 40,00 − € 40,00 × 1.058 / 1.180 = € 40,00 − € 35,86 = € 4,14.
    expect(array_column(csrLettura($s), 'importo'))->toBe([414]);
});

it('due pagamenti, prima la nota e poi il resto: la cifra è la stessa, € 8,27, già dopo la sola compensazione', function () {
    $s = vrmBase($this);
    [$ft, $nc] = csrDocumenti($this, $s, false, 1000.00, 200.00);
    vrmGiorno($this, '2026-05-10');
    // Il primo «pagamento» è la sola compensazione, con un centesimo dal conto (la pagina vuole un'uscita): € 0,01 + € 244,00.
    vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 1], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]], '2026-05-10', extra: CSR_MOTIVO);
    expect(array_column(csrLettura($s), 'importo'))->toBe([827]);
    vrmGiorno($this, '2026-05-20');
    vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 93599]], '2026-05-20');

    expect(array_column(csrLettura($s), 'importo'))->toBe([827]);
});

it('il professionista al 20 %: fattura € 1.000,00 + IVA, ritenuta € 200,00, nota € 200,00 + IVA senza ritenuta: restano € 47,84', function () {
    $s = vrmBase($this);
    $studio = vrmFornitoreConRitenuta();
    $studio->forceFill(['ragione_sociale' => 'Studio Verdi', 'perc_ritenuta' => 20, 'tipo_ritenuta' => 'lavoro_autonomo_20'])->save();
    [$ft, $nc] = csrDocumenti($this, $s, false, 1000.00, 200.00, $studio->fresh());
    expect((int) $ft->importo_ritenuta)->toBe(20000)->and((int) $ft->netto_a_pagare)->toBe(102000);
    vrmGiorno($this, '2026-05-10');
    vrmPaga($this, $s, $studio->fresh(), [[$ft, 'pagamento', 77600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]], '2026-05-10', extra: CSR_MOTIVO);

    // € 200,00 − € 200,00 × 776 / 1.020 = € 200,00 − € 152,16 = € 47,84 (con la nota e la sua ritenuta di € 40,00, l'Erario avrebbe € 160,00).
    expect(array_column(csrLettura($s), 'importo'))->toBe([4784]);
});

it('il pagamento della compensazione stornato: la lettura non elenca più niente', function () {
    $s = vrmBase($this);
    [$ft, $nc] = csrDocumenti($this, $s, false, 1000.00, 200.00);
    vrmGiorno($this, '2026-05-10');
    $pagamento = vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 93600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]], '2026-05-10', extra: CSR_MOTIVO);
    vrmGiorno($this, '2026-05-12');
    app(\App\Services\Gestionale\PagamentoFornitoreService::class)->stornaPagamento($pagamento->fresh(), 'Bonifico respinto');

    expect(csrLettura($s))->toBe([]);
});
