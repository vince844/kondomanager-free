<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Allegati;

use App\Services\Allegati\CardElencoAllegati;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AllegatiIndexRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // La linguetta (decisione 971): i valori sono quelli dei collegamenti di prima, come «Modera» dell'Action inbox.
            'stato'         => ['sometimes', 'nullable', 'string', Rule::in(CardElencoAllegati::STATI)],
            // Con «elemento» il tipo è obbligatorio: una segnalazione e una comunicazione possono avere lo stesso numero.
            'tipo'          => ['nullable', 'required_with:elemento', 'string', 'in:segnalazioni,comunicazioni'],
            'condominio_id' => ['sometimes', 'nullable', 'integer', 'exists:condomini,id'],
            // Un elemento solo (la segnalazione o la comunicazione, col suo tipo): da lì arriva «Modera gli allegati» dell'Action inbox.
            'elemento'      => ['sometimes', 'nullable', 'integer', 'min:1'],
            'autore'        => ['sometimes', 'nullable', 'string', 'max:255'],
            'dal'           => ['sometimes', 'nullable', 'date'],
            'al'            => ['sometimes', 'nullable', 'date'],
            // I valori del menu della pagina, da config/pagination.php come nei commenti: con una lista scritta qui
            // 20, 30 e 40 venivano rifiutati, e la pagina tornava all'inizio senza i filtri.
            'per_page'      => ['sometimes', 'nullable', 'integer', Rule::in(config('pagination.consentite', [10, 15, 20, 30, 40, 50, 100]))],
            // La pagina nuova (decisione 940): le regole sono in `CardElencoAllegati`.
            'cerca'         => ['sometimes', 'nullable', 'string', 'max:255'],
            // Anche la card e la voce di prima («Da approvare», «Pubblicati»): un segnalibro le ha ancora, e diventano la linguetta.
            'card'          => ['sometimes', 'nullable', 'string', Rule::in([...CardElencoAllegati::CARD, ...CardElencoAllegati::CARD_DI_PRIMA])],
            'filtri'        => ['sometimes', 'nullable', 'array'],
            'filtri.*'      => ['string', Rule::in([...CardElencoAllegati::filtri(), ...CardElencoAllegati::FILTRI_DI_PRIMA])],
            // Gli allegati scelti, per lo ZIP: chi guarda ne scarica solo quelli che può vedere.
            'ids'           => ['sometimes', 'nullable', 'array', 'max:1000'],
            'ids.*'         => ['integer', 'min:1'],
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
        return CardElencoAllegati::daiParametriDiPrima($this->validated());
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->route('admin.allegati.index');
    }
}
