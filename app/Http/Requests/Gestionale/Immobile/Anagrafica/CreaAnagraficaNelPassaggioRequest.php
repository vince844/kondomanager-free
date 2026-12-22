<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Immobile\Anagrafica;

use App\Http\Requests\Anagrafica\CreateAnagraficaRequest;
use App\Support\TestoDelModulo;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Str;

/**
 * «Crea nuova anagrafica» dal modulo di «Registra passaggio» (`PassaggioController::creaAnagrafica()`).
 *
 * Le regole e la preparazione dei dati sono quelle dell'anagrafica del pannello, ereditate: un'email o un codice
 * fiscale già usati si fermano allo stesso modo. Cambia solo chi può: questa è una pagina del gestionale del
 * condominio, che si apre con l'accesso al pannello e non ha permessi propri (decisione 138.2); la richiesta del
 * pannello chiede invece «Crea anagrafiche» alla policy, prima delle regole.
 *
 * Coda 1248: il codice fiscale ha la forma di un codice fiscale (la finestra lo mostra in maiuscolo, e così si scrive), e i messaggi parlano dei campi della
 * finestra. Chi un codice fiscale non ce l'ha lascia il campo vuoto.
 */
class CreaAnagraficaNelPassaggioRequest extends CreateAnagraficaRequest
{
    public function authorize(): Response
    {
        return Response::allow();
    }

    public function rules(): array
    {
        $regole = parent::rules();
        $regole['codice_fiscale'] = ['regex:/^([0-9]{11}|[A-Z0-9]{16})$/', ...explode('|', $regole['codice_fiscale'])];

        return $regole;
    }

    protected function prepareForValidation()
    {
        parent::prepareForValidation();
        $this->merge(['codice_fiscale' => TestoDelModulo::riscrivi($this->input('codice_fiscale'), fn ($v) => ($cf = Str::upper(preg_replace('/\s+/', '', (string) $v))) !== '' ? $cf : null)]);
    }

    public function messages()
    {
        return [
            'nome.required'        => 'Scrivi il nome e il cognome, o la ragione sociale.',
            'indirizzo.required'   => 'Scrivi l\'indirizzo: serve per le convocazioni e le lettere.',
            'codice_fiscale.regex' => 'Il codice fiscale ha 16 lettere e cifre, o 11 cifre se è di una società. Se non ce l\'hai, lascialo vuoto.',
        ] + parent::messages();
    }
}
