<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Saldi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Valida l'aggiornamento di un saldo iniziale.
 *
 * Controlli:
 *   - saldo_iniziale obbligatorio e intero (centesimi)
 *   - gestione_id obbligatorio e appartenente al condominio
 *   - il saldo non deve essere già applicato a un piano rate (muro contabile)
 *   - il saldo deve appartenere al condominio della route (ownership)
 */
class UpdateSaldoRequest extends FormRequest
{
    public const FRASE_GESTIONE_DELLA_RIGA = 'Un saldo resta sulla gestione su cui è stato registrato: per spostarlo, eliminalo e registralo di nuovo.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'saldo_iniziale' => ['required', 'integer'],
            'gestione_id'    => ['required', 'integer', 'exists:gestioni,id'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $saldo      = $this->route('saldo');
                $condominio = $this->route('condominio');

                // Ownership: il saldo deve appartenere a questo condominio
                if ($saldo->condominio_id !== $condominio->id) {
                    $validator->errors()->add(
                        'saldo',
                        'Il saldo non appartiene a questo condominio.'
                    );
                    return;
                }

                // 1.13.0-beta.3: la riga scritta dalla chiusura si toglie solo annullando l'approvazione.
                if (($frase = $saldo->fraseDelRiporto()) !== null) {
                    $validator->errors()->add('saldo', $frase);
                    return;
                }

                // Decisione 1105: l'esercizio del saldo prima di tutto (approvato o bloccato non cambia; nel terminato, preso da un piano, dal piano).
                if (($frase = $saldo->fraseDellEsercizio('modifica')) !== null) {
                    $validator->errors()->add('saldo', $frase);
                    return;
                }

                // Decisione 529 (1.12.0-beta.12): la coppia del versamento di un erede sul debito ereditato si toglie solo stornando l'incasso.
                if (\App\Services\Gestionale\Accessori\VersamentoDegliEredi::rigaDellaCoppia($saldo)) {
                    $validator->errors()->add('saldo', \App\Services\Gestionale\Accessori\VersamentoDegliEredi::FRASE_COPPIA_NEL_WALLET);
                    return;
                }

                // B2 (inv. 19): la coppia di conguaglio di un passaggio somma zero per costruzione, e non si
                // tocca a metà. Si corregge dal passaggio, o con un saldo manuale a parte, legato a quel passaggio.
                if ($saldo->dellArretrato()) {
                    $validator->errors()->add('saldo', \App\Models\Saldo::FRASE_ARRETRATO);
                    return;
                }
                // Decisione 67 (3): un saldo da cui una successione ha calcolato l'arretrato agli eredi.
                if (($frase = $saldo->fraseFonteDellArretrato()) !== null) {
                    $validator->errors()->add('saldo', $frase);
                    return;
                }
                // Coda 1227: il saldo che «Approva il …» ha contato come già questo conguaglio.
                if (($frase = $saldo->fraseContatoNelRiporto()) !== null) {
                    $validator->errors()->add('saldo', $frase);
                    return;
                }
                if ($saldo->subentro_id !== null && $saldo->subentro?->arretratoAgliEredi()) {
                    $validator->errors()->add('saldo', \App\Models\Saldo::FRASE_CONGUAGLIO_CON_ARRETRATO);
                    return;
                }
                if ($saldo->subentro_id !== null) {
                    $validator->errors()->add('saldo', 'Questa riga fa parte del conguaglio di un passaggio di titolarità (righe di segno opposto che sommano zero, una coppia per ogni persona che entra): non si modifica da sola. Se le parti hanno regolato diversamente, annulla il conguaglio dallo storico dell\'unità («Passaggi registrati»): toglie tutte le sue righe insieme, con la tua nota; se un piano le ha già emesse, resta un saldo manuale di segno opposto in «Saldi iniziali», legato a quel passaggio.');
                    return;
                }

                // Muro contabile: la soglia è l'EMISSIONE, non la generazione.
                // Finché il piano non è emesso né incassato resta interamente
                // riscrivibile — «Ricalcola» lo dimostra — quindi il saldo che
                // lo alimenta si può ancora correggere.
                if ($saldo->eBloccato()) {
                    $piano = $saldo->pianoRate;

                    $validator->errors()->add(
                        'saldo',
                        // Rilievo V9 del giro di verifica della .42: la ragione vera del fermo e il suo rimedio. Un piano fermo solo
                        // per il conguaglio di un passaggio non ha emissioni da annullare.
                        $piano
                            ? "Non puoi modificare questo saldo: è incluso nel piano rate «{$piano->nome}», che "
                                . ($piano->fraseDelFermo() ?? 'non si riscrive più') . '. '
                                . (($rimedi = $piano->rimediDelFermo()) !== [] ? 'Per correggerlo: ' . implode('; ', $rimedi) . '.' : '')
                            : 'Non puoi modificare un saldo già incluso in un piano rate emesso.'
                    );
                    return;
                }

                // 1.11.0-beta.53 (Coda 244): una riga legata a un passaggio resta sulla gestione su cui è stata scritta. La modifica cambia
                // l'importo e il legame resta (le regole non hanno `passaggio_id`).
                if ($saldo->passaggio_id !== null && (int) $this->input('gestione_id') !== (int) $saldo->gestione_id) {
                    $validator->errors()->add('gestione_id', 'Un saldo legato a un passaggio resta sulla sua gestione: per spostarlo, eliminalo e registralo di nuovo.');
                    return;
                }
                // Anche la riga scritta a mano resta sulla sua gestione: la pagina rimanda sempre quella, e su un'altra gestione il posto
                // (persona, unità, gestione, esercizio) non sarebbe stato controllato come alla registrazione.
                if ((int) $this->input('gestione_id') !== (int) $saldo->gestione_id) {
                    $validator->errors()->add('gestione_id', self::FRASE_GESTIONE_DELLA_RIGA);
                    return;
                }

                // La gestione deve appartenere al condominio
                $gestioneAppartiene = $condominio->gestioni()
                    ->where('id', $this->input('gestione_id'))
                    ->exists();

                if (!$gestioneAppartiene) {
                    $validator->errors()->add(
                        'gestione_id',
                        'La gestione selezionata non appartiene a questo condominio.'
                    );
                }
            }
        ];
    }

    public function messages(): array
    {
        return [
            'saldo_iniziale.required' => 'Inserisci un importo.',
            'saldo_iniziale.integer'  => 'L\'importo deve essere un numero intero (centesimi).',
            'gestione_id.required'    => 'Seleziona una gestione.',
            'gestione_id.exists'      => 'La gestione selezionata non esiste.',
        ];
    }
}
