<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Anagrafica;

use App\Support\DataDelModulo;
use App\Support\TestoDelModulo;
use App\Models\Anagrafica;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * @method bool filled(string $key)
 * @method bool merge(string $key)
 * @method bool input(string $key)
 */
class CreateUserAnagraficaRequest extends FormRequest
{
    /**
     * «Benvenuto» crea l'anagrafica di chi non ce l'ha ancora; le volte dopo, finché lo studio non la collega a un condominio, ne cambia solo i
     * campi della pagina (decisione 987). Chi è collegato riceve il rifiuto, prima dei campi: da qui non nasce una seconda anagrafica e non si
     * ricollegano i condomini dell'invito (Coda 201). La rotta sta fuori da `CheckHasAnagrafica` proprio perché serve a chi non l'ha.
     */
    public function authorize(): bool
    {
        $utente = $this->user();
        if ($utente === null) {
            return false;
        }
        $anagrafica = Anagrafica::where('user_id', $utente->getKey())->first();

        return $anagrafica === null || ! $anagrafica->condomini()->exists();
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
            'indirizzo'           => 'required|string|max:255',
            // Un salvataggio successivo di «Benvenuto» (la 987 del registro delle decisioni) non si scontra con l'anagrafica dell'account stesso.
            'email'               => ['nullable', 'string', 'lowercase', 'email', 'max:255', Rule::unique(Anagrafica::class, 'email')->ignore($this->user()?->anagrafica?->id)],
            'email_secondaria'    => 'nullable|string|lowercase|email|max:255|different:email',
            'pec'                 => 'nullable|string|lowercase|email|max:255',
            'tipologia_documento' => ['nullable', Rule::in(['id_card', 'passport'])],
            'numero_documento'    => 'nullable|string|max:255',
            'codice_fiscale'      => ['nullable', 'string', 'max:255', Rule::unique(Anagrafica::class, 'codice_fiscale')->ignore($this->user()?->anagrafica?->id)],
            'telefono'            => 'nullable|string|max:255',
            'cellulare'           => 'nullable|string|max:255',
            'luogo_nascita'       => 'nullable|string|max:255',
            'scadenza_documento'  => 'nullable|date|after:today',
            'data_nascita'        => 'nullable|date|before:today',
            'note'                => 'nullable|string',
        ];
    }

    // Manipulate the date before validation
    protected function prepareForValidation()
    {

        $this->merge([
            'scadenza_documento' => DataDelModulo::leggi($this->input('scadenza_documento')),
            'data_nascita' => DataDelModulo::leggi($this->input('data_nascita')),
            'email' => TestoDelModulo::riscrivi($this->input('email'), fn ($v) => $v ? Str::lower($v) : null),
            'email_secondaria' => TestoDelModulo::riscrivi($this->input('email_secondaria'), fn ($v) => $v ? Str::lower($v) : null),
            'pec' => TestoDelModulo::riscrivi($this->input('pec'), fn ($v) => $v ? Str::lower($v) : null),
        ]);

    }
    
    public function messages()
    {
        return [
            'scadenza_documento.after' => __('validation.custom.anagrafica.after:today'),
            'data_nascita.before'      => __('validation.custom.anagrafica.before:today'),
            'codice_fiscale.unique'    => __('validation.custom.anagrafica.codice_fiscale.unique')
        ];
    }

    /**
    * Get custom attributes for validator errors.
    *
    * @return array<string, string>
    */
    public function attributes()
    {
        return [
            'nome'               => __('validation.attributes.anagrafica.nome'),
            'indirizzo'          => __('validation.attributes.anagrafica.indirizzo'),
            'scadenza_documento' => __('validation.attributes.anagrafica.scadenza_documento'),
            'data_nascita'       => __('validation.attributes.anagrafica.data_nascita'),
            'codice_fiscale'     => __('validation.attributes.anagrafica.codice_fiscale')
        ];
    }
}
