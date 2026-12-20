<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests;

use App\Support\Elenchi\ColonneCondomini;
use App\Support\Elenchi\ColonneFornitori;
use App\Support\Elenchi\EsportaElenco;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Gli elementi scelti in un elenco dello studio per un'azione in blocco (decisioni 941 e 946): al massimo la pagina, 100
 * righe, e il valore che l'azione chiede. Quali si possono toccare lo dice il permesso della card, elemento per elemento
 * (`ApplicaInBlocco`).
 */
class InBloccoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Il permesso è per elemento, con la policy del modello.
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

        return $regole + match (true) {
            $this->routeIs('*.comunicazioni.evidenza-in-blocco') => ['in_evidenza' => ['required', 'boolean']],
            $this->routeIs('*.documenti.categoria-in-blocco', '*.documenti.sposta-in-blocco') => ['categoria_id' => ['required', 'integer', 'exists:categorie_documento,id']],
            $this->routeIs('*.fornitori.categoria-in-blocco') => ['categoria_id' => ['present', 'nullable', 'integer', 'exists:categorie_fornitore,id']],
            // «Esporta» delle righe scelte (decisione 1466): il formato (CSV se manca, come prima), le colonne della stampa e il foglio.
            $this->routeIs('condomini.esporta-in-blocco') => EsportaElenco::regole(new ColonneCondomini(), formatoFacoltativo: true),
            $this->routeIs('*.fornitori.esporta-in-blocco') => EsportaElenco::regole(new ColonneFornitori(), formatoFacoltativo: true),
            default => [],
        };
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map('intval', (array) $this->validated('ids'));
    }
}
