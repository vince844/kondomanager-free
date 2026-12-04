<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Allegati;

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
            'stato'         => ['sometimes', 'nullable', 'string', 'in:in_attesa,pubblicato'],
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
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->route('admin.allegati.index');
    }
}
