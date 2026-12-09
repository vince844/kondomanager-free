<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Saldi;

use App\Models\Gestionale\Subentro;
use App\Models\Gestione;
use App\Models\Saldo;
use App\Traits\HasEsercizio;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Valida e blocca i duplicati per entrambi i tipi di saldo:
 *
 * Personale: un solo saldo per (esercizio, gestione, immobile, anagrafica), senza contare quelli scritti da un passaggio né quelli legati a un passaggio
 * Solidale:  un solo saldo per (esercizio, gestione, immobile) con anagrafica_id NULL, con la stessa eccezione
 *
 * Con `passaggio_id` (1.11.0-beta.53, Coda 244) la riga è legata a un passaggio di titolarità: la parte di una fermata che il programma non
 * sposta, quindi mai di € 0,00. Non occupa il posto, e il posto non si guarda; si controlla invece che il passaggio sia un passaggio padre
 * di questo condominio, non annullato, con il registro, la cui famiglia comprenda l'unità; che la persona abbia o abbia avuto una riga su
 * quell'unità; che la gestione sia fra quelle attive del condominio. Il doppione delle righe legate lo controlla
 * `SaldoInizialeController::store`, dentro la transazione.
 */
class CreateSaldoRequest extends FormRequest
{
    use HasEsercizio; 

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'anagrafica_id'  => ['nullable', 'integer', 'exists:anagrafiche,id', 'required_with:passaggio_id'],
            'immobile_id'    => ['required', 'integer', 'exists:immobili,id'],
            'gestione_id'    => ['required', 'integer', 'exists:gestioni,id'],
            'saldo_iniziale' => ['required', 'integer'],
            'passaggio_id'   => ['nullable', 'integer'],
            // La nota del saldo scritto a mano (1.13.0-beta.2, decisioni 1231 (2) e 1234): perché c'è, per esempio il pareggio di un errore in un anno chiuso.
            'descrizione'    => ['nullable', 'string', 'max:255'],
            // L'origine del pregresso (1.12.0-beta.4): facoltativa e senza una risposta già scelta; un esercizio solo con l'esercizio.
            'origine_dichiarata'   => ['nullable', 'string', \Illuminate\Validation\Rule::in(\App\Services\Gestionale\Debiti\OriginePregresso::VOCI)],
            'esercizio_origine_id' => ['nullable', 'integer', 'required_if:origine_dichiarata,' . \App\Services\Gestionale\Debiti\OriginePregresso::ESERCIZIO],
        ];
    }

    /**
     * Validazione after: controlla unicità in base al tipo di saldo.
     * Chiamata dopo che le rules() di base sono passate.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return; // Non proseguire se ci sono già errori
                }

                $condominio = $this->route('condominio');

                // L'esercizio d'origine dichiarato è uno del condominio.
                if ($this->input('origine_dichiarata') === \App\Services\Gestionale\Debiti\OriginePregresso::ESERCIZIO
                    && ! $condominio->esercizi()->whereKey((int) $this->input('esercizio_origine_id'))->exists()) {
                    $validator->errors()->add('esercizio_origine_id', 'Scegli l\'esercizio d\'origine fra quelli del condominio.');

                    return;
                }
                
                // 2. Usiamo il metodo del Trait passandogli il condominio
                $esercizio = $this->getEsercizioCorrente($condominio);

                if (!$esercizio) {
                    $validator->errors()->add('error', 'Nessun esercizio aperto per questo condominio.');
                    return;
                }

                $anagraficaId = $this->input('anagrafica_id');
                $gestioneId   = $this->input('gestione_id');
                $immobileId   = $this->input('immobile_id');

                if ($this->filled('passaggio_id')) {
                    // Una riga legata a zero non sposta nessuna parte: si rifiuta sull'importo. Senza legame resta come prima.
                    if ((int) $this->input('saldo_iniziale') === 0) {
                        $validator->errors()->add('saldo_iniziale', 'Un saldo legato a un passaggio di € 0,00 non sposta niente: scrivi l\'importo della parte.');

                        return;
                    }
                    // La riga legata a un passaggio non occupa il posto: il posto non si guarda.
                    $this->controllaIlPassaggio($validator, $condominio, (int) $this->input('passaggio_id'), (int) $anagraficaId, (int) $immobileId, (int) $gestioneId);

                    return;
                }

                // Il posto (un saldo per persona, gestione, unità ed esercizio): la stessa funzione che la scrittura ripete dentro la transazione.
                // La persona del saldo è del condominio, o ha (o ha avuto, anche chiusa) una riga su questa unità: il venditore uscito. La riga
                // legata a un passaggio ha il suo controllo, sopra (la persona con una riga sull'unità).
                if ($anagraficaId !== null && ! self::personaDelCondominioODellUnita((int) $anagraficaId, (int) $condominio->id, (int) $immobileId)) {
                    $validator->errors()->add('anagrafica_id', self::FRASE_PERSONA_ALTRUI);

                    return;
                }

                $frase = self::fraseDelPostoOccupato((int) $esercizio->id, (int) $gestioneId, (int) $immobileId, $anagraficaId === null ? null : (int) $anagraficaId);
                if ($frase !== null) {
                    $validator->errors()->add('anagrafica_id', $frase);
                }
            }
        ];
    }

    /**
     * Il posto del saldo scritto a mano: la frase del rifiuto se è già occupato, altrimenti null. Lo usano la richiesta e, dentro la transazione e
     * dopo il blocco dell'unità, `SaldoInizialeController::store` (Coda 323: due invii quasi insieme passavano tutti e due la richiesta).
     *
     * B2 (S5): le righe del conguaglio di un passaggio (`subentro_id`) non occupano il posto — dopo un subentro l'entrante deve poter registrare
     * un suo pregresso sulla stessa gestione. Dalla 1.11.0-beta.53 nemmeno le righe legate a un passaggio (`passaggio_id`): il posto conta un
     * saldo per persona, gestione, unità ed esercizio, senza contare quelli scritti da un passaggio né quelli legati a un passaggio.
     * Il saldo solidale (senza persona) è uno solo per esercizio, gestione e unità. La regola vive in `Saldo::scopePostoOccupato`, che usa anche
     * l'importazione.
     */
    public static function fraseDelPostoOccupato(int $esercizioId, int $gestioneId, int $immobileId, ?int $anagraficaId): ?string
    {
        if (! Saldo::postoOccupato($esercizioId, $gestioneId, $immobileId, $anagraficaId)->exists()) {
            return null;
        }

        return $anagraficaId === null
            ? 'Esiste già un saldo solidale per questo immobile in questa gestione. Modifica quello esistente.'
            : 'Esiste già un saldo per questa anagrafica in questa gestione.';
    }

    /** Il passaggio padre a cui la riga si lega, la sua unità, la persona e la gestione: ogni rifiuto dice il campo e la ragione. */
    private function controllaIlPassaggio(Validator $validator, $condominio, int $passaggioId, int $anagraficaId, int $immobileId, int $gestioneId): void
    {
        $passaggio = Subentro::query()->whereKey($passaggioId)->where('condominio_id', $condominio->id)->whereNull('subentro_padre_id')->first();
        if ($passaggio === null) {
            $validator->errors()->add('passaggio_id', self::FRASE_PASSAGGIO_ALTRUI);

            return;
        }
        if (! is_array($passaggio->registro)) {
            // Un passaggio senza registro non si annulla dal programma (`AnnullaPassaggioAction::motivoBlocco`): una riga legata a lui non si toglierebbe.
            $validator->errors()->add('passaggio_id', 'Questo passaggio è stato registrato da una versione che non teneva il registro di ciò che scriveva e non si annulla dal programma: un saldo per lui si scrive senza legame.');

            return;
        }
        $unita = Subentro::conAnnullati()->where(fn ($q) => $q->whereKey($passaggio->id)->orWhere('subentro_padre_id', $passaggio->id))
            ->pluck('immobile_id')->map(fn ($id) => (int) $id)->all();
        if (! in_array($immobileId, $unita, true)) {
            $validator->errors()->add('passaggio_id', 'Il passaggio scelto non riguarda questa unità.');

            return;
        }
        // Una persona dell'unità: chi ha o ha avuto una riga di titolarità lì, in qualunque periodo (la stessa lista che il modale offre).
        if (! DB::table('anagrafica_immobile')->where('anagrafica_id', $anagraficaId)->where('immobile_id', $immobileId)->exists()) {
            $validator->errors()->add('anagrafica_id', 'Questa persona non ha mai avuto una riga su questa unità: un saldo legato a un passaggio è di una delle sue persone.');

            return;
        }
        if (! Gestione::whereKey($gestioneId)->where('condominio_id', $condominio->id)->where('attiva', true)->exists()) {
            $validator->errors()->add('gestione_id', 'La gestione scelta non è fra quelle attive di questo condominio.');
        }
    }

    /** Il passaggio scelto non c'è fra quelli a cui legare: di un altro condominio, annullato, o il passaggio di una pertinenza. */
    public const FRASE_PERSONA_ALTRUI = 'La persona scelta non è di questo condominio e non ha mai avuto una riga su questa unità: scegli una persona del condominio.';

    /** La persona è fra quelle del condominio, o ha una riga (anche chiusa) sull'unità. */
    public static function personaDelCondominioODellUnita(int $anagraficaId, int $condominioId, int $immobileId): bool
    {
        return DB::table('anagrafica_condominio')->where('anagrafica_id', $anagraficaId)->where('condominio_id', $condominioId)->exists()
            || DB::table('anagrafica_immobile')->where('anagrafica_id', $anagraficaId)->where('immobile_id', $immobileId)->exists();
    }

    public const FRASE_PASSAGGIO_ALTRUI = 'Il passaggio scelto non è di questo condominio, o è stato annullato.';

    public function messages(): array
    {
        return [
            'anagrafica_id.required_with' => 'Un saldo legato a un passaggio è di una persona: scegli chi.',
            'immobile_id.required' => 'Seleziona un immobile.',
            'gestione_id.required' => 'Seleziona una gestione.',
            'saldo_iniziale.required' => 'Inserisci un importo.',
            'saldo_iniziale.integer'  => 'L\'importo deve essere un numero intero (centesimi).',
            'anagrafica_id.exists'    => 'L\'anagrafica selezionata non esiste.',
        ];
    }
}