<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services;

use App\Traits\OrdinaElenco;
use App\Http\Requests\Comunicazione\ComunicazioneIndexRequest;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use Illuminate\Support\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ComunicazioneService
{
    // L'ordinamento si applica **qui** e non nel controller: la query la costruisce
    // questo servizio, e applicarlo altrove significherebbe due punti da tenere allineati.
    use OrdinaElenco;

    /**
     * Get paginated or limited comunicazioni based on user role.
     *
     * @param Anagrafica|null $anagrafica
     * @param Collection|null $condominioIds
     * @param array $validated
     * @param int|null $limit <-- NUOVO PARAMETRO
     * @return LengthAwarePaginator|Collection
     */
    public function getComunicazioni(
        ?Anagrafica $anagrafica = null,
        ?Collection $condominioIds = null,
        array $validated = [],
        ?int $limit = null // <-- Aggiunto
    ): LengthAwarePaginator|Collection {
        return $this->isAdmin()
            ? $this->getAdminScopedQuery($validated, $limit)
            : $this->getUserScopedQuery($anagrafica, $condominioIds, $validated, $limit);
    }

    /**
     * Get user-scoped comunicazioni query with filters and pagination/limit.
     *
     * @param Anagrafica|null $anagrafica
     * @param Collection|null $condominioIds
     * @param array $validated
     * @param int|null $limit
     * @return LengthAwarePaginator|Collection
     */
    private function getUserScopedQuery(
        ?Anagrafica $anagrafica,
        ?Collection $condominioIds,
        array $validated,
        ?int $limit = null
    ): LengthAwarePaginator|Collection {
        $query = $this->buildUserScopedBaseQuery($anagrafica, $condominioIds);
        $query = $this->applyFilters($query, $validated);

        // --- LOGICA OTTIMIZZAZIONE ---
        if ($limit) {
            return $query
                ->reorder()
                ->orderByRaw('COALESCE(pubblicata_il, created_at) DESC')
                ->take($limit)
                ->get();
        }

        // Senza un ordine scelto, dalle più recenti: per il condòmino conta quando è uscita, come nella sua dashboard.
        $query->reorder()->orderByRaw('COALESCE(pubblicata_il, created_at) DESC')->orderBy('id', 'desc');

        return $query
            ->tap(fn ($q) => $this->ordina($q, $validated, ComunicazioneIndexRequest::colonneOrdinabili()))
            // ⚠️ Il ripiego non è più la catena: `per_page` arriva **già risolto** dal controller
            // (`App\Traits\PaginaElenco`), che tiene conto della scelta salvata dall'utente e delle
            // impostazioni generali. Resta qui come rete per un chiamante futuro che se ne dimenticasse,
            // perché un elenco che ripiega su dieci righe è meglio di un elenco che va in errore.
            ->paginate($validated['per_page'] ?? config('pagination.default_per_page'))
            ->withQueryString();
    }

    /**
     * Get admin-scoped comunicazioni query with filters and pagination/limit.
     *
     * @param array $validated
     * @param int|null $limit
     * @return LengthAwarePaginator|Collection
     */
    private function getAdminScopedQuery(array $validated = [], ?int $limit = null): LengthAwarePaginator|Collection
    {
        $query = Comunicazione::with(['createdBy', 'condomini.esercizioAperto', 'anagrafiche'])
            ->withCount([
                'letture as letture_aperte_count' => fn ($q) => $q->whereNotNull('aperta_il'),
                'letture as letture_prese_visione_count' => fn ($q) => $q->whereNotNull('presa_visione_il'),
            ]);
        $query = $this->applyFilters($query, $validated);

        $query->orderBy('created_at', 'desc');

        // --- LOGICA OTTIMIZZAZIONE ---
        if ($limit) {
            return $query->take($limit)->get();
        }

        // Senza un ordine scelto resta quello della query: dalle più recenti.
        return $query
            ->orderBy('id', 'desc')
            ->tap(fn ($q) => $this->ordina($q, $validated, ComunicazioneIndexRequest::colonneOrdinabili()))
            // ⚠️ Il ripiego non è più la catena: `per_page` arriva **già risolto** dal controller
            // (`App\Traits\PaginaElenco`), che tiene conto della scelta salvata dall'utente e delle
            // impostazioni generali. Resta qui come rete per un chiamante futuro che se ne dimenticasse,
            // perché un elenco che ripiega su dieci righe è meglio di un elenco che va in errore.
            ->paginate($validated['per_page'] ?? config('pagination.default_per_page'))
            ->withQueryString();
    }

    /**
     * Expose the user-scoped base query for external use.
     *
     * @param Anagrafica|null $anagrafica
     * @param Collection|null $condominioIds
     * @return Builder
     */
    public function getUserScopedBaseQuery(
        ?Anagrafica $anagrafica,
        ?Collection $condominioIds
    ): Builder {
        return $this->buildUserScopedBaseQuery($anagrafica, $condominioIds);
    }

    /**
     * Build base query for user-scoped comunicazioni.
     *
     * @param Anagrafica|null $anagrafica
     * @param Collection|null $condominioIds
     * @return Builder
     */
    private function buildUserScopedBaseQuery(
        ?Anagrafica $anagrafica,
        ?Collection $condominioIds
    ): Builder {
        if (!$anagrafica || !$condominioIds || !$anagrafica->user) {
            Log::warning('No anagrafica or condominio IDs provided for user-scoped query.');
            return Comunicazione::query()->whereRaw('1 = 0');
        }

        // Chi vede che cosa lo dice `Comunicazione::scopeVisibiliNelPortale()`, la stessa regola
        // della scheda: l'elenco mostra ciò che la scheda apre, comprese le proprie in moderazione
        // o in bozza (Coda 389). La regola non si riscrive qui: `is_private` la guarda lo scope
        // (Coda 304).
        return Comunicazione::with(['anagrafiche', 'condomini', 'createdBy.anagrafica'])
            ->visibiliNelPortale($anagrafica->user);
    }

    /**
     * Apply filters to the query based on validated data.
     *
     * @param Builder $query
     * @param array $validated
     * @return Builder
     */
    private function applyFilters(Builder $query, array $validated): Builder
    {
        return $query
            ->when($validated['search'] ?? false, fn($q, $search) =>
                $q->where('subject', 'like', "%{$search}%")
            )
            ->when($validated['subject'] ?? false, fn($q, $subject) =>
                $q->where('subject', 'like', "%{$subject}%")
            ) 
            ->when($validated['priority'] ?? false, fn($q, $priorities) =>
                $q->whereIn('priority', $priorities)
            )
            // NUOVO FILTRO: Array di Condomini
            ->when($validated['condominio_id'] ?? false, function ($q, $condominioIds) {
                $q->whereHas('condomini', function ($subQ) use ($condominioIds) {
                    // Usiamo 'condomini.id' per evitare ambiguità di colonne SQL
                    $subQ->whereIn('condomini.id', (array) $condominioIds);
                });
            })
            // NUOVO FILTRO: Visibilità (pubblicata, bozza, da approvare, privata)
            ->when($validated['visibility'] ?? false, function ($q, $visibilities) {
                $q->where(function ($subQuery) use ($visibilities) {
                    foreach ((array) $visibilities as $vis) {
                        if ($vis === 'published') {
                            $subQuery->orWhere(fn ($sq) => $sq->where('is_approved', true)->where('is_published', true));
                        } elseif ($vis === 'draft') {
                            $subQuery->orWhere(fn ($sq) => $sq->where('is_approved', true)->where('is_published', false)->whereNull('programmata_per'));
                        } elseif ($vis === 'scheduled') {
                            $subQuery->orWhere(fn ($sq) => $sq->whereNotNull('programmata_per'));
                        } elseif ($vis === 'pending') {
                            $subQuery->orWhere('is_approved', false);
                        } elseif ($vis === 'private') {
                            $subQuery->orWhere('is_private', true);
                        }
                    }
                });
            });
    }

    /**
     * Get statistics on comunicazioni based on user role.
     *
     * @return object
     */
    public function getComunicazioniStats(): object
    {
        return $this->isAdmin()
            ? $this->getStatsQuery(Comunicazione::query())
            : $this->getUserStats(Auth::user());
    }

    /**
     * Get user-specific comunicazioni statistics.
     *
     * @param \App\Models\User $user
     * @return object
     */
    private function getUserStats($user): object
    {
        $anagrafica = $user->anagrafica;
        $condominioIds = optional($anagrafica)->condomini->pluck('id') ?? collect();

        if (!$anagrafica || $condominioIds->isEmpty()) {
            return (object) ['bassa' => 0, 'media' => 0, 'alta' => 0, 'urgente' => 0];
        }

        $query = $this->getUserScopedBaseQuery($anagrafica, $condominioIds);
        return $this->getStatsQuery($query);
    }

    /**
     * Run aggregation query to count comunicazioni by priority.
     *
     * @param Builder $query
     * @return object
     */
    private function getStatsQuery(Builder $query): object
    {
        return $query->selectRaw("
            SUM(CASE WHEN priority = 'bassa' THEN 1 ELSE 0 END) as bassa,
            SUM(CASE WHEN priority = 'media' THEN 1 ELSE 0 END) as media,
            SUM(CASE WHEN priority = 'alta' THEN 1 ELSE 0 END) as alta,
            SUM(CASE WHEN priority = 'urgente' THEN 1 ELSE 0 END) as urgente
        ")->first();
    }

    /**
     * Check if the current user is an administrator or collaborator.
     *
     * @return bool
     */
    private function isAdmin(): bool
    {
        $user = Auth::user();
        return $user->hasRole([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value]) ||
               $user->checkPermissionTo(Permission::ACCESS_ADMIN_PANEL->value);
    }
}