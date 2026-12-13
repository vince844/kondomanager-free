<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Tabelle;

use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Tabella;
use App\Services\Gestionale\Tabelle\TabellaConAlcuneUnita;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Coda 1016 (decisioni 1275 e 1276): la finestra «Una tabella con alcune unità», dalla voce di spesa e dalla pagina «Tabelle».
 *
 * Tre rotte, tutte con «Modifica condomini» come le altre scritture delle tabelle (`TabellaController`):
 * - `dati`: le unità del condominio (palazzina, scala, titolari) e i valori di ogni tabella in millesimi, per riempire la finestra;
 * - `controlla`: i valori che il server calcolerebbe, le unità senza millesimi e la tabella che c'è già con quelle unità e quei valori;
 * - `store`: crea la tabella. Dalla finestra della voce (richiesta JSON) risponde con la tabella nata e non cambia pagina, così la voce che si sta scrivendo
 *   non perde niente; dalla pagina «Tabelle» apre i millesimi della tabella nuova, come «Duplica».
 *
 * Le unità e la tabella di partenza devono essere del condominio dell'indirizzo (errore di validazione sulla loro casella), e nessuna unità compare due volte.
 */
class TabellaConAlcuneUnitaController extends Controller
{
    use HandleFlashMessages;

    public function dati(Condominio $condominio): JsonResponse
    {
        Gate::authorize('update', $condominio);

        return response()->json(TabellaConAlcuneUnita::datiPerLaFinestra($condominio));
    }

    public function controlla(Request $request, Condominio $condominio): JsonResponse
    {
        Gate::authorize('update', $condominio);

        [$unita, $modo, $riporta, $partenza] = $this->letti($request, $condominio, false);
        $calcolo = TabellaConAlcuneUnita::valori($unita, $modo, $riporta, $partenza);
        $nonSiPuo = $calcolo['senza_valore'] !== [] || $calcolo['azzerate'] !== [];
        $esistente = $nonSiPuo ? null : TabellaConAlcuneUnita::esistente($condominio, $calcolo['valori']);

        return response()->json([
            'valori' => $calcolo['valori'],
            'senza_valore' => $calcolo['senza_valore'],
            'frase_senza_valore' => $calcolo['senza_valore'] === [] ? null : $this->frase($calcolo['senza_valore'], $partenza),
            'azzerate' => $calcolo['azzerate'],
            'frase_azzerate' => $calcolo['azzerate'] === [] ? null : $this->fraseAzzerate($calcolo['azzerate']),
            'esistente' => $esistente === null ? null : ['id' => (int) $esistente->id, 'nome' => (string) $esistente->nome],
        ]);
    }

    public function store(Request $request, Condominio $condominio, TabellaConAlcuneUnita $crea): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $condominio);

        [$unita, $modo, $riporta, $partenza, $nome] = $this->letti($request, $condominio, true);

        $calcolo = TabellaConAlcuneUnita::valori($unita, $modo, $riporta, $partenza);
        if ($calcolo['senza_valore'] !== []) {
            // Con zero una unità non pagherebbe niente senza che nessuno lo sappia: non si crea, e si dice quale.
            throw ValidationException::withMessages(['unita' => $this->frase($calcolo['senza_valore'], $partenza)]);
        }
        if ($calcolo['azzerate'] !== []) {
            // Anche «Riporta a 1000» può portare a zero un valore piccolo (una cantina da 3 su 10.000): non si crea, e si dice quale.
            throw ValidationException::withMessages(['unita' => $this->fraseAzzerate($calcolo['azzerate'])]);
        }

        try {
            $tabella = $crea->crea($condominio, $partenza, $unita, $modo, $riporta, $nome, $request->user());
        } catch (\Throwable $e) {
            Log::error('Error creating tabella con alcune unita', ['condominio_id' => $condominio->id, 'message' => $e->getMessage()]);

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Non sono riuscito a creare la tabella: non ho cambiato niente.'], 500);
            }

            return back()->with($this->flashError('Non sono riuscito a creare la tabella: non ho cambiato niente.'));
        }

        if ($request->expectsJson()) {
            return response()->json(['id' => (int) $tabella->id, 'nome' => (string) $tabella->nome], 201);
        }

        return to_route('admin.gestionale.tabelle.quote.index', ['condominio' => $condominio->id, 'tabella' => $tabella->id])
            ->with($this->flashSuccess('Ho creato la tabella «' . $tabella->nome . '» con ' . count($unita) . (count($unita) === 1 ? ' unità' : ' unità') . ': qui sotto i suoi millesimi.'));
    }

    /**
     * Valida la richiesta e la porta in forma di lavoro.
     *
     * @return array{0: list<int>, 1: string, 2: bool, 3: ?Tabella, 4: string}
     */
    private function letti(Request $request, Condominio $condominio, bool $conNome): array
    {
        // Le unità del condominio si leggono una volta sola: `Rule::exists` farebbe una lettura per unità a ogni controllo (Coda 1016, scettico 2b B11).
        $delCondominio = Immobile::query()->where('condominio_id', $condominio->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $regole = [
            'unita' => ['required', 'array', 'min:1'],
            'unita.*' => ['integer', 'distinct', Rule::in($delCondominio)],
            'modo' => ['required', Rule::in([TabellaConAlcuneUnita::MODO_MILLESIMI, TabellaConAlcuneUnita::MODO_UGUALI])],
            'tabella_partenza_id' => [
                'nullable', 'integer', Rule::requiredIf(fn () => $request->input('modo') === TabellaConAlcuneUnita::MODO_MILLESIMI),
                Rule::exists('tabelle', 'id')->where('condominio_id', $condominio->id),
            ],
            'riporta_a_1000' => ['nullable', 'boolean'],
        ];
        if ($conNome) {
            $regole['nome'] = ['required', 'string', 'max:255'];
        }

        $dati = $request->validate($regole, [
            'unita.required' => 'Scegli almeno un\'unità.',
            'unita.min' => 'Scegli almeno un\'unità.',
            'unita.*.distinct' => 'Un\'unità compare due volte nella scelta.',
            'unita.*.in' => 'Una delle unità scelte non è di questo condominio.',
            'modo.required' => 'Scegli il valore di ognuna: i loro millesimi o parti uguali.',
            'modo.in' => 'Scegli il valore di ognuna: i loro millesimi o parti uguali.',
            'tabella_partenza_id.required' => 'Scegli la tabella da cui prendere i millesimi.',
            'tabella_partenza_id.exists' => 'La tabella scelta non è di questo condominio.',
            'nome.required' => 'Scrivi il nome della tabella.',
            'nome.max' => 'Il nome della tabella può avere al massimo 255 caratteri.',
        ]);

        $partenza = isset($dati['tabella_partenza_id']) ? Tabella::query()->find($dati['tabella_partenza_id']) : null;

        return [array_map('intval', $dati['unita']), $dati['modo'], (bool) ($dati['riporta_a_1000'] ?? false), $partenza, trim((string) ($dati['nome'] ?? ''))];
    }

    /** @param list<int> $senza */
    private function frase(array $senza, ?Tabella $partenza): string
    {
        return TabellaConAlcuneUnita::fraseSenzaMillesimi($this->nomiDelle($senza), (string) $partenza?->nome);
    }

    /** @param list<int> $azzerate */
    private function fraseAzzerate(array $azzerate): string
    {
        return TabellaConAlcuneUnita::fraseRiportaAZero($this->nomiDelle($azzerate));
    }

    /**
     * I nomi delle unità nell'ordine dato, con una lettura sola.
     *
     * @param  list<int>  $id
     * @return list<string>
     */
    private function nomiDelle(array $id): array
    {
        return Immobile::query()->whereIn('id', $id)->get()->sortBy(fn (Immobile $i) => array_search($i->id, $id, true))
            ->map(fn (Immobile $i) => TabellaConAlcuneUnita::nomeDellUnita($i))->values()->all();
    }
}
