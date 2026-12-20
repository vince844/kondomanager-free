<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Policies;

use App\Models\CategoriaDocumento;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use App\Enums\Permission;

class CategoriaDocumentoPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, CategoriaDocumento $categoriaDocumento): Response
    {
        if ($user->hasPermissionTo(Permission::VIEW_ARCHIVE_DOCUMENTS->value)) {
            return Response::allow();
        } 

        return Response::deny(__('policies.view_archive_documents'));
    }

    /**
     * Creare, rinominare ed eliminare una categoria seguono i permessi dei documenti dell'archivio (decisione 933): la
     * categoria è una cartella dell'archivio, e chi non può caricarci un documento non ne apre una nuova. Fino al
     * 03/12/2026 le tre rotte non controllavano niente oltre all'accesso al pannello, e la pagina mostrava i pulsanti a tutti.
     */
    public function create(User $user): Response
    {
        // Le categorie raccolgono i documenti dell'archivio: si creano, si rinominano e si eliminano con i permessi di quei documenti.
        return $user->hasPermissionTo(Permission::CREATE_ARCHIVE_DOCUMENTS->value)
            ? Response::allow()
            : Response::deny(__('policies.create_archive_documents'));
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, CategoriaDocumento $categoriaDocumento): Response
    {
        return $user->hasPermissionTo(Permission::EDIT_ARCHIVE_DOCUMENTS->value)
            ? Response::allow()
            : Response::deny(__('policies.edit_archive_documents'));
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CategoriaDocumento $categoriaDocumento): Response
    {
        return $user->hasPermissionTo(Permission::DELETE_ARCHIVE_DOCUMENTS->value)
            ? Response::allow()
            : Response::deny(__('policies.delete_archive_documents'));
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, CategoriaDocumento $categoriaDocumento): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, CategoriaDocumento $categoriaDocumento): bool
    {
        return false;
    }
}
