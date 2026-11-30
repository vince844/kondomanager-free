<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\TwoFactorAuth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;

/**
 * Il codice a sei cifre dell'app di autenticazione, alla sfida del login e alla conferma nelle
 * impostazioni (Coda 259).
 *
 * Due garanzie:
 *
 * 1. **La finestra è di ±30 secondi**: il codice di adesso, quello di prima e quello dopo (una finestra
 *    di 1 per la libreria, che conta periodi di 30 secondi; è anche il suo valore di serie): tre codici
 *    validi alla volta, non di più. Chi ha l'orologio del telefono sballato di più ripiega sui codici di
 *    recupero.
 * 2. **Un codice già usato non vale una seconda volta**, e nemmeno uno più vecchio: l'ultimo periodo
 *    usato si ricorda per utente (`verifyKeyNewer`). Nella cache e non nel database, per non toccare lo
 *    schema: un codice vale al massimo un minuto e mezzo, quindi perdere il ricordo con uno svuotamento
 *    della cache riapre al più quella finestra.
 *
 * Se il segreto non si decifra più (la chiave dell'applicazione è cambiata, Coda 760) esce la `DecryptException`: il codice non è «non valido», e chi
 * chiama lo dice.
 */
class VerifyTwoFactorCode
{
    /** Periodi di 30 secondi accettati prima e dopo quello di adesso. */
    public const FINESTRA = 1;

    /** Quanto si ricorda l'ultimo codice usato: più della finestra intera. */
    private const RICORDO_MINUTI = 5;

    public function __invoke(User $user, string $code): bool
    {
        // Solo le cifre: chi copia il codice con uno spazio in mezzo non deve sbagliare.
        $code = preg_replace('/[^0-9]/', '', $code);

        if ($user->two_factor_secret === null || $code === '') {
            return false;
        }

        $google2fa = new Google2FA();
        $google2fa->setWindow(self::FINESTRA);
        $google2fa->setOneTimePasswordLength(6);

        $chiave = self::chiaveUltimoCodice($user);

        // Fuori dal `try`: la chiave cambiata non è un codice sbagliato (Coda 760).
        $segreto = decrypt($user->two_factor_secret);

        try {
            // Con un ultimo periodo noto (0 se non c'è) la libreria restituisce il periodo del codice
            // trovato, o `false`; e accetta solo periodi successivi a quello.
            $periodo = $google2fa->verifyKeyNewer($segreto, $code, (int) Cache::get($chiave, 0), self::FINESTRA);
        } catch (\Exception $e) {
            return false;
        }

        if ($periodo === false) {
            return false;
        }

        Cache::put($chiave, (int) $periodo, now()->addMinutes(self::RICORDO_MINUTI));

        return true;
    }

    public static function chiaveUltimoCodice(User $user): string
    {
        return '2fa-ultimo-codice|'.$user->getKey();
    }
}
