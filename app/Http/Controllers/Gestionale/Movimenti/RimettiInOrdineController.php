<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Movimenti\StoreIncassoRateRequest;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\RiquadroChiuso;
use App\Services\Gestionale\Incassi\OrdineDelleDate;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * «Rimetti in ordine» (1.13.0-beta.4, Coda 1092, decisione 1377): la finestra che dice che cosa si scrive prima del clic, e il controllo dei versamenti già
 * registrati fuori dall'ordine delle date nella pagina «Incassi rate». Il calcolo è di {@see OrdineDelleDate}; lo storno e il modulo dell'incasso lo
 * chiamano dai loro controller.
 */
class RimettiInOrdineController extends Controller
{
    use HandleFlashMessages;

    /**
     * La finestra del modulo dell'incasso: il versamento che si registra, quelli dopo che si annullano e si registrano di nuovo, quelli che restano dove sono,
     * la ricevuta e gli interessi di mora. Sola lettura: la cifra degli interessi si prova in una transazione che si annulla.
     */
    public function anteprimaIncasso(StoreIncassoRateRequest $request, Condominio $condominio, OrdineDelleDate $ordine): JsonResponse
    {
        $validated = $request->validated();

        return response()->json($ordine->anteprima($condominio, (int) $validated['pagante_id'], $validated));
    }

    /** La finestra del controllo: i versamenti di una persona nell'ordine delle date, come «Rimetti in ordine» li scriverebbe. Sola lettura. */
    public function anteprima(Request $request, Condominio $condominio, OrdineDelleDate $ordine): JsonResponse
    {
        return response()->json($ordine->anteprima($condominio, $this->persona($request, $condominio)));
    }

    /**
     * «Rimetti in ordine» dal controllo: i versamenti della persona che cambiano rata si annullano e si registrano di nuovo, in una transazione, solo se la
     * proposta è ancora quella che la finestra ha mostrato.
     */
    public function store(Request $request, Condominio $condominio, OrdineDelleDate $ordine): RedirectResponse
    {
        $persona = $this->persona($request, $condominio);
        $impronta = $request->validate(['impronta' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']],
            ['impronta.*' => 'Non riesco a rimettere in ordine: ricarica la pagina e riprova.'])['impronta'];

        try {
            $esito = $ordine->esegui($condominio, $persona, null, null, $impronta);
        } catch (\DomainException $e) {
            return back()->with($this->flashError($e->getMessage()));
        } catch (\App\Exceptions\Gestionale\IncassoNonRegistrabileException $e) {
            return back()->with($this->flashError($e->getMessage()));
        }

        return back()->with($this->flashSuccess(OrdineDelleDate::fraseDelRimesso($esito) ?? 'I versamenti erano già nell\'ordine delle date.'));
    }

    /**
     * «Chiudi» sul riquadro «Versamenti fuori dall'ordine delle date»: per questo utente e questo condominio, con l'impronta dei casi che aveva davanti. Torna
     * quando i casi cambiano. Non scrive niente in contabilità.
     */
    public function chiudi(Request $request, Condominio $condominio): RedirectResponse
    {
        $impronta = $request->validate(
            ['impronta' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']],
            ['impronta.*' => 'Non riesco a chiudere il riquadro: ricarica la pagina e riprova.'],
        )['impronta'];

        RiquadroChiuso::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'condominio_id' => $condominio->id, 'riquadro' => RiquadroChiuso::VERSAMENTI_FUORI_ORDINE],
            ['impronta' => $impronta, 'chiuso_il' => now()],
        );

        return back();
    }

    /** La persona della richiesta, solo se è del condominio (la regola del pagante del modulo). */
    private function persona(Request $request, Condominio $condominio): int
    {
        $id = (int) $request->validate(['anagrafica_id' => ['required', 'integer']])['anagrafica_id'];
        abort_unless(Anagrafica::delCondominio((int) $condominio->id)->whereKey($id)->exists(), 404);

        return $id;
    }
}
