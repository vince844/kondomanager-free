<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\CifreDelRendiconto;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use Illuminate\Support\Facades\DB;

/**
 * La chiusura dell'esercizio per le prove dei lettori (1.13.0-beta.3, tappa 4a), senza passare dal servizio che la scrive: le righe che «Approva»
 * lascia sul database, una per una. Le prove del servizio usano il servizio.
 */

/** Una versione approvata con le cifre di questo momento, senza il PDF. */
function cdpVersione(Esercizio $e, array $attributi = []): RendicontoVersione
{
    $letto = app(ConguaglioDelRendiconto::class)->leggi($e, [], true);
    $letto['calcolato_il'] = 'oggi';
    $v = new RendicontoVersione(['condominio_id' => $e->condominio_id, 'esercizio_id' => $e->id,
        'numero' => (int) RendicontoVersione::where('esercizio_id', $e->id)->max('numero') + 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'calcolato_il' => now(), 'pdf' => [], 'cifre' => app(CifreDelRendiconto::class)->perEsercizio($e->condominio, $e, $letto, now())]);
    $approvata = ($attributi['stato'] ?? RendicontoVersione::APPROVATA) === RendicontoVersione::PRESENTATA ? null : now();
    $v->forceFill(['data_delibera' => now()->toDateString(), 'riparto_approvato' => true, 'approvata_il' => $approvata, ...$attributi])->save();

    return $v;
}

/** La chiusura di `$e` verso `$nuovo`, e l'esercizio portato ad approvato. */
function cdpChiusura(Esercizio $e, Esercizio $nuovo, array $attributi = []): ChiusuraEsercizio
{
    $versione = $attributi['versione_id'] ?? (RendicontoVersione::where('esercizio_id', $e->id)->where('stato', RendicontoVersione::APPROVATA)->latest('numero')->value('id') ?? cdpVersione($e)->id);
    $chiusura = ChiusuraEsercizio::create(['condominio_id' => $e->condominio_id, 'esercizio_id' => $e->id, 'versione_id' => $versione, 'nuovo_esercizio_id' => $nuovo->id,
        'stato' => ChiusuraEsercizio::APPROVATA, 'rate_non_pagate' => ChiusuraEsercizio::NEL_SALDO, 'approvata_il' => now(), 'riportata_il' => now(), 'righe' => [], 'tolto' => [], ...$attributi]);
    DB::table('esercizi')->where('id', $e->id)->update(['stato' => Esercizio::APPROVATO]);

    return $chiusura;
}

/** La quota portata nel nuovo esercizio oggi: tutto ciò che resta, o i centesimi dati. */
function cdpRiporta(ChiusuraEsercizio $chiusura, int $quotaId, ?int $centesimi = null): RataQuote
{
    $q = RataQuote::findOrFail($quotaId);
    $q->forceFill(['chiusura_id' => $chiusura->id, 'riportato' => $centesimi ?? ((int) $q->importo - (int) $q->importo_pagato), 'riportata_il' => now()->toDateString()])->save();
    $q->ricalcolaStato();

    return $q->fresh();
}

/** La riga del riporto nel nuovo esercizio, libera. */
function cdpSaldo(ChiusuraEsercizio $chiusura, int $gestioneId, int $personaId, ?int $immobileId, int $centesimi, array $attributi = []): \App\Models\Saldo
{
    return \App\Models\Saldo::create(['condominio_id' => $chiusura->condominio_id, 'esercizio_id' => $chiusura->nuovo_esercizio_id, 'gestione_id' => $gestioneId, 'anagrafica_id' => $personaId,
        'immobile_id' => $immobileId, 'saldo_iniziale' => $centesimi, 'origine' => 'automatico', 'is_applicato' => false, 'esercizio_origine_id' => $chiusura->esercizio_id,
        'origine_dichiarata' => 'esercizio', 'origine_dichiarata_il' => now(), 'descrizione' => 'Dal 2026: conguaglio', 'chiusura_id' => $chiusura->id, ...$attributi]);
}
