<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\PianoConto;

use App\Services\Gestionale\GestioneDelPianoDeiConti;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePianoContoRequest extends FormRequest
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
            'descrizione'         => 'required|string|max:255',
            'note'                => 'sometimes|nullable|string',
            // La gestione è di questo condominio: quella di un altro, mandata con una richiesta costruita, darebbe al suo preventivo e al suo
            // riparto le voci di un piano che non è loro.
            // Quando cambia, la gestione nuova non ha già un piano dei conti e nessun piano rate chiede le voci di questo (`GestioneDelPianoDeiConti`);
            // quando resta la sua, il resto si salva anche se sulla gestione ce ne sono già due.
            'gestione_id'         => ['bail', 'required', 'integer', Rule::exists('gestioni', 'id')->where('condominio_id', $this->route('condominio')->id),
                function (string $campo, mixed $valore, \Closure $rifiuta) {
                    $piano = $this->route('pianoConto');
                    if ((int) $valore === (int) $piano->gestione_id) {
                        return;
                    }
                    $frase = GestioneDelPianoDeiConti::occupata((int) $valore, (int) $piano->id) ?? GestioneDelPianoDeiConti::voceNeiPianiRate($piano);
                    if ($frase !== null) {
                        $rifiuta($frase);
                    }
                }],
        ];
    }

    public function messages(): array
    {
        return [
            'gestione_id.exists' => 'La gestione scelta non è di questo condominio.',
        ];
    }
}
