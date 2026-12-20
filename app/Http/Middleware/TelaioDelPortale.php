<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Middleware;

use App\Support\Portale\TelaioDelPortale as Telaio;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Il telaio del portale (alias `portale.telaio`, 1.13.0-beta.5, tappa 11): controlla il palazzo chiesto con `?condominio=` (404 se non è della
 * persona) e condivide con ogni pagina del portale `palazzi`, `scelto` e `conteggi`, calcolati solo quando la pagina li legge
 * ({@see Telaio}). Una pagina che ha un suo `scelto` lo ridefinisce: le prop della pagina vincono su quelle condivise.
 *
 * Dopo la risposta le tre chiavi si tolgono dalle prop condivise: nella stessa applicazione (le prove, un server che resta acceso) la richiesta
 * dopo, magari di un'altra persona o del pannello, non le riceve.
 */
class TelaioDelPortale
{
    private const CHIAVI = ['palazzi', 'scelto', 'conteggi'];

    public function handle(Request $request, Closure $next): Response
    {
        Telaio::scegliDallIndirizzo($request);

        Inertia::share([
            'palazzi' => fn () => Telaio::palazzi($request),
            'scelto' => fn () => Telaio::scelto($request),
            'conteggi' => fn () => Telaio::conteggi($request),
        ]);

        try {
            return $next($request);
        } finally {
            $condivise = Inertia::getShared();
            Inertia::flushShared();
            Inertia::share(Arr::except($condivise, self::CHIAVI));
        }
    }
}
