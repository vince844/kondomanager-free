<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Models\Esercizio;
use Carbon\CarbonImmutable;

/**
 * Lo stato di un esercizio nuovo, che non si sceglie più (Coda 295; decisioni 1082, 1120, 1123; la pagina «Nuovo esercizio» non c'è più, decisione 1216):
 * - il condominio non ha esercizi: nasce in corso;
 * - viene prima dell'esercizio in corso: nasce terminato, o bloccato se ha dopo di sé un approvato o un bloccato (un terminato non sta mai prima di loro);
 * - viene dopo l'esercizio in corso: si rifiuta, perché il successivo nasce solo dall'apertura guidata, con la stessa forma del rifiuto «apri il 2027»;
 * - il condominio non ha un esercizio in corso (i dati di prima della 1.13, o esercizi tutti terminati, approvati e bloccati): nasce in corso se viene dopo
 *   l'ultimo esercizio; se viene prima di un esercizio nasce terminato, o bloccato se dopo di lui c'è un approvato o un bloccato. Un in corso prima di un
 *   altro esercizio non nasce mai (decisioni 1120 e 1137). La 1123 dice solo «senza esercizi, il primo nasce in corso».
 *
 * Le sovrapposizioni le rifiuta `EserciziSovrapposti` prima di qui. L'importatore segue la stessa regola nella tappa 4.
 */
final class StatoDellEsercizioNuovo
{
    /** @throws EsercizioDaAprireException se l'esercizio nuovo viene dopo quello in corso */
    public static function per(int $condominioId, string $dal): string
    {
        $dal = CarbonImmutable::parse($dal)->toDateString();
        $esercizi = Esercizio::query()->where('condominio_id', $condominioId)->get();
        if ($esercizi->isEmpty()) {
            return Esercizio::IN_CORSO;
        }

        $inCorso = $esercizi->filter(fn (Esercizio $e) => $e->inCorso())
            ->sortByDesc(fn (Esercizio $e) => $e->data_inizio->toDateString() . sprintf('|%020d', $e->id))->first();
        if ($inCorso !== null && $dal > $inCorso->data_fine->toDateString()) {
            throw EsercizioDaAprireException::perIlNuovoEsercizio($inCorso);
        }
        // Un approvato o un bloccato dopo di lui lo fa bloccato (decisione 1120).
        $chiusoDopo = $esercizi->contains(fn (Esercizio $e) => $e->chiusoAllaScrittura() && $e->data_inizio->toDateString() > $dal);

        if ($inCorso === null) {
            // Senza un esercizio in corso, quello nuovo nasce in corso solo se viene dopo l'ultimo esercizio: un in corso prima di un altro esercizio
            // rompe l'ordine (l'in corso viene dopo ogni terminato, decisioni 1137 e 1120). Prima di un esercizio c'è solo un anno passato: terminato, o
            // bloccato con un approvato o un bloccato dopo di lui.
            $dopoUnEsercizio = $esercizi->contains(fn (Esercizio $e) => $e->data_inizio->toDateString() > $dal);
            if (! $dopoUnEsercizio) {
                return Esercizio::IN_CORSO;
            }
        }

        // Prima dell'in corso, o prima di un esercizio senza un in corso: terminato, o bloccato con un approvato o un bloccato dopo di lui.

        return $chiusoDopo ? Esercizio::BLOCCATO : Esercizio::TERMINATO;
    }
}
