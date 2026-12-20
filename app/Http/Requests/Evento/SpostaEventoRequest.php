<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Evento;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Un evento trascinato nel calendario dell'agenda (Coda 1055): solo le date nuove e, per una serie, quale data si è presa e che cosa si sposta. Il permesso
 * lo chiede il controller (`EventoPolicy::sposta`).
 */
class SpostaEventoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $diUnaSerie = $this->route('evento')?->recurrence_id !== null;

        return [
            'start_time' => ['required', 'date_format:Y-m-d\TH:i'],
            'end_time' => ['required', 'date_format:Y-m-d\TH:i', 'after:start_time'],
            'mode' => [Rule::requiredIf($diUnaSerie), 'nullable', Rule::in(['only_this', 'all'])],
            'occurrence_date' => [Rule::requiredIf($diUnaSerie), 'nullable', 'date'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'start_time' => __('validation.attributes.eventi.start_time'),
            'end_time' => __('validation.attributes.eventi.end_time'),
        ];
    }
}
