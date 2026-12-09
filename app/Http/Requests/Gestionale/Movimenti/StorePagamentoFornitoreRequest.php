<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Movimenti;

use App\Helpers\DateHelper;
use App\Enums\MetodoPagamento;
use App\Enums\TipoAllocazioneFattura;
use App\Enums\TipoDetrazione;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validazione input per la registrazione di un pagamento fornitore.
 *
 * Copre:
 *  - Dati anagrafici (fornitore, conto, esercizio)
 *  - Allocazioni multi-fattura con tipo pagamento/compensazione
 *  - Bonifico Parlante (detrazioni fiscali condominiali)
 *  - Flag sentinella: IBAN, duplicati, overdraft
 *  - Commissioni bancarie
 *
 * La logica di dominio complessa (overpayment, capienza, netting) è delegata
 * a PagamentoFornitoreService::validaInput() che opera DOPO il lock pessimistico.
 */
class StorePagamentoFornitoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // --- DATI PRINCIPALI ---
            'fornitore_id'       => ['required', 'integer', 'exists:fornitori,id'],

            // Scopato per condominio: validaInput() controlla lo stato dell'esercizio
            // ma mai l'appartenenza, quindi un esercizio_id di un altro condominio
            // passava indisturbato fino alla scrittura.
            'esercizio_id'       => [
                'required', 'integer',
                Rule::exists('esercizi', 'id')->where('condominio_id', $this->route('condominio')?->id),
            ],
            // Non aveva nemmeno un exists: il service risolve la cassa con
            // Cassa::where('conto_contabile_id', ...) senza filtro, e verificaCapienza()
            // sommava i movimenti di quel conto chiunque ne fosse il proprietario.
            // Con un id altrui si pagava attingendo al saldo della banca di un altro
            // condominio.
            'conto_corrente_id'  => [
                'required', 'integer',
                Rule::exists('conti_contabili', 'id')->where('condominio_id', $this->route('condominio')?->id),
                // Il denaro esce solo da casse reali: i fondi sono partizioni
                // contabili del c/c e si consumano via giroconto, mai pagando.
                // Il form esclude già i fondi; questo chiude il varco via API (beta.19).
                Rule::exists('casse', 'conto_contabile_id')
                    ->where('condominio_id', $this->route('condominio')?->id)
                    ->whereIn('tipo', ['banca', 'contanti', 'virtuale']),
            ],

            // Il sigillo per anzianità (30 giorni) si ancora a created_at, ma una
            // data_pagamento nel futuro resta comunque priva di senso contabile:
            // il movimento non è ancora avvenuto.
            'data_pagamento'     => ['required', 'date', 'before_or_equal:'.DateHelper::oggiUtente()],

            'metodo_pagamento'   => [
                'required',
                Rule::in([
                    MetodoPagamento::BONIFICO->value,
                    MetodoPagamento::CONTANTI->value,
                    MetodoPagamento::ASSEGNO->value,
                ]),
            ],

            // --- IBAN & CAUSALE ---
            'iban_beneficiario' => ['nullable', 'string', 'max:34'],
            'causale_bonifico'  => ['nullable', 'string', 'max:1000'],

            // --- COMMISSIONI E RITENUTE ---
            'importo_commissioni_cents' => ['nullable', 'integer', 'min:0'],
            // La voce della commissione: obbligatoria se la commissione è più di zero (la regola è in `withValidator`, il resto in
            // `VoceDellaCommissione::verifica`, che conosce la gestione delle fatture).
            'voce_commissione_id'       => ['nullable', 'integer'],
            'importo_ritenuta_cents'    => ['nullable', 'integer', 'min:0'],

            // --- ALLOCAZIONI (multi-fattura) ---
            'allocazioni'                        => ['required', 'array', 'min:1'],
            // validaInput() controlla solo che le fatture allocate siano OMOGENEE fra
            // loro, non che appartengano al condominio della rotta: si potevano pagare
            // fatture di un altro condominio (caso tutt'altro che teorico — lo stesso
            // fornitore lavora per più stabili).
            'allocazioni.*.fattura_id' => [
                'required', 'integer',
                Rule::exists('fatture_passive', 'id')->where('condominio_id', $this->route('condominio')?->id),
            ],
            'allocazioni.*.tipo'                  => [
                'required',
                Rule::in([
                    TipoAllocazioneFattura::PAGAMENTO->value,
                    TipoAllocazioneFattura::COMPENSAZIONE->value,
                ]),
            ],
            'allocazioni.*.importo_allocato_cents' => ['required', 'integer', 'min:1'],

            // --- BONIFICO PARLANTE (DETRAZIONI FISCALI) ---
            'bonifico_parlante'      => ['boolean'],
            'tipo_detrazione'        => [
                'nullable',
                'required_if:bonifico_parlante,true',
                Rule::in(array_column(TipoDetrazione::cases(), 'value')),
            ],
            'beneficiari_detrazione'                  => ['nullable', 'array'],
            'beneficiari_detrazione.*.codice_fiscale'  => ['nullable', 'string', 'max:16'],

            // --- FLAG SENTINELLA ---
            'allow_overdraft'               => ['boolean'],
            'allow_overpayment'             => ['boolean'],
            'iban_confermato_manualmente'    => ['boolean'],
            'conferma_duplicato_verificato' => ['boolean'],

            // --- AUDIT TRAIL OVERRIDE ---
            // Obbligatoria a livello UI (min 10 char) quando si bypassa un blocco.
            // Nullable lato server per non rompere submit senza override.
            'nota_override' => ['nullable', 'string', 'max:2000'],
            // Il motivo del pagamento in contanti (il metodo o la cassa dei contanti) e quello con cui si compensa una nota senza la ritenuta: il
            // servizio li chiede quando servono, e li scrive nelle note del pagamento accanto a quello dello scoperto.
            'motivo_contanti' => ['nullable', 'string', 'min:3', 'max:2000'],
            'motivo_nota_senza_ritenuta' => ['nullable', 'string', 'min:3', 'max:2000'],

            // --- IDEMPOTENCY ---
            'idempotency_key' => ['nullable', 'string', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            // La data dopo oggi, con oggi in gg/mm/aaaa, non la frase generica (1.13.0-beta.2).
            'data_pagamento.before_or_equal'             => 'La data del pagamento non può essere dopo oggi, ' . \Carbon\Carbon::parse(DateHelper::oggiUtente())->format('d/m/Y') . '.',
            'allocazioni.required'                       => 'Seleziona almeno una fattura da pagare.',
            'allocazioni.min'                            => 'Seleziona almeno una fattura da pagare.',
            'allocazioni.*.importo_allocato_cents.min'   => 'L\'importo allocato deve essere almeno 1 centesimo.',
            'fornitore_id.required'                      => 'Seleziona il fornitore.',
            'conto_corrente_id.required'                 => 'Seleziona il conto di addebito.',
            'esercizio_id.required'                      => 'L\'esercizio contabile è obbligatorio.',
            'tipo_detrazione.required_if'                => 'Per il Bonifico Parlante è necessario specificare il tipo di detrazione.',
            'motivo_contanti.min'                        => 'Il motivo va scritto: almeno 3 caratteri.',
            'motivo_contanti.max'                        => 'Il motivo può avere al massimo 2000 caratteri.',
            'motivo_nota_senza_ritenuta.min'             => 'Il motivo va scritto: almeno 3 caratteri.',
            'motivo_nota_senza_ritenuta.max'             => 'Il motivo può avere al massimo 2000 caratteri.',
        ];
    }

    /** Con una commissione più di zero la voce si sceglie: il rifiuto sta sul campo della voce, con la frase del servizio. */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ((int) $this->input('importo_commissioni_cents', 0) > 0 && ! $validator->errors()->has('voce_commissione_id')
                && in_array($this->input('voce_commissione_id'), [null, ''], true)) {
                $validator->errors()->add('voce_commissione_id', \App\Services\Gestionale\VoceDellaCommissione::SENZA_VOCE);
            }
        });
    }

    /**
     * Prepara i dati aggiungendo il condominio_id dal parametro di route.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'condominio_id' => $this->route('condominio')?->id,
        ]);
        $this->normalizzaIban();
    }

    /**
     * L'IBAN si valida e si scrive senza spazi e in maiuscolo (Coda 626): scritto a gruppi di quattro supera i 34 caratteri della colonna senza essere
     * troppo lungo. Un campo vuoto resta vuoto; un campo assente resta assente.
     */
    private function normalizzaIban(): void
    {
        if ($this->has('iban_beneficiario') && is_string($this->input('iban_beneficiario'))) {
            $this->merge(['iban_beneficiario' => \App\Services\Gestionale\PagamentoFornitoreService::normalizzaIban($this->input('iban_beneficiario')) ?: null]);
        }
    }
}
