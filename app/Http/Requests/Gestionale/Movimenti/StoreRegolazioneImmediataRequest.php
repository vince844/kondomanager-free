<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Movimenti;

use App\Models\Esercizio;
use App\Actions\Gestionale\Movimenti\RegistraRegolazioneImmediataAction;
use App\Helpers\DateHelper;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Services\Gestionale\VoceDellaGestione;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registrazione a regolazione immediata — costo → banca/cassa in scrittura unica.
 *
 * Tutti gli `exists` sono SCOPATI sul condominio della rotta: senza scoping si
 * potrebbe registrare un movimento sulla cassa o sul capitolo di un altro
 * condominio (varco già presente in altre request del progetto, qui non replicato).
 *
 * I guard rail di dominio (ritenuta d'acconto, scadenziario) vivono nell'Action,
 * non qui: sono regole contabili, non di forma, e devono valere anche quando
 * l'Action è invocata da un service o da un test senza passare dall'HTTP.
 */
class StoreRegolazioneImmediataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $condominioId = $this->route('condominio')?->id;

        return [
            // `integer` prima di `exists` su ogni id: `exists` accetta anche un elenco, che le letture dell'azione (`findOrFail`) trasformano in una
            // collezione e la richiesta finisce in un errore del server. Un elenco al posto dell'id è un errore sul campo.
            'gestione_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('gestioni', 'id')->where('condominio_id', $condominioId),
            ],
            'esercizio_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('esercizi', 'id')
                    ->where('condominio_id', $condominioId)
                    ->whereIn('stato', Esercizio::SCRIVIBILI),
            ],
            // Capitolo di spesa: deve appartenere a un piano dei conti del condominio.
            'conto_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('conti', 'id')->whereIn(
                    'piano_conto_id',
                    fn ($q) => $q->select('id')->from('piani_conti')->where('condominio_id', $condominioId)
                ),
            ],
            'cassa_id' => [
                'bail',
                'required',
                'integer',
                // ⚠️ **Stessa regola di StorePagamentoFornitoreRequest (beta.19), che qui
                // mancava.** Da un `fondo` non si paga: è una partizione del conto corrente, e
                // il denaro accantonato si libera prima con un giroconto verso la banca. Senza
                // questo vincolo un `cassa_id` di tipo fondo passava, l'azione scriveva AVERE
                // sul fondo, e il registro di contabilità — che per D15 esclude le righe sui
                // fondi — non mostrava un'uscita reale di denaro. Trovato dalla revisione
                // della beta.24.
                Rule::exists('casse', 'id')
                    ->where('condominio_id', $condominioId)
                    ->whereIn('tipo', ['banca', 'contanti', 'virtuale']),
            ],
            'fornitore_id' => ['bail', 'nullable', 'integer', 'exists:fornitori,id'],

            // NB: non chiamarlo 'data' — lato Inertia collide con il metodo form.data()
            // di useForm e il campo non si lega mai al v-model.
            'data_operazione' => ['required', 'date', 'before_or_equal:'.DateHelper::oggiUtente()],
            'causale' => ['required', 'string', 'min:3', 'max:255'],
            'importo' => ['required', 'numeric', 'gt:0'],

            // "Registra e nuova": dopo il salvataggio si torna al modulo vuoto
            // invece che al dettaglio della scrittura.
            'crea_altro' => ['nullable', 'boolean'],

            // La data fuori dal periodo della gestione si registra solo dopo che chi registra l'ha confermata (`avviso_data`).
            'conferma_avviso_data' => ['nullable', 'boolean'],

            // La chiave del modulo: lo stesso invio due volte (un doppio clic, la rete che ritenta) fa una registrazione sola. Facoltativa: una
            // richiesta senza chiave registra ogni volta.
            'idempotency_key' => ['nullable', 'uuid'],
        ];
    }

    /**
     * La voce di entrata si rifiuta sul campo del capitolo, accanto al menu da cui si sceglie un'altra voce. Il testo è quello dell'Action (che
     * la rifiuta anche chiamata da sola). Il tipo si legge solo dentro il condominio: una voce altrui prende il rifiuto del perimetro.
     *
     * L'id si legge come lo legge la regola `integer`: «+5» e 5.0 valgono 5 come 5, e `exists` li accetta; se il controllo sul tipo li saltasse, la voce
     * di entrata arriverebbe all'Action e il rifiuto finirebbe nel riquadro delle operazioni non ammesse.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $id = filter_var($this->input('conto_id'), FILTER_VALIDATE_INT);
            if ($validator->errors()->has('conto_id') || $id === false) {
                return;
            }

            $voce = Conto::query()->whereKey($id)
                ->whereIn('piano_conto_id', PianoConto::query()->where('condominio_id', $this->route('condominio')?->id)->select('id'))
                ->first(['id', 'nome', 'tipo']);

            if ($voce !== null && Conto::segnoDelTipo((string) $voce->tipo) !== 1) {
                $validator->errors()->add('conto_id', RegistraRegolazioneImmediataAction::messaggioVoceDiEntrata($voce->nome));
            }
        });

        // La gestione, la voce, l'esercizio e la data si confrontano fra loro (`VoceDellaGestione`): la voce della gestione scelta, la gestione
        // agganciata all'esercizio, la data nel periodo della gestione o confermata da chi registra.
        $validator->after(function ($validator) {
            $errori = $validator->errors();
            if ($errori->hasAny(['gestione_id', 'esercizio_id', 'conto_id', 'data_operazione'])) {
                return;
            }
            $gestioneId = (int) filter_var($this->input('gestione_id'), FILTER_VALIDATE_INT);
            $esercizioId = (int) filter_var($this->input('esercizio_id'), FILTER_VALIDATE_INT);
            $contoId = (int) filter_var($this->input('conto_id'), FILTER_VALIDATE_INT);

            if (($rifiuto = VoceDellaGestione::rifiutoPerLaVoce($gestioneId, $contoId)) !== null) {
                $errori->add('conto_id', $rifiuto);

                return;
            }
            if (($rifiuto = VoceDellaGestione::rifiutoPerLEsercizio($gestioneId, $esercizioId)) !== null) {
                $errori->add('gestione_id', $rifiuto);

                return;
            }
            if (! $this->boolean('conferma_avviso_data')
                && ($avviso = VoceDellaGestione::avvisoPerLaData($gestioneId, $esercizioId, (string) $this->input('data_operazione'))) !== null) {
                $errori->add('avviso_data', $avviso);
            }
        });
    }

    public function messages(): array
    {
        return [
            'gestione_id.integer' => 'La gestione scelta non è valida: scegli una gestione dal menu.',
            'esercizio_id.integer' => "L'esercizio scelto non è valido: scegli un esercizio dal menu.",
            'conto_id.integer' => 'Il capitolo di spesa scelto non è valido: scegli una voce di spesa dal menu.',
            'cassa_id.integer' => 'La cassa scelta non è valida: scegli una cassa dal menu.',
            'fornitore_id.integer' => "Il fornitore scelto non è valido: scegli un fornitore dall'elenco.",
            'esercizio_id.exists' => "L'esercizio selezionato non esiste o non è aperto.",
            'conto_id.exists' => 'Il capitolo di spesa selezionato non appartiene a questo condominio.',
            'cassa_id.exists' => 'La cassa selezionata non appartiene a questo condominio, oppure è un fondo: da un fondo non si paga, si libera prima il denaro con un giroconto verso la banca.',
            'importo.gt' => "L'importo deve essere maggiore di zero.",
            'idempotency_key.uuid' => 'Il modulo non è valido: ricaricalo e registra di nuovo.',
            'causale.required' => 'La causale è obbligatoria: è ciò che rende leggibile il libro giornale.',
            'data_operazione.before_or_equal' => 'La data della regolazione non può essere dopo oggi, ' . \Carbon\Carbon::parse(DateHelper::oggiUtente())->format('d/m/Y') . '.',
            'data_operazione.required' => 'La data operazione è obbligatoria.',
        ];
    }
}
