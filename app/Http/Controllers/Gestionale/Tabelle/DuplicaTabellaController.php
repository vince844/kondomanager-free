<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Tabelle;

use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Tabella;
use App\Services\Gestionale\Tabelle\DuplicaTabella;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Coda 1015 (decisione 1266): «Duplica» dal menu della riga dell'elenco delle tabelle. Le stesse guardie di `TabellaController::store`: chi può
 * («Modifica condomini») e il condominio dell'indirizzo; in più la tabella dev'essere di quel condominio, come in `destroy`. Dopo la copia si apre la
 * pagina dei millesimi della copia.
 */
class DuplicaTabellaController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(Request $request, Condominio $condominio, Tabella $tabella, DuplicaTabella $duplica): RedirectResponse
    {
        Gate::authorize('update', $condominio);

        // Una tabella di un altro condominio non si duplica: il binding implicito risolve i due modelli ciascuno per conto suo.
        abort_unless((int) $tabella->condominio_id === (int) $condominio->id, 404);

        $dati = $request->validate(['nome' => ['required', 'string', 'max:255']], [
            'nome.required' => 'Scrivi il nome della copia.',
            'nome.max' => 'Il nome della copia può avere al massimo 255 caratteri.',
        ]);

        try {
            $copia = $duplica->esegui($tabella, $dati['nome'], $request->user());
        } catch (\Throwable $e) {
            Log::error('Error duplicating tabella', ['tabella_id' => $tabella->id, 'condominio_id' => $condominio->id, 'message' => $e->getMessage()]);

            return back()->with($this->flashError('Non sono riuscito a duplicare la tabella: non ho cambiato niente.'));
        }

        return to_route('admin.gestionale.tabelle.quote.index', ['condominio' => $condominio->id, 'tabella' => $copia->id])
            ->with($this->flashSuccess('Ho duplicato «' . $tabella->nome . '»: la copia si chiama «' . $copia->nome . '».'));
    }
}
