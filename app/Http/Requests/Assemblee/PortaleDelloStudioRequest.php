<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Assemblee;

use App\Services\Assemblee\AccessoAlleAssemblee;
use Illuminate\Foundation\Http\FormRequest;

/**
 * I tre gesti dello studio sul portale (decisione 684): `acceso` e, quando si spegne o si toglie, il `motivo` (lo richiede il servizio, che sa che cosa c'era
 * prima). «Gestisce le assemblee» prima della validazione.
 */
class PortaleDelloStudioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return AccessoAlleAssemblee::gestisce($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['acceso' => ['required', 'boolean'], 'motivo' => ['nullable', 'string', 'max:2000']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['acceso.*' => 'Scegli se mostrarlo o toglierlo.', 'motivo.max' => 'Il motivo è troppo lungo: al massimo 2000 caratteri.'];
    }
}
