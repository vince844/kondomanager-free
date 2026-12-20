<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CategoriaEvento;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Le categorie dell'agenda (Coda 936) seguono i permessi degli eventi: chi crea un evento può aggiungere la categoria che gli manca.
 *
 * Quelle di serie non si eliminano: il programma ci mette gli eventi che scrive. In modifica se ne cambia solo il colore
 * ({@see \App\Http\Requests\Evento\Categoria\SalvaCategoriaEventoRequest}).
 */
class CategoriaEventoPolicy
{
    public function viewAny(User $user): Response
    {
        return $this->con($user, Permission::VIEW_EVENTS, 'policies.view_events');
    }

    public function create(User $user): Response
    {
        return $this->con($user, Permission::CREATE_EVENTS, 'policies.create_events');
    }

    public function update(User $user, CategoriaEvento $categoria): Response
    {
        return $this->con($user, Permission::EDIT_EVENTS, 'policies.edit_events');
    }

    public function delete(User $user, CategoriaEvento $categoria): Response
    {
        return $categoria->eDiSerie()
            ? Response::deny(__('eventi.categorie.di_serie'))
            : $this->con($user, Permission::DELETE_EVENTS, 'policies.delete_events');
    }

    private function con(User $user, Permission $permesso, string $altrimenti): Response
    {
        return $user->hasPermissionTo($permesso->value) ? Response::allow() : Response::deny(__($altrimenti));
    }
}
