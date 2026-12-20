<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Condomini;

use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\Condominio;
use App\Services\Condomini\CardElencoCondomini;
use App\Support\Elenchi\ColonneCondomini;
use App\Support\Elenchi\ColonneElenco;
use App\Support\Elenchi\EsportaElenco;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Esporta» dei condomini scelti (decisioni 946 e 1466): in CSV come prima, in Excel o in stampa (`formato`), con il perimetro dell'elenco
 * (`CardElencoCondomini::baseVisibile`) e il permesso di vederli. «Scrivi una comunicazione» non passa di qui: apre
 * «Nuova comunicazione» con i condomini nell'indirizzo (`ComunicazioneController::create`).
 */
class CondominiInBloccoController extends Controller
{
    public function esporta(InBloccoRequest $request, CardElencoCondomini $card, EsportaElenco $esporta): Response
    {
        Gate::authorize('view', Condominio::class);

        $condomini = $card->baseVisibile($request->user())
            ->whereIn('condomini.id', $request->ids())
            ->withCount('anagrafiche')
            ->orderBy('nome')
            ->get();

        return $esporta->risposta(new ColonneCondomini(), $condomini, $request->validated(), scelte: true);
    }

    /** «Via Roma 1, 20100 Milano (MI)», senza i pezzi che mancano: sta in {@see ColonneElenco::indirizzo()}, con le colonne degli elenchi. */
    public static function indirizzo(?string $via, ?string $cap, ?string $comune, ?string $provincia): string
    {
        return ColonneElenco::indirizzo($via, $cap, $comune, $provincia);
    }
}
