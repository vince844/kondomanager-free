<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Inviti;

use App\Models\Invito;
use App\Models\User;
use App\Notifications\InviteUserNotification;
use App\Services\RegistroModifiche\AttiSulleUtenze;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * «Rinnova» di un invito scaduto (decisione 994), dalla sua card o dalla barra della selezione: allo stesso indirizzo, con
 * gli stessi condomini, parte un invito nuovo di tre giorni, come quando lo studio lo rimanda da «Nuovo invito» (Coda 945).
 *
 * Si rinnova solo un invito scaduto e mai accettato, e solo se l'indirizzo non ha intanto un account: a chi ce l'ha il
 * link dell'invito non serve, lo studio lo collega dalla sua scheda.
 */
final class RinnovoInvito
{
    /**
     * Perché questo invito non si rinnova, o `null` se si rinnova: `accettato`, `non_scaduto`, `account` (con la scheda in
     * Rubrica) o `account_senza_dati`.
     */
    public static function perche(Invito $invito): ?string
    {
        if ($invito->isAccepted()) {
            return 'accettato';
        }

        if (! $invito->isExpired()) {
            return 'non_scaduto';
        }

        $utente = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($invito->email)])->with('anagrafica')->first();
        if ($utente !== null) {
            return $utente->anagrafica ? 'account' : 'account_senza_dati';
        }

        return null;
    }

    /**
     * L'email è unica fra gli inviti: il vecchio si toglie prima di creare il nuovo, e il link della sua mail non apre più
     * niente. Il nuovo ha la data di oggi, quindi sale in cima all'elenco.
     */
    public static function rinnova(Invito $invito): Invito
    {
        return DB::transaction(function () use ($invito) {
            $invito->delete();

            $nuovo = Invito::create([
                'email'          => $invito->email,
                'building_codes' => $invito->building_codes,
                'expires_at'     => Carbon::now()->addDays(Invito::GIORNI_DI_VALIDITA),
            ]);

            $nuovo->notify(new InviteUserNotification($nuovo));
            AttiSulleUtenze::invito($nuovo, 'Invito rinnovato');

            return $nuovo;
        });
    }
}
