<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use App\Models\Esercizio;
use App\Models\Gestione;

/**
 * Il periodo che una stampa nata da un piano dei conti o da un piano rate scrive in testa: quello della sua gestione (Coda 193). Con la gestione
 * 01/11/2025–31/10/2026 in un esercizio 2026 il foglio diceva le date dell'esercizio, e il condòmino credeva che i conti fossero per anno solare.
 *
 * Si scrive solo se la gestione ha le due date, non rovesciate, e il suo periodo ha almeno un giorno in comune con l'esercizio della stampa: il
 * programma riusa la stessa gestione su più esercizi senza spostarne le date, e le date di un altro anno sul foglio direbbero il falso. In tutti gli
 * altri casi (`null`) la stampa tiene le date dell'esercizio, come prima.
 */
final class PeriodoDellaGestioneInStampa
{
    /** @return array{nome: string, dal: string, al: string}|null le date sono già scritte «gg/mm/aaaa» */
    public static function per(?Gestione $gestione, Esercizio $esercizio): ?array
    {
        $dal = $gestione?->data_inizio;
        $al = $gestione?->data_fine;
        if ($dal === null || $al === null || $al->toDateString() < $dal->toDateString()) {
            return null;
        }
        if ($al->toDateString() < $esercizio->data_inizio->toDateString() || $dal->toDateString() > $esercizio->data_fine->toDateString()) {
            return null;
        }

        return ['nome' => (string) $gestione->nome, 'dal' => $dal->format('d/m/Y'), 'al' => $al->format('d/m/Y')];
    }
}
