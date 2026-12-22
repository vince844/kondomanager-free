<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Segnalazione;

use App\Enums\Permission;
use App\Models\Segnalazione;
use App\Models\User;
use App\Support\Allegati\RegoleAllegati;
use App\Support\Portale\SegnalazioniDelPortale;
use App\Support\Segnalazioni\AssegnazioneSegnalazioni;
use App\Support\TestoFormattato;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * @method bool merge(string $key)
 */
class CreateSegnalazioneRequest extends FormRequest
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
        $regole = [
            // Solo in modifica: la casella «avvisa i destinatari». In creazione l'avviso parte
            // sempre, quindi il campo non arriva e `nullable` lo lascia passare.
            'avvisa_destinatari' => ['nullable', 'boolean'],
            'subject'       => 'required|string|max:255',
            'description'   => 'required|string',
            'priority'      => 'required|string',
            'stato'         => 'required|string',
            'can_comment'   => 'required|boolean',
            'commenti_moderati' => ['sometimes', 'boolean'],
            'is_featured'   => 'required|boolean',
            'is_published'  => 'required|boolean',
            'anagrafiche'   => ['sometimes', 'array', Rule::exists('anagrafiche', 'id'), $this->residentiDiUnaPrivata(...)],
            'condominio_id' => ['required', 'integer', Rule::exists('condomini', 'id')],
            // «Dove» (Coda 1179): facoltativo, una delle parti del portale; senza il campo la modifica non lo tocca, con il campo vuoto lo toglie.
            'dove'          => ['nullable', 'string', Rule::in(array_keys(SegnalazioniDelPortale::DOVE))],
            // Con «Altro» il posto a parole, facoltativo, al massimo sessanta caratteri; il controller lo butta con le altre parti.
            'dove_altro'    => ['nullable', 'string', 'max:60'],
        ];

        if ($this->user() && AssegnazioneSegnalazioni::puoAssegnare($this->user())) {
            $regole['assigned_to'] = ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')];
        }

        // Coda 303: l'autore si scrive solo alla creazione. In modifica `created_by` non ha regola, quindi non entra in
        // `validated()` neanche se il corpo lo porta: l'autore resta chi ha aperto la segnalazione (chi modifica sta in
        // `updated_by`, che mette il controller).
        // L'approvazione: alla creazione la decide il permesso di pubblicare (`prepareForValidation()`); in modifica la
        // cambia solo chi approva le segnalazioni, dalla tendina del modulo (decisione 303), e senza il campo resta
        // com'è (decisione 127.2). `checkPermissionTo()`, non `hasPermissionTo()`: dove la riga del permesso non è nel
        // database risponde «no» invece di lanciare un'eccezione.
        if ($this->inModifica()) {
            if ($this->user() && $this->user()->checkPermissionTo(Permission::APPROVE_SEGNALAZIONI->value)) {
                $regole['is_approved'] = ['sometimes', 'boolean'];
            }
        } else {
            $regole['created_by'] = 'required|exists:users,id';
            $regole['is_approved'] = 'required|boolean';
            $regole += RegoleAllegati::regoleValidazioneFile(obbligatorio: false);
        }

        return $regole;
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->inModifica() || $validator->errors()->isNotEmpty() || ! $this->hasFile('allegati')) {
                    return;
                }

                if ($errore = RegoleAllegati::erroreSpazio((array) $this->file('allegati', []))) {
                    $validator->errors()->add('allegati', $errore);
                }
            },
            function (Validator $validator): void {
                if (! $this->has('assigned_to') || ! $this->user() || ! AssegnazioneSegnalazioni::puoAssegnare($this->user())) {
                    return;
                }

                $assignedTo = $this->input('assigned_to');
                if (empty($assignedTo) || $validator->errors()->has('assigned_to')) {
                    return;
                }

                $segnalazione = $this->route('segnalazione');
                $eGiaAssegnata = ($segnalazione instanceof Segnalazione) && (int) $segnalazione->assigned_to === (int) $assignedTo;
                if ($eGiaAssegnata) {
                    return;
                }

                $destinatario = User::find($assignedTo);
                if (! $destinatario || ! AssegnazioneSegnalazioni::puoRicevere($destinatario)) {
                    $validator->errors()->add('assigned_to', __('segnalazioni.assignment.not_assignable'));
                }
            },
        ];
    }

    /**
     * Coda 304, decisione 127.4: i residenti di una segnalazione privata non si tolgono tutti dal
     * modulo. La privacy la decide `is_private`, e una privata senza residenti la vede comunque solo
     * il suo autore; ma il modulo che la svuota farebbe credere all'amministratore di averla resa di
     * tutto il condominio. Per renderla pubblica c'è il comando apposito, con la conferma.
     *
     * La regola guarda il **cambiamento**: scatta solo se in questo salvataggio i residenti passano da
     * almeno uno a nessuno. Una privata che non ne aveva già (un dato che può esistere nel database)
     * si apre e si salva com'è; resta privata, del suo autore.
     *
     * Il messaggio indica una strada che chi salva ha: «Rendi pubblica» a chi lo può usare
     * (`SegnalazionePolicy::rendiPubblica`), e chi lo può fare a chi non lo può usare.
     */
    private function residentiDiUnaPrivata(string $attribute, mixed $value, \Closure $fail): void
    {
        $segnalazione = $this->route('segnalazione');

        if (! ($segnalazione instanceof Segnalazione) || ! $segnalazione->is_private || ! empty($value)) {
            return;
        }

        if (! $segnalazione->anagrafiche()->exists()) {
            return;
        }

        $fail(Gate::forUser($this->user())->allows('rendiPubblica', $segnalazione)
            ? __('segnalazioni.privacy.residents_required')
            : __('segnalazioni.privacy.residents_required_ask_approver'));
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
        if ($this->has('description') && is_string($this->input('description'))) {
            $this->merge([
                'description' => TestoFormattato::sanifica($this->input('description')),
            ]);
        }

        if ($this->user() && ! AssegnazioneSegnalazioni::puoAssegnare($this->user())) {
            $this->offsetUnset('assigned_to');
            $this->request->remove('assigned_to');
            $this->query->remove('assigned_to');
        }

        if ($this->inModifica()) {
            if ($this->user() && ! $this->user()->checkPermissionTo(Permission::APPROVE_SEGNALAZIONI->value)) {
                $this->offsetUnset('is_approved');
                $this->request->remove('is_approved');
                $this->query->remove('is_approved');
            }
            return;
        }

        $user = Auth::user();

        $this->merge([
            'created_by'  => $user->id,
            'is_approved' => $user->hasPermissionTo(Permission::PUBLISH_SEGNALAZIONI->value)
        ]);
    }

    public function messages(): array
    {
        return [
            'condominio_id.required' => 'Seleziona un condominio.',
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
            'subject'       => __('validation.attributes.segnalazioni.subject'),
            'description'   => __('validation.attributes.segnalazioni.description'),
            'is_published'  => __('validation.attributes.segnalazioni.is_published'),
            'priority'      => __('validation.attributes.segnalazioni.priority'),
            'stato'         => __('validation.attributes.segnalazioni.stato'),
            'condominio_id' => __('validation.attributes.segnalazioni.condominio_id'),
            'dove'          => __('validation.attributes.segnalazioni.dove'),
            'dove_altro'    => __('validation.attributes.segnalazioni.dove_altro'),
        ];
    }
}
