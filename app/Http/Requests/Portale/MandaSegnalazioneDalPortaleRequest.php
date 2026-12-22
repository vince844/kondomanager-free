<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Portale;

use App\Models\Segnalazione;
use App\Support\Allegati\RegoleAllegati;
use App\Support\Portale\SegnalazioniDelPortale;
use App\Support\TestoFormattato;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * «Manda la segnalazione» della finestra del portale (1.13.0-beta.5, tappa 12): ciò che manda `SegnalazioneDaMandare` di F. Il titolo e il
 * testo, «Dove» (M1), «È urgente?» (scelta B4: sì è `urgente`, no è `media`), «Chi la vede» (falso: solo lo studio, la privata) e le foto. Il
 * palazzo non arriva dal modulo: è quello dell'indirizzo (`?condominio=`), che il telaio ha già controllato.
 */
class MandaSegnalazioneDalPortaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('create', Segnalazione::class);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'titolo' => ['required', 'string', 'max:120'],
            'descrizione' => ['required', 'string', 'max:5000'],
            'dove' => ['required', 'string', Rule::in(array_keys(SegnalazioniDelPortale::DOVE))],
            // «Altro» in «Dove» chiede il posto a parole (decisione 1601); con le altre parti il testo non conta e non si salva.
            'dove_altro' => ['nullable', 'required_if:dove,altro', 'string', 'max:60'],
            'urgente' => ['required', 'boolean'],
            'pubblica' => ['required', 'boolean'],
        ] + RegoleAllegati::regoleValidazioneFile(obbligatorio: false);
    }

    /** @return array<int, \Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->hasFile('allegati')) {
                return;
            }
            if ($errore = RegoleAllegati::erroreSpazio((array) $this->file('allegati', []))) {
                $validator->errors()->add('allegati', $errore);
            }
        }];
    }

    /** Il testo passa dalla stessa pulizia di quello dello studio: lo legge anche l'editor del pannello. */
    protected function prepareForValidation(): void
    {
        foreach (['titolo', 'descrizione', 'dove_altro'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => trim($this->input($campo))]);
            }
        }
        if (is_string($this->input('descrizione'))) {
            $this->merge(['descrizione' => TestoFormattato::sanifica($this->input('descrizione'))]);
        }
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'titolo' => __('validation.attributes.segnalazioni.subject'),
            'descrizione' => __('validation.attributes.segnalazioni.description'),
            'dove' => mb_strtolower(__('portale.segnalazioni.finestra.gruppi.dove')),
            'dove_altro' => mb_strtolower(__('portale.segnalazioni.finestra.dove_altro_etichetta')),
            'urgente' => mb_strtolower(__('portale.segnalazioni.finestra.gruppi.urgente')),
            'pubblica' => mb_strtolower(__('portale.segnalazioni.finestra.gruppi.chi')),
        ];
    }
}
