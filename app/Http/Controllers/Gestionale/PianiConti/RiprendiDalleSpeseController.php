<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiConti;

use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoConto;
use App\Services\Gestionale\Esercizi\RiprendiDalleSpese;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * «Riprendi dalle spese del 2025» (Coda 962, decisione 1352 (1)): il salvataggio dei preventivi nuovi della finestra, con la nota facoltativa per la storia.
 * Il server ricontrolla tutto (`RiprendiDalleSpese::applica`) e scrive in una transazione, con un gesto solo nel registro.
 */
class RiprendiDalleSpeseController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(Request $request, Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): RedirectResponse
    {
        abort_unless((int) $pianoConto->condominio_id === (int) $condominio->id, 404);
        $dati = $request->validate([
            'importi' => ['required', 'array', 'min:1'],
            'importi.*' => ['required'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ], ['importi.required' => 'Scrivi almeno una cifra.']);

        $esito = RiprendiDalleSpese::applica($condominio, $esercizio, $pianoConto, $dati['importi'], $dati['nota'] ?? null);

        return back()->with($this->flashSuccess('Preventivo del ' . ($esercizio->data_inizio?->year ?? '') . ' ripreso dalle spese: ' . MoneyHelper::format($esito['prima']) . ' → ' . MoneyHelper::format($esito['dopo'])
            . ' (' . $esito['cambiate'] . ($esito['cambiate'] === 1 ? ' voce' : ' voci') . ').'));
    }
}
