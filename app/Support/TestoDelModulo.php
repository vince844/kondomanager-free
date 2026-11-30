<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use Closure;

/**
 * Il testo di un modulo, riscritto prima delle regole di convalida (minuscolo, maiuscolo, senza spazi): come {@see DataDelModulo}
 * per le date (Coda 403, punto 2).
 *
 * Un valore che non è un testo — un elenco mandato al posto di un campo — **resta com'è**: lo ferma la regola del campo, con
 * un errore sul campo. Passarlo alle funzioni dei testi prima della convalida rispondeva con una pagina 500.
 */
final class TestoDelModulo
{
    /** @param Closure(mixed): mixed $come la riscrittura, chiamata solo con un testo, un numero, un booleano o niente */
    public static function riscrivi(mixed $valore, Closure $come): mixed
    {
        return $valore === null || is_scalar($valore) ? $come($valore) : $valore;
    }
}
