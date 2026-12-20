<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Notifiche;

use App\Models\Anagrafica;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * A chi parte un avviso del portale (1.13.0-beta.5, tappa 11, decisione 1477). La platea si sceglie per anagrafiche (i palazzi, la privata, le
 * preferenze dell'account); l'email parte verso l'**account** di chi ce l'ha (`users.email`, l'indirizzo con cui entra e che la pagina «Avvisi per
 * email» mostra), non verso l'email e la secondaria dell'anagrafica. Chi non ha l'account riceve come prima, all'anagrafica. Due anagrafiche dello
 * stesso account ricevono una volta sola.
 *
 * Vale per gli avvisi che la pagina governa: la bacheca, le segnalazioni, i documenti. Gli avvisi delle rate e le ricevute non passano di qui e
 * restano all'anagrafica.
 *
 * I doppioni li toglie questa funzione, prima per account e poi per indirizzo; un indirizzo vuoto non è un doppione. Chi chiama non fa
 * `unique('email')` sulle anagrafiche: lì tutte le anagrafiche senza email contano come una sola, e di due condòmini con l'account e senza email
 * nell'anagrafica riceverebbe solo il primo.
 */
final class DestinatariDelPortale
{
    /**
     * @param  iterable<Anagrafica>  $anagrafiche
     * @return Collection<int, User|Anagrafica>
     */
    public static function degliAccount(iterable $anagrafiche): Collection
    {
        $anagrafiche = collect($anagrafiche);
        $utenti = User::query()->whereIn('id', $anagrafiche->pluck('user_id')->filter()->unique()->all())->get()->keyBy('id');

        return $anagrafiche
            ->map(fn (Anagrafica $a) => $a->user_id !== null && $utenti->has($a->user_id) ? $utenti->get($a->user_id) : $a)
            ->unique(fn ($chi) => self::chi($chi))
            ->unique(fn ($chi) => ($email = mb_strtolower(trim((string) $chi->email))) !== '' ? 'e:' . $email : self::chi($chi))
            ->values();
    }

    /** L'account o l'anagrafica, come chiave. */
    private static function chi(User|Anagrafica $chi): string
    {
        return ($chi instanceof User ? 'u' : 'a') . $chi->getKey();
    }
}
