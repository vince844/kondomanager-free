<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il pagamento di una fattura in contanti chiede il motivo, e il limite dei contanti guarda anche la cassa.
 *
 * Un pagamento è in contanti se il metodo è «Contanti» o se esce dalla cassa dei contanti (con «Bonifico» dalla cassa dei contanti il denaro esce
 * comunque in contanti). Da € 5.000,00 compresi è vietato, con qualunque motivo. Sotto, il server si ferma e chiede il motivo, con o senza la ritenuta
 * del fornitore; il motivo (da 3 a 2000 caratteri) resta scritto nel pagamento e si legge nel dettaglio, accanto al motivo dello scoperto se c'è anche
 * quello. In modifica si chiede quando il pagamento diventa in contanti (il metodo o la cassa); un pagamento già in contanti si corregge senza.
 *
 * Il caso: l'idraulico con la ritenuta al 4 %, fattura € 300,00 senza IVA, ritenuta € 12,00, netto € 288,00, pagato il 10/11/2026.
 */

use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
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

/** La cassa dei contanti del condominio, con il suo conto, e € 1.000,00 dentro. */
function ccmCassaContanti(array $s): array
{
    $conto = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'ruolo' => null, 'codice' => 'CASSA-CONT', 'nome' => 'Cassa contanti',
        'tipo' => 'attivo', 'categoria' => 'crediti', 'created_at' => now(), 'updated_at' => now()]);
    $cassa = DB::table('casse')->insertGetId(['condominio_id' => $s['c']->id, 'conto_contabile_id' => $conto, 'nome' => 'Cassa contanti', 'tipo' => 'contanti',
        'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);

    return ['conto' => $conto, 'cassa' => $cassa];
}

/** Il corpo della pagina «Registra pagamento», con il metodo e il conto detti. */
function ccmCorpo(array $s, \App\Models\Fornitore $f, FatturaPassiva $ft, int $centesimi, string $metodo, int $conto, array $extra = []): array
{
    return array_merge([
        'fornitore_id' => $f->id, 'esercizio_id' => $s['e']->id, 'conto_corrente_id' => $conto, 'data_pagamento' => '2026-11-10',
        'metodo_pagamento' => $metodo, 'iban_beneficiario' => 'IT60X0542811101000000123456', 'importo_commissioni_cents' => 0, 'bonifico_parlante' => false,
        'allow_overdraft' => true, 'iban_confermato_manualmente' => true, 'conferma_duplicato_verificato' => true,
        'allocazioni' => [['fattura_id' => $ft->id, 'tipo' => 'pagamento', 'importo_allocato_cents' => $centesimi]],
    ], $extra);
}

function ccmRegistra($test, array $s, array $corpo)
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.pagamenti-fornitori.store', [$s['c']]), $corpo);
}

function ccmPagamenti(array $s): int
{
    return PagamentoFornitore::where('condominio_id', $s['c']->id)->count();
}

/** Il caso: l'idraulico, la fattura n. 12 del 10/11/2026 da € 300,00 senza IVA (netto € 288,00). */
function ccmCaso($test, ?\App\Models\Fornitore $f = null, float $imponibile = 300.00): array
{
    $s = vrmBase($test);
    vrmGiorno($test, '2026-11-10');
    $f ??= $s['idraulico'];
    $ft = vrmFattura($test, $s, $f, '12', [[$s['manutenzioni']->id, $imponibile, 0]], '2026-11-10');

    return [$s, $ft->fresh(), $f];
}

it('€ 288,00 in contanti all\'idraulico senza il motivo: il server si ferma e chiede il motivo, con la cifra e la fattura; niente è scritto', function () {
    [$s, $ft, $f] = ccmCaso($this);
    expect((int) $ft->netto_a_pagare)->toBe(28800);

    $risposta = ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'contanti', $s['cassa']->conto_contabile_id))->assertRedirect();
    $risposta->assertSessionHasErrors(['contanti_motivo']);

    $dati = json_decode(session('errors')->getBag('default')->first('contanti_motivo_data'), true);
    expect($dati)->toBe(['importo_cents' => 28800, 'fornitore' => 'Idraulica Bianchi', 'documenti' => 'fattura n. 12 del 10/11/2026', 'dalla_cassa' => false])
        ->and(ccmPagamenti($s))->toBe(0);
});

it('con il motivo passa: il motivo resta scritto nel pagamento e si legge nel dettaglio', function () {
    [$s, $ft, $f] = ccmCaso($this);

    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'contanti', $s['cassa']->conto_contabile_id,
        ['motivo_contanti' => 'Riparazione urgente di sabato, il fornitore ha chiesto i contanti']))->assertRedirect()->assertSessionHasNoErrors();

    $pagamento = PagamentoFornitore::where('condominio_id', $s['c']->id)->sole();
    expect($pagamento->note_override)->toBe('Pagamento in contanti: Riparazione urgente di sabato, il fornitore ha chiesto i contanti');

    $this->actingAs($this->user)->get(route('admin.gestionale.pagamenti-fornitori.show', [$s['c'], $pagamento]))->assertOk()
        ->assertInertia(fn ($page) => $page->where('pagamento.note_override', 'Pagamento in contanti: Riparazione urgente di sabato, il fornitore ha chiesto i contanti'));
});

it('anche a un fornitore senza la ritenuta: il motivo si chiede per ogni fattura pagata in contanti', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-11-10');
    $ft = vrmFattura($this, $s, $s['fornitore'], '12', [[$s['pulizie']->id, 300.00, 0]], '2026-11-10')->fresh();

    ccmRegistra($this, $s, ccmCorpo($s, $s['fornitore'], $ft, 30000, 'contanti', $s['cassa']->conto_contabile_id))
        ->assertRedirect()->assertSessionHasErrors(['contanti_motivo']);
    expect(ccmPagamenti($s))->toBe(0);
});

it('il motivo di due caratteri non basta: l\'errore sta sul campo del motivo', function () {
    [$s, $ft, $f] = ccmCaso($this);

    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'contanti', $s['cassa']->conto_contabile_id, ['motivo_contanti' => 'ok']))
        ->assertRedirect()->assertSessionHasErrors(['motivo_contanti']);
    expect(ccmPagamenti($s))->toBe(0);
});

it('«Bonifico» dalla cassa dei contanti è un pagamento in contanti: chiede il motivo, e la finestra sa che è la cassa', function () {
    [$s, $ft, $f] = ccmCaso($this);
    $contanti = ccmCassaContanti($s);

    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'bonifico', $contanti['conto']))->assertRedirect()->assertSessionHasErrors(['contanti_motivo']);
    $dati = json_decode(session('errors')->getBag('default')->first('contanti_motivo_data'), true);
    expect($dati['dalla_cassa'])->toBeTrue()->and(ccmPagamenti($s))->toBe(0);

    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'bonifico', $contanti['conto'], ['motivo_contanti' => 'Pagato dalla cassa del portiere']))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(PagamentoFornitore::where('condominio_id', $s['c']->id)->sole()->note_override)->toBe('Pagamento in contanti: Pagato dalla cassa del portiere');
});

it('€ 6.000,00 con «Bonifico» dalla cassa dei contanti: vietato come in contanti, anche con il motivo', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-11-10');
    $ft = vrmFattura($this, $s, $s['fornitore'], '13', [[$s['pulizie']->id, 6000.00, 0]], '2026-11-10')->fresh();
    $contanti = ccmCassaContanti($s);

    ccmRegistra($this, $s, ccmCorpo($s, $s['fornitore'], $ft, 600000, 'bonifico', $contanti['conto'], ['motivo_contanti' => 'Il fornitore vuole i contanti']))
        ->assertRedirect()->assertSessionHasErrors(['illegal_cash' => 'Pagamento in contanti di € 6.000,00 non consentito: è pari o superiore al limite di € 5.000,00 (D.Lgs. 231/2007 antiriciclaggio).']);
    expect(ccmPagamenti($s))->toBe(0);
});

it('€ 5.000,00 in contanti con il motivo: resta vietato', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-11-10');
    $ft = vrmFattura($this, $s, $s['fornitore'], '14', [[$s['pulizie']->id, 5000.00, 0]], '2026-11-10')->fresh();

    ccmRegistra($this, $s, ccmCorpo($s, $s['fornitore'], $ft, 500000, 'contanti', $s['cassa']->conto_contabile_id, ['motivo_contanti' => 'Il fornitore vuole i contanti']))
        ->assertRedirect()->assertSessionHasErrors(['illegal_cash']);
    expect(ccmPagamenti($s))->toBe(0);
});

it('il bonifico dalla banca non chiede niente', function () {
    [$s, $ft, $f] = ccmCaso($this);

    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'bonifico', $s['cassa']->conto_contabile_id))->assertRedirect()->assertSessionHasNoErrors();
    expect(PagamentoFornitore::where('condominio_id', $s['c']->id)->sole()->note_override)->toBeNull();
});

it('il motivo dello scoperto e quello dei contanti restano tutti e due', function () {
    [$s, $ft, $f] = ccmCaso($this);

    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'contanti', $s['cassa']->conto_contabile_id,
        ['nota_override' => 'Il conto va in rosso fino al versamento delle rate', 'motivo_contanti' => 'Riparazione urgente di sabato']))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(PagamentoFornitore::where('condominio_id', $s['c']->id)->sole()->note_override)
        ->toBe("Il conto va in rosso fino al versamento delle rate\nPagamento in contanti: Riparazione urgente di sabato");
});

/** Il corpo della pagina di modifica, dalle prop che la pagina riceve. */
function ccmCorpoModifica($test, array $s, PagamentoFornitore $p, array $cambi = []): array
{
    $props = $test->actingAs($test->user)->get(route('admin.gestionale.pagamenti-fornitori.edit', [$s['c'], $p]))->assertOk()->viewData('page')['props'];
    $q = $props['pagamento'];

    return array_merge([
        'esercizio_id' => $props['esercizio']['id'], 'conto_corrente_id' => $q['conto_corrente']['id'], 'data_pagamento' => substr((string) $q['data_pagamento'], 0, 10),
        'metodo_pagamento' => $q['metodo_pagamento'], 'iban_beneficiario' => '', 'importo_commissioni_cents' => $q['importo_commissione'],
        'importo_lordo_cents' => $q['importo_lordo'], 'importo_ritenuta_cents' => $q['importo_ritenuta'], 'importo_netto_cents' => $q['importo_netto'],
        'bonifico_parlante' => (bool) $q['bonifico_parlante'], 'tipo_detrazione' => null, 'allow_overdraft' => true, 'allow_overpayment' => false,
        'iban_confermato_manualmente' => false, 'conferma_duplicato_verificato' => false, 'note_override' => $q['note_override'] ?? null,
    ], $cambi);
}

function ccmModifica($test, array $s, PagamentoFornitore $p, array $corpo)
{
    return $test->actingAs($test->user)->put(route('admin.gestionale.pagamenti-fornitori.update', [$s['c'], $p]), $corpo);
}

it('in modifica, il bonifico portato a «Contanti» chiede il motivo; con il motivo passa e il motivo resta scritto', function () {
    [$s, $ft, $f] = ccmCaso($this);
    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'bonifico', $s['cassa']->conto_contabile_id))->assertSessionHasNoErrors();
    $p = PagamentoFornitore::where('condominio_id', $s['c']->id)->sole();

    ccmModifica($this, $s, $p, ccmCorpoModifica($this, $s, $p, ['metodo_pagamento' => 'contanti']))->assertRedirect()->assertSessionHasErrors(['contanti_motivo']);
    expect($p->fresh()->metodo_pagamento->value)->toBe('bonifico');

    ccmModifica($this, $s, $p, ccmCorpoModifica($this, $s, $p, ['metodo_pagamento' => 'contanti', 'motivo_contanti' => 'Riparazione urgente di sabato']))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($p->fresh()->metodo_pagamento->value)->toBe('contanti')
        ->and($p->fresh()->note_override)->toBe('Pagamento in contanti: Riparazione urgente di sabato');
});

it('in modifica, il bonifico spostato sulla cassa dei contanti chiede il motivo', function () {
    [$s, $ft, $f] = ccmCaso($this);
    $contanti = ccmCassaContanti($s);
    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'bonifico', $s['cassa']->conto_contabile_id))->assertSessionHasNoErrors();
    $p = PagamentoFornitore::where('condominio_id', $s['c']->id)->sole();

    ccmModifica($this, $s, $p, ccmCorpoModifica($this, $s, $p, ['conto_corrente_id' => $contanti['conto']]))->assertRedirect()->assertSessionHasErrors(['contanti_motivo']);
    expect((int) $p->fresh()->conto_corrente_id)->toBe((int) $s['cassa']->conto_contabile_id);
});

it('in modifica, un pagamento già in contanti si corregge senza chiedere di nuovo il motivo, e il motivo scritto resta', function () {
    [$s, $ft, $f] = ccmCaso($this);
    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'contanti', $s['cassa']->conto_contabile_id, ['motivo_contanti' => 'Riparazione urgente di sabato']))
        ->assertSessionHasNoErrors();
    $p = PagamentoFornitore::where('condominio_id', $s['c']->id)->sole();

    ccmModifica($this, $s, $p, ccmCorpoModifica($this, $s, $p, ['riferimento_bancario' => 'Ricevuta 44']))->assertRedirect()->assertSessionHasNoErrors();
    expect($p->fresh()->riferimento_bancario)->toBe('Ricevuta 44')
        ->and($p->fresh()->note_override)->toBe('Pagamento in contanti: Riparazione urgente di sabato');
});

it('in modifica, un pagamento che resta in contanti non perde il motivo quando le note si svuotano o si riscrivono', function (?string $note, string $atteso) {
    [$s, $ft, $f] = ccmCaso($this);
    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'contanti', $s['cassa']->conto_contabile_id, ['motivo_contanti' => 'Riparazione urgente di sabato']))
        ->assertSessionHasNoErrors();
    $p = PagamentoFornitore::where('condominio_id', $s['c']->id)->sole();

    ccmModifica($this, $s, $p, ccmCorpoModifica($this, $s, $p, ['note_override' => $note]))->assertRedirect()->assertSessionHasNoErrors();
    expect($p->fresh()->note_override)->toBe($atteso);
})->with([
    'la casella svuotata' => ['', 'Pagamento in contanti: Riparazione urgente di sabato'],
    'la casella riscritta senza la riga del motivo' => ['Ricevuta consegnata in portineria', "Ricevuta consegnata in portineria\nPagamento in contanti: Riparazione urgente di sabato"],
]);

it('in modifica, un pagamento portato dai contanti al bonifico non tiene il motivo dei contanti che l\'amministratore toglie', function () {
    [$s, $ft, $f] = ccmCaso($this);
    ccmRegistra($this, $s, ccmCorpo($s, $f, $ft, 28800, 'contanti', $s['cassa']->conto_contabile_id, ['motivo_contanti' => 'Riparazione urgente di sabato']))
        ->assertSessionHasNoErrors();
    $p = PagamentoFornitore::where('condominio_id', $s['c']->id)->sole();

    ccmModifica($this, $s, $p, ccmCorpoModifica($this, $s, $p, ['metodo_pagamento' => 'bonifico', 'note_override' => 'Rifatto con bonifico']))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($p->fresh()->note_override)->toBe('Rifatto con bonifico');
});
