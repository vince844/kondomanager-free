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

        $colonneUtente = array_diff_key(ComunicazioneIndexRequest::colonneOrdinabili(), ['letture' => true]);

        return $query
            // Senza un ordine scelto resta quello qui sopra (1.12.0): un ordine di serie per `created_at` lo toglierebbe, e una
            // comunicazione programmata uscita oggi resterebbe sotto quelle scritte dopo di lei.
            ->tap(fn ($q) => $this->ordina($q, $validated, $colonneUtente))
            // ⚠️ Il ripiego non è più la catena: `per_page` arriva **già risolto** dal controller
            // (`App\Traits\PaginaElenco`), che tiene conto della scelta salvata dall'utente e delle
            // impostazioni generali. Resta qui come rete per un chiamante futuro che se ne dimenticasse,
            // perché un elenco che ripiega su dieci righe è meglio di un elenco che va in errore.
            ->paginate($validated['per_page'] ?? config('pagination.default_per_page'))
            ->withQueryString();
    }

    /**
     * Le righe dell'elenco dello studio, prima dei filtri: oggi tutte, perché chi apre l'elenco (`view` sul modello) vede
     * tutto. Da qui partono l'elenco e i numeri per stato della bacheca (`getConteggiStato`): una restrizione futura,
     * per esempio per condominio, vale per tutti e due.
     *
     * @return Builder<Comunicazione>
     */
    public function baseDellElencoStudio(): Builder
    {
        return Comunicazione::query();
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
        $query = $this->baseDellElencoStudio()
            ->with(['createdBy', 'condomini.esercizioAperto', 'anagrafiche'])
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
            ->tap(function ($q) use ($validated) {
                $this->ordina($q, $validated, ComunicazioneIndexRequest::colonneOrdinabili(), predefinita: 'created_at', versoPredefinito: 'desc');

                // Nella bacheca dello studio le comunicazioni «In evidenza» precedono sempre l'ordine scelto o predefinito.
                $ordini = $q->getQuery()->orders ?? [];
                $q->getQuery()->orders = null;
                $q->orderByDesc('is_featured');
                foreach ($ordini as $ordine) {
                    $q->getQuery()->orders[] = $ordine;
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
            // Le condizioni sono quelle delle linguette della bacheca: le stesse dei numeri per stato (`getConteggiStato`).
            ->when($validated['visibility'] ?? false, function ($q, $visibilities) {
                $q->where(function ($subQuery) use ($visibilities) {
                    foreach ((array) $visibilities as $vis) {
                        $condizione = self::condizioneDellaVisibilita((string) $vis);
                        if ($condizione !== null) {
                            $subQuery->orWhere($condizione);
                        }
                    }
                });
            })
            ->when(!empty($validated['solo_private']), fn ($q) => $q->where('is_private', true));
    }

    /**
     * Una linguetta del filtro «visibility»: la condizione che l'elenco applica e che i numeri contano.
     *
     * @return (\Closure(Builder<Comunicazione>): mixed)|null
     */
    private static function condizioneDellaVisibilita(string $vis): ?\Closure
    {
        return match ($vis) {
            'published' => fn ($q) => $q->where('is_approved', true)->where('is_published', true),
            'draft' => fn ($q) => $q->where('is_approved', true)->where('is_published', false)->whereNull('programmata_per'),
            'scheduled' => fn ($q) => $q->whereNotNull('programmata_per'),
            'pending' => fn ($q) => $q->where('is_approved', false),
            'private' => fn ($q) => $q->where('is_private', true),
            default => null,
        };
    }

    /**
     * I numeri delle linguette della bacheca dello studio. Contano la stessa base dell'elenco
     * (`baseDellElencoStudio`) con le stesse condizioni del filtro «visibility», senza gli altri filtri: ogni numero è
     * il totale che l'elenco mostra aprendo quella linguetta.
     *
     * @return array{tutte: int, pubblicate: int, programmate: int, bozze: int, da_approvare: int}
     */
    public function getConteggiStato(): array
    {
        $conta = fn (?string $vis) => $vis === null
            ? $this->baseDellElencoStudio()->count()
            : $this->baseDellElencoStudio()->where(self::condizioneDellaVisibilita($vis))->count();

        return [
            'tutte' => $conta(null),
            'pubblicate' => $conta('published'),
            'programmate' => $conta('scheduled'),
            'bozze' => $conta('draft'),
            'da_approvare' => $conta('pending'),
        ];
    }

    /**
     * Get statistics on comunicazioni based on user role.
     *
     * @return object
     */
    public function getComunicazioniStats(): object
    {
        return $this->isAdmin()
            ? $this->getStatsQuery($this->baseDellElencoStudio())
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