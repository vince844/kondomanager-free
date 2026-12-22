<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ciò che riceve chi ha fatto l'accesso non resta in copia nel browser né in un proxy (1.13.0-beta.6, Code 1205 e 1206).
 *
 * `Cache-Control: no-store, private` su due cose:
 *
 * - **ogni file consegnato** (un documento, un allegato, uno ZIP, una stampa, un foglio), anche a chi lo apre senza accesso, da un indirizzo suo. Prima
 *   `response()->download()` e `response()->file()` li marcavano `public`: lo ZIP con la carta d'identità di Anna Verdi poteva restare in copia in un proxy.
 *   Le immagini comprese, anche quelle mostrate dentro una pagina: un documento d'identità è spesso una foto, e passa dalla stessa strada;
 * - **ogni risposta a chi ha fatto l'accesso**, pagine e dati: dopo «Esci», «indietro» chiede di nuovo la pagina al server, che manda all'accesso. La
 *   cronologia del browser, dove Inertia tiene i dati delle pagine, la curano `HandleInertiaRequests` e `resources/js/lib/cronologiaDopoLUscita.ts`.
 *
 * Nel gruppo `web` e non sulle singole rotte, come la sospensione: i punti che consegnano un file sono più di sessanta, e uno nuovo nasce già coperto. Una
 * risposta che dice già `no-store` non si tocca. Le pagine per gli ospiti restano com'erano: non hanno dati di nessuno.
 */
class SenzaCopieNelBrowser
{
    public const NIENTE_COPIE = 'no-store, private';

    /** I tipi di contenuto che sono un file, quando la risposta non è di quelle che Symfony usa per i file. */
    private const TIPI_DI_FILE = '#^(image/|audio/|video/|text/(csv|calendar|xml)|application/(pdf|zip|octet-stream|xml|gzip|x-|vnd\.))#i';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // `hasUser()` e non `check()`: guarda se l'utente è già stato riconosciuto in questa richiesta, senza interrogare il database. Le strade del
        // ripristino, dove il database si sta riscrivendo, passano di qui.
        if ((Auth::hasUser() || self::eUnFile($response)) && ! $response->headers->hasCacheControlDirective('no-store')) {
            $response->headers->set('Cache-Control', self::NIENTE_COPIE);
        }

        return $response;
    }

    private static function eUnFile(Response $response): bool
    {
        return $response instanceof BinaryFileResponse
            || $response instanceof StreamedResponse
            || $response->headers->has('Content-Disposition')
            || preg_match(self::TIPI_DI_FILE, (string) $response->headers->get('Content-Type')) === 1;
    }
}
