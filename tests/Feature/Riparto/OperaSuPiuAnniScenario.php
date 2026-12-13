<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scenario dell'opera su più esercizi: Via Roma con la «Facciata», € 40.000,00 di fatture nel 2026 e € 25.000,00 nel 2027, e un piano da € 60.000,00.
 * Lo usano `ConsuntivoPerPersonaOperaTest` (il caso, a mano, è lì in testa) e le prove della 1.13.0-beta.3 sulle opere.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use Illuminate\Support\Facades\DB;

/**
 * Via Roma con l'opera «Facciata»: l'esercizio 2026 e la sua ordinaria (di `lcdScenario`), l'esercizio 2027, la gestione straordinaria legata ai due, il suo
 * piano del 2026 emesso e gli incassi, le fatture. `$fine` è la data di fine della gestione (null: vuota).
 */
function opxCaso($test, ?string $fine = '2027-06-30', bool $legataAl2027 = true): array
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = lcdScenario(['A' => ['neri', 500], 'B' => ['verdi', 500]], 2, 'tutte_rate');
    $e27 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $g = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Facciata', 'tipo' => 'straordinaria', 'descrizione' => 'Facciata', 'attiva' => true,
        'data_inizio' => '2026-01-01', 'data_fine' => $fine]);
    legaAEsercizio($s['e'], $g->id);
    if ($legataAl2027) {
        legaAEsercizio($e27, $g->id);
    }
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'PC Facciata']);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Facciata', 'tipo' => 'spesa', 'natura_spesa' => 'straordinaria', 'importo' => 6000000]);
    $tabella = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $tabella, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);

    $piano = PianoRate::create(['gestione_id' => $g->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Facciata 2026', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 2, 'giorno_scadenza' => 10, 'data_prima_scadenza' => '2026-03-10', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false,
        'data_delibera_assemblea' => '2026-02-01']);
    DB::table('piano_rate_capitoli')->insert(['piano_rate_id' => $piano->id, 'conto_id' => $voce->id, 'importo' => 6000000, 'created_at' => now(), 'updated_at' => now()]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e']);
    $rate = DB::table('rate')->where('piano_rate_id', $piano->id)->orderBy('numero_rata')->pluck('id')->all();
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), ['rate_ids' => $rate, 'data_emissione' => '2026-02-10', 'invia_notifiche' => false])
        ->assertSessionHasNoErrors();
    $quota = fn (string $chi, int $rata) => (int) DB::table('rate_quote')->where('rata_id', $rate[$rata])->where('anagrafica_id', $s['persone'][$chi]->id)->value('id');
    foreach ([['neri', [$quota('neri', 0) => 1500000, $quota('neri', 1) => 1500000]], ['verdi', [$quota('verdi', 0) => 1500000]]] as [$chi, $righe]) {
        $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
            'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-03-10', 'importo_totale' => number_format(array_sum($righe) / 100, 2, '.', ''),
            'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'gestione_id' => $g->id,
            'dettaglio_pagamenti' => array_map(fn ($id, $c) => ['rata_id' => $id, 'importo' => number_format($c / 100, 2, '.', '')], array_keys($righe), array_values($righe)),
        ])->assertSessionHasNoErrors();
    }

    $giornale = ['costi' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '60.10', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi',
        'created_at' => now(), 'updated_at' => now()]),
        'debiti' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '40.10', 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo',
            'ruolo' => 'debiti_fornitori', 'categoria' => 'debiti', 'created_at' => now(), 'updated_at' => now()])];
    opxSpesa($s, $s['e'], $g, $voce, $giornale, 4000000, '2026-09-15');
    opxSpesa($s, $e27, $g, $voce, $giornale, 2500000, '2027-05-15');

    return $s + ['e27' => $e27, 'facciata' => $g, 'voce' => $voce, 'piano_facciata' => $piano, 'giornale' => $giornale];
}

/** Una spesa dell'opera sul giornale dell'esercizio dato: DARE costi con la voce, AVERE i debiti. */
function opxSpesa(array $s, Esercizio $e, Gestione $g, Conto $voce, array $giornale, int $importo, string $giorno): void
{
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'esercizio_id' => $e->id, 'data_registrazione' => $giorno,
        'data_competenza' => $giorno, 'numero_protocollo' => 'OPX-'.$giorno, 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $giornale['costi'], 'voce_spesa_id' => $voce->id, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $giornale['debiti'], 'voce_spesa_id' => null, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
    ]);
}

/** La riga di una persona sulla gestione dell'opera. */
function opxRiga(array $letto, array $s, string $chi): ?array
{
    $righe = $letto['persone'][$s['facciata']->id][$s['persone'][$chi]->id] ?? [];

    return $righe === [] ? null : reset($righe);
}

/** Un piano della «Facciata» nell'esercizio dato, con la sua delibera, generato dal programma (le rate non emesse). */
function opxPiano(array $s, Esercizio $e, string $nome, int $importo, string $delibera, string $scadenza): void
{
    $piano = PianoRate::create(['gestione_id' => $s['facciata']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'nome' => $nome, 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 1, 'giorno_scadenza' => 10, 'data_prima_scadenza' => $scadenza, 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false,
        'data_delibera_assemblea' => $delibera]);
    DB::table('piano_rate_capitoli')->insert(['piano_rate_id' => $piano->id, 'conto_id' => $s['voce']->id, 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e);
}

/** Il passaggio di B da Verdi a Gialli (il 01/07/2026, o il giorno dato nell'esercizio dato), con la coppia di ± € 1.000,00 sulla «Facciata» non ancora in un piano. */
function opxPassaggioConCoppia(array $s, ?Esercizio $esercizio = null, string $giorno = '2026-07-01'): \App\Models\Anagrafica
{
    $esercizio ??= $s['e'];
    $vigilia = \Carbon\CarbonImmutable::parse($giorno)->subDay()->format('Y-m-d');
    $b = $s['immobili']['B'];
    $verdi = $s['persone']['verdi'];
    $gialli = \App\Models\Anagrafica::forceCreate(['nome' => 'Gialli', 'email' => 'gialli-opx'.$s['c']->id.'@test.it', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'GLLOPX'.str_pad((string) $s['c']->id, 10, '0', STR_PAD_LEFT)]);
    $rV = DB::table('anagrafica_immobile')->where('immobile_id', $b->id)->where('anagrafica_id', $verdi->id)->value('id');
    DB::table('anagrafica_immobile')->where('id', $rV)->update(['data_fine' => $vigilia]);
    $rG = DB::table('anagrafica_immobile')->insertGetId(['anagrafica_id' => $gialli->id, 'immobile_id' => $b->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
        'data_inizio' => $giorno, 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    $sub = DB::table('subentri')->insertGetId(['condominio_id' => $s['c']->id, 'immobile_id' => $b->id, 'anagrafica_uscente_id' => $verdi->id, 'anagrafica_entrante_id' => $gialli->id,
        'riga_uscente_id' => $rV, 'riga_entrante_id' => $rG, 'tipologia' => 'proprietario', 'tipo_passaggio' => 'vendita', 'decorrenza' => $giorno, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([[$verdi->id, -100000], [$gialli->id, 100000]] as [$aid, $imp]) {
        DB::table('saldi')->insert(['condominio_id' => $s['c']->id, 'esercizio_id' => $esercizio->id, 'gestione_id' => $s['facciata']->id, 'anagrafica_id' => $aid, 'immobile_id' => $b->id,
            'subentro_id' => $sub, 'saldo_iniziale' => $imp, 'is_applicato' => false, 'origine' => 'manuale', 'created_at' => now(), 'updated_at' => now()]);
    }

    return $gialli;
}
