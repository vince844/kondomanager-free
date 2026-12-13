<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Gestione;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGestioneRequest extends FormRequest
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
            // Coda 1037 (decisione 1348 (2)): la fine di una straordinaria si scrive solo con «Chiudi i lavori» e si toglie con «Riapri i lavori», che
            // dicono prima le cifre del conguaglio; qui non arriva. Una straordinaria che diventa ordinaria la chiede, una ordinaria che diventa
            // straordinaria la tiene se c'è.
            'data_fine'           => $this->restaStraordinaria() ? 'exclude' : 'nullable|required_if:tipo,ordinaria|date|after_or_equal:data_inizio',
            'tipo'                => 'required|string|in:ordinaria,straordinaria',
            'note'                => 'sometimes|nullable|string',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['data_fine.required_if' => 'La gestione ordinaria ha una data di fine: quella dell\'anno che copre.'];
    }

    /** La gestione è straordinaria e resta tale: la fine non si cambia da qui. */
    private function restaStraordinaria(): bool
    {
        $gestione = $this->route('gestione');

        return $gestione instanceof \App\Models\Gestione && $gestione->tipo === 'straordinaria' && $this->input('tipo') === 'straordinaria';
    }
}
