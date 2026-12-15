<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Movimenti\ControllaImputazioneRequest;
use App\Models\Condominio;
use App\Services\Gestionale\Incassi\OrdineImputazione;
use Illuminate\Http\JsonResponse;

/**
 * Sola lettura (decisioni 217 e 218): la distribuzione che il modulo dell'incasso sta per salvare segue l'ordine delle scadenze? Se no,
 * quale rata, la più vecchia, resta aperta, anche di un'altra unità o di un'altra gestione della persona. Lo stesso calcolo che il
 * salvataggio rifà e scrive (`OrdineImputazione::perRichiesta`). Non scrive niente.
 *
 * Con la data del versamento (Coda 1092) le rate sono quelle di quel giorno, e `ordine` dice quali versamenti registrati dopo cambierebbero rata.
 */
class OrdineImputazioneController extends Controller
{
    public function __invoke(ControllaImputazioneRequest $request, Condominio $condominio, OrdineImputazione $ordine): JsonResponse
    {
        $validated = $request->validated();
        $esito = $ordine->perRichiesta($validated, (int) $condominio->id);

        // Coda 1092: con la data del versamento, anche che cosa cambia nei versamenti della persona registrati dopo (null se niente, o senza la data). Il
        // modulo mostra il riquadro «… ha un versamento registrato con una data dopo il …» e chiede la scelta.
        $esito['ordine'] = null;
        if (! empty($validated['data_pagamento']) && ! empty($validated['pagante_id'])) {
            $date = app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class);
            $proposta = $date->proposta((int) $condominio->id, (int) $validated['pagante_id'], $date->nuovoDallaRichiesta($validated));
            $esito['ordine'] = $proposta['spostati'] === [] ? null : $proposta;
        }

        return response()->json($esito);
    }
}
