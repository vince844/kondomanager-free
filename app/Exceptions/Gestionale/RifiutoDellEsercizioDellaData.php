<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * I rifiuti di `EsercizioDellaData`: la data non ha un esercizio dove andare (1095), il condominio non ha un esercizio in corso (1121 (e)), ne ha più di
 * uno (scettico della tappa 1, B3). Non sono difetti ma risposte per chi registra: arrivano alla pagina come un errore del modulo, sotto il codice, con
 * la frase (1125), anche quando il punto che scrive non li intercetta, e non vanno nel registro degli errori.
 */
abstract class RifiutoDellEsercizioDellaData extends RuntimeException
{
    /** Il codice stabile, la chiave dell'errore nel modulo della pagina. */
    abstract public function codice(): string;

    /** L'errore per il modulo della pagina: sotto la chiave del codice, con la frase. */
    public function perLaPagina(): ValidationException
    {
        return ValidationException::withMessages([$this->codice() => $this->getMessage()]);
    }

    /** Una pagina che non lo intercetta lo riceve lo stesso come errore del modulo, non come «Server Error» (decisioni 1125, 1131). */
    public function render(Request $request): Response
    {
        return app(ExceptionHandler::class)->render($request, $this->perLaPagina());
    }

    /** Non è un difetto: non si scrive nel registro degli errori. */
    public function report(): void {}
}
