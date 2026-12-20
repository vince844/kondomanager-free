<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Comunicazione;

use App\Enums\Permission;
use App\Rules\CondominioDellUtente;
use App\Support\Allegati\RegoleAllegati;
use App\Support\TestoFormattato;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\Auth;

/**
 * @method bool merge(string $key)
 */
class CreateUserComunicazioneRequest extends FormRequest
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
            'subject'       => 'required|string|max:255',
            'description'   => 'required|string',
            'priority'      => 'required|string',
            'is_featured'   => 'required|boolean',
            'is_published'  => 'required|boolean',
            'is_approved'   => 'required|boolean',
            'is_private'    => 'sometimes|boolean',
            'created_by'    => 'required|exists:users,id',
            'condomini_ids' => ['required', 'array'],
            // Non basta che il condominio esista (giro di sicurezza della 1.11.0-beta.39, Coda 184):
            // deve essere uno dei condomìni dell'utente, altrimenti la comunicazione finisce nella
            // bacheca di un palazzo a cui non appartiene.
            // `integer` prima di tutto: un elemento-array arriverebbe ad attach() come «chiave = id da
            // collegare», e la chiave non la controlla nessuno.
            'condomini_ids.*' => ['bail', 'integer', Rule::exists('condomini', 'id'), new CondominioDellUtente()],
            ...RegoleAllegati::regoleValidazioneFile(obbligatorio: false),
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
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

    /**
     * Prepare the data for validation.
     *
     * @return void
     */
    public function prepareForValidation(): void
    {
        // Il testo del condòmino passa dalla stessa pulizia di quello dello studio (`TestoFormattato`): la descrizione
        // la legge anche l'editor dello studio, che la mostra come HTML.
        if ($this->has('description') && is_string($this->input('description'))) {
            $this->merge([
                'description' => TestoFormattato::sanifica($this->input('description')),
            ]);
        }

        $user = Auth::user();

        $this->merge([
            'created_by'   => $user->id,
            'is_approved'  => $user->hasPermissionTo(Permission::PUBLISH_COMUNICAZIONI->value),
            'is_published' => $user->hasPermissionTo(Permission::PUBLISH_COMUNICAZIONI->value),
        ]);
    }

    /**
    * Get custom attributes for validator errors.
    *
    * @return array<string, string>
    */
    public function attributes()
    {
        return [
            'subject'       => __('validation.attributes.comunicazioni.subject'),
            'description'   => __('validation.attributes.comunicazioni.description'),
            'is_published'  => __('validation.attributes.comunicazioni.is_published'),
            'priority'      => __('validation.attributes.comunicazioni.priority'),
            'condomini_ids' => __('validation.attributes.comunicazioni.condomini_ids'),
        ];
    }
}
