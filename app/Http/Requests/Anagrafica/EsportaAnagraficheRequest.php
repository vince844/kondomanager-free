<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Anagrafica;

use App\Support\Elenchi\ColonneAnagrafiche;
use App\Support\Elenchi\EsportaElenco;

/**
 * L'esportazione di tutto l'elenco delle anagrafiche (decisione 1466): le regole della pagina, più il formato, le colonne della stampa e il
 * foglio. `condominio_id[]` non si valida, come nella pagina: lo pulisce `CardElencoAnagrafiche::condominiDelFiltro()`.
 */
class EsportaAnagraficheRequest extends AnagraficaIndexRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), EsportaElenco::regole(new ColonneAnagrafiche()));
    }
}
