<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Utenti;

use App\Models\Invito;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Le schede della sezione «Utenti e accessi» (decisione 950 (3)): quali si vedono e quanti elementi contano.
 *
 * Una scheda c'è solo se chi guarda la può aprire, con la stessa porta del suo controller: «Utenti» e «Inviti»
 * con `view` sugli utenti («Visualizza utenti»), «Ruoli» con `view` sui ruoli (l'amministratore), «Permessi» con
 * `view` sui permessi (amministratore e collaboratore). Prima la barra mostrava sempre «Permessi» e «Inviti», e chi
 * non poteva riceveva «non autorizzato».
 *
 * Il numero è quello dell'archivio intero, come la card «Tutti» degli utenti: quattro conti, uno per scheda.
 */
final class SchedeDellaSezioneUtenti
{
    /**
     * @return array<string, int> la chiave della scheda e il suo numero, solo per le schede che si vedono
     */
    public static function per(?User $chiGuarda): array
    {
        if ($chiGuarda === null) {
            return [];
        }

        $schede = [];

        if (Gate::forUser($chiGuarda)->allows('view', User::class)) {
            $schede['utenti'] = User::query()->count();
        }

        if (Gate::forUser($chiGuarda)->allows('view', Role::class)) {
            $schede['ruoli'] = Role::query()->count();
        }

        if (Gate::forUser($chiGuarda)->allows('view', Permission::class)) {
            $schede['permessi'] = Permission::query()->count();
        }

        if (Gate::forUser($chiGuarda)->allows('view', User::class)) {
            $schede['inviti'] = Invito::query()->count();
        }

        return $schede;
    }
}
