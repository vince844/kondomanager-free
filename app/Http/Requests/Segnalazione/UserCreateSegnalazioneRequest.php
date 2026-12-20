<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Segnalazione;

use App\Enums\Permission;
use App\Models\Segnalazione;
use App\Support\Allegati\RegoleAllegati;
use App\Support\TestoFormattato;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * @method bool merge(string $key)
 */
class UserCreateSegnalazioneRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Solo in modifica, e prima delle regole (giro di sicurezza della 1.11.0-beta.39): la regola
        // su `condominio_id` ammette il condominio attuale della segnalazione, e validando per
        // primi chiunque saprebbe in quale palazzo sta una segnalazione che non può toccare. In
        // creazione non c'è un record, e il permesso lo controlla il controller.
        $segnalazione = $this->route('segnalazione');

        if ($segnalazione instanceof Segnalazione) {
            Gate::authorize('update', $segnalazione);
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $regole = [
            'subject'       => 'required|string|max:255',
            'description'   => 'required|string',
            'priority'      => 'required|string',
            'stato'         => 'required|string',
            'is_private'    => 'sometimes|boolean',
            'condominio_id' => [
                'required',
                'integer',
                Rule::exists('condomini', 'id'),
                // The reporter may only open a segnalazione for a condominio they belong to, not
                // for any existing building id. Updating one already filed in a condominio the
                // author no longer belongs to (the admin can remove a pivot row at any time) is
                // still allowed as long as the building doesn't change: this is the same request
                // class for store() and update(), and the author's own edit form pre-fills this
                // field with the record's current value — rejecting it would corrupt data (the
                // only way through the UI would be moving the segnalazione into another building).
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $user = Auth::user();
                    $belongs = $user?->anagrafica?->condomini()->whereKey($value)->exists() ?? false;

                    if ($belongs) {
                        return;
                    }

                    $segnalazione = $this->route('segnalazione');
                    if ($segnalazione instanceof Segnalazione && (int) $value === (int) $segnalazione->condominio_id) {
                        return;
                    }

                    $fail(__('validation.exists', [
                        'attribute' => __('validation.attributes.segnalazioni.condominio_id'),
                    ]));
                },
            ],
        ];

        // Coda 303: autore, approvazione e pubblicazione si calcolano solo alla creazione, dal
        // permesso di chi crea. In modifica le tre chiavi non hanno regola e non entrano in
        // `validated()`: chi modifica la segnalazione di un altro (con un ruolo su misura) non ne
        // diventa l'autore, e la modifica non la approva né la ritira (decisione 127.2). Qui anche
        // la pubblicazione, perché dal portale non arriva dal modulo: è lo stesso calcolo
        // dell'approvazione.
        if (! $this->inModifica()) {
            $regole['created_by'] = 'required|exists:users,id';
            $regole['is_approved'] = 'required|boolean';
            $regole['is_published'] = 'required|boolean';
            $regole += RegoleAllegati::regoleValidazioneFile(obbligatorio: false);
        }

        return $regole;
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->inModifica() || $validator->errors()->isNotEmpty() || ! $this->hasFile('allegati')) {
                return;
            }

            if ($errore = RegoleAllegati::erroreSpazio((array) $this->file('allegati', []))) {
                $validator->errors()->add('allegati', $errore);
            }
        }];
    }

    /** La stessa richiesta serve la creazione e la modifica: in modifica la rotta porta il record. */
    private function inModifica(): bool
    {
        return $this->route('segnalazione') instanceof Segnalazione;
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

        if ($this->inModifica()) {
            return;
        }

        $user = Auth::user();

        $this->merge([
            'created_by'   => $user->id,
            'is_approved'  => $user->hasPermissionTo(Permission::PUBLISH_SEGNALAZIONI->value),
            'is_published' => $user->hasPermissionTo(Permission::PUBLISH_SEGNALAZIONI->value),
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
            'subject'       => __('validation.attributes.segnalazioni.subject'),
            'description'   => __('validation.attributes.segnalazioni.description'),
            'priority'      => __('validation.attributes.segnalazioni.priority'),
            'stato'         => __('validation.attributes.segnalazioni.stato'),
            'condominio_id' => __('validation.attributes.segnalazioni.condominio_id'),
        ];
    }
}
