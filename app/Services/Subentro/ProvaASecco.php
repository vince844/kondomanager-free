<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Subentro;

use App\Actions\Subentro\RegistraSubentroAction;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * La prova a secco dei passaggi di titolarità: la scrittura vera ({@see RegistraSubentroAction::execute()} con `prova`) dentro una transazione che si annulla
 * sempre. Così «Cosa cambierà» dice quello che la registrazione farà, compresi i rifiuti, senza un secondo motore delle guardie. Niente resta (righe, saldi,
 * quote, registro delle modifiche); le funzioni «dopo il commit» non partono. La usano il pannello di una persona e quello di più persone insieme
 * ({@see AnteprimaDelGruppo}).
 */
final class ProvaASecco
{
    /**
     * Esegue il lavoro e annulla tutto ciò che ha scritto; restituisce il suo esito. Un rifiuto vero (`ValidationException`) o un errore passano al chiamante.
     */
    public static function esegui(\Closure $lavoro): mixed
    {
        $finito = new class('La prova a secco si toglie.') extends \RuntimeException {};
        $esito = null;

        try {
            DB::transaction(function () use ($lavoro, $finito, &$esito) {
                $esito = $lavoro();
                // La prova finisce qui: la transazione torna indietro, e con lei tutto ciò che il lavoro ha scritto.
                throw $finito;
            }, 1);
        } catch (\RuntimeException $e) {
            if ($e !== $finito) {
                throw $e;
            }
        }

        return $esito;
    }

    /**
     * Il passaggio di una persona sola, provato: rifiuta sullo stesso campo e con la stessa frase della registrazione (per esempio la somma delle quote
     * oltre 100) e restituisce il pannello che la registrazione calcola prima di scrivere. La spunta del cancello, la scelta sul conguaglio, il piano da
     * ricalcolare e le voci cambiate non fermano la prova: le chiede, o le dice, il pannello.
     *
     * @param array<string,mixed> $dati `AnteprimaPassaggioRequest::datiPassaggio()` senza `membri`
     * @return array<string,mixed> il pannello di {@see AnteprimaPassaggio::calcola()}
     */
    public static function delPassaggio(Condominio $condominio, Immobile $immobile, array $dati, User $utente): array
    {
        $dati['allegato_titolo'] = null;

        return self::esegui(fn () => app(RegistraSubentroAction::class)->execute($condominio, $immobile, $dati, $utente, prova: true))['anteprima'];
    }
}
