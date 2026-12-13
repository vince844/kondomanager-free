<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\Esercizi\ConguaglioPortatoNelNuovo;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * La riga della decisione 1309 nell'elenco degli esercizi: «Conguaglio portato nel 2027 il …», e il protocollo della scrittura se è andato in un anno più in là.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

it('l\'esercizio con il conguaglio riportato dice nel quale anno e quando; senza riporto non c\'è la riga', function () {
    $s = chiCaso($this);
    expect(ConguaglioPortatoNelNuovo::per($s['c'], [$s['e26']->id]))->toBe([]);

    chiApprova($this, $s);
    $c = ChiusuraEsercizio::where('esercizio_id', $s['e26']->id)->firstOrFail();
    DB::table('chiusure_degli_esercizi')->where('id', $c->id)->update(['riportata_il' => '2027-04-15 10:00:00']);

    $righe = ConguaglioPortatoNelNuovo::per($s['c'], [$s['e26']->id]);
    expect($righe[$s['e26']->id]['frase'])->toBe('Conguaglio portato nel 2027 il 15/04/2027');

    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.index', $s['c']->id))->assertInertia(fn ($p) => $p
        ->where('conguagli_portati.' . $s['e26']->id . '.frase', 'Conguaglio portato nel 2027 il 15/04/2027')->has('strada_chiusura'));
});

it('se la scrittura è andata in un anno diverso dal nuovo, la riga aggiunge il protocollo CHI', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    $c = ChiusuraEsercizio::where('esercizio_id', $s['e26']->id)->firstOrFail();
    DB::table('chiusure_degli_esercizi')->where('id', $c->id)->update(['riportata_il' => '2028-05-10 10:00:00']);
    $e28 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    $protocollo = DB::table('scritture_contabili')->where('chiusura_id', $c->id)->value('numero_protocollo');
    DB::table('saldi')->where('chiusura_id', $c->id)->update(['esercizio_id' => $e28->id]);

    $frase = ConguaglioPortatoNelNuovo::per($s['c'], [$s['e26']->id])[$s['e26']->id]['frase'];
    expect($protocollo)->toStartWith('CHI-')->and($frase)->toBe('Conguaglio portato nel 2028 il 10/05/2028, scrittura ' . $protocollo);
});

it('il punto del rendiconto nel verbale: «Approva il 2026» se è terminato, «Il 2026 è approvato dal …» se lo è già', function () {
    $s = chiCaso($this);
    $prima = \App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::delVerbale($s['e26']->fresh());
    expect($prima['stato'])->toBe('da_approvare')->and($prima['frase'])->toBe('Approva il 2026')->and($prima['href'])->toContain('/esercizi/' . $s['e26']->id . '/approva');

    chiApprova($this, $s);
    $dopo = \App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::delVerbale($s['e26']->fresh());
    expect($dopo['stato'])->toBe('approvato')->and($dopo['href'])->toBeNull()->and($dopo['frase'])->toStartWith('Il 2026 è approvato dal ');

    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'aperto']);
    expect(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::delVerbale($s['e26']->fresh()))->toBeNull()->and(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::delVerbale(null))->toBeNull();
});
