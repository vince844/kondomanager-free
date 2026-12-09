<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'ultima linea della guardia comune (progetto dell'apertura, sezione 2, parte 3): una scrittura, una riga o un saldo in un esercizio approvato o
 * bloccato, o una scrittura con la data nel periodo di uno di loro (decisione 1129). Non è un messaggio per la pagina ma un difetto: il punto che scrive
 * doveva chiedere prima l'esercizio della data (`EsercizioDellaData`) o rifiutare con una frase sua. Per questo è una `LogicException`, e resta nel
 * registro degli errori.
 *
 * A chi registra però non arriva un «Server Error» (decisione 1131): la pagina la riceve come un errore del modulo, con la frase che dice l'esercizio.
 */
final class ScritturaInEsercizioChiusoException extends LogicException
{
    /** La chiave dell'errore nel modulo della pagina. */
    public const CODICE = 'esercizio_chiuso_alla_scrittura';

    public function __construct(
        public readonly string $esercizio,
        public readonly string $stato,
        public readonly string $cosa,
        /** La data della scrittura, Y-m-d, quando il rifiuto viene dalla data (decisione 1129) e non dall'esercizio della scrittura. */
        public readonly ?string $data = null,
    ) {
        parent::__construct(self::frase($esercizio, $stato, $data) . " ({$cosa}).");
    }

    /** La data di una scrittura cade nel periodo di un esercizio approvato o bloccato, qualunque sia il suo esercizio (decisione 1129). */
    public static function perLaData(string $esercizio, string $stato, string $giorno, string $cosa): self
    {
        return new self($esercizio, $stato, $cosa, $giorno);
    }

    /** La frase per chi registra, senza il dettaglio tecnico di che cosa si stava scrivendo. */
    public function frasePerLaPagina(): string
    {
        return self::frase($this->esercizio, $this->stato, $this->data) . '.';
    }

    /** Alla pagina come errore del modulo, mai come «Server Error» (decisione 1131); il registro degli errori la tiene lo stesso. */
    public function render(Request $request): Response
    {
        return app(ExceptionHandler::class)->render($request, ValidationException::withMessages([self::CODICE => $this->frasePerLaPagina()]));
    }

    private static function frase(string $esercizio, string $stato, ?string $data): string
    {
        if ($data !== null) {
            return 'Il ' . CarbonImmutable::parse($data)->format('d/m/Y') . " è nel periodo dell'esercizio «{$esercizio}», {$stato}: con questa data non si registra più niente";
        }

        return "L'esercizio «{$esercizio}» è {$stato}: non accetta più registrazioni";
    }
}
