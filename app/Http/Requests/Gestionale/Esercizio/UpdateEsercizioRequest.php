<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Esercizio;

use App\Support\EserciziSovrapposti;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @method bool merge(string $key)
 * @method bool input(string $key)
 * @method \Illuminate\Routing\Route|null route(string|null $param = null, mixed $default = null)
 */
class UpdateEsercizioRequest extends FormRequest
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
        return [
            'nome'                => 'required|string|max:255', 
            'descrizione'         => 'required|string|max:255',
            'data_inizio'         => 'required|date',
            'data_fine'           => 'required|date|after_or_equal:data_inizio',
            // Il campo «Stato» non c'è più (Coda 295, decisione 1082): lo stato lo cambiano solo l'apertura e, nella beta.3, approvazione, chiusura e
            // blocco. Uno `stato` mandato da una pagina di prima non entra fra i dati validati.
            'note'                => 'sometimes|nullable|string',
            // La conferma della domanda «Salva lo stesso?» (1.13.0-beta.2, tappa 3; 1123 (1)): la pagina rimanda il modulo con `true`.
            'conferma_registrazioni_fuori' => 'sometimes|boolean',
        ];
    }

    /**
     * Le date di un esercizio e le sovrapposizioni.
     *
     * - **Le date di un esercizio che non è in corso non si cambiano** (decisione 1123; scettico del progetto, M6): le registrazioni stanno nell'esercizio
     *   della loro data, e cambiare le date di un terminato, di un approvato o di un bloccato le sposterebbe da un anno all'altro senza toccarle. Il nome,
     *   la descrizione e le note sì. Le date dell'in corso si cambiano: è il rimedio di un esercizio nato con le date sbagliate (`AnnoACavallo`); l'avviso
     *   con quante registrazioni cambiano esercizio è della tappa 3.
     * - Coda 525: un giorno sta in un esercizio solo; si controlla solo se le date cambiano, così un esercizio già sovrapposto da una versione di prima si
     *   rinomina senza toccarle.
     *
     * Il condominio si legge dall'ESERCIZIO, non dalla rotta: le rotte annidate non hanno scopeBindings, quindi il condominio di rotta può non essere
     * quello a cui l'esercizio appartiene. Il controllo «un solo esercizio in corso» non serve più qui: lo stato non cambia dalla modifica.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $esercizio = $this->route('esercizio');
            if (! $esercizio instanceof \App\Models\Esercizio || $validator->errors()->hasAny(['data_inizio', 'data_fine'])) {
                return;
            }
            $cambiaInizio = Carbon::parse($this->input('data_inizio'))->toDateString() !== $esercizio->data_inizio->toDateString();
            $cambiaFine = Carbon::parse($this->input('data_fine'))->toDateString() !== $esercizio->data_fine->toDateString();
            if (! $cambiaInizio && ! $cambiaFine) {
                return;
            }
            if (! $esercizio->inCorso()) {
                $validator->errors()->add($cambiaFine ? 'data_fine' : 'data_inizio',
                    "Le date dell'esercizio «{$esercizio->nome}» non si cambiano più: le registrazioni stanno nell'esercizio della loro data, e cambiarle le "
                    ."sposterebbe da un anno all'altro. Si cambiano solo le date dell'esercizio in corso.");

                return;
            }
            // I26 (B7 della tappa 2): l'in corso viene dopo il terminato. Non finisce prima che il terminato cominci, e non comincia prima che finisca: le
            // registrazioni del terminato stanno nel suo periodo, e un in corso spostato prima le farebbe cadere in un anno che non è il loro. Dalla 1137 la
            // stessa regola per ogni altro esercizio dello stesso condominio, terminato, approvato o bloccato: un in corso prima di un anno chiuso rompe
            // l'ordine degli esercizi (1123), e la sovrapposizione da sola non vede il 2027 spostato tutto al 2025 con il 2026 bloccato.
            // Si confronta solo con gli esercizi che cominciano prima dell'in corso (scettico della tappa 2, M3): con il 2027 bloccato dopo il 2026 in corso
            // (1127, R1) la fine del 2026 si corregge dentro il suo anno, e un esercizio dopo lo tiene la regola delle sovrapposizioni. Lo stato chiuso è
            // ogni stato non scrivibile, anche un `chiuso` rimasto (M7 della tappa 1).
            $inizio = Carbon::parse($this->input('data_inizio'))->toDateString();
            $fine = Carbon::parse($this->input('data_fine'))->toDateString();
            $finiti = \App\Models\Esercizio::query()->where('condominio_id', $esercizio->condominio_id)
                ->where(fn ($q) => $q->where('stato', \App\Models\Esercizio::TERMINATO)->orWhereNotIn('stato', \App\Models\Esercizio::SCRIVIBILI))
                ->whereKeyNot($esercizio->id)->orderByDesc('data_fine')->get()
                ->filter(fn ($t) => $t->data_inizio->toDateString() < $esercizio->data_inizio->toDateString());
            foreach ($finiti as $t) {
                if ($fine < $t->data_inizio->toDateString()) {
                    $validator->errors()->add('data_fine', "L'esercizio in corso finirebbe il " . Carbon::parse($fine)->format('d/m/Y') . ", prima dell'esercizio "
                        . $t->nomeEStato() . ', che comincia il ' . $t->data_inizio->format('d/m/Y') . ": l'esercizio in corso viene dopo gli altri esercizi.");

                    return;
                }
                if ($inizio <= $t->data_fine->toDateString()) {
                    $validator->errors()->add('data_inizio', "L'esercizio in corso comincerebbe il " . Carbon::parse($inizio)->format('d/m/Y') . ', prima che finisca '
                        . "l'esercizio " . $t->nomeEStato() . ' (il ' . $t->data_fine->format('d/m/Y') . '): comincia dal ' . $t->data_fine->copy()->addDay()->format('d/m/Y')
                        . ' in poi.');

                    return;
                }
            }
            EserciziSovrapposti::controlla($validator, (int) $esercizio->condominio_id, $this->input('data_inizio'), $this->input('data_fine'), (int) $esercizio->id);
            if ($validator->errors()->isNotEmpty() || $this->boolean('conferma_registrazioni_fuori')) {
                return;
            }
            // 1123 (1), tappa 3: le registrazioni dell'esercizio che con le date nuove restano fuori dal suo periodo cambiano esercizio per la regola della
            // data. La prima volta il programma chiede, con la cifra; la pagina chiede conferma e rimanda il modulo con `conferma_registrazioni_fuori`.
            $fuori = self::registrazioniCheEscono($esercizio, $inizio, $fine);
            if ($fuori > 0) {
                $validator->errors()->add('conferma_registrazioni_fuori', 'Con queste date ' . $fuori . ($fuori === 1 ? ' registrazione' : ' registrazioni')
                    . ' ' . \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::nominato((string) $this->input('nome', $esercizio->nome), 'del') . ' '
                    . ($fuori === 1 ? 'resta' : 'restano')
                    . ' fuori dal suo periodo: le trovi nei controlli dell\'apertura. Salva lo stesso?');
            }
        });
    }

    /**
     * Le registrazioni dell'esercizio (non cancellate, senza le aperture) con la data nel periodo di oggi e fuori da quello nuovo: quelle che le date nuove
     * lasciano fuori. Gli estremi compresi; la data confrontata con il giorno dopo, come in `AnnoACavallo` (su SQLite la data può avere l'ora).
     */
    private static function registrazioniCheEscono(\App\Models\Esercizio $esercizio, string $inizio, string $fine): int
    {
        $dopo = fn (string $giorno) => Carbon::parse($giorno)->addDay()->toDateString();

        return \Illuminate\Support\Facades\DB::table('scritture_contabili')->where('esercizio_id', $esercizio->id)->whereNull('deleted_at')
            ->where('tipo_movimento', '<>', 'apertura')
            ->where('data_competenza', '>=', $esercizio->data_inizio->toDateString())->where('data_competenza', '<', $dopo($esercizio->data_fine->toDateString()))
            ->where(fn ($q) => $q->where('data_competenza', '<', $inizio)->orWhere('data_competenza', '>=', $dopo($fine)))
            ->count();
    }
}
