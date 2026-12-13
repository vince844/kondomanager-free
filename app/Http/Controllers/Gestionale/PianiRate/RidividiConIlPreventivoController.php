<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiRate;

use App\Actions\PianoRate\RidividiConIlPreventivoAction;
use App\Exceptions\Gestionale\DestinatariCambiatiException;
use App\Exceptions\Gestionale\ScopertiNonAccettatiException;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** «Ridividi con il preventivo del nuovo anno» dalla pagina del piano (Coda 1009): cambia l'esercizio e ricalcola, in un gesto solo. */
class RidividiConIlPreventivoController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(Request $request, Condominio $condominio, Esercizio $esercizio, PianoRate $pianoRate, RidividiConIlPreventivoAction $azione): RedirectResponse
    {
        abort_unless((int) $pianoRate->condominio_id === (int) $condominio->id, 404);
        $dati = $request->validate(['nota' => ['nullable', 'string', 'max:500']], ['nota.max' => 'Il perché è lungo al massimo 500 caratteri.']);
        // L'impronta delle cifre che la finestra ha mostrato (decisione 1365 (1)): il confronto lo fa l'azione; una richiesta senza, o con altro, si rifiuta lì.
        $impronta = is_string($request->input('impronta')) ? $request->input('impronta') : null;

        try {
            $esito = $azione->execute($condominio, $pianoRate, isset($dati['nota']) ? trim((string) $dati['nota']) : null, $impronta);
        } catch (ScopertiNonAccettatiException|DestinatariCambiatiException) {
            return back()->with($this->flashError('Il ricalcolo con il preventivo del nuovo anno ha trovato quote da confermare: ricalcola il piano dal suo pulsante, leggi l\'avviso e poi sposta il piano.'));
        } catch (\DomainException $e) {
            return back()->with($this->flashError($e->getMessage()));
        }
        $nuovo = $esito['nuovo'];

        return redirect()->route('admin.gestionale.esercizi.piani-rate.show', [$condominio, $nuovo, $pianoRate])->with($this->flashSuccess(
            'Il piano «' . $pianoRate->nome . '» ora è dell\'esercizio «' . $nuovo->nome . '» e le sue rate sono ricalcolate con il preventivo: '
            . $esito['persone'] . ($esito['persone'] === 1 ? ' condòmino cambia.' : ' condòmini cambiano.')));
    }
}
