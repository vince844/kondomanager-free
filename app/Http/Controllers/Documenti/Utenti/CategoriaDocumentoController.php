<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Documenti\Utenti;

use App\Http\Controllers\Controller;
use App\Models\CategoriaDocumento;
use App\Support\Portale\DocumentiDelPortale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * I documenti del portale (1.13.0-beta.5, tappa 12): la pagina con le cartelle del palazzo scelto e una cartella con tutti i suoi documenti. Le prop
 * e la regola di chi vede che cosa stanno in {@see DocumentiDelPortale}. Il permesso è quello di sempre, «Visualizza documenti archivio»
 * (`CategoriaDocumentoPolicy::view`).
 */
class CategoriaDocumentoController extends Controller
{
    public function index(Request $request, CategoriaDocumento $categoriaDocumento): Response
    {
        // Senza `{categoriaDocumento}` nella rotta il modello arriva vuoto: la policy guarda solo il permesso, come prima.
        Gate::authorize('view', $categoriaDocumento);

        return Inertia::render('portale/documenti/Documenti', DocumentiDelPortale::pagina($request));
    }

    public function show(Request $request, CategoriaDocumento $categoriaDocumento): Response
    {
        Gate::authorize('view', $categoriaDocumento);

        return Inertia::render('portale/documenti/Cartella', DocumentiDelPortale::cartella($request, $categoriaDocumento));
    }
}
