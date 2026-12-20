<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Anagrafica;

use App\Services\Anagrafiche\CardElencoAnagrafiche;
use App\Traits\OrdinaElenco;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnagraficaIndexRequest extends FormRequest
{
    use OrdinaElenco;

    /**
     * ⚠️ Fuori «Contatti» e «Condomini», che contengono elenchi: senza scegliere quale voce faccia
     * da chiave, l'ordinamento sarebbe per **quante** ce ne sono.
     */
    public static function colonneOrdinabili(): array
    {
        return [
            'nome'      => 'nome',
            'indirizzo' => 'indirizzo',
        ];
    }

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
        return array_merge([
            'page'             => ['sometimes', 'integer', 'min:1'],
            'per_page'         => ['sometimes', 'integer'],
            'nome'             => ['sometimes', 'string', 'max:255'],
            // «Guardale» dell'avviso: solo chi non ha più un'unità nel suo condominio (`AnagraficaController::senzaUnita`).
            'senza_unita'      => ['sometimes', 'nullable', 'boolean'],
            'filtro'           => ['sometimes', 'nullable', 'string', Rule::in(CardElencoAnagrafiche::FILTRI)],
        ], self::regoleOrdinamento(array_keys(self::colonneOrdinabili())));
    }
}
