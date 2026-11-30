<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * La data di un modulo, prima delle regole di convalida (Coda 403, punto 2).
 *
 * Il browser manda a volte un istante con l'orario e il fuso (`2026-05-07T10:00:00.000Z`): i moduli la riportano al giorno,
 * in `Y-m-d`. Il calendario manda il giorno scelto con l'ora di adesso, scritta in UTC: il giorno si legge nel **fuso dello
 * studio** (`app.user_timezone`), altrimenti una data scelta fra mezzanotte e le due a Roma diventava il giorno prima. Un
 * orario senza fuso è già l'ora dello studio; un giorno senza orario resta com'è. Un valore che non si legge come data — un testo qualunque, un elenco — **resta com'è**: lo ferma la regola
 * `date` del campo, con un errore sul campo. Convertirlo prima della convalida rispondeva con una pagina 500.
 */
final class DataDelModulo
{
    public static function leggi(mixed $valore): mixed
    {
        if (blank($valore)) {
            return null;
        }

        if (! is_string($valore) && ! $valore instanceof DateTimeInterface) {
            return $valore;
        }

        try {
            if (is_string($valore) && preg_match('/\dT\d/', $valore) === 1) {
                $studio = (string) config('app.user_timezone', 'Europe/Rome');

                // Il fuso scritto nel testo vince sul secondo argomento, che vale solo per un orario senza fuso.
                return Carbon::parse($valore, $studio)->setTimezone($studio)->toDateString();
            }

            return Carbon::parse($valore)->toDateString();
        } catch (\Throwable) {
            return $valore;
        }
    }
}
