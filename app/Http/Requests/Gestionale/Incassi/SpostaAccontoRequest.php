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
 * Il modulo «Sposta l'acconto» (Coda 1078): la gestione dove va, quanto, quando e una nota. Le regole di dominio (l'acconto basta, la destinazione ha
 * quote, le rate sono emesse) stanno nell'azione: qui la forma. L'importo arriva come stringa italiana e diventa centesimi **una volta**, qui al confine.
 */
class SpostaAccontoRequest extends FormRequest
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
            'gestione_id' => ['required', 'integer', Rule::exists('gestioni', 'id')->where('condominio_id', $this->idDelCondominio())],
            'importo'     => ['required', 'string'],
            // «Oggi» nel fuso dell'utente (DateHelper), non del server in UTC.
            'data'        => ['required', 'date', 'before_or_equal:' . DateHelper::oggiUtente()],
            'nota'        => ['nullable', 'string', 'max:500'],
            // Coda 1092 (decisione 1381): con una data prima di versamenti già registrati, lo spostamento paga le rate di quel giorno e quelli dopo si
            // rimettono in ordine, solo se la proposta è quella che la finestra ha mostrato (l'impronta).
            'rimetti_in_ordine' => ['nullable', 'boolean'],
            'impronta_ordine'   => ['nullable', 'required_if_accepted:rimetti_in_ordine', 'string', 'regex:/^[0-9a-f]{64}$/'],
            // La scelta «Sulle rate di oggi» della finestra, detta: senza nessuna delle due, se lo spostamento farebbe cambiare rata a versamenti dopo, il
            // server non sceglie al posto dell'amministratore (lente «decide l'amministratore» della chiusura della 1.13.0-beta.4, R1).
            'sulle_rate_di_oggi' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'impronta_ordine.*' => 'Non riesco a rimettere in ordine: chiudi la finestra e riprova.',
            'gestione_id.exists' => 'La gestione scelta non è di questo condominio.',
            'gestione_id.required' => 'Scegli la gestione dove va l\'acconto.',
            'importo.required'     => 'Indica l\'importo da spostare.',
            'data.required'        => 'Indica la data dello spostamento.',
            'data.before_or_equal' => 'La data dello spostamento non può essere futura.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->input('importo') !== null && $this->importoCents() <= 0) {
                $validator->errors()->add('importo', 'L\'importo dello spostamento deve essere maggiore di zero.');
            }
        });
    }

    public function importoCents(): int
    {
        return (int) MoneyHelper::toCents((string) $this->input('importo'));
    }
}
