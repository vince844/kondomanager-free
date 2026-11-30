<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\TwoFactorAuth;

use App\Models\User;
use App\Services\Notifiche\AvvisiDiSicurezza;
use App\Support\SegretoCifrato;
use Illuminate\Support\Facades\Log;

/**
 * La chiave dell'applicazione è cambiata (un trasloco, il file di configurazione riscritto) e il segreto della verifica in due passaggi non si legge più:
 * nessun codice, né dell'app né di recupero, può andare bene. La verifica si toglie, come fa il ripristino da un backup, e il titolare viene avvisato.
 *
 * ⚠️ Chi chiama deve avere **già controllato la password**: da qui in poi per quell'account basta quella.
 *
 * Con la chiave di prima fra le chiavi precedenti (`APP_PREVIOUS_KEYS`) il segreto si legge e non si tocca niente. Una verifica mai confermata non è
 * affare di questa classe: la annulla la pagina del profilo.
 */
class TogliLaVerificaSeIlSegretoNonSiLegge
{
    public function __construct(
        private DisableTwoFactorAuthentication $disattiva,
        private AvvisiDiSicurezza $avvisi,
    ) {}

    /** `true` se la verifica è stata tolta adesso. */
    public function __invoke(User $user): bool
    {
        if (! self::segretoIlleggibile($user)) {
            return false;
        }

        ($this->disattiva)($user);

        Log::warning("Verifica in due passaggi tolta all'utente {$user->id}: il segreto non si legge più, la chiave dell'applicazione è cambiata.");

        $this->avvisi->avvisa($user, AvvisiDiSicurezza::DUE_FATTORI_DISATTIVATA);

        return true;
    }

    public static function segretoIlleggibile(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && SegretoCifrato::illeggibile($user->two_factor_secret);
    }
}
