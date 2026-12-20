<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Segnalazione;

use App\Http\Controllers\Segnalazioni\SegnalazioneController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Le segnalazioni scelte nell'elenco per un'azione in blocco (decisioni 941 e 943): al massimo la pagina, 100 righe, e il
 * valore che l'azione chiede. Quali si possono toccare lo dice il permesso della scheda, segnalazione per segnalazione, in
 * `SegnalazioniInBlocco`.
 */
class SegnalazioniInBloccoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Il permesso è per segnalazione (`SegnalazionePolicy`), nel servizio.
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
            $this->routeIs('*.segnalazioni.stato-in-blocco') => ['valore' => ['required', 'string', Rule::in(SegnalazioneController::STATI)]],
            $this->routeIs('*.segnalazioni.priorita-in-blocco') => ['valore' => ['required', 'string', Rule::in(SegnalazioneController::PRIORITA)]],
            $this->routeIs('*.segnalazioni.assegna-in-blocco') => ['assigned_to' => ['present', 'nullable', 'integer', 'exists:users,id']],
            $this->routeIs('*.segnalazioni.evidenza-in-blocco') => ['in_evidenza' => ['required', 'boolean']],
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'valore.in' => $this->routeIs('*.segnalazioni.priorita-in-blocco') ? __('segnalazioni.quick.invalid_priority') : __('segnalazioni.quick.invalid_status'),
            'assigned_to.integer' => __('segnalazioni.assignment.not_found'),
            'assigned_to.exists' => __('segnalazioni.assignment.not_found'),
        ];
    }
}
