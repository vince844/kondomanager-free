<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Esercizi;

use App\Exceptions\Gestionale\FogliNonInviatiException;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Gestionale\InvioDellaStampaDelRiporto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La stampa del riporto per email, dalla strada della chiusura ({@see InvioDellaStampaDelRiporto}): la finestra (le opzioni), l'anteprima, l'invio e il PDF delle
 * persone scelte, da scaricare. Le rotte stanno nel gruppo del gestionale, dietro il pannello; l'esercizio di un altro condominio fa 404, con la guardia in
 * ogni metodo. Senza una chiusura approvata e con il conguaglio riportato la risposta è un 422 che lo dice.
 */
class StampaDelRiportoInvioController extends Controller
{
    public function __construct(private readonly InvioDellaStampaDelRiporto $invio) {}

    /** La finestra: l'oggetto e il testo del programma, gli ultimi indirizzi, i campi, quante persone ha ogni scelta, il server di posta, i tetti. */
    public function opzioni(Request $request, Condominio $condominio, Esercizio $esercizio): JsonResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);

        return $this->json(fn () => $this->invio->opzioni($condominio, $esercizio, $request->user()));
    }

    /** L'anteprima di chi riceve la stampa, a quali indirizzi, con quale messaggio. */
    public function anteprima(Request $request, Condominio $condominio, Esercizio $esercizio): JsonResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);

        return $this->json(fn () => $this->invio->anteprima($condominio, $esercizio, $request->all()));
    }

    /** L'invio della stampa alle persone scelte e viste nell'anteprima. */
    public function invia(Request $request, Condominio $condominio, Esercizio $esercizio): JsonResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);

        return $this->json(fn () => $this->invio->invia($condominio, $esercizio, $request->all(), $request->user()));
    }

    /**
     * Il PDF delle persone di una scelta (`chi`), o di quelle date (`persone[]`, per «Scarica il suo foglio»), una pagina per persona; 404 se nessuna.
     */
    public function pdf(Request $request, Condominio $condominio, Esercizio $esercizio)
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        $persone = $request->query('persone');
        $persone = is_array($persone) ? array_values(array_unique(array_map('intval', array_filter($persone, 'is_numeric')))) : null;
        try {
            $esito = $this->invio->pdf($condominio, $esercizio, (string) $request->query('chi', 'con_riporto'), $persone);
        } catch (FogliNonInviatiException $e) {
            abort(404, $e->getMessage());
        }
        abort_if($esito === null, 404);

        return response($esito['pdf'])->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'inline; filename="' . $esito['nome'] . '"');
    }

    private function json(callable $azione): JsonResponse
    {
        try {
            return response()->json($azione());
        } catch (FogliNonInviatiException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
