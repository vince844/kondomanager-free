<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Enums\NaturaStorno;
use App\Exceptions\Pagamenti\FiscalYearClosedException;
use App\Exceptions\Pagamenti\NessunEsercizioApertoException;
use App\Exceptions\Pagamenti\PagamentoGiaStornatoException;
use App\Exceptions\Pagamenti\RitenutaInDelegaConfermataException;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\PagamentoFornitore;
use App\Services\Gestionale\PagamentoFornitoreService;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Controller invokable per lo storno di un pagamento fornitore.
 *
 * Riceve la motivazione obbligatoria dall'utente e delega tutta la
 * logica contabile a PagamentoFornitoreService::stornaPagamento(),
 * che crea la scrittura inversa append-only (paradigma ledger immutabile).
 *
 * Flusso post-storno:
 *  - Le fatture collegate ritornano in stato 'aperta' o 'parziale'
 *  - Il saldo del conto corrente viene ripristinato
 *  - Il pagamento originale viene marcato come 'stornato'
 *  - Viene dispatchato l'evento PagamentoStornato (after commit)
 */
class StornoPagamentoController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(
        Request $request,
        Condominio $condominio,
        PagamentoFornitore $pagamento,
        PagamentoFornitoreService $service
    ): RedirectResponse {
        // ── Guard: appartenenza al condominio ─────────────────────────────
        if ($pagamento->condominio_id !== $condominio->id) {
            abort(403, 'Il pagamento non appartiene a questo condominio.');
        }

        // ── Validazione input ──────────────────────────────────────────────
        $validated = $request->validate([
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
            // La natura dello storno (decisione 1099): decide la data. Senza, è una registrazione sbagliata e lo storno ha la data del pagamento.
            'natura' => ['nullable', Rule::enum(NaturaStorno::class)],
        ], [
            'motivo.required' => 'È obbligatorio specificare il motivo dello storno.',
            'motivo.min'      => 'Il motivo deve contenere almeno 10 caratteri.',
            'motivo.max'      => 'Il motivo non può superare 1000 caratteri.',
        ]);

        try {
            $service->stornaPagamento($pagamento, $validated['motivo'], NaturaStorno::tryFrom((string) ($validated['natura'] ?? '')));

            // Nel registro la lunghezza del motivo, non il testo: lo scrive l'amministratore e può portare nomi e fatti delle persone.
            Log::info("Storno pagamento #{$pagamento->id} eseguito da utente #" . Auth::id() . ' — motivo di ' . mb_strlen($validated['motivo']) . ' caratteri');

            $fatto = "Storno eseguito con successo. Le fatture collegate sono state riaperte e il saldo del conto è stato ripristinato.";

            // La ritenuta del pagamento già versata con una delega F24 (Coda 754 (10), decisione 704): lo storno passa, e il messaggio
            // dice che il pagamento rifatto della stessa fattura la riconosce (anche registrata di nuovo con lo stesso numero e la stessa data, dopo
            // lo storno della fattura). Un avviso, che resta in pagina finché non lo si chiude.
            $avviso = DelegaF24::avvisoRitenutaGiaVersata((int) $pagamento->id);

            return back()->with($avviso === null
                ? $this->flashSuccess($fatto)
                : $this->flashWarning($fatto.' '.$avviso));

        } catch (PagamentoGiaStornatoException $e) {
            return back()->with(
                $this->flashError('Operazione non consentita: questo pagamento è già stato stornato in precedenza.')
            );

        } catch (FiscalYearClosedException $e) {
            return back()->with(
                $this->flashError('Impossibile eseguire lo storno: nessun esercizio aperto disponibile per registrare la scrittura inversa.')
            );

        } catch (NessunEsercizioApertoException $e) {
            return back()->with(
                $this->flashError('Impossibile eseguire lo storno cross-esercizio: non esiste un esercizio corrente aperto per questo condominio.')
            );

        } catch (RitenutaInDelegaConfermataException $e) {
            // Coda 754 (10): la ritenuta è in una delega F24 confermata. La frase dice la delega e che cosa fare prima.
            return back()->with($this->flashError($e->getMessage()));

        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            // Il rifiuto della data (1095, 1121 (e)) torna alla pagina sotto il suo codice (1125), prima del catch generico che lo farebbe una frase
            // nel flash, «Errore di sistema durante lo storno: …», senza il codice (scettico della tappa 2, M2).
            throw $e->perLaPagina();

        } catch (\Exception $e) {
            Log::error("Errore storno pagamento #{$pagamento->id}: " . $e->getMessage(), [
                'pagamento_id'  => $pagamento->id,
                'condominio_id' => $condominio->id,
                'user_id'       => Auth::id(),
                'trace'         => $e->getTraceAsString(),
            ]);

            return back()->with(
                $this->flashError('Errore di sistema durante lo storno: ' . \App\Support\Errori\MessaggioPerLaPagina::di($e, 'StornoPagamentoController@__invoke'))
            );
        }
    }
}
