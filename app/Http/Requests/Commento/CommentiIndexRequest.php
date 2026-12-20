<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Commento;

use App\Services\Commenti\CardElencoCommenti;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * I filtri della pagina «Commenti» del pannello (Coda 657): gli stessi di quella degli allegati, con lo stato «nascosto».
 */
class CommentiIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Chi apre la pagina lo dice `RegoleCommenti::puoAprirePagina`, nel controller.
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // La linguetta (decisione 971): i valori sono quelli del commento, come nei collegamenti di prima.
            'stato'         => ['sometimes', 'nullable', 'string', Rule::in(CardElencoCommenti::STATI)],
            // Con «elemento» il tipo è obbligatorio: una segnalazione e una comunicazione possono avere lo stesso numero.
            'tipo'          => ['nullable', 'required_with:elemento', 'string', 'in:segnalazioni,comunicazioni'],
            'condominio_id' => ['sometimes', 'nullable', 'integer', 'exists:condomini,id'],
            // Un elemento solo (la segnalazione o la comunicazione, col suo tipo): da lì arriva «Modera i commenti» dell'Action inbox.
            'elemento'      => ['sometimes', 'nullable', 'integer', 'min:1'],
            'autore'        => ['sometimes', 'nullable', 'string', 'max:255'],
            'dal'           => ['sometimes', 'nullable', 'date'],
            'al'            => ['sometimes', 'nullable', 'date'],
            'per_page'      => ['sometimes', 'nullable', 'integer', Rule::in(config('pagination.consentite', [10, 15, 25, 50, 100]))],
            // La pagina nuova (decisione 940): le regole sono in `CardElencoCommenti`.
            'cerca'         => ['sometimes', 'nullable', 'string', 'max:255'],
            // Anche le card e la voce di prima («In attesa», «Nascosti», «Pubblicati»): un segnalibro le ha ancora, e diventano la linguetta.
            'card'          => ['sometimes', 'nullable', 'string', Rule::in([...CardElencoCommenti::CARD, ...CardElencoCommenti::CARD_DI_PRIMA])],
            'filtri'        => ['sometimes', 'nullable', 'array'],
            'filtri.*'      => ['string', Rule::in([...CardElencoCommenti::filtri(), ...CardElencoCommenti::FILTRI_DI_PRIMA])],
        ];
    }

    /**
     * I filtri validati nella forma della pagina nuova: i collegamenti di prima (`tipo`, `autore`, come quello dell'Action
     * inbox) diventano voci del menu e ricerca; `stato` resta, ed è la linguetta.
     *
     * @return array<string, mixed>
     */
    public function filtriDellaPagina(): array
    {
        return CardElencoCommenti::daiParametriDiPrima($this->validated());
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->route('admin.commenti.index');
    }
}
