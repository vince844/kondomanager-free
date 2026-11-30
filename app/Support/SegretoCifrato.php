<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * La lettura dei segreti salvati cifrati con `Crypt::encryptString()`: le password delle caselle di posta (Coda 760).
 *
 * Se la chiave dell'applicazione è cambiata (un trasloco, il file di configurazione riscritto) il segreto non si legge più: qui diventa `null`, mai il
 * testo cifrato, che altrimenti partirebbe verso il server di posta al posto della password.
 */
final class SegretoCifrato
{
    /** Il segreto in chiaro; `null` se non c'è o non si decifra più. */
    public static function decifra(?string $cifrato): ?string
    {
        if (! filled($cifrato)) {
            return null;
        }

        try {
            return Crypt::decryptString((string) $cifrato);
        } catch (DecryptException) {
            return null;
        }
    }

    /** Un segreto c'è, ma con la chiave di adesso non si legge. */
    public static function illeggibile(?string $cifrato): bool
    {
        return filled($cifrato) && self::decifra($cifrato) === null;
    }
}
