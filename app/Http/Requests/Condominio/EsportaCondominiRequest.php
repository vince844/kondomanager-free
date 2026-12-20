<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Condominio;

use App\Services\Condomini\CardElencoCondomini;
use App\Support\Elenchi\ColonneCondomini;
use App\Support\Elenchi\EsportaElenco;
use Illuminate\Foundation\Http\FormRequest;

/**
 * L'esportazione di tutto l'elenco dei condomini (decisione 1466): le regole della pagina ({@see CardElencoCondomini::regole()}), più il
 * formato, le colonne della stampa e il foglio.
 */
class EsportaCondominiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Il permesso è nel controller, come nella pagina.
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge(CardElencoCondomini::regole(), EsportaElenco::regole(new ColonneCondomini()));
    }
}
