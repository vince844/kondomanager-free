<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace Tests\Support\Gestionale;

use App\Models\Esercizio;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * I dati che un esercizio aveva già prima di chiudersi, scritti da una prova (1.13.0-beta.2).
 *
 * Un esercizio approvato o bloccato non riceve più registrazioni: la guardia degli esercizi rifiuta scritture, righe e saldi. Una prova che crea
 * l'esercizio già chiuso e poi ci mette i saldi o le scritture «di allora» (quelli che un importatore o l'amministratore avevano scritto quando
 * l'esercizio era ancora aperto) li scrive qui dentro: l'esercizio torna per un momento terminato e si rimette com'era subito dopo, anche se la
 * scrittura fallisce. Non è una porta del programma: la porta delle scritture di chiusura è `GuardiaDegliEsercizi::perLeScrittureDiChiusura`.
 */
final class PrimaDellaChiusura
{
    /**
     * @template T
     * @param Closure(): T $scrivi
     * @return T
     */
    public static function scrivi(int $esercizioId, Closure $scrivi): mixed
    {
        $stato = DB::table('esercizi')->where('id', $esercizioId)->value('stato');
        if (! Esercizio::statoChiusoAllaScrittura($stato)) {
            return $scrivi();
        }

        DB::table('esercizi')->where('id', $esercizioId)->update(['stato' => Esercizio::TERMINATO]);
        try {
            return $scrivi();
        } finally {
            DB::table('esercizi')->where('id', $esercizioId)->update(['stato' => $stato]);
        }
    }
}
