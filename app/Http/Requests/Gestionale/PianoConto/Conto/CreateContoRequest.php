<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\PianoConto\Conto;

use App\Models\Gestionale\Conto;
use App\Services\Gestionale\BloccoDellaVoce;
use App\Services\Gestionale\CodiceDellaVoce;
use App\Support\PercentualiDeiSoggetti;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @method bool merge(string $key)
 * @property-read string $isCapitolo
 * @property-read string $isSottoConto
 * @property-read string $richiedeGiaVersato
 * @property-read string $importo
 * @property-read string $parent_id
 * @property-read string $percentuale_proprietario
 * @property-read string $percentuale_inquilino
 * @property-read string $percentuale_usufruttuario
 */
class CreateContoRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'nome'                   => 'required|string|max:255',
            'descrizione'            => 'nullable|string',
            'tipo'                   => 'required|in:spesa,entrata',
            'note'                   => 'nullable|string',
            'isCapitolo'             => 'required|boolean',
            'isSottoConto'           => 'required|boolean',
            'richiedeGiaVersato'     => 'nullable|boolean',
            'tabella_millesimale_id' => 'nullable|exists:tabelle,id',
            // Il padre deve vivere nello STESSO piano dei conti: senza questo
            // vincolo un sottoconto poteva essere agganciato a un capitolo di un
            // altro condominio (o di un altro piano dello stesso), producendo un
            // albero contabile che attraversa i confini dello stabile.
            'parent_id'              => ['nullable', $this->regolaPadreNelPiano()],
            'codice'                 => ['nullable', 'string', 'max:20'],
            'default_fornitore_id'   => ['nullable', 'exists:fornitori,id'],
            'tipo_spesa'             => ['nullable', 'string', 'in:standard,professionista,lavori,utenza'],
        ];

        if (!$this->boolean('isCapitolo')) {
            // Seconda prova a video della beta.12: una voce di entrata (gli interessi di mora, un contributo) può avere il preventivo a zero, anche lasciato
            // vuoto; una voce di spesa no.
            $rules['importo'] = $this->input('tipo') === 'entrata' ? 'nullable|string' : 'required|string';
            $rules['tabella_millesimale_id'] = 'required|exists:tabelle,id';
            $rules['percentuale_proprietario'] = 'required|' . PercentualiDeiSoggetti::REGOLE;
            $rules['percentuale_inquilino'] = 'required|' . PercentualiDeiSoggetti::REGOLE;
            $rules['percentuale_usufruttuario'] = 'required|' . PercentualiDeiSoggetti::REGOLE;
        } else {
            $rules['importo'] = 'nullable';
        }

        if ($this->boolean('isSottoConto')) {
             $rules['parent_id'] = ['required', $this->regolaPadreNelPiano()];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            ...PercentualiDeiSoggetti::messaggi(),
            'nome.required'                         => 'Il nome è obbligatorio',
            'tipo.required'                         => 'Il tipo è obbligatorio',
            'importo.required'                      => 'L\'importo è obbligatorio per le voci di spesa',
            'parent_id.required'                    => 'Il conto padre è obbligatorio per i sottoconti',
            'percentuale_proprietario.required'     => 'La percentuale proprietario è obbligatoria',
            'percentuale_inquilino.required'        => 'La percentuale inquilino è obbligatoria',
            'percentuale_usufruttuario.required'    => 'La percentuale usufruttuario è obbligatoria',
            'tabella_millesimale_id.exists'         => 'La tabella millesimale selezionata non è valida',
            'tabella_millesimale_id.required'       => 'La tabella millesimale è obbligatoria per le voci di spesa.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'isCapitolo' => $this->boolean('isCapitolo'),
            'isSottoConto' => $this->boolean('isSottoConto'),
            'richiedeGiaVersato' => $this->boolean('richiedeGiaVersato'),
        ]);

        PercentualiDeiSoggetti::conIlPunto($this);
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Un capitolo non può avere un padre proprio: le regole "primo livello"
            // più sotto assumono che un capitolo scelto come padre non abbia mai un
            // parent_id — un conto isCapitolo=true e isSottoConto=true insieme
            // violerebbe quell'invariante fin dalla creazione.
            if ($this->boolean('isCapitolo') && $this->boolean('isSottoConto')) {
                $validator->errors()->add(
                    'isCapitolo',
                    'Una voce non può essere contemporaneamente un capitolo e un sotto-conto'
                );
            }

            // Il capitolo padre deve essere una voce di PRIMO LIVELLO: un sotto-conto
            // non può fare da padre (anche se lasciato a importo 0).
            if ($this->boolean('isSottoConto') && $this->filled('parent_id')) {
                $parent = Conto::find($this->parent_id);

                if ($parent && $parent->parent_id !== null) {
                    $validator->errors()->add(
                        'parent_id',
                        'Il padre selezionato è un sotto-conto: come capitolo padre puoi scegliere solo una voce di primo livello'
                    );
                } elseif ($parent) {
                    // Una voce nuova sotto un capitolo che un piano approvato, emesso o chiuso tiene: il motore la raggiungerebbe dalla riga del capitolo, e il
                    // piano addebiterebbe anche lei (`Conto::pianiCheBloccanoLaVoce`, la regola della modifica). In bozza il piano non blocca.
                    $tengonoIlCapitolo = Conto::pianiCheBloccanoLaVoce([(int) $parent->id])[(int) $parent->id] ?? [];

                    if ($tengonoIlCapitolo !== []) {
                        $validator->errors()->add('parent_id', BloccoDellaVoce::rifiutoDellaVoceNuova((string) $parent->nome, $tengonoIlCapitolo));
                    }
                }
            }

            // Una voce va sotto un capitolo del suo tipo: un'entrata sotto un capitolo di spesa sparirebbe dalle colonne del capitolo nel riepilogo.
            if ($this->filled('parent_id') && ($padre = Conto::find($this->parent_id)) !== null && $this->filled('tipo')
                && Conto::segnoDelTipo((string) $padre->tipo) !== Conto::segnoDelTipo((string) $this->input('tipo'))) {
                // Il tipo del capitolo si cambia dalla sua scheda se nessun piano approvato lo tiene e non ha voci del suo tipo (`UpdateContoRequest` non lo
                // rifiuta, e le sue voci finirebbero sotto un capitolo dell'altro tipo).
                $siCambia = (Conto::pianiCheBloccanoLaVoce([(int) $padre->id])[(int) $padre->id] ?? []) === []
                    && ! Conto::where('parent_id', $padre->id)->get(['tipo'])->contains(fn (Conto $f) => Conto::segnoDelTipo((string) $f->tipo) === Conto::segnoDelTipo((string) $padre->tipo));
                $validator->errors()->add('tipo', BloccoDellaVoce::rifiutoDelTipoSottoIlCapitolo((string) $this->input('tipo'), (string) $padre->nome, $siCambia));
            }

            // Il codice è unico dentro il piano (`CodiceDellaVoce`): il rifiuto nomina la voce che lo usa.
            if (is_string($this->input('codice'))
                && ($usataDa = CodiceDellaVoce::usatoDa((int) $this->route('pianoConto')?->id, $this->input('codice'))) !== null) {
                $validator->errors()->add('codice', CodiceDellaVoce::rifiuto($usataDa));
            }

            // Il meno si rifiuta su ogni voce, di spesa o di entrata: il segno lo decide il tipo, e il motore legge il valore assoluto.
            if (! $this->boolean('isCapitolo') && ImportoSenzaSegno::eNegativo($this->input('importo'))) {
                ImportoSenzaSegno::rifiuta($validator, 'importo', ImportoSenzaSegno::rifiutoPerIlTipo($this->input('tipo')));
            }

            if (!$this->boolean('isCapitolo')) {
                $somma = PercentualiDeiSoggetti::somma($this->only(PercentualiDeiSoggetti::CAMPI));

                if ($somma !== null && $somma !== 100.0) {
                    $validator->errors()->add(
                        'percentuale_proprietario', 
                        'La somma delle percentuali deve essere 100%'
                    );
                }
            }
        });
    }

    /**
     * Il conto padre deve appartenere allo stesso piano dei conti della rotta.
     * È il vincolo di appartenenza che mancava: `exists:conti,id` accettava
     * qualunque conto del database, compresi quelli di altri condomìni.
     */
    private function regolaPadreNelPiano(): \Illuminate\Validation\Rules\Exists
    {
        $pianoContoId = $this->route('pianoConto')?->id;

        return \Illuminate\Validation\Rule::exists('conti', 'id')
            ->where('piano_conto_id', $pianoContoId);
    }
}