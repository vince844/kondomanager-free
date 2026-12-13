<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scenario delle prove della stagione nel consuntivo (1.13.0-beta.3, Coda 984): un condominio con la sua prima ordinaria e un riscaldamento a cavallo di due
 * esercizi, il piano della stagione generato nell'esercizio in cui comincia, e le funzioni per scrivere spese, rate e passaggi.
 *
 * NON contiene nessun it() o test — solo funzioni di supporto.
 *
 * Il caso di base: riscaldamento dal 15/10/2026 al 15/04/2027, esercizi 2026 e 2027 (anni solari), Rossi (A) e Bianchi (B) a 500 millesimi, una voce
 * «Gasolio» da € 6.000,00 con un piano del 2026 di sei rate da € 1.000,00 (15/10, 15/11, 15/12, 15/01, 15/02, 15/03): € 3.000,00 a testa.
 */

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Tabella;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';

/**
 * @param array{stagione?: array{0:string,1:string}, esercizi?: list<array{0:string,1:string,2:string}>, unita?: list<array{0:string,1:string,2:int|float}>,
 *     rate?: int, prima_scadenza?: string, giorno?: int, preventivo?: int, ripartizione?: string, riusata?: bool, oggi?: string} $o
 *     esercizi: [nome, dal, al]; unita: [interno, persona, millesimi]
 */
function bstCaso($test, array $o = []): array
{
    static $seq = 0;
    $seq++;
    [$dal, $al] = $o['stagione'] ?? ['2026-10-15', '2027-04-15'];
    $test->travelTo($o['oggi'] ?? '2026-10-10 10:00:00');
    $c = Condominio::factory()->create();
    $es = [];
    foreach ($o['esercizi'] ?? [['2026', '2026-01-01', '2026-12-31'], ['2027', '2027-01-01', '2027-12-31']] as $i => [$nome, $da, $a]) {
        $es[$nome] = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio '.$nome, 'data_inizio' => $da, 'data_fine' => $a, 'stato' => $i === 0 ? 'aperto' : 'aperto']);
    }
    $primo = reset($es);
    // La prima ordinaria, quella che resta annuale (`StagioneDelPiano::primaOrdinaria`), e il riscaldamento, la stagione.
    $ordinaria = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Gestione ordinaria', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $g = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Riscaldamento', 'tipo' => 'ordinaria', 'data_inizio' => $dal, 'data_fine' => $al]);
    foreach ($es as $e) {
        legaAEsercizio($e, $ordinaria->id);
        if ($e->data_inizio->toDateString() <= $al && $e->data_fine->toDateString() >= $dal) {
            legaAEsercizio($e, $g->id);
            DB::table('esercizio_gestione')->where('esercizio_id', $e->id)->where('gestione_id', $g->id)
                ->update(['data_inizio' => max($dal, $e->data_inizio->toDateString()), 'data_fine' => min($al, $e->data_fine->toDateString())]);
        }
    }
    $pc = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'PC Riscaldamento']);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Gasolio', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => $o['preventivo'] ?? 600000]);
    $tabella = Tabella::create(['condominio_id' => $c->id, 'nome' => 'Riscaldamento', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => $o['ripartizione'] ?? 'proprietario', 'percentuale' => 100,
        'created_at' => now(), 'updated_at' => now()]);

    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $giornale = [
        'costi' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $c->id, 'codice' => '60.10', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => now(), 'updated_at' => now()]),
        'debiti' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $c->id, 'codice' => '40.10', 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo',
            'ruolo' => 'debiti_fornitori', 'categoria' => 'debiti', 'created_at' => now(), 'updated_at' => now()]),
        'fornitore' => DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Gasolio Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(), 'perc_imponibile_ritenuta' => 100,
            'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]),
    ];

    $persone = [];
    $immobili = [];
    $righe = [];
    foreach ($o['unita'] ?? [['A', 'rossi', 500], ['B', 'bianchi', 500]] as [$nome, $chi, $millesimi]) {
        $immobili[$nome] = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "BST-{$seq}-{$nome}", 'nome' => "Interno {$nome}", 'interno' => $nome]);
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $immobili[$nome]->id, 'valore' => (float) $millesimi, 'created_at' => now(), 'updated_at' => now()]);
        $persone[$chi] ??= bstPersona($c, $chi, $seq);
        $righe[$chi] = DB::table('anagrafica_immobile')->insertGetId(['anagrafica_id' => $persone[$chi]->id, 'immobile_id' => $immobili[$nome]->id, 'tipologia' => 'proprietario', 'quota' => 100,
            'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    $piano = PianoRate::create([
        'gestione_id' => $g->id, 'condominio_id' => $c->id, 'esercizio_id' => $primo->id, 'nome' => 'Riscaldamento', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => $o['rate'] ?? 6, 'giorno_scadenza' => $o['giorno'] ?? 15, 'data_prima_scadenza' => $o['prima_scadenza'] ?? $dal, 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false,
    ]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $primo);

    return ['c' => $c, 'es' => $es, 'e' => $primo, 'e26' => $es['2026'] ?? $primo, 'e27' => $es['2027'] ?? null, 'ordinaria' => $ordinaria, 'g' => $g, 'voce' => $voce, 'tabella' => $tabella,
        'immobili' => $immobili, 'persone' => $persone, 'righe' => $righe, 'piano' => $piano, 'cassa' => $cassa, 'giornale' => $giornale, 'ctm' => $ctm, 'seq' => $seq];
}

function bstPersona(Condominio $c, string $chi, int $seq): Anagrafica
{
    return tap(Anagrafica::forceCreate(['nome' => ucfirst($chi), 'email' => "bst-{$chi}{$seq}@test.it", 'indirizzo' => 'Via Roma 1',
        'codice_fiscale' => strtoupper(str_pad($chi, 6, 'X')).str_pad((string) $seq, 10, '0', STR_PAD_LEFT)]), fn ($a) => $a->condomini()->syncWithoutDetaching([$c->id]));
}

/** Una spesa del riscaldamento sul giornale dell'esercizio: DARE costi con la voce, AVERE i debiti. Con `$competenza` anche la fattura con il suo periodo. */
function bstSpesa(array $s, Esercizio $e, int $importo, string $giorno, ?array $competenza = null, ?Conto $voce = null): void
{
    static $n = 0;
    $n++;
    $voce ??= $s['voce'];
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'esercizio_id' => $e->id, 'data_registrazione' => $giorno,
        'data_competenza' => $giorno, 'numero_protocollo' => 'BST-'.$n, 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['costi'], 'voce_spesa_id' => $voce->id, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['debiti'], 'voce_spesa_id' => null, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
    ]);
    if ($competenza !== null) {
        $f = DB::table('fatture_passive')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'fornitore_id' => $s['giornale']['fornitore'], 'tipo_documento' => 'fattura',
            'numero_documento' => 'BST-'.$n, 'data_documento' => $giorno, 'data_scadenza' => $giorno, 'importo_imponibile' => $importo, 'importo_iva' => 0, 'totale_documento' => $importo,
            'netto_a_pagare' => $importo, 'stato_approvazione' => 'approvata', 'competenza_dal' => $competenza[0], 'competenza_al' => $competenza[1], 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $f, 'scrittura_contabile_id' => $sc, 'importo_allocato' => $importo, 'tipo' => 'competenza', 'created_at' => now(), 'updated_at' => now()]);
    }
}

/** I due termini di una persona: [conguaglio, a, quote] sulla riga della gestione, sommati sulle sue unità. */
function bstRiga(array $letto, array $s, string $chi, ?int $gestioneId = null): array
{
    $tot = ['conguaglio' => 0, 'a' => 0, 'quote' => 0, 'saldo' => 0, 'coppie' => 0, 'personali' => 0, 'posizione' => 0];
    foreach ($letto['persone'][$gestioneId ?? $s['g']->id][$s['persone'][$chi]->id] ?? [] as $r) {
        $tot['conguaglio'] += (int) $r['conguaglio'];
        $tot['a'] += (int) $r['a'];
        $tot['quote'] += (int) ($r['b']['quote'] ?? 0);
        $tot['coppie'] += (int) ($r['b']['coppie'] ?? 0);
        $tot['saldo'] += (int) $r['saldo'];
        $tot['personali'] += (int) ($r['personali']['non_chieste'] ?? 0);
        $tot['posizione'] += (int) $r['posizione'];
    }

    return $tot;
}

/** Emette le rate del piano e le fa pagare per intero a chi dice la lista (persona => quante rate), alla data di ogni scadenza. */
function bstEmettiEIncassa($test, array $s, array $numeri, array $paganti = []): void
{
    lcdEmetti($test, $s, $numeri, now()->toDateString());
    foreach ($paganti as $chi => $quante) {
        foreach (array_slice($numeri, 0, $quante) as $n) {
            lcdIncassa($test, $s, $chi, [lcdQuota($s, $chi, $n) => (int) DB::table('rate_quote')->where('id', lcdQuota($s, $chi, $n))->value('importo')], now()->toDateString());
        }
    }
}

/** La vendita da Rossi (interno A) a una persona nuova, registrata dalla rotta del passaggio; la persona entra in `$s['persone']` (per riferimento non serve: si rilegge). */
function bstVendita($test, array &$s, string $chi, string $decorrenza): void
{
    $s['persone'][$chi] ??= bstPersona($s['c'], $chi, $s['seq']);
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['A']]), [
        'tipo' => 'vendita', 'riga_uscente_id' => $s['righe']['rossi'], 'anagrafica_entrante_id' => $s['persone'][$chi]->id, 'decorrenza' => $decorrenza,
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => $decorrenza,
        'estremi_titolo' => 'atto notaio Bruni, rep. 7', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto, il pannello pure',
    ])->assertSessionHasNoErrors()->assertRedirect();
}

/** Una spesa personale di un'unità (riga di fattura con l'immobile, senza voce comune), scritta nell'esercizio e al giorno dati, sulla gestione del caso. */
function bstSpesaPersonale(array $s, Esercizio $e, int $importo, string $giorno, string $unita = 'A'): int
{
    static $n = 0;
    $n++;
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'esercizio_id' => $e->id, 'data_registrazione' => $giorno,
        'data_competenza' => $giorno, 'numero_protocollo' => 'BSP-'.$n, 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata',
        'created_at' => now(), 'updated_at' => now()]);
    // Come la scrive la fattura: un credito verso l'unità, senza la persona.
    $crediti = DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->where('ruolo', 'crediti_condomini')->whereNull('deleted_at')->value('id');
    foreach ([[$crediti ?? $s['giornale']['costi'], 'dare', $crediti === null ? null : $s['immobili'][$unita]->id], [$s['giornale']['debiti'], 'avere', null]] as [$conto, $tipo, $immobile]) {
        DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $conto, 'immobile_id' => $immobile, 'voce_spesa_id' => null, 'tipo_riga' => $tipo, 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()]);
    }
    $f = DB::table('fatture_passive')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'fornitore_id' => $s['giornale']['fornitore'], 'tipo_documento' => 'fattura',
        'numero_documento' => 'BSP-'.$n, 'data_documento' => $giorno, 'data_scadenza' => $giorno, 'importo_imponibile' => $importo, 'importo_iva' => 0, 'totale_documento' => $importo,
        'netto_a_pagare' => $importo, 'stato_approvazione' => 'approvata', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_fattura')->insert(['fattura_passiva_id' => $f, 'conto_id' => null, 'immobile_id' => $s['immobili'][$unita]->id, 'descrizione' => 'Serratura',
        'importo_imponibile' => $importo, 'aliquota_iva' => 0, 'importo_iva' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $f, 'scrittura_contabile_id' => $sc, 'importo_allocato' => $importo, 'tipo' => 'competenza', 'created_at' => now(), 'updated_at' => now()]);

    return $f;
}
