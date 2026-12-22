<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * Il prospetto «chiusura e apertura» per la stampa: il ruolo e l'unità di ogni condòmino, i fornitori con un saldo aperto uno per uno, e il foglio da solo.
 * Ciò che leggono la scheda «Controlli» e la pagina «Approva» non cambia: la forma di prima c'è tutta.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Le stampe che il clic conserva vanno in un disco finto, non nell'archivio vero.
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->user = be52Utente();
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('le righe dei condòmini hanno l\'unità e il ruolo, e le chiavi di prima ci sono ancora tutte', function () {
    $s = chiCaso($this);
    $p = ProspettoChiusuraApertura::per($s['e26']->fresh());
    $righe = collect($p['condomini']['righe'])->keyBy('anagrafica_id');

    expect(array_keys($p))->toBe(['da', 'a', 'portato', 'da_guardare', 'voci', 'condomini', 'fornitori'])
        // Coda 1116: chi deve e chi è a credito, dopo le chiavi di prima.
        ->and(array_keys($p['condomini']))->toBe(['totale', 'non_tornano', 'frase', 'righe', 'chi_deve', 'a_credito'])
        ->and($righe[$s['persone']['bianchi']->id])->toMatchArray(['immobile_id' => $s['immobili']['1']->id, 'ruolo' => 'proprietario', 'unita' => 'Int. 1', 'nome' => 'Bianchi'])
        ->and($righe[$s['persone']['rossi']->id])->toMatchArray(['immobile_id' => $s['immobili']['2']->id, 'ruolo' => 'proprietario'])
        ->and($righe[$s['persone']['rossi']->id])->toHaveKeys(['anagrafica_id', 'nome', 'unita', 'immobile_id', 'ruolo', 'approvato', 'portato', 'oggi', 'torna', 'causa']);
});

it('un inquilino sull\'unità ha il suo ruolo, accanto al proprietario della stessa unità', function () {
    $s = chiRataDellInquilino($this);
    $p = ProspettoChiusuraApertura::per($s['e26']->fresh());
    $per = collect($p['condomini']['righe'])->keyBy('anagrafica_id');

    expect($per[$s['persone']['verdi']->id]['ruolo'])->toBe('inquilino')->and($per[$s['persone']['galli']->id]['ruolo'])->toBe('proprietario')
        ->and($per[$s['persone']['verdi']->id]['immobile_id'])->toBe($per[$s['persone']['galli']->id]['immobile_id']);
});

it('i fornitori: uno per fornitore, con le fatture aperte e le due cifre, lette con le due strade del giornale', function () {
    $s = chiCaso($this, ['prima_di_terminare' => function ($s) {
        bstSpesa($s, $s['e'], 8420, '2026-12-28', ['2026-12-28', '2026-12-28']);
        bstSpesa($s, $s['e'], 1500, '2026-11-10', ['2026-11-10', '2026-11-10']);
    }]);
    // Una fattura datata 2026 e scritta nel 2027: non c'è nel 2026, c'è per data.
    bstSpesa($s, $s['e27'], 3000, '2026-12-30', ['2026-12-01', '2026-12-31']);
    $p = ProspettoChiusuraApertura::per($s['e26']->fresh());

    expect($p['fornitori'])->toBe([['fornitore' => 'Pulizie Srl', 'fatture' => 2, 'prima' => 9920, 'dopo' => 12920]]);
});

/** Una nota di credito dello stesso fornitore, aperta: il residuo è positivo come quello di una fattura, e si toglie. */
function spNotaDiCredito(array $s, \App\Models\Esercizio $e, int $importo, string $giorno): void
{
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'esercizio_id' => $e->id, 'data_registrazione' => $giorno,
        'data_competenza' => $giorno, 'numero_protocollo' => 'SPN-' . $importo, 'causale' => 'nota di credito', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['debiti'], 'voce_spesa_id' => null, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['costi'], 'voce_spesa_id' => $s['voce']->id, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $f = DB::table('fatture_passive')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'fornitore_id' => $s['giornale']['fornitore'], 'tipo_documento' => 'nota_credito',
        'numero_documento' => 'SPN-' . $importo, 'data_documento' => $giorno, 'data_scadenza' => $giorno, 'importo_imponibile' => -$importo, 'importo_iva' => 0, 'totale_documento' => -$importo,
        'netto_a_pagare' => -$importo, 'stato_approvazione' => 'approvata', 'competenza_dal' => $giorno, 'competenza_al' => $giorno, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $f, 'scrittura_contabile_id' => $sc, 'importo_allocato' => -$importo, 'tipo' => 'competenza', 'created_at' => now(), 'updated_at' => now()]);
}

it('i fornitori: una nota di credito aperta si toglie da ciò che si deve, non si somma', function () {
    $s = chiCaso($this, ['prima_di_terminare' => function ($s) {
        bstSpesa($s, $s['e'], 100000, '2026-12-10', ['2026-12-10', '2026-12-10']);
        spNotaDiCredito($s, $s['e'], 20000, '2026-12-20');
    }]);
    $p = ProspettoChiusuraApertura::per($s['e26']->fresh());

    // € 1.000,00 di fattura meno € 200,00 di nota: € 800,00, non € 1.200,00.
    expect($p['fornitori'])->toBe([['fornitore' => 'Pulizie Srl', 'fatture' => 2, 'prima' => 80000, 'dopo' => 80000]]);
});

it('senza fatture aperte i fornitori sono una lista vuota', function () {
    $s = chiCaso($this);

    expect(ProspettoChiusuraApertura::per($s['e26']->fresh())['fornitori'])->toBe([]);
});

it('il foglio da solo senza una versione approvata dice che i condòmini si confrontano dopo l\'approvazione', function () {
    $s = chiCaso($this, ['versione' => false]);
    $p = ProspettoChiusuraApertura::per($s['e26']->fresh());
    $r = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.prospetto.stampa', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]));

    expect($p['condomini'])->toBeNull();
    $r->assertOk();
    expect(substr($r->getContent(), 0, 5))->toBe('%PDF-');
    // La frase è nella vista: la si legge dal parziale, con la stessa forma di dati.
    $html = view('pdf.gestionale._prospetto_chiusura_apertura', ['prospetto' => $p])->render();
    expect($html)->toContain("I condòmini si confrontano dopo l'approvazione del rendiconto 2026.");
});

it('il parziale mette i condòmini in ordine di unità, con «non torna» e la causa sotto chi non torna, e i totali per chi deve e chi è a credito', function () {
    $riga = fn (int $id, string $nome, string $unita, int $immobile, string $ruolo, int $approvato, int $oggi, ?string $causa = null) => ['anagrafica_id' => $id, 'nome' => $nome, 'unita' => $unita,
        'immobile_id' => $immobile, 'ruolo' => $ruolo, 'approvato' => $approvato, 'portato' => $approvato, 'oggi' => $oggi, 'torna' => $causa === null, 'causa' => $causa];
    $p = ['da' => ['id' => 1, 'nome' => 'Esercizio 2026', 'anno' => '2026', 'al' => '2026-12-31'], 'a' => ['id' => 2, 'nome' => 'Esercizio 2027', 'anno' => '2027', 'dal' => '2027-01-01'], 'portato' => true,
        'da_guardare' => 1, 'voci' => [['chiave' => 'banca_cassa', 'etichetta' => 'Banca e cassa', 'prima' => 1843025, 'dopo' => 1842575, 'differenza' => -450, 'torna' => false,
            'frase' => '1 registrazione datata 31/12/2026 e scritta nel 2027.', 'href' => null, 'cassetto' => null]],
        'condomini' => ['totale' => 3, 'non_tornano' => 1, 'frase' => null, 'righe' => [
            $riga(3, 'Verdi', 'Int. 2', 20, 'proprietario', -5000, -5000),
            $riga(2, 'Rossi', 'Int. 1', 10, 'proprietario', 12000, 13500, 'Oggi € 15,00 in più: una fattura registrata dopo la versione.'),
            $riga(1, 'Galli', 'Int. 1', 10, 'inquilino', 8000, 8000),
        ]], 'fornitori' => [['fornitore' => 'Enel Energia', 'fatture' => 2, 'prima' => 38600, 'dopo' => 38600]]];
    $html = preg_replace('/\s+/', ' ', strip_tags(str_replace(['</td>', '</th>'], ' ', view('pdf.gestionale._prospetto_chiusura_apertura', ['prospetto' => $p])->render())));

    expect($html)->toContain('Banca e cassa non torna € 18.430,25 € 18.425,75 − € 4,50')
        // In ordine di unità: Int. 1 (proprietario prima dell'inquilino), poi Int. 2.
        ->and(strpos($html, 'Rossi'))->toBeLessThan(strpos($html, 'Galli'))->and(strpos($html, 'Galli'))->toBeLessThan(strpos($html, 'Verdi'))
        ->and($html)->toContain('Rossi non torna proprietario € 120,00 € 120,00 € 135,00')->toContain('Oggi € 15,00 in più')
        ->and($html)->toContain('Chi deve (2 persone) € 200,00 € 200,00 € 215,00')->toContain('Chi è a credito (1 persona) − € 50,00')->toContain('Netto € 150,00 € 150,00 € 165,00')
        ->and($html)->toContain('3 condòmini: 2 tornano, 1 no.')->toContain('Enel Energia 2 € 386,00 € 386,00');
});
