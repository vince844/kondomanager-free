<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\PianoConto\Conto;

use App\Helpers\MoneyHelper;
use App\Models\Gestionale\Conto;
use App\Services\Gestionale\BloccoDellaVoce;
use App\Services\Gestionale\CodiceDellaVoce;
use App\Support\PercentualiDeiSoggetti;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
class UpdateContoRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'isCapitolo' => $this->boolean('isCapitolo'),
            'isSottoConto' => $this->boolean('isSottoConto'),
            'richiedeGiaVersato' => $this->boolean('richiedeGiaVersato'),
        ]);

        PercentualiDeiSoggetti::conIlPunto($this);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $contoId = optional($this->route('conto'))->id;

        $rules = [
            'nome'                   => 'required|string|max:255',
            'descrizione'            => 'nullable|string',
            'tipo'                   => 'required|in:spesa,entrata',
            'note'                   => 'nullable|string',
            'isCapitolo'             => 'required|boolean',
            'isSottoConto'           => 'required|boolean',
            'richiedeGiaVersato'     => 'nullable|boolean',
            // Oltre a livello e cicli, il padre va vincolato al piano dei conti:
            // era l'unico controllo mancante e lasciava passare capitoli altrui.
            'parent_id'              => [
                'nullable',
                $this->regolaPadreNelPiano(),
                Rule::notIn(array_filter([$contoId])),
            ],
            'codice'                 => ['nullable', 'string', 'max:20'],
            'default_fornitore_id'   => ['nullable', 'exists:fornitori,id'],
            'tipo_spesa'             => ['nullable', 'string', 'in:standard,professionista,lavori,utenza'],
            'tabella_millesimale_id' => 'nullable|exists:tabelle,id',
            'percentuale_proprietario' => 'nullable|' . PercentualiDeiSoggetti::REGOLE,
            'percentuale_inquilino' => 'nullable|' . PercentualiDeiSoggetti::REGOLE,
            'percentuale_usufruttuario' => 'nullable|' . PercentualiDeiSoggetti::REGOLE,
            // Conferma esplicita, distinta da isCapitolo: richiesta solo quando la
            // conversione in capitolo cancellerebbe una tabella millesimale reale
            // già collegata (vedi ContoController::update()).
            'confermaConversioneCapitolo' => 'nullable|boolean',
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
            'nome.required' => 'Il nome è obbligatorio',
            'tipo.required' => 'Il tipo è obbligatorio',
            'importo.required' => 'L\'importo è obbligatorio per le voci di spesa',
            'parent_id.required' => 'Il conto padre è obbligatorio per i sottoconti',
            'parent_id.not_in' => 'Un conto non può essere il padre di sé stesso',
            'tabella_millesimale_id.required' => 'La tabella millesimale è obbligatoria per le voci di spesa.',
            'tabella_millesimale_id.exists' => 'La tabella millesimale selezionata non è valida',
            'percentuale_proprietario.required' => 'La percentuale proprietario è obbligatoria',
            'percentuale_inquilino.required' => 'La percentuale inquilino è obbligatoria',
            'percentuale_usufruttuario.required' => 'La percentuale usufruttuario è obbligatoria',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $conto = $this->route('conto');

            if ($conto && $this->filled('parent_id') && (int) $this->parent_id === (int) $conto->id) {
                $validator->errors()->add(
                    'parent_id',
                    'Un conto non può essere il padre di sé stesso'
                );
            }

            // Un capitolo non può avere un padre proprio: le regole "primo livello"
            // più sotto assumono che un capitolo scelto come padre non abbia mai un
            // parent_id — un conto isCapitolo=true e isSottoConto=true insieme
            // violerebbe quell'invariante. È anche la guardia che impedisce al
            // backfill della migrazione (passo 3, "chi ha sottoconti è capitolo")
            // di restare l'unica fonte di dati storici incoerenti: da qui in avanti,
            // nessuna nuova modifica può ricrearli.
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
                    // Due situazioni diverse dietro allo stesso rifiuto, e vanno dette in modo
                    // diverso. Se il padre non è cambiato, l'amministratore non ha scelto niente:
                    // sta modificando una voce che si trovava già al terzo livello, creata quando
                    // il menu lo consentiva. Dirgli «il padre selezionato» lo manda a cercare un
                    // errore che non ha commesso.
                    $padreInvariato = $conto && (int) $conto->parent_id === (int) $this->parent_id;
                    // La frase indica il capitolo padre di primo livello e non l'eliminazione, che una voce con delle righe di fattura rifiuta. Se un piano
                    // approvato tiene la voce, dice prima la bozza (`Conto::pianiCheBloccanoLaVoce`, `BloccoDellaVoce`).
                    $tengono = $padreInvariato ? (Conto::pianiCheBloccanoLaVoce([(int) $conto->id])[(int) $conto->id] ?? []) : [];

                    $validator->errors()->add(
                        'parent_id',
                        match (true) {
                            $padreInvariato && $tengono !== [] => BloccoDellaVoce::frase(
                                'Questa voce è sotto un sottoconto, che il piano dei conti non prevede: è un residuo delle versioni precedenti, e '
                                . BloccoDellaVoce::COSA_NON_SI_CAMBIA . ' della voce non si cambiano finché ' . BloccoDellaVoce::chi($tengono) . ' ' . BloccoDellaVoce::nelPiano($tengono),
                                $tengono,
                                'scegli come capitolo padre una voce di primo livello',
                                'la voce resta com\'è',
                            ),
                            $padreInvariato => 'Questa voce è sotto un sottoconto, che il piano dei conti non prevede: '
                                . 'è un residuo delle versioni precedenti. Per salvare, scegli come capitolo padre una '
                                . 'voce di primo livello.',
                            default => 'Il padre selezionato è un sotto-conto: come capitolo padre puoi scegliere solo una voce di primo livello',
                        }
                    );
                }

                // Anti-ciclo: il padre non può essere un discendente del conto in modifica.
                if ($conto && $parent && in_array((int) $this->parent_id, $conto->getAllChildrenIds(), true)) {
                    $validator->errors()->add(
                        'parent_id',
                        'Non puoi impostare come padre un discendente di questo conto: creerebbe un ciclo'
                    );
                }
            }

            if ($conto && $conto->sottoconti && $conto->sottoconti->count() > 0 && !$this->boolean('isCapitolo')) {
                $validator->errors()->add(
                    'isCapitolo',
                    'Non è possibile trasformare un capitolo con sottoconti in una voce di spesa normale'
                );
            }

            // Un capitolo non cambia tipo finché ha sotto voci del suo tipo: finirebbero sotto un capitolo dell'altro tipo. È la regola con cui la creazione
            // propone di cambiarlo (`CreateContoRequest`). Se un piano approvato lo tiene, lo rifiuta il controller con la strada della bozza.
            if ($conto && is_string($this->input('tipo'))
                && Conto::segnoDelTipo($this->input('tipo')) !== Conto::segnoDelTipo((string) $conto->tipo)) {
                $delSuoTipo = $conto->sottoconti->filter(fn (Conto $f) => Conto::segnoDelTipo((string) $f->tipo) === Conto::segnoDelTipo((string) $conto->tipo));

                if ($delSuoTipo->isNotEmpty() && (Conto::pianiCheBloccanoLaVoce([(int) $conto->id])[(int) $conto->id] ?? []) === []) {
                    $validator->errors()->add('tipo', self::rifiutoDelTipoConVoci((string) $conto->nome, (string) $this->input('tipo'), $delSuoTipo->pluck('nome')->all()));
                }
            }

            // Il codice è unico dentro il piano (`CodiceDellaVoce`), ma si controlla solo quando cambia: una voce che ha già un doppione si salva se il
            // codice non si tocca, perché la finestra lo rimanda sempre. Il rifiuto nomina la voce che lo usa.
            if ($conto && is_string($this->input('codice'))
                && CodiceDellaVoce::normalizza($this->input('codice')) !== CodiceDellaVoce::normalizza($conto->codice)
                && ($usataDa = CodiceDellaVoce::usatoDa((int) $this->route('pianoConto')?->id, $this->input('codice'), (int) $conto->id)) !== null) {
                $validator->errors()->add('codice', CodiceDellaVoce::rifiuto($usataDa));
            }

            // Si rifiuta solo un importo cambiato in negativo: una voce già negativa (dato delle versioni precedenti) si rinomina e si porta
            // a «Entrata» senza toccare l'importo, che il modale rimanda sempre, se nessun piano approvato la tiene (il tipo lo blocca il
            // controller, come l'importo). Non si porta a «Spesa» da un'entrata: sarebbe una spesa negativa nuova, quella che la creazione
            // rifiuta. Il controllo viene prima dei blocchi del controller, così un meno prende il suo testo e non quello delle rate approvate
            // o dell'importo già impegnato.
            if (! $this->boolean('isCapitolo') && ImportoSenzaSegno::eNegativo($this->input('importo'))) {
                $importoInvariato = $conto && MoneyHelper::toCents($this->input('importo')) === (int) $conto->importo;
                $entrataPortataASpesa = $conto
                    && Conto::segnoDelTipo((string) ($conto->tipo ?? 'spesa')) !== 1
                    && Conto::segnoDelTipo((string) $this->input('tipo')) === 1;

                if (! $importoInvariato || $entrataPortataASpesa) {
                    ImportoSenzaSegno::rifiuta($validator, 'importo', ImportoSenzaSegno::rifiutoPerIlTipo($this->input('tipo')));
                }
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
     * Il rifiuto del cambio di tipo di un capitolo che ha sotto voci del tipo di oggi: nomina il capitolo e le voci (al più cinque), e la strada.
     *
     * @param  list<string>  $voci
     */
    private static function rifiutoDelTipoConVoci(string $capitolo, string $tipoNuovo, array $voci): string
    {
        [$etichetta, $delle] = Conto::segnoDelTipo($tipoNuovo) === 1 ? ['Spesa (uscita)', 'entrata'] : ['Entrata', 'spesa'];
        $nomi = implode(', ', array_slice($voci, 0, 5)) . (count($voci) > 5 ? ' e altre ' . (count($voci) - 5) : '');

        return count($voci) === 1
            ? "«{$capitolo}» non può diventare «{$etichetta}»: sotto c'è una voce di {$delle} ({$nomi}). Spostala prima fuori dal capitolo, poi cambia il tipo."
            : "«{$capitolo}» non può diventare «{$etichetta}»: sotto ci sono voci di {$delle} ({$nomi}). Spostale prima fuori dal capitolo, poi cambia il tipo.";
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