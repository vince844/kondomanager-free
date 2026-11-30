<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 835 — `registro_invii.esito_il` è l'ora come si legge a Roma, scritta così com'è. Chi legge non la converte una seconda volta nel fuso
 * di Roma: un ritiro delle 23:30 del 20/11 non diventa il 21, né per i termini del verbale, né nella scheda della persona, né nelle stampe.
 *
 * La riga si scrive come la scrivono le rotte della consegna (`Carbon::parse($giorno . ' ' . $ora, config('app.timezone'))`).
 */

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\RegistroInvio;
use App\Services\Assemblee\Verbale\DestinatariDelVerbale;
use App\Services\Assemblee\Verbale\StampeDelVerbale;
use App\Services\Gestionale\Lettere\CorrispondenzaDellaPersona;
use Carbon\Carbon;

/** Una riga del registro con l'esito scritto come lo scrive la pagina: il giorno e l'ora di Roma. */
function oefRiga(string $ora, ?string $ricevuta, array $eventi = [], ?Condominio $c = null, ?Anagrafica $a = null): RegistroInvio
{
    $dati = ['condominio_id' => $c?->id ?? Condominio::factory()->create()->id, 'anagrafica_id' => $a?->id,
        'tipo' => RegistroInvio::TIPO_CONVOCAZIONE, 'canale' => RegistroInvio::CANALE_PEC, 'documentabile_type' => 'App\\Models\\Assemblee\\Assemblea',
        'documentabile_id' => 1, 'dati' => ['mezzo' => 'pec', 'eventi' => $eventi], 'stato' => 'inviata', 'emesso_il' => '2026-11-18 09:00:00',
        'esito' => RegistroInvio::ESITO_CONSEGNATA, 'esito_il' => Carbon::parse($ora, (string) config('app.timezone')), 'ricevuta_il' => $ricevuta];

    return RegistroInvio::create($dati)->refresh();
}

it('il ritiro registrato alle 23:30 conta i termini da quel giorno, d\'inverno e con l\'ora legale', function (string $esito, string $atteso) {
    $r = oefRiga($esito, '2026-07-01', [['evento' => 'ritiro', 'giorno' => substr($esito, 0, 10), 'ora' => '23:30']]);

    expect(DestinatariDelVerbale::giornoDeiTermini($r))->toBe([$atteso, 'ritiro']);
})->with([
    'inverno' => ['2026-11-20 23:30', '2026-11-20'],
    'estate' => ['2026-07-20 23:30', '2026-07-20'],
    'estate, un quarto d\'ora prima di mezzanotte' => ['2026-07-20 23:45', '2026-07-20'],
]);

it('la scheda della persona scrive l\'ora della consegna come è stata registrata', function (string $esito) {
    $c = Condominio::factory()->create();
    $persona = Anagrafica::forceCreate(['nome' => 'Rossi Mario', 'email' => 'oef@test.it', 'indirizzo' => 'Via Roma 1']);
    oefRiga($esito, substr($esito, 0, 10), [], $c, $persona);

    $voci = app(CorrispondenzaDellaPersona::class)->documenti($c, $persona);

    expect($voci[0]['righe'][0]['esito_il'])->toBe($esito);
})->with(['inverno' => ['2026-11-20 23:30'], 'estate' => ['2026-07-20 23:30']]);

it('la stampa del verbale, senza il giorno della ricevuta, scrive il giorno dell\'esito', function (string $esito, string $atteso) {
    // Il percorso intero: la riga come la legge la lista dei destinatari, e la parola dell'esito come la scrive la stampa.
    $r = oefRiga($esito, null);
    $metodo = new ReflectionMethod(StampeDelVerbale::class, 'esito');
    $metodo->setAccessible(true);

    expect($metodo->invoke(null, DestinatariDelVerbale::invio($r)))->toBe('Consegnata il ' . $atteso);
})->with([
    'inverno' => ['2026-11-20 23:30', '20/11/2026'],
    'estate' => ['2026-07-20 23:30', '20/07/2026'],
]);
