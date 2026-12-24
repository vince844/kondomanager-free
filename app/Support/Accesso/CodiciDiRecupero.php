<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Accesso;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;

/** I codici di recupero della verifica in due passaggi, per le pagine che dicono quanti ne restano: «Sicurezza 2FA» dello studio e «Password e accesso» del portale. */
final class CodiciDiRecupero
{
    /** Quanti codici di recupero restano: 0 senza verifica o se non si leggono più (la chiave dell'applicazione è cambiata, Coda 760). */
    public static function rimasti(User $user): int
    {
        if (is_null($user->two_factor_secret) || is_null($user->two_factor_recovery_codes)) {
            return 0;
        }

        try {
            $codici = json_decode(decrypt($user->two_factor_recovery_codes), true);
        } catch (DecryptException) {
            return 0;
        }

        return is_array($codici) ? count($codici) : 0;
    }
}
