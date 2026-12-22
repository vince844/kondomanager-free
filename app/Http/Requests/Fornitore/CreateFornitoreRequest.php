<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Fornitore;

use App\Support\DataDelModulo;
use App\Support\TestoDelModulo;
use App\Enums\Fiscale\NaturaPercipiente;
use App\Enums\RuoloRappresentanteFornitore;
use App\Enums\Fiscale\TipoRitenuta;
use App\Http\Requests\Fornitore\Concerns\ChiedeLaNaturaDelPercipiente;
use App\Helpers\MoneyHelper;
use App\Models\Fornitore;
use App\Rules\UniqueEmailAcrossTables;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class CreateFornitoreRequest extends FormRequest
{
    use ChiedeLaNaturaDelPercipiente;

    /**
     * Il permesso prima dei campi: chi non può creare fornitori riceve il rifiuto, non l'errore sulla ragione sociale, sulla
     * partita IVA o sul codice fiscale già usati. La stessa abilità che il controller ripete (`FornitorePolicy::create`).
     */
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('create', Fornitore::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // --- Dati Base ---
            'ragione_sociale'          => 'required|string|max:255|unique:'.Fornitore::class.',ragione_sociale',
            'partita_iva'              => 'nullable|string|max:20|unique:'.Fornitore::class.',partita_iva',
            // Le lunghezze seguono le colonne, non un numero comodo — vedi UpdateFornitoreRequest.
            'codice_fiscale'           => 'nullable|string|max:20|unique:'.Fornitore::class.',codice_fiscale',
            'nazione'                  => 'nullable|string|max:50',
            'indirizzo'                => 'nullable|string|max:255',
            'comune'                   => 'nullable|string|max:100',
            'cap'                      => 'nullable|string|max:10',
            'provincia'                => 'nullable|string|max:5',

            // --- Contatti ---
            'telefono'                 => 'nullable|string|max:50',
            'cellulare'                => 'nullable|string|max:50',
            'fax'                      => 'nullable|string|max:50',
            'email'                    => ['nullable','email','max:255',new UniqueEmailAcrossTables()],
            'pec'                      => ['nullable','email','max:255','different:email',new UniqueEmailAcrossTables()],
            'sito_web'                 => 'nullable|string|max:255',
            'note'                     => 'nullable|string',
            
            // --- Dati Societari ---
            'iscrizione_cciaa'         => 'nullable|string|max:100',
            'data_iscrizione_cciaa'    => 'nullable|date',
            'capitale_sociale'         => 'nullable|integer',
            'categoria_id'             => 'nullable|integer|exists:categorie_fornitore,id',
            'codice_ateco'             => 'nullable|string|max:20',
            'numero_iscrizione_ordine' => 'nullable|string|max:100',
            'certificazione_iso'       => 'boolean',
            // Il rappresentante scelto qui nasce **con il suo ruolo**, come pretende la scheda
            // «Rappresentanti»: fino alla beta.6 questa strada faceva `attach()` senza ruolo e
            // creava una riga che la porta gemella avrebbe rifiutato — due strade per la stessa
            // cosa che davano esiti diversi.
            'anagrafica_id'            => ['nullable','integer',Rule::exists('anagrafiche', 'id')],
            'ruolo'                    => ['nullable','required_with:anagrafica_id','string',Rule::in(RuoloRappresentanteFornitore::valori())],

            // --- NUOVI CAMPI: Fatturazione e Pagamenti ---
            'iban_principale'            => 'nullable|string|max:34',
            'modalita_pagamento_default' => 'required|string|in:bonifico,mav,ri.ba,contanti',
            'giorni_scadenza'            => 'required|integer|min:0',
            
            // --- NUOVI CAMPI: Ritenuta d'Acconto ---
            // Stessa regola di UpdateFornitoreRequest, e per la stessa ragione: il riquadro si
            // dichiara «Override manuale (facoltativo)» e questi campi non possono essere
            // obbligatori. L'unico davvero necessario è `perc_ritenuta`, e solo quando non c'è un
            // `tipo_ritenuta` — perché è l'unico caso in cui `RitenutaService` non saprebbe che
            // aliquota applicare.
            'soggetto_ritenuta'          => 'boolean',
            'perc_ritenuta'              => ['nullable', Rule::requiredIf(
                fn () => $this->boolean('soggetto_ritenuta') && blank($this->input('tipo_ritenuta'))
            ), 'numeric', 'min:0', 'max:100'],
            'perc_imponibile_ritenuta'   => 'nullable|numeric|min:0|max:100',
            'codice_tributo'             => 'nullable|string|max:10',

            // --- NUOVI CAMPI: Regime Fiscale Ritenuta (v1.10, Fase 1) ---
            // Additivi ai campi legacy sopra: codice_tributo resta un override
            // motivato, la fonte di verità diventa tipo_ritenuta + natura_percipiente.
            'tipo_ritenuta'                => ['nullable', Rule::in(array_column(TipoRitenuta::cases(), 'value'))],
            'natura_percipiente'           => ['nullable', Rule::requiredIf(
                fn () => $this->laNaturaDelPercipienteServe()
            ), Rule::in(array_column(NaturaPercipiente::cases(), 'value'))],
            'residente_fiscale'            => 'boolean',
            'regime_forfetario'            => 'boolean',
            'forfetario_dichiarato_il'     => 'nullable|date|required_if:regime_forfetario,true',
            'forfetario_riferimento'       => 'nullable|string|max:255',
            'provvigioni_base_ridotta'     => 'boolean',
            'provvigioni_dichiarazione_il' => 'nullable|date|required_if:provvigioni_base_ridotta,true',
        ];
    }

    /**
     * Prepare data before validation.
     * Uppercases relevant string fields, cleans up IBAN, and formats dates.
     */

    /**
     * ⚠️ Il messaggio dice **perché**, non solo che manca.
     *
     * «Il campo natura del percipiente è obbligatorio» non aiuta chi non sa cosa sia: la
     * frase deve portare il motivo per cui il programma non può cavarsela da solo, che è
     * poi la stessa ragione scritta nel blocco dell'F24. Le due si devono somigliare,
     * perché è lo stesso ostacolo incontrato in due momenti diversi.
     */
    public function messages(): array
    {
        return [
            'natura_percipiente.required' => "Per un fornitore soggetto a ritenuta d'appalto serve la natura del percipiente: "
                ."è il dato che decide il codice tributo dell'F24 — 1019 per chi è soggetto IRPEF, 1020 per chi è soggetto IRES.",
            // Il campo a video si chiama «Scadenza», in giorni: la frase lo nomina così, non «giorni scadenza» come nel codice (Coda 1154).
            'giorni_scadenza.required' => 'Scrivi la scadenza in giorni dalla data della fattura: 0 se si paga alla data.',
            'giorni_scadenza.integer' => 'La scadenza va in giorni interi, per esempio 30.',
            'giorni_scadenza.min' => 'La scadenza non può essere sotto zero: 0 vuol dire alla data della fattura.',
        ];
    }

    /** In centesimi. Un elenco resta com'è, e lo ferma la regola `integer`: convertito darebbe € 1,00 (Coda 893). */
    private function capitaleSociale(): mixed
    {
        $scritto = $this->input('capitale_sociale');

        return match (true) {
            blank($scritto) => null,
            is_array($scritto) => $scritto,
            default => MoneyHelper::toCents($scritto),
        };
    }

    protected function prepareForValidation()
    {
        $this->merge([
            // Un campo vuoto è un capitale che non c'è, non € 0,00 (Coda 750 C1).
            'capitale_sociale'      => $this->capitaleSociale(),
            'data_iscrizione_cciaa' => DataDelModulo::leggi($this->input('data_iscrizione_cciaa')),
            'email'                 => TestoDelModulo::riscrivi($this->input('email'), fn ($v) => $v ? Str::lower($v) : null),
            'pec'                   => TestoDelModulo::riscrivi($this->input('pec'), fn ($v) => $v ? Str::lower($v) : null),
            
            // `nazione` è NOT NULL con «Italia» di serie: vuota, vale «Italia» (senza, l'inserimento falliva e finiva nel messaggio
            // d'errore generico). Un campo che non arriva resta com'è.
            ...($this->has('nazione') && blank($this->input('nazione')) ? ['nazione' => 'Italia'] : []),

            // `perc_imponibile_ritenuta` è NOT NULL con default 100.00 — vedi UpdateFornitoreRequest.
            'perc_imponibile_ritenuta' => blank($this->input('perc_imponibile_ritenuta'))
                ? 100
                : $this->input('perc_imponibile_ritenuta'),

            // Assicuriamoci che i booleani siano strict (utile per il form)
            'soggetto_ritenuta'     => filter_var($this->soggetto_ritenuta, FILTER_VALIDATE_BOOLEAN),
            'certificazione_iso'    => filter_var($this->certificazione_iso, FILTER_VALIDATE_BOOLEAN),
            'residente_fiscale'         => filter_var($this->input('residente_fiscale', true), FILTER_VALIDATE_BOOLEAN),
            'regime_forfetario'         => filter_var($this->regime_forfetario, FILTER_VALIDATE_BOOLEAN),
            'provvigioni_base_ridotta'  => filter_var($this->provvigioni_base_ridotta, FILTER_VALIDATE_BOOLEAN),
            
            // Pulizia IBAN: rimuove gli spazi e mette tutto maiuscolo
            'iban_principale'       => TestoDelModulo::riscrivi($this->input('iban_principale'), fn ($v) => $v ? Str::upper(str_replace(' ', '', $v)) : null),
            
            // Maiuscolo per i codici fiscali e tributo
            'codice_tributo'        => TestoDelModulo::riscrivi($this->input('codice_tributo'), fn ($v) => $v ? Str::upper($v) : null),
            'partita_iva'           => TestoDelModulo::riscrivi($this->input('partita_iva'), fn ($v) => $v ? Str::upper($v) : null),
            'codice_fiscale'        => TestoDelModulo::riscrivi($this->input('codice_fiscale'), fn ($v) => $v ? Str::upper($v) : null),
            // Il campo ha `class="uppercase"`, che è solo CSS: scrivendo «rm» a schermo si legge RM
            // ma a database finiva «rm», e la scheda di sola lettura lo ristampa grezzo.
            'provincia'             => TestoDelModulo::riscrivi($this->input('provincia'), fn ($v) => $v ? Str::upper($v) : null),
        ]);
    }
}