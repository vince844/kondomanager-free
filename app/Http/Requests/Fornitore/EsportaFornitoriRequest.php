<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Fornitore;

use App\Support\Elenchi\ColonneFornitori;
use App\Support\Elenchi\EsportaElenco;

/**
 * L'esportazione di tutto l'elenco dei fornitori (decisione 1466): le regole della pagina, più il formato, le colonne della stampa e il foglio.
 * Una categoria che non c'è più rimanda all'elenco con l'avviso, come la pagina.
 */
class EsportaFornitoriRequest extends FornitoreIndexRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), EsportaElenco::regole(new ColonneFornitori()));
    }
}
