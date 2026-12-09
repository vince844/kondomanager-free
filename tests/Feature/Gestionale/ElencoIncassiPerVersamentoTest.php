<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'elenco degli incassi è per data del versamento, come il registro di contabilità: i filtri «dal / al», l'ordine e la card «Incassi del mese».
 * La data della registrazione resta scritta nella riga.
 *
 * Il caso: Bianca versa il 20/12/2026 e l'amministratore registra l'incasso il 10/01/2027. Il versamento è di dicembre.
 *
 * Che cosa NON copre: la riga a video con le due date (`columns.ts`, invariata) e i titoli dei campi (`DataTableToolbar.test.ts`).
 */

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

require_once __DIR__.'/GestionaleTestHelpers.php';

function t4i_utente(): \App\Models\User
{
    Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $utente = \App\Models\User::factory()->create();
    $utente->givePermissionTo('Accesso pannello amministratore');

    return $utente;
}

/** Condominio con una cassa, Bianca e una quota di una rata emessa di € 500,00. */
function t4i_scenario(): object
{
    [$condominio, $esercizio, $gestione, , $capitolo, , $immobileId] = setupContabile();

    $contoCassa = DB::table('conti_contabili')->insertGetId(['condominio_id' => $condominio->id, 'ruolo' => null, 'codice' => '1010.01', 'nome' => 'Banca', 'tipo' => 'attivo', 'categoria' => 'liquidita', 'created_at' => now(), 'updated_at' => now()]);
    $cassa = DB::table('casse')->insertGetId(['condominio_id' => $condominio->id, 'conto_contabile_id' => $contoCassa, 'nome' => 'Banca', 'tipo' => 'banca', 'saldo_iniziale' => 0, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    $bianca = \App\Models\Anagrafica::forceCreate(['nome' => 'Bianca Neri', 'email' => 'bianca@test.it', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'NREBNC00A01H501Z']);
    DB::table('anagrafica_condominio')->insert(['anagrafica_id' => $bianca->id, 'condominio_id' => $condominio->id, 'created_at' => now(), 'updated_at' => now()]);
    $piano = DB::table('piani_rate')->insertGetId(['condominio_id' => $condominio->id, 'gestione_id' => $gestione->id, 'nome' => 'Ordinaria 2026', 'numero_rate' => 1, 'metodo_distribuzione' => 'rata_zero', 'stato' => 'bozza', 'tipo' => 'ordinario', 'created_at' => now(), 'updated_at' => now()]);
    $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $piano, 'conto_id' => $capitolo->id, 'numero_rata' => 1, 'data_scadenza' => '2026-11-30', 'descrizione' => 'Rata n.1 - Ordinaria 2026', 'importo_totale' => 50000, 'stato' => 'emessa', 'created_at' => now(), 'updated_at' => now()]);
    $quota = DB::table('rate_quote')->insertGetId(['rata_id' => $rata, 'anagrafica_id' => $bianca->id, 'immobile_id' => $immobileId, 'importo' => 50000, 'importo_pagato' => 0, 'stato' => 'aperta', 'data_scadenza' => '2026-11-30', 'created_at' => now(), 'updated_at' => now()]);

    return (object) compact('condominio', 'esercizio', 'gestione', 'cassa', 'bianca', 'quota');
}

/** Registra dalla rotta un incasso di € 100,00 di Bianca con la data del versamento data. */
function t4i_incassa(object $s, \App\Models\User $utente, string $versamento, string $causale): void
{
    test()->actingAs($utente)->post(route('admin.gestionale.movimenti-rate.store', $s->condominio->id), [
        'pagante_id' => $s->bianca->id,
        'cassa_id' => $s->cassa,
        'gestione_id' => $s->gestione->id,
        'data_pagamento' => $versamento,
        'importo_totale' => 100,
        'descrizione' => $causale,
        'eccedenza' => 0,
        'dettaglio_pagamenti' => [['rata_id' => $s->quota, 'importo' => 100]],
    ])->assertSessionHasNoErrors()->assertRedirect();
}

/** Le causali delle righe dell'elenco, nell'ordine in cui le manda il server. @return list<string> */
function t4i_elenco(object $s, \App\Models\User $utente, array $query = []): array
{
    $pagina = test()->actingAs($utente)->get(route('admin.gestionale.movimenti-rate.index', ['condominio' => $s->condominio->id] + $query))->assertOk();

    return collect($pagina->viewData('page')['props']['movimenti']['data'])->pluck('causale')->all();
}

function t4i_incassiDelMese(object $s, \App\Models\User $utente): int
{
    return test()->actingAs($utente)->get(route('admin.gestionale.movimenti-rate.index', $s->condominio->id))->assertOk()->viewData('page')['props']['stats']['incassi_mese'];
}

it('il versamento di Bianca del 20/12, registrato il 10/01, è di dicembre: nel filtro, nell\'ordine e in «Incassi del mese»', function () {
    $this->travelTo(\Carbon\Carbon::parse('2027-01-10 10:00', 'Europe/Rome'));
    $s = t4i_scenario();
    $utente = t4i_utente();
    // Il versamento del 05/01/2027 chiede il 2027 (decisione 1095): il 2026 terminato, il 2027 in corso.
    apriIl2027($s->condominio->id, $s->gestione->id, $s->esercizio->id);

    // Il versamento di gennaio si registra per primo: per data della registrazione e protocollo quello di dicembre sarebbe in cima.
    t4i_incassa($s, $utente, '2027-01-05', 'Bonifico di gennaio');
    t4i_incassa($s, $utente, '2026-12-20', 'Bonifico di dicembre');

    // L'ordine: il versamento più recente in cima.
    expect(t4i_elenco($s, $utente))->toBe(['Bonifico di gennaio', 'Bonifico di dicembre']);
    // I filtri «dal / al».
    expect(t4i_elenco($s, $utente, ['data_da' => '2026-12-01', 'data_a' => '2026-12-31']))->toBe(['Bonifico di dicembre'])
        ->and(t4i_elenco($s, $utente, ['data_da' => '2027-01-01', 'data_a' => '2027-01-31']))->toBe(['Bonifico di gennaio']);
    // A gennaio la card conta il solo versamento di gennaio.
    expect(t4i_incassiDelMese($s, $utente))->toBe(1);

    $this->travelTo(\Carbon\Carbon::parse('2026-12-31 10:00', 'Europe/Rome'));
    expect(t4i_incassiDelMese($s, $utente))->toBe(1);
});

it('la riga dice tutte e due le date: il versamento e la registrazione', function () {
    $this->travelTo(\Carbon\Carbon::parse('2027-01-10 10:00', 'Europe/Rome'));
    $s = t4i_scenario();
    $utente = t4i_utente();
    t4i_incassa($s, $utente, '2026-12-20', 'Bonifico di dicembre');

    $riga = test()->actingAs($utente)->get(route('admin.gestionale.movimenti-rate.index', $s->condominio->id))->assertOk()
        ->viewData('page')['props']['movimenti']['data'][0];

    expect($riga['data_competenza'])->toBe('2026-12-20')->and($riga['data_registrazione'])->toBe('2027-01-10');
});
