<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Policies;

use App\Models\Invito;
use App\Models\User;

/**
 * Gli inviti dell'elenco, una card alla volta (decisione 994): le azioni in blocco li toccano uno per uno con queste regole
 * (`ApplicaInBlocco`). Revocare e rinnovare chiedono il permesso con cui si invita, «Crea utenti» (`UserPolicy::create`),
 * come `InvitoController::store` e `destroy`: invitare è creare un utente spostato nel tempo, e rinnovare è mandarne uno
 * nuovo.
 */
class InvitoPolicy
{
    public function delete(User $user, Invito $invito): bool
    {
        return $user->can('create', User::class);
    }

    public function rinnova(User $user, Invito $invito): bool
    {
        return $user->can('create', User::class);
    }
}
