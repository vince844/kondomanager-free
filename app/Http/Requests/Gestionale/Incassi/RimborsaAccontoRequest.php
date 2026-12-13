<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Incassi;

use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Il modulo «Rimborsa l'acconto» (Coda 1078): la cassa da cui esce il denaro, quanto, quando e una nota; con un acconto di due parti anche quanto viene
 * da quella per l'anno dopo (`di_cui_anno_dopo`, decisione 1365 (2)). Le regole di dominio (l'acconto basta, la cassa ha capienza, la divisione sta
 * nelle due parti) stanno nell'azione: qui la forma. Gli importi diventano centesimi **una volta**, qui al confine.
 */
class RimborsaAccontoRequest extends FormRequest
{
    /** La persona di un altro condominio risponde 404 prima che il modulo si legga (la regola del pagante, `Anagrafica::delCondominio`). */
    public function authorize(): bool
    {
        $condominio = $this->route('condominio');
        $anagrafica = $this->route('anagrafica');
        abort_unless($condominio !== null && $anagrafica !== null && Anagrafica::delCondominio((int) (is_object($condominio) ? $condominio->id : $condominio))
            ->whereKey(is_object($anagrafica) ? $anagrafica->id : $anagrafica)->exists(), 404);

        return true;
    }

    private function idDelCondominio(): int
    {
        $condominio = $this->route('condominio');

        return (int) (is_object($condominio) ? $condominio->id : $condominio);
    }

    public function rules(): array
    {
        return [
            // Dentro il condominio anche qui, non solo nell'azione (la lente sicurezza della chiusura della 1.13.0-beta.3): se l'azione cambia, il controllo resta.
            'cassa_id' => ['required', 'integer', Rule::exists('casse', 'id')->where('condominio_id', $this->idDelCondominio())],
            'importo'  => ['required', 'string'],
            // «Oggi» nel fuso dell'utente (DateHelper), non del server in UTC.
            'data'     => ['required', 'date', 'before_or_equal:' . DateHelper::oggiUtente()],
            'nota'     => ['nullable', 'string', 'max:500'],
            // Solo con un acconto di due parti: la finestra lo manda sempre, e senza l'azione non sceglie al posto dell'amministratore.
            'di_cui_anno_dopo' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'cassa_id.exists' => 'La cassa scelta non è di questo condominio.',
            'cassa_id.required'    => 'Scegli la cassa da cui esce il denaro.',
            'importo.required'     => 'Indica l\'importo rimborsato.',
            'data.required'        => 'Indica la data del rimborso.',
            'data.before_or_equal' => 'La data del rimborso non può essere futura.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->input('importo') !== null && $this->importoCents() <= 0) {
                $validator->errors()->add('importo', 'L\'importo del rimborso deve essere maggiore di zero.');
            }
        });
    }

    public function importoCents(): int
    {
        return (int) MoneyHelper::toCents((string) $this->input('importo'));
    }

    /** Quanto del rimborso viene dalla parte per l'anno dopo, in centesimi; null se il modulo non lo dice. */
    public function diCuiAnnoDopoCents(): ?int
    {
        $diCui = $this->input('di_cui_anno_dopo');

        return $diCui === null || $diCui === '' ? null : (int) MoneyHelper::toCents((string) $diCui);
    }
}
