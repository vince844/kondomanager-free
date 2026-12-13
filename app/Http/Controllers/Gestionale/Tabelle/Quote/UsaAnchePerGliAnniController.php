<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Tabelle\Quote;

use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Tabella;
use App\Services\Gestionale\MillesimiConIlTerminato;
use App\Services\RegistroModifiche\GestiDelRegistro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * «Usa questi anche per il 2026» (Coda 956, decisione 1281): i millesimi di una tabella, o la divisione di una voce, sono già cambiati «dal 2027»; con
 * questo gesto valgono anche per gli anni fatti. Due passi, sulla stessa rotta: senza `dal` la risposta è la finestra con le cifre al centesimo (si
 * calcolano al clic, mai prima); con `dal = anche_terminato` si riscrive la fotografia degli anni non approvati, e quella delle stagioni ancora aperte.
 * Un anno approvato non cambia mai (decisione 1288): la sua riga si legge e basta.
 */
class UsaAnchePerGliAnniController extends Controller
{
    public function tabella(Request $request, Condominio $condominio, Tabella $tabella): RedirectResponse
    {
        Gate::authorize('update', $condominio);
        abort_unless((int) $tabella->condominio_id === (int) $condominio->id, 404);

        return $this->esegui($request, MillesimiConIlTerminato::perLaRiga((int) $condominio->id, tabella: $tabella), $tabella->nome, 'tabella «' . $tabella->nome . '»', $tabella);
    }

    public function voce(Request $request, Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto, Conto $conto): RedirectResponse
    {
        Gate::authorize('update', $condominio);
        $this->assicuraLaVoce($condominio, $esercizio, $pianoConto, $conto);

        return $this->esegui($request, MillesimiConIlTerminato::perLaRiga((int) $condominio->id, voce: $conto), $conto->nome, 'voce «' . $conto->nome . '»', null, $conto);
    }

    /** La riga della voce per la sua pagina: JSON, una voce alla volta (si legge alla scelta della voce, non per tutto il piano). */
    public function rigaDellaVoce(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto, Conto $conto): \Illuminate\Http\JsonResponse
    {
        $this->assicuraLaVoce($condominio, $esercizio, $pianoConto, $conto);

        return response()->json(['riga' => MillesimiConIlTerminato::perLaRiga((int) $condominio->id, voce: $conto)->riga()]);
    }

    /** L'esercizio, il piano e la voce dell'indirizzo sono tutti di questo condominio, e la voce è di questo piano. */
    private function assicuraLaVoce(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto, Conto $conto): void
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        abort_unless((int) $pianoConto->condominio_id === (int) $condominio->id, 404);
        abort_unless((int) $conto->piano_conto_id === (int) $pianoConto->id, 404);
    }

    private function esegui(Request $request, MillesimiConIlTerminato $passo, string $nome, string $oggetto, ?Tabella $tabella = null, ?Conto $voce = null): RedirectResponse
    {
        if ($request->input(MillesimiConIlTerminato::CAMPO) !== MillesimiConIlTerminato::ANCHE) {
            $finestra = $passo->anteprimaDelloUsaAnche();

            return $finestra === null
                ? redirect()->back()->with('message', ['message' => 'Non c\'è niente da cambiare: gli anni fatti hanno già questi dati.', 'type' => 'info'])
                : MillesimiConIlTerminato::finestraPerLaPagina($finestra);
        }

        if (! DB::transaction(fn () => $passo->usaAnche())) {
            return redirect()->back()->with('message', ['message' => 'Non è cambiato niente: gli anni fatti hanno già questi dati, o sono approvati.', 'type' => 'info']);
        }
        $anni = $passo->anniDellaRiga();
        GestiDelRegistro::usatiAncheNegliAnni($tabella, $voce, $anni === '' ? null : 'anche per ' . $anni);

        return redirect()->back()->with('message', ['message' => 'Fatto: la ' . $oggetto . ' vale anche per ' . ($anni ?: 'gli anni fatti') . '.', 'type' => 'success']);
    }
}
