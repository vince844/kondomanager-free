<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Saldi;

use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Saldi\DichiaraOrigineSaldiRequest;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Saldo;
use App\Services\Gestionale\Debiti\OriginePregresso;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Dichiara l'origine» del pregresso, su uno o più saldi (in blocco, dalla pagina dei saldi): scrive la voce, l'esercizio, chi e quando. Non
 * tocca l'importo né il lucchetto. Ogni saldo della richiesta deve essere un saldo di un condòmino di questo condominio, altrimenti 404 per
 * tutta la richiesta, come le ricevute: niente si scrive a metà.
 *
 * L'origine cambia la fascia, i giorni e le date dei sei mesi di rate già emesse (la lettura la legge dal saldo, attraverso la quota): per
 * questo resta chi l'ha dichiarata e quando.
 */
class DichiaraOrigineSaldiController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(DichiaraOrigineSaldiRequest $request, Condominio $condominio): RedirectResponse
    {
        $ids = array_values(array_unique(array_map('intval', (array) $request->validated('saldi'))));
        $saldi = Saldo::query()->whereIn('id', $ids)->where('condominio_id', $condominio->id)->whereNull('fornitore_id')->pluck('id')->all();
        abort_unless(count($saldi) === count($ids), 404);
        // 1.13.0-beta.3: la riga scritta dalla chiusura ha già la sua origine, l'esercizio che l'ha riportata: non si cambia da qui.
        $delRiporto = Saldo::query()->whereIn('id', $ids)->whereNotNull('chiusura_id')->orderBy('id')->first();
        if ($delRiporto !== null) {
            throw ValidationException::withMessages(['saldi' => $delRiporto->fraseDelRiporto()]);
        }
        // Solo i saldi di un esercizio che riceve registrazioni (progetto dell'apertura, sezione 2; decisione 1096): l'origine cambia le date dei sei mesi
        // delle rate già emesse, e un anno approvato o bloccato non cambia più. La frase dice quale, invece del rifiuto della guardia.
        $chiuso = Esercizio::query()->whereIn('id', Saldo::query()->whereIn('id', $ids)->distinct()->pluck('esercizio_id')->filter()->all() ?: [0])
            ->whereNotIn('stato', Esercizio::SCRIVIBILI)->orderBy('data_inizio')->first();
        if ($chiuso !== null) {
            throw ValidationException::withMessages(['saldi' => 'L\'origine non si dichiara sui saldi dell\'esercizio ' . $chiuso->nomeEStato()
                . ', che non cambia più: togli quei saldi dalla scelta.']);
        }

        $origine = (string) $request->validated('origine');
        $dichiarata = $origine === OriginePregresso::NON_DICHIARATA ? null : $origine;

        // Il registro delle modifiche: la dichiarazione dell'origine di più saldi è un gesto solo.
        $gesto = Gesto::su('contabilita', 'saldo', null, 'Saldi iniziali')->nelCondominio($condominio)
            ->riepilogo('Origine del pregresso dichiarata su ' . count($ids) . (count($ids) === 1 ? ' saldo' : ' saldi'))
            ->lotto(['saldi' => array_values(array_map('intval', array_slice($ids, 0, 500)))]);
        RegistroModifiche::durante($gesto, function () use ($ids, $dichiarata, $request) {
            // In blocco, senza gli eventi: la guardia si chiede qui (1.13.0-beta.2, A4); la frase per la pagina è della parte B.
            \App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi::controllaISaldi($ids, "l'origine dichiarata dei saldi");
            Saldo::query()->whereIn('id', $ids)->update([
                'origine_dichiarata'    => $dichiarata,
                'esercizio_origine_id'  => $dichiarata === OriginePregresso::ESERCIZIO ? (int) $request->validated('esercizio_origine_id') : null,
                'origine_dichiarata_da' => $request->user()?->id,
                'origine_dichiarata_il' => now(),
                'updated_at'            => now(),
            ]);
        });

        $quanti = count($ids);

        // Togliere l'origine non è dichiararla: il messaggio dice che cosa è successo.
        if ($dichiarata === null) {
            return back()->with($this->flashSuccess($quanti === 1
                ? 'Origine tolta: il saldo torna «non dichiarata». L\'importo non cambia.'
                : "Origine tolta da {$quanti} saldi: tornano «non dichiarata». Gli importi non cambiano."));
        }

        return back()->with($this->flashSuccess($quanti === 1
            ? 'Origine del saldo dichiarata: l\'importo non cambia.'
            : "Origine dichiarata per {$quanti} saldi: gli importi non cambiano."));
    }
}
