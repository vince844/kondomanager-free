<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Coda;

use App\Http\Controllers\Controller;
use App\Services\Coda\EmailFerme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Le email ferme da più di 72 ore, per la finestra che si apre dal compito dell'Action inbox: l'elenco, «Manda le spuntate» e «Non mandare».
 *
 * - L'elenco lo legge chi ha il pannello (il gruppo delle rotte); ogni riga dice se chi guarda può decidere e, se no, chi decide.
 * - Le due rotte che decidono sono `POST` e si controllano **per riga**: se una sola delle righe chieste non è di chi chiede, risponde 403 e non decide niente.
 *   Decide chi può mandare quel tipo di email ({@see EmailFerme::puoDecidere()}).
 */
class EmailFermeController extends Controller
{
    public function __construct(private EmailFerme $emailFerme) {}

    /** `?condominio=<id>` per l'elenco di un condominio, `?studio=1` per quelle senza condominio; senza niente, tutte. */
    public function index(Request $request): JsonResponse
    {
        $condominio = $request->integer('condominio') ?: null;

        return response()->json($this->emailFerme->elenco($request->user(), $condominio, $condominio === null && $request->boolean('studio')));
    }

    /** «Manda le spuntate»: `ids` partono; `non_mandare` (le non spuntate dello stesso elenco) no. */
    public function manda(Request $request): JsonResponse
    {
        $dati = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'non_mandare' => ['sometimes', 'array'],
            'non_mandare.*' => ['integer'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $dati['ids'])));
        $nonMandare = array_values(array_unique(array_map('intval', $dati['non_mandare'] ?? [])));
        $this->soloLeSue($request, [...$ids, ...$nonMandare]);
        // A portale spento nessuna email esce verso i condòmini: le righe del portale si possono solo non mandare.
        abort_if($this->emailFerme->fermeDalPortale($ids) !== [], 422, \App\Support\PortaleCondomini::AVVISO_FERMO_SPENTO);

        return response()->json($this->emailFerme->manda($ids, $request->user(), $nonMandare));
    }

    public function nonMandare(Request $request): JsonResponse
    {
        $dati = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $dati['ids'])));
        $this->soloLeSue($request, $ids);

        return response()->json($this->emailFerme->nonMandare($ids, $request->user()));
    }

    /** @param list<int> $ids */
    private function soloLeSue(Request $request, array $ids): void
    {
        $no = $this->emailFerme->nonSue($request->user(), $ids);
        abort_if($no !== [], 403, 'Fra le email scelte ce ne sono che decide un altro: '.count($no).'.');
    }
}
