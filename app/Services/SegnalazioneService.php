<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services;

use App\Traits\OrdinaElenco;
use App\Http\Requests\Segnalazione\SegnalazioneIndexRequest;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Segnalazione;
use Illuminate\Support\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class SegnalazioneService
{
    // L'ordinamento si applica **qui** e non nel controller: la query la costruisce
    // questo servizio, e applicarlo altrove significherebbe due punti da tenere allineati.
    use OrdinaElenco;

    /**
     * Get paginated or limited segnalazioni depending on user role.
     *
     * @param Anagrafica|null $anagrafica
     * @param Collection|null $condominioIds
     * @param array $validated
     * @param int|null $limit  <-- NUOVO PARAMETRO
     * @return LengthAwarePaginator|Collection
     */
    public function getSegnalazioni(
        ?Anagrafica $anagrafica = null,
        ?Collection $condominioIds = null,
        array $validated = [],
        ?int $limit = null // <-- AGGIUNTO QUI
    ): LengthAwarePaginator|Collection {
        return $this->isAdmin()
            ? $this->getScopedQuery(null, null, $validated, true, $limit)
            : $this->getScopedQuery($anagrafica, $condominioIds, $validated, false, $limit);
    }

    /**
     * Apply filters and return the scoped query.
     *
     * @param Anagrafica|null $anagrafica
     * @param Collection|null $condominioIds
     * @param array $validated
     * @param bool $isAdmin
     * @param int|null $limit
     * @return LengthAwarePaginator|Collection
     */
    private function getScopedQuery(
        ?Anagrafica $anagrafica, 
        ?Collection $condominioIds, 
        array $validated, 
        bool $isAdmin,
        ?int $limit = null
    ): LengthAwarePaginator|Collection
    {
        $query = $isAdmin 
            ? $this->buildAdminBaseQuery()
            : $this->buildUserScopedBaseQuery($anagrafica, $condominioIds);

        // Applichiamo i filtri
        $query->when($validated['search'] ?? false, fn($q, $search) =>
                $q->where('subject', 'like', "%{$search}%")
            )
            ->when($validated['subject'] ?? false, fn($q, $subject) =>
                $q->where('subject', 'like', "%{$subject}%")
            )
            ->when($validated['priority'] ?? false, fn($q, $priorities) =>
                $q->whereIn('priority', $priorities)
            )
            ->when($validated['stato'] ?? false, fn($q, $stati) =>
                $q->whereIn('stato', $stati)
            )
            // NUOVO FILTRO: Array di Condomini per le Segnalazioni
            ->when($validated['condominio_id'] ?? false, fn($q, $condominioIds) =>
                $q->whereIn('condominio_id', (array) $condominioIds)
            )
            ->when($validated['visibility'] ?? false, function ($q, $visibilities) {
                $q->where(function ($subQuery) use ($visibilities) {
                    foreach ((array) $visibilities as $vis) {
                        if ($vis === 'published') {
                            $subQuery->orWhere(fn ($sq) => $sq->where('is_approved', true)->where('is_published', true));
                        } elseif ($vis === 'draft') {
                            $subQuery->orWhere(fn ($sq) => $sq->where('is_approved', true)->where('is_published', false));
                        } elseif ($vis === 'pending') {
                            $subQuery->orWhere('is_approved', false);
                        } elseif ($vis === 'private') {
                            $subQuery->orWhere('is_private', true);
                        }
                    }
                });
            })
            ->when($isAdmin && !empty($validated['assegnazione']), function ($q) use ($validated) {
                $scelte = (array) $validated['assegnazione'];
                $currentUser = Auth::user();
                $q->where(function ($subQuery) use ($scelte, $currentUser) {
                    foreach ($scelte as $scelta) {
                        if ($scelta === 'mie') {
                            $subQuery->orWhere('assigned_to', $currentUser?->id);
                        } elseif ($scelta === 'nessuno') {
                            $subQuery->orWhereNull('assigned_to');
                        } elseif (is_numeric($scelta)) {
                            $subQuery->orWhere('assigned_to', (int) $scelta);
                        }
                    }
                });
            })
            ->orderBy('created_at', 'desc');

        // --- LOGICA DI OTTIMIZZAZIONE ---
        if ($limit) {
            // Se c'è un limite (es. Dashboard), prendiamo solo N record e restituiamo una Collection
            return $query->take($limit)->get();
        }

        $colonne = SegnalazioneIndexRequest::colonneOrdinabili();
        if (!$isAdmin) {
            unset($colonne['assegnata_a']);
        }

        $haOrdineScelto = isset($validated['sort']) && array_key_exists($validated['sort'], $colonne);

        // Altrimenti restituiamo il Paginator standard
        return $query
            ->tap(function ($q) use ($haOrdineScelto, $validated, $colonne) {
                if ($haOrdineScelto) {
                    $this->ordina($q, $validated, $colonne);
                } else {
                    $q->reorder()->orderByDesc('created_at')->orderByDesc('id');
                }
            })
            // ⚠️ Il ripiego non è più la catena: `per_page` arriva **già risolto** dal controller
            // (`App\Traits\PaginaElenco`), che tiene conto della scelta salvata dall'utente e delle
            // impostazioni generali. Resta qui come rete per un chiamante futuro che se ne dimenticasse,
            // perché un elenco che ripiega su dieci righe è meglio di un elenco che va in errore.
            ->paginate($validated['per_page'] ?? config('pagination.default_per_page'))
            ->withQueryString();
    }

    /**
     * Build base query for a regular user based on their anagrafica and condomini.
     *
     * Chi vede che cosa lo dice `Segnalazione::scopeVisibiliNelPortale()`, la stessa regola della
     * scheda: l'elenco mostra ciò che la scheda apre, comprese le proprie in moderazione o in
     * bozza (Coda 389). La regola non si riscrive qui: `is_private` la guarda lo scope, e una
     * privata senza residenti resta del suo autore (Coda 304).
     */
    private function buildUserScopedBaseQuery(?Anagrafica $anagrafica, ?Collection $condominioIds): Builder
    {
        if (!$anagrafica || !$condominioIds || $condominioIds->isEmpty() || !$anagrafica->user) {
            Log::warning('No anagrafica or condominio IDs provided for user-scoped query.');
            return Segnalazione::query()->whereRaw('1 = 0'); 
        }

        return Segnalazione::with(['anagrafiche.user', 'condominio', 'createdBy.anagrafica'])
            ->visibiliNelPortale($anagrafica->user);
    }

    /**
     * Build base query for admin users.
     */
    private function buildAdminBaseQuery(): Builder
    {
        return Segnalazione::with([
            'anagrafiche.user',
            'createdBy',
            'assignedTo.roles.permissions',
            'assignedTo.permissions',
            'condominio',
        ]);
    }

    /**
     * Get statistics for segnalazioni based on user role.
     */
    public function getSegnalazioniStats(): object
    {
        $user = Auth::user();

        $isAdmin = $user->hasRole([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value]) ||
                   $user->checkPermissionTo(Permission::ACCESS_ADMIN_PANEL->value);

        $query = $isAdmin
            ? $this->buildAdminBaseQuery()
            : $this->buildUserScopedBaseQuery($user->anagrafica, $user->anagrafica?->condomini->pluck('id') ?? collect());

        return $this->buildStatsQuery($query);
    }

    private function buildStatsQuery(Builder $query): object
    {
        return $query->selectRaw("
            SUM(CASE WHEN priority = 'bassa' THEN 1 ELSE 0 END) as bassa,
            SUM(CASE WHEN priority = 'media' THEN 1 ELSE 0 END) as media,
            SUM(CASE WHEN priority = 'alta' THEN 1 ELSE 0 END) as alta,
            SUM(CASE WHEN priority = 'urgente' THEN 1 ELSE 0 END) as urgente
        ")->first();
    }

    private function isAdmin(): bool
    {
        $user = Auth::user();
        return $user->hasRole([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value]) ||
               $user->checkPermissionTo(Permission::ACCESS_ADMIN_PANEL->value);
    }
}