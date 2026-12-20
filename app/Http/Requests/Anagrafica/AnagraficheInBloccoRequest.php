<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Anagrafica;

use App\Support\Elenchi\ColonneAnagrafiche;
use App\Support\Elenchi\EsportaElenco;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Le persone scelte nell'elenco «Anagrafiche» per un'azione in blocco (decisioni 941 e 943): al massimo la pagina, 100
 * righe. Il condominio serve ad «Aggiungi» e «Togli», non all'esportazione. Chi si può toccare lo dice la regola della
 * scheda, persona per persona, in `AnagraficheInBlocco`.
 */
class AnagraficheInBloccoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Il permesso è per persona (`AnagraficaPolicy`), nel servizio.
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $regole = [
            'ids'   => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
        ];

        if (! $this->routeIs('*.anagrafiche.esporta-in-blocco')) {
            $regole['condominio_id'] = ['required', 'integer', 'exists:condomini,id'];
        } else {
            // Il formato (CSV se manca, come prima), le colonne della stampa e il foglio (decisione 1466).
            $regole += EsportaElenco::regole(new ColonneAnagrafiche(), formatoFacoltativo: true);
        }

        return $regole;
    }
}
