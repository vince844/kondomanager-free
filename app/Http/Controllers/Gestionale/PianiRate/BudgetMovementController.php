<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiRate;

use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Gestionale\BudgetMovement;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\BudgetMovementService;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BudgetMovementController extends Controller
{
    use HandleFlashMessages;

    /** Il rifiuto di «Sposta spesa» in un piano straordinario. */
    public const RIFIUTO_STRAORDINARIO = 'Nei piani straordinari non si sposta budget: le voci del piano sono le fatture.';

    public function __construct(
        protected BudgetMovementService $budgetService
    ) {}

    /**
     * Esegue lo spostamento di budget.
     * Route: admin.gestionale.piani-rate.move-budget
     */
    public function store(Request $request, Condominio $condominio, PianoRate $pianoRate)
    {
        // ⚠️ Il binding implicito risolve `{pianoRate}` per id, senza guardare il condominio
        // dell'indirizzo: niente lega i due parametri fra loro. Guardia a mano, come in
        // `CassaController` e `TabellaQuotaController`. Vedi la coda ㊷ in `docs/roadmap.md`.
        abort_unless($pianoRate->condominio_id === $condominio->id, 404);
        if (($rifiuto = $pianoRate->rifiutoDegliAddebiti()) !== null) {
            return back()->withErrors(['piano' => $rifiuto]);
        }
        // Decisione 1117: le righe del piano di un anno terminato, approvato o bloccato non cambiano.
        if (($rifiuto = $pianoRate->fraseDelleQuoteFerme()) !== null) {
            return back()->withErrors(['piano' => $rifiuto]);
        }
        // Nel piano straordinario le voci del piano sono le fatture, che non hanno una riga in `piano_rate_capitoli`: lo spostamento non ha su che cosa lavorare.
        if ($pianoRate->tipo === 'straordinario') {
            return back()->withErrors(['piano' => self::RIFIUTO_STRAORDINARIO]);
        }

        // 1. Validazione
        //
        // ⚠️ `exists:conti,id` **senza perimetro** accettava una voce di spesa di un altro
        // condominio: i due id arrivano dal **corpo** della richiesta, quindi non li chiude né il
        // binding di rotta né `scopeBindings()`. Il controllo al punto 3 qui sotto pretende solo
        // che sorgente e destinazione stiano nello **stesso** piano dei conti — che potevano
        // essere entrambe di un piano estraneo. Ora le due regole sono ambitate ai piani dei conti
        // di questo condominio.
        $contiDelCondominio = Rule::exists('conti', 'id')->whereIn(
            'piano_conto_id',
            PianoConto::query()->where('condominio_id', $condominio->id)->pluck('id')->all(),
        );

        // `integer` prima di `exists`: `exists` accetta anche un elenco di id, e `findOrFail` di un elenco rende una collezione, non una voce.
        // Un elenco al posto dell'id è un errore sul campo, con la scelta da rifare, e non il testo di un'eccezione.
        // L'importo (1.13.0-beta.2): con la virgola, come lo manda la finestra («200,00», «1.000,50»), o il numero con il punto e l'intero di
        // prima («200.00», «200»). «1.200» senza i decimali si legge in due modi e si rifiuta. Il campo si chiama «importo» nei messaggi.
        $validated = $request->validate([
            'source_id' => ['bail', 'required', 'integer', $contiDelCondominio],
            'destination_id' => ['bail', 'required', 'integer', 'different:source_id', $contiDelCondominio],
            'amount' => ['bail', 'required', 'regex:/^(\d+([.,]\d{1,2})?|\d{1,3}(\.\d{3})+,\d{1,2})$/',
                fn (string $campo, mixed $valore, \Closure $rifiuta) => MoneyHelper::toCents((string) $valore) > 0
                    ? null : $rifiuta('L\'importo da spostare deve essere maggiore di zero.')],
            'reason' => 'required|string|max:255',
        ], [
            'source_id.integer' => 'La voce da cui spostare il budget non è valida: scegli una voce dal menu «Preleva da».',
            'destination_id.integer' => 'La voce su cui spostare il budget non è valida: scegli una voce dal menu «Sposta su».',
            'amount.regex' => 'L\'importo non è valido: scrivilo come 200,00.',
        ], [
            'amount' => 'importo',
            'reason' => 'motivazione',
            'source_id' => 'voce da cui spostare',
            'destination_id' => 'voce su cui spostare',
        ]);

        try {
            // 2. Conversione sicura in centesimi (Money Pattern)
            $amountCents = MoneyHelper::toCents($validated['amount']);
            
            $userId = Auth::id();

            // 3. Verifica Coerenza Piano dei Conti (Security)
            $source = Conto::findOrFail($validated['source_id']);
            $dest = Conto::findOrFail($validated['destination_id']);

            if ($source->piano_conto_id !== $dest->piano_conto_id) {
                 return back()->withErrors(['destination_id' => 'Sorgente e Destinazione devono appartenere allo stesso Piano dei Conti.']);
            }

            // 4. Esecuzione tramite Service
            $this->budgetService->moveBudget(
                $pianoRate,
                $validated['source_id'],
                $validated['destination_id'],
                $amountCents,
                $validated['reason'],
                $userId
            );

            return back()->with($this->flashSuccess('Budget riallocato con successo.'));

        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (\Exception $e) {
            Log::error("Budget Movement Error: " . $e->getMessage());
            return back()->withErrors(['amount' => 'Errore di sistema: ' . \App\Support\Errori\MessaggioPerLaPagina::di($e, 'BudgetMovementController@store')]);
        }
    }

    /**
     * Storna un movimento di Sposta Spesa — beta.73, prima non esisteva nessuna via.
     *
     * Il messaggio che blocca la rimozione di una voce coinvolta dice da anni «devi annullare
     * questi movimenti (restituendo i fondi)»: fino a questa beta non c'era nessun'azione dietro
     * quella frase. Questa rotta la rende vera.
     * Route: admin.gestionale.piani-rate.budget-movements.reverse
     */
    public function reverse(Request $request, Condominio $condominio, PianoRate $pianoRate, BudgetMovement $budgetMovement)
    {
        // Stessa guardia manuale di store(): il binding implicito risolve gli id senza legarli
        // fra loro, quindi vanno controllati a mano — vedi la coda ㊷ in docs/roadmap.md.
        abort_unless($pianoRate->condominio_id === $condominio->id, 404);
        abort_unless($budgetMovement->piano_rate_id === $pianoRate->id, 404);
        // Decisione 1117: anche lo storno di uno spostamento cambia le righe del piano.
        if (($rifiuto = $pianoRate->fraseDelleQuoteFerme()) !== null) {
            return back()->withErrors(['piano' => $rifiuto]);
        }

        try {
            $this->budgetService->reverseMovement($budgetMovement, Auth::id());

            return back()->with($this->flashSuccess('Movimento stornato: i fondi sono tornati alla voce di origine.'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (\Exception $e) {
            Log::error("Budget Movement Reverse Error: " . $e->getMessage());
            return back()->withErrors(['amount' => 'Errore di sistema: ' . \App\Support\Errori\MessaggioPerLaPagina::di($e, 'BudgetMovementController@reverse')]);
        }
    }
}