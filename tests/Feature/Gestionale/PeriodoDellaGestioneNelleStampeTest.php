<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il periodo nelle stampe di una gestione (Coda 193).
 *
 * Le cinque stampe che nascono da un piano dei conti o da un piano rate (distinta delle spese, ripartizione delle spese, scadenziario, riparto per
 * tabella e per capitolo) scrivevano in testa il periodo dell'esercizio: con la gestione 01/11/2025–31/10/2026 in un esercizio 2026 il condòmino
 * leggeva «dal 01/01/2026 al 31/12/2026» e credeva che i conti fossero per anno solare. Ora, sotto la riga dell'esercizio, c'è la gestione con le
 * sue date, e la riga dell'esercizio resta con il solo nome: una sola coppia di date, quella giusta. Una gestione senza date, o con le date di un
 * altro anno (la stessa gestione riusata su più esercizi senza spostarle), non dà una riga e l'esercizio tiene le sue date.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

require_once __DIR__.'/Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

/** Le cinque stampe: la vista, la rotta e i suoi parametri. */
function pdgStampe(array $s, $piano): array
{
    return [
        'distinta' => ['pdf.gestionale.distinta_spese', 'admin.gestionale.esercizi.piani-conti.print-distinta', [$s['c'], $s['e'], $s['pc']]],
        'ripartizione' => ['pdf.gestionale.ripartizione_spese', 'admin.gestionale.esercizi.piani-conti.print-riparto', [$s['c'], $s['e'], $s['pc']]],
        'scadenziario' => ['pdf.gestionale.prospetto_rate', 'admin.gestionale.esercizi.piani-rate.print-scadenziario', [$s['c'], $s['e'], $piano]],
        'riparto tabelle' => ['pdf.gestionale.riparto_tabelle', 'admin.gestionale.esercizi.piani-rate.print-riparto-tabelle', [$s['c'], $s['e'], $piano]],
        'riparto capitoli' => ['pdf.gestionale.riparto_capitoli', 'admin.gestionale.esercizi.piani-rate.print-riparto-capitoli', [$s['c'], $s['e'], $piano]],
    ];
}

/** Il testo reso di ognuna delle cinque stampe, con i dati veri del controller (spazi normalizzati, senza gli stili). */
function pdgTesti($test, array $s, $piano): array
{
    $testi = [];
    foreach (pdgStampe($s, $piano) as $nome => [$vista, $rotta, $parametri]) {
        $dati = null;
        View::composer($vista, function ($v) use (&$dati) {
            $dati ??= $v->getData();
        });
        $test->actingAs($test->user)->get(route($rotta, $parametri))->assertOk();
        $html = preg_replace('#<style.*?</style>#si', '', view($vista, $dati)->render());
        $testi[$nome] = preg_replace('/\s+/u', ' ', trim(strip_tags($html)));
    }

    return $testi;
}

function pdgScenario($test): array
{
    $s = b52tScenario($test);

    return [$s, b52tPiano($test, $s)];
}

/** Le date della gestione, scritte sulla riga come le lascia la pagina «Modifica gestione». */
function pdgDateDellaGestione(array $s, ?string $dal, ?string $al): void
{
    DB::table('gestioni')->where('id', $s['g']->id)->update(['nome' => 'Ordinaria condominio', 'data_inizio' => $dal, 'data_fine' => $al]);
}

it('la gestione dal 01/11/2025 al 31/10/2026 in un esercizio 2026: le cinque stampe dicono il suo periodo, non l\'anno solare', function () {
    [$s, $piano] = pdgScenario($this);
    pdgDateDellaGestione($s, '2025-11-01', '2026-10-31');

    foreach (pdgTesti($this, $s, $piano) as $nome => $testo) {
        $dove = "la stampa «{$nome}»";
        $this->assertStringContainsString('Gestione: Ordinaria condominio (dal 01/11/2025 al 31/10/2026)', $testo, $dove);
        $this->assertStringNotContainsString('dal 01/01/2026 al 31/12/2026', $testo, $dove);
        $this->assertStringContainsString('Esercizio: Esercizio 2026', $testo, $dove);
    }
});

it('la gestione dell\'anno prima riusata nel 2026, senza le date spostate: le date del 2025 non si scrivono, e l\'esercizio tiene le sue', function () {
    [$s, $piano] = pdgScenario($this);
    pdgDateDellaGestione($s, '2025-01-01', '2025-12-31');

    foreach (pdgTesti($this, $s, $piano) as $nome => $testo) {
        $dove = "la stampa «{$nome}»";
        $this->assertStringContainsString('(dal 01/01/2026 al 31/12/2026)', $testo, $dove);
        $this->assertStringNotContainsString('01/01/2025', $testo, $dove);
        $this->assertStringNotContainsString('Gestione: Ordinaria condominio', $testo, $dove);
    }
});

it('una gestione senza data di fine attraversa più esercizi: l\'esercizio tiene le sue date', function () {
    [$s, $piano] = pdgScenario($this);
    pdgDateDellaGestione($s, '2025-11-01', null);

    foreach (pdgTesti($this, $s, $piano) as $nome => $testo) {
        $dove = "la stampa «{$nome}»";
        $this->assertStringContainsString('(dal 01/01/2026 al 31/12/2026)', $testo, $dove);
        $this->assertStringNotContainsString('Gestione: Ordinaria condominio', $testo, $dove);
    }
});
