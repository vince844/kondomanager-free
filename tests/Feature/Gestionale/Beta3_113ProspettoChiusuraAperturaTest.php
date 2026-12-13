<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Il prospetto «chiusura e apertura» (decisioni 1304 e 1314, Coda 1046). Il caso di base della chiusura: Bianchi e Rossi con € 100,00 di conguaglio ciascuno,
 * una spesa di € 2.600,00 sul fornitore nel 2026.
 */

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

function pcaVoce(array $p, string $chiave): array
{
    return collect($p['voci'])->firstWhere('chiave', $chiave);
}

function pcaRiga(array $p, string $chi, array $s): array
{
    return collect($p['condomini']['righe'])->firstWhere('anagrafica_id', (int) $s['persone'][$chi]->id);
}

it('tutto torna, prima e dopo il clic: i quattro numeri a due strade e i condòmini con le loro tre cifre', function () {
    $s = chiCaso($this);

    $prima = ProspettoChiusuraApertura::per($s['e26']->fresh());
    expect($prima['da'])->toMatchArray(['anno' => '2026', 'al' => '2026-12-31'])->and($prima['a'])->toMatchArray(['anno' => '2027', 'dal' => '2027-01-01'])
        ->and($prima['portato'])->toBeFalse()->and($prima['da_guardare'])->toBe(0)
        ->and(pcaVoce($prima, 'fornitori'))->toMatchArray(['prima' => 260000, 'dopo' => 260000, 'differenza' => 0, 'torna' => true, 'frase' => null])
        ->and(pcaVoce($prima, 'banca_cassa')['torna'])->toBeTrue()->and(pcaVoce($prima, 'fondi')['prima'])->toBe(0)
        ->and($prima['condomini'])->toMatchArray(['totale' => 2, 'non_tornano' => 0])
        ->and(pcaRiga($prima, 'bianchi', $s))->toMatchArray(['approvato' => 10000, 'portato' => 10000, 'oggi' => 10000, 'torna' => true, 'causa' => null])
        ->and(pcaVoce($prima, 'condomini_debito'))->toMatchArray(['prima' => 20000, 'dopo' => 20000, 'torna' => true])
        ->and(pcaVoce($prima, 'condomini_credito'))->toMatchArray(['prima' => 0, 'dopo' => 0])
        ->and(pcaVoce($prima, 'condomini_netto'))->toMatchArray(['prima' => 20000, 'dopo' => 20000]);

    chiApprova($this, $s, ['rate_non_pagate' => \App\Models\Gestionale\ChiusuraEsercizio::RESTANO]);
    $dopo = ProspettoChiusuraApertura::per($s['e26']->fresh());

    expect($dopo['portato'])->toBeTrue()->and($dopo['da_guardare'])->toBe(0)->and($dopo['condomini']['non_tornano'])->toBe(0)
        ->and(pcaRiga($dopo, 'rossi', $s))->toMatchArray(['approvato' => 10000, 'portato' => 10000, 'torna' => true]);
});

it('una fattura datata 2026 e scritta nel 2027: i fornitori non tornano, e il prospetto dice quale fattura e dove sta', function () {
    $s = chiCaso($this);
    bstSpesa($s, $s['e27'], 8420, '2026-12-30', ['2026-12-01', '2026-12-31']);

    $p = ProspettoChiusuraApertura::per($s['e26']->fresh());
    $fornitori = pcaVoce($p, 'fornitori');

    expect($fornitori)->toMatchArray(['prima' => 260000, 'dopo' => 268420, 'differenza' => 8420, 'torna' => false])
        ->and($fornitori['frase'])->toContain('La fattura Pulizie Srl n. BST-')->toContain('di € 84,20 è datata il 30/12/2026 ed è registrata nel 2027.')
        ->and($fornitori['href'])->toContain('/fatture/')
        ->and($p['da_guardare'])->toBe(1)->and(pcaVoce($p, 'banca_cassa')['torna'])->toBeTrue();
});

it('una registrazione scritta nel 2026 con la data del 2027 sta nel verso opposto: sul 31/12 e non sul 01/01', function () {
    $s = chiCaso($this);
    bstSpesa($s, $s['e26'], 5000, '2027-01-03');

    $fornitori = pcaVoce(ProspettoChiusuraApertura::per($s['e26']->fresh()), 'fornitori');

    expect($fornitori)->toMatchArray(['prima' => 265000, 'dopo' => 260000, 'differenza' => -5000, 'torna' => false])
        ->and($fornitori['frase'])->toContain('è datata il 03/01/2027 ed è registrata nel 2026.')
        // Senza una fattura il collegamento è il controllo delle registrazioni oltre il confine.
        ->and($fornitori['href'])->toContain('/rendiconto/controlli');
});

it('un incasso del 2027 dopo il voto non sposta niente: banca e fornitori tornano, e il conguaglio approvato resta quello', function () {
    $s = chiCaso($this);
    $this->travelTo('2027-03-10 10:00:00');
    lcdIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', 4) => 5000], '2027-03-10');

    $p = ProspettoChiusuraApertura::per($s['e26']->fresh());

    expect($p['da_guardare'])->toBe(0)->and(pcaVoce($p, 'banca_cassa')['torna'])->toBeTrue()->and($p['condomini']['non_tornano'])->toBe(0);
});

it('il conguaglio approvato contro oggi: una spesa registrata dopo la versione cambia il conto di oggi, e nel 2027 passa la cifra approvata', function () {
    $s = chiCaso($this);
    bstSpesa($s, $s['e26'], 40000, '2026-12-20');

    $prima = ProspettoChiusuraApertura::per($s['e26']->fresh());
    $bianchi = pcaRiga($prima, 'bianchi', $s);

    expect($prima['condomini']['non_tornano'])->toBe(2)->and($bianchi['approvato'])->toBe(10000)->and($bianchi['portato'])->toBe(10000)->and($bianchi['oggi'])->toBe(30000)
        ->and($bianchi['torna'])->toBeFalse()
        ->and($bianchi['causa'])->toBe('Nel 2027 passa la cifra approvata. I € 200,00 in più di oggi restano nel 2026: sono registrazioni fatte dopo la versione approvata.')
        // Le righe che non tornano stanno per prime; i totali dei condòmini sono sull'approvata e sulla portata, mai sull'«oggi».
        ->and($prima['condomini']['righe'][0]['torna'])->toBeFalse()
        ->and(pcaVoce($prima, 'condomini_netto'))->toMatchArray(['prima' => 20000, 'dopo' => 20000, 'torna' => true])
        ->and($prima['da_guardare'])->toBe(1);

    // Dopo il clic: la portata è ciò che il riporto ha scritto, e la causa è la stessa.
    chiApprova($this, $s, ['rate_non_pagate' => \App\Models\Gestionale\ChiusuraEsercizio::RESTANO]);
    $dopo = ProspettoChiusuraApertura::per($s['e26']->fresh());

    expect($dopo['portato'])->toBeTrue()->and(pcaRiga($dopo, 'bianchi', $s)['portato'])->toBe(10000)->and(pcaRiga($dopo, 'bianchi', $s)['oggi'])->toBe(30000);
});

it('un saldo del riporto cambiato a mano dopo il clic non torna con la cifra approvata', function () {
    $s = chiCaso($this);
    chiApprova($this, $s, ['rate_non_pagate' => \App\Models\Gestionale\ChiusuraEsercizio::RESTANO]);
    DB::table('saldi')->whereNotNull('chiusura_id')->where('anagrafica_id', $s['persone']['rossi']->id)->update(['saldo_iniziale' => 7000]);

    $p = ProspettoChiusuraApertura::per($s['e26']->fresh());
    $rossi = pcaRiga($p, 'rossi', $s);

    expect($rossi)->toMatchArray(['approvato' => 10000, 'portato' => 7000, 'torna' => false])
        ->and($rossi['causa'])->toContain('c\'è una cifra diversa da quella approvata')
        ->and(pcaVoce($p, 'condomini_netto'))->toMatchArray(['prima' => 20000, 'dopo' => 17000, 'differenza' => -3000, 'torna' => false]);
});

it('senza un esercizio dopo non c\'è il prospetto', function () {
    $s = chiCaso($this);

    expect(ProspettoChiusuraApertura::per($s['e27']->fresh()))->toBeNull();
});

it('la scheda «Controlli» porta il prospetto differito finché l\'esercizio è terminato e il nuovo c\'è; con l\'esercizio in corso non c\'è', function () {
    $s = chiCaso($this);
    $vai = fn ($e) => $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.controlli', [$s['c'], $e]));

    $vai($s['e26'])->assertOk()->assertInertia(fn ($page) => $page->where('con_il_prospetto', true)->missing('prospetto'));
    // La richiesta differita porta la forma del docblock.
    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.controlli', [$s['c'], $s['e26']]), ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'gestionale/movimenti/rendiconto/Controlli',
        'X-Inertia-Partial-Data' => 'prospetto', 'X-Inertia-Version' => \Inertia\Inertia::getVersion()])->assertOk()
        ->assertJsonPath('props.prospetto.da.anno', '2026')->assertJsonPath('props.prospetto.a.anno', '2027')->assertJsonPath('props.prospetto.voci.0.chiave', 'banca_cassa');
    $vai($s['e27'])->assertOk()->assertInertia(fn ($page) => $page->where('con_il_prospetto', false)->where('prospetto', null));
});
