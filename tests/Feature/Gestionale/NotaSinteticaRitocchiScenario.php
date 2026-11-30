<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Gli scenari dei ritocchi della nota sintetica (Coda 648).
 *
 * LA STRAORDINARIA IN CORSO SU «VIA ROMA» (`vrmBase`): la gestione «Facciata», senza la data di fine, con la voce «Lavori facciata» e il piano
 * «Facciata 2026» da € 8.000,00 in due rate, deliberato il 12/03/2026 (verbale n. 3). Le fatture e i pagamenti passano dalle rotte, come
 * l'amministratore.
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';

/** La base di Via Roma con la straordinaria «Facciata» e il suo piano deliberato. `$s['sf']` è lo scenario con la gestione della Facciata, per le fatture. */
function nrtFacciata($test, ?string $delibera = '2026-03-12', ?string $verbale = '3'): array
{
    $s = vrmBase($test);
    vrmGiorno($test, '2026-03-12');
    $g = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Facciata', 'tipo' => 'straordinaria', 'descrizione' => 'Facciata', 'attiva' => true,
        'data_inizio' => '2026-01-01', 'data_fine' => null]);
    legaAEsercizio($s['e'], $g->id);
    $s['facciata'] = $g;
    $s['voce_facciata'] = nrtVoceStraordinaria($s, 'Lavori facciata', 800000);
    $s['piano_facciata'] = nrtPianoStraordinario($test, $s, 'Facciata 2026', $s['voce_facciata'], 800000, $delibera, $verbale);
    $s['sf'] = ['g' => $g] + $s;

    return $s;
}

/** Una voce della straordinaria, sulla tabella «Proprietà», tutta al proprietario. */
function nrtVoceStraordinaria(array $s, string $nome, int $importo): Conto
{
    $pc = PianoConto::where('gestione_id', $s['facciata']->id)->first()
        ?? PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['facciata']->id, 'nome' => 'PC Facciata']);
    // L'ancoraggio in partita doppia della voce, come quello che la creazione dalla pagina scrive: il mastro dei costi del condominio.
    $ancora = Conto::where('piano_conto_id', $s['pc']->id)->whereNotNull('conto_contabile_id')->value('conto_contabile_id');
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => $nome, 'tipo' => 'spesa', 'natura_spesa' => 'straordinaria', 'importo' => $importo,
        'conto_contabile_id' => $ancora]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $s['tabella']->id, 'coefficiente' => 100,
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100,
        'created_at' => now(), 'updated_at' => now()]);

    return $voce;
}

/** Un piano della straordinaria su una voce, in due rate, generato. */
function nrtPianoStraordinario($test, array $s, string $nome, Conto $voce, int $importo, ?string $delibera, ?string $verbale): PianoRate
{
    $piano = PianoRate::create(['gestione_id' => $s['facciata']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => $nome, 'stato' => 'approvato',
        'tipo' => 'ordinario', 'numero_rate' => 2, 'giorno_scadenza' => 10, 'data_prima_scadenza' => '2026-05-10', 'metodo_distribuzione' => 'tutte_rate',
        'applica_saldi' => false, 'data_delibera_assemblea' => $delibera ?? '2026-03-12', 'numero_verbale' => $verbale]);
    DB::table('piano_rate_capitoli')->insert(['piano_rate_id' => $piano->id, 'conto_id' => $voce->id, 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()]);
    app(GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e']);
    if ($delibera === null) {
        // La data che manca: il programma la pretende alla creazione, un dato di prima può non averla.
        DB::table('piani_rate')->where('id', $piano->id)->update(['data_delibera_assemblea' => null]);
    }

    return $piano->fresh();
}
