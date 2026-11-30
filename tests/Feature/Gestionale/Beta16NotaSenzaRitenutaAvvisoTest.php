<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La nota di credito senza ritenuta compensata con una fattura con la ritenuta dello stesso fornitore: il pagamento si ferma e dice le cifre.
 *
 * Il caso: idraulico in appalto al 4 %, fattura FT-R € 1.000,00 + IVA = € 1.220,00, ritenuta € 40,00, netto € 1.180,00; nota NC-R € 200,00 + IVA
 * = € 244,00 registrata senza ritenuta, compensata per intero. Così com'è il bonifico è € 936,00, la ritenuta del pagamento € 31,73 e € 8,27 restano
 * sui debiti verso l'Erario senza un F24. Con la nota e la sua ritenuta (€ 8,00) il bonifico sarebbe € 944,00, la ritenuta € 32,00 e non resterebbe
 * niente: il fornitore riceverebbe € 8,00 in meno. Le cifre le calcola il server. «Paga comunque» vuole il motivo, che resta scritto nel pagamento.
 *
 * Le compensazioni già fatte così si leggono anche nella stampa della situazione patrimoniale, sotto i debiti verso l'Erario, e fra le questioni
 * pendenti della nota sintetica.
 */

use App\Models\Gestionale\PagamentoFornitore;
use App\Services\Gestionale\FattiDellaNota;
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

/** La fattura e la nota dell'idraulico; la nota con o senza la sua ritenuta. */
function nsrDocumenti($test, array $s, bool $notaConRitenuta, float $ft = 1000.00, float $nc = 200.00, $fornitore = null): array
{
    $fornitore ??= $s['idraulico'];
    vrmGiorno($test, '2026-04-10');
    $fattura = vrmFattura($test, $s, $fornitore, 'FT-R', [[$s['manutenzioni']->id, $ft, 22]], '2026-04-10');
    $nota = vrmFattura($test, $s, $fornitore, 'NC-R', [[$s['manutenzioni']->id, $nc, 22]], '2026-04-11',
        ['tipo_documento' => 'nota_credito'] + ($fornitore->soggetto_ritenuta ? ['applica_ritenuta' => $notaConRitenuta] : [])
        + ($notaConRitenuta || ! $fornitore->soggetto_ritenuta ? [] :['dati_extra' => ['fiscal' => ['motivo_esclusione_ritenuta' => 'override_manuale',
            'motivo_esclusione_ritenuta_note' => 'La nota del fornitore non dichiara la ritenuta'], 'competenza' => null, 'override_budget' => null]]));

    return [$fattura->fresh(), $nota->fresh()];
}

function nsrCorpo(array $s, $fornitore, array $allocazioni, array $extra = []): array
{
    return array_merge([
        'fornitore_id' => $fornitore->id, 'esercizio_id' => $s['e']->id, 'conto_corrente_id' => $s['cassa']->conto_contabile_id, 'data_pagamento' => '2026-05-10',
        'metodo_pagamento' => 'bonifico', 'iban_beneficiario' => 'IT60X0542811101000000123456', 'importo_commissioni_cents' => 0, 'bonifico_parlante' => false,
        'allow_overdraft' => true, 'iban_confermato_manualmente' => true, 'conferma_duplicato_verificato' => true,
        'allocazioni' => array_map(fn ($a) => ['fattura_id' => $a[0]->id, 'tipo' => $a[1], 'importo_allocato_cents' => $a[2]], $allocazioni),
    ], $extra);
}

function nsrPaga($test, array $s, array $corpo)
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.pagamenti-fornitori.store', [$s['c']]), $corpo);
}

function nsrDati(): array
{
    return json_decode(session('errors')->getBag('default')->first('nota_senza_ritenuta_data'), true);
}

it('la nota senza ritenuta compensata: il server si ferma con € 936,00 / € 944,00, € 31,73 / € 32,00, € 8,27 / € 0,00 e € 8,00 in meno al fornitore', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, false);
    vrmGiorno($this, '2026-05-10');

    nsrPaga($this, $s, nsrCorpo($s, $s['idraulico'], [[$ft, 'pagamento', 93600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]]))
        ->assertRedirect()->assertSessionHasErrors(['nota_senza_ritenuta']);

    expect(nsrDati())->toBe([
        'fornitore' => 'Idraulica Bianchi',
        'fatture' => [['numero' => 'FT-R', 'totale_cents' => 122000, 'ritenuta_cents' => 4000]],
        'note' => [['id' => $nc->id, 'numero' => 'NC-R', 'totale_cents' => 24400, 'modificabile' => true, 'motivo_blocco' => null]],
        'bonifico_cents' => 93600, 'bonifico_corretto_cents' => 94400,
        'ritenuta_cents' => 3173, 'ritenuta_corretta_cents' => 3200,
        'erario_cents' => 827, 'erario_corretto_cents' => 0,
        'in_meno_cents' => 800,
    ])->and(PagamentoFornitore::where('condominio_id', $s['c']->id)->count())->toBe(0);
});

it('«Paga comunque» con il motivo: il pagamento passa com\'è e il motivo resta scritto nel pagamento', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, false);
    vrmGiorno($this, '2026-05-10');

    nsrPaga($this, $s, nsrCorpo($s, $s['idraulico'], [[$ft, 'pagamento', 93600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]],
        ['motivo_nota_senza_ritenuta' => 'La nota corregge solo l\'IVA']))->assertRedirect()->assertSessionHasNoErrors();

    $p = PagamentoFornitore::where('condominio_id', $s['c']->id)->sole();
    expect((int) $p->importo_ritenuta)->toBe(3173)
        ->and($p->note_override)->toBe('Nota di credito senza ritenuta: La nota corregge solo l\'IVA');
});

it('la nota con la sua ritenuta: nessun avviso, € 944,00 al fornitore', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, true);
    vrmGiorno($this, '2026-05-10');

    nsrPaga($this, $s, nsrCorpo($s, $s['idraulico'], [[$ft, 'pagamento', 94400], [$ft, 'compensazione', 23600], [$nc, 'compensazione', 23600]]))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect((int) PagamentoFornitore::where('condominio_id', $s['c']->id)->sole()->importo_ritenuta)->toBe(3200);
});

it('un fornitore senza ritenuta: la nota si compensa senza avviso', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, false, 1000.00, 200.00, $s['fornitore']);
    vrmGiorno($this, '2026-05-10');

    nsrPaga($this, $s, nsrCorpo($s, $s['fornitore'], [[$ft, 'pagamento', 97600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]]))
        ->assertRedirect()->assertSessionHasNoErrors();
});

it('la nota che non si può modificare: l\'avviso lo dice, con il perché', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, false);
    DB::table('fatture_passive')->where('id', $nc->id)->update(['is_pregresso' => true]);
    vrmGiorno($this, '2026-05-10');

    nsrPaga($this, $s, nsrCorpo($s, $s['idraulico'], [[$ft, 'pagamento', 93600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]]))
        ->assertSessionHasErrors(['nota_senza_ritenuta']);

    $nota = nsrDati()['note'][0];
    expect($nota['modificabile'])->toBeFalse()->and($nota['motivo_blocco'])->toContain('Le fatture pregresse non sono modificabili direttamente');
});

it('il motivo della nota e quello dello scoperto restano tutti e due', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, false);
    vrmGiorno($this, '2026-05-10');

    nsrPaga($this, $s, nsrCorpo($s, $s['idraulico'], [[$ft, 'pagamento', 93600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]],
        ['nota_override' => 'Il conto va in rosso fino alle rate', 'motivo_nota_senza_ritenuta' => 'La nota corregge solo l\'IVA']))->assertSessionHasNoErrors();

    expect(PagamentoFornitore::where('condominio_id', $s['c']->id)->sole()->note_override)
        ->toBe("Il conto va in rosso fino alle rate\nNota di credito senza ritenuta: La nota corregge solo l'IVA");
});

it('in modifica il pagamento con la compensazione non si cambia: si storna e si rifà, e lì l\'avviso torna', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, false);
    vrmGiorno($this, '2026-05-10');
    nsrPaga($this, $s, nsrCorpo($s, $s['idraulico'], [[$ft, 'pagamento', 93600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]],
        ['motivo_nota_senza_ritenuta' => 'La nota corregge solo l\'IVA']))->assertSessionHasNoErrors();
    $p = PagamentoFornitore::where('condominio_id', $s['c']->id)->sole();

    $this->actingAs($this->user)->put(route('admin.gestionale.pagamenti-fornitori.update', [$s['c'], $p]), [
        'esercizio_id' => $s['e']->id, 'conto_corrente_id' => $s['cassa']->conto_contabile_id, 'data_pagamento' => '2026-05-10', 'metodo_pagamento' => 'bonifico',
        'importo_lordo_cents' => 93600 + 3173, 'importo_ritenuta_cents' => 3173, 'importo_netto_cents' => 93600, 'importo_commissioni_cents' => 0, 'allow_overdraft' => true,
    ])->assertSessionHasErrors(['modifica_vietata']);
});

/** La stampa della situazione patrimoniale come testo. */
function nsrStampa(array $s): string
{
    $pagina = app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e']);
    $html = view('pdf.gestionale.stato_patrimoniale', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'pagina' => $pagina, 'parte' => 'situazione'])->render();

    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

it('la compensazione già fatta si legge nella stampa della situazione, sotto i debiti verso l\'Erario, e fra le questioni pendenti della nota sintetica', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, false);
    vrmGiorno($this, '2026-05-10');
    nsrPaga($this, $s, nsrCorpo($s, $s['idraulico'], [[$ft, 'pagamento', 93600], [$ft, 'compensazione', 24400], [$nc, 'compensazione', 24400]],
        ['motivo_nota_senza_ritenuta' => 'La nota corregge solo l\'IVA']))->assertSessionHasNoErrors();

    $frase = 'Fra i debiti verso l\'Erario, € 8,27 sono ritenute che il pagamento della fattura FT-R non ha trattenuto: la fattura è stata pagata compensandola '
        .'con la nota di credito NC-R, registrata senza ritenuta. Nessun F24 le versa da solo.';
    $stampa = nsrStampa($s);
    expect($stampa)->toContain($frase)
        ->and(strpos($stampa, $frase))->toBeGreaterThan(strpos($stampa, 'Debiti verso l\'Erario'));

    $pagina = app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e']);
    $fatto = FattiDellaNota::q9($pagina['debiti']);
    expect($fatto['parte'])->toBe('questioni')
        ->and($fatto['frase'])->toBe(str_replace('€ ', '€'.FattiDellaNota::SPAZIO, $frase));

    $letture = app(\App\Services\Gestionale\NotaSinteticaDelRendiconto::class)->letture($s['c'], $s['e']);
    $chiavi = array_column(app(FattiDellaNota::class)->perEsercizio($s['c'], $s['e'], $letture)['fatti'], 'chiave');
    expect($chiavi)->toContain('Q9');
});

it('senza compensazioni così, la stampa e la nota non dicono niente', function () {
    $s = vrmBase($this);
    [$ft, $nc] = nsrDocumenti($this, $s, true);
    vrmGiorno($this, '2026-05-10');
    nsrPaga($this, $s, nsrCorpo($s, $s['idraulico'], [[$ft, 'pagamento', 94400], [$ft, 'compensazione', 23600], [$nc, 'compensazione', 23600]]))->assertSessionHasNoErrors();

    $pagina = app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e']);
    expect(nsrStampa($s))->not->toContain('non ha trattenuto')
        ->and(FattiDellaNota::q9($pagina['debiti']))->toBeNull();
});
