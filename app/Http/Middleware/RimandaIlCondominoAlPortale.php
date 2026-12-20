<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Middleware;

use App\Helpers\RouteHelper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le cinque pagine dello studio sull'account (alias `portale.rimanda`, 1.13.0-beta.5, tappa 11, punto 32 del giro): il condòmino che le apre va
 * alla pagina del portale che dice le stesse cose con le sue parole. «Il condòmino» è chi ha il prefisso `user`
 * ({@see RouteHelper::getRoutePrefixForUser()}), la stessa domanda che sceglie il telaio delle pagine e gli indirizzi delle email.
 *
 * Solo le richieste GET: i salvataggi (`profile.update`, `password.update`, le rotte dei due fattori) restano gli stessi, e li usano anche le pagine
 * del portale. Chi ha il pannello vede le pagine dello studio come prima.
 */
class RimandaIlCondominoAlPortale
{
    /** La pagina dello studio => la pagina del portale. L'aspetto è nel telaio del portale («Aspetto» del menu): va al profilo. */
    public const RIMANDI = [
        'profile.edit' => 'user.profilo',
        'password.edit' => 'user.profilo.accesso',
        'two-factor.show' => 'user.profilo.accesso',
        'appearance' => 'user.profilo',
        'user.settings.notifications.index' => 'user.profilo.avvisi',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $verso = self::RIMANDI[$request->route()?->getName() ?? ''] ?? null;

        if ($verso !== null && $user !== null && $request->isMethod('GET') && RouteHelper::getRoutePrefixForUser($user) === 'user') {
            return redirect()->route($verso);
        }

        return $next($request);
    }
}
