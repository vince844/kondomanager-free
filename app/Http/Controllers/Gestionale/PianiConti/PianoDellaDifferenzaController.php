<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiConti;

use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoConto;
use App\Services\Gestionale\PianoDellaDifferenza;
use App\Support\Errori\MessaggioPerLaPagina;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * «Crea il piano» della differenza (Coda 962, decisione 1352 (1)): un piano sulle rate non ancora emesse, con la differenza delle voci salite. Nasce da
 * approvare, come gli altri; poi la pagina porta al piano nuovo. Le cifre le calcola il servizio, non il browser: dalla finestra arrivano il nome e l'impronta
 * di ciò che ha mostrato, e il servizio si rifiuta se ora creerebbe altro (decisione 1365 (1)).
 */
class PianoDellaDifferenzaController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(Request $request, Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): RedirectResponse
    {
        abort_unless((int) $pianoConto->condominio_id === (int) $condominio->id, 404);
        $dati = $request->validate(['nome' => ['required', 'string', 'max:255']], ['nome.required' => 'Scrivi il nome del piano.']);
        $nome = trim($dati['nome']);
        if ($pianoConto->gestione !== null && ! PianoDellaDifferenza::nomeLibero($pianoConto->gestione, $nome)) {
            throw ValidationException::withMessages(['nome' => 'Esiste già un piano con questo nome: scegline un altro.']);
        }
        // Ciò che la finestra ha mostrato (decisione 1365 (1)): l'impronta, che il servizio confronta con ciò che creerebbe, e il piano di partenza, per la frase.
        $impronta = is_string($request->input('impronta')) ? $request->input('impronta') : null;
        $pianoVisto = filter_var($request->input('piano_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            $piano = PianoDellaDifferenza::crea($condominio, $esercizio, $pianoConto, $nome, $impronta, $pianoVisto === false ? null : $pianoVisto);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->with($this->flashError(MessaggioPerLaPagina::di($e, 'PianoDellaDifferenzaController')));
        }

        return redirect()->route('admin.gestionale.esercizi.piani-rate.show', ['condominio' => $condominio->id, 'esercizio' => $esercizio->id, 'pianoRate' => $piano->id])
            ->with($this->flashSuccess('Piano «' . $piano->nome . '» creato: nasce da approvare, come gli altri.'));
    }
}
