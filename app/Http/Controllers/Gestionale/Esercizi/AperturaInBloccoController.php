<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Esercizi;

use App\Http\Controllers\Controller;
use App\Services\Gestionale\Esercizi\AperturaInBlocco;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Apri gli esercizi» (1.13.0-beta.2, tappa 4b; Coda 990): la pagina dello studio con la fila dei condomini dall'esercizio finito. Non apre niente:
 * ogni condominio si apre con il suo wizard (`AperturaEsercizioController`). Il lavoro è di `AperturaInBlocco`; il permesso è quello della rotta
 * `esercizi.apertura`, il gruppo del pannello.
 */
final class AperturaInBloccoController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('gestionale/esercizi/AperturaInBlocco', AperturaInBlocco::elenco($request->user()) + [
            'elenco' => route('condomini.index', [], false),
        ]);
    }
}
