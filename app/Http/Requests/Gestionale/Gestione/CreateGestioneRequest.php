<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Gestione;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @method bool merge(string $key)
 * @method bool input(string $key)
 * @method \Illuminate\Routing\Route|null route(string|null $param = null, mixed $default = null)
 */
class CreateGestioneRequest extends FormRequest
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
            'nome'                => 'required|string|max:255', 
            'descrizione'         => 'nullable|string|max:255',
            'data_inizio'         => 'required|date',
            // Coda 1037 (decisioni 1298 e 1348): la fine di una straordinaria si può lasciare vuota, e i lavori restano in corso finché non si chiudono.
            'data_fine'           => 'nullable|required_if:tipo,ordinaria|date|after_or_equal:data_inizio',
            'tipo'                => 'required|string|in:ordinaria,straordinaria',
            'attiva'              => 'required|boolean',
            'note'                => 'sometimes|nullable|string',
            'condominio_id'       => ['required', 'integer', Rule::exists('condomini', 'id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['data_fine.required_if' => 'La gestione ordinaria ha una data di fine: quella dell\'anno che copre.'];
    }

    /**
     * Prepare data before validation.
     * Uppercases relevant string fields and merges condominio_id from route.
     */
    protected function prepareForValidation()
    {
        $this->merge([
            'condominio_id'  => $this->route('condominio')->id,
            'attiva'         => true,
        ]);
    }
}
