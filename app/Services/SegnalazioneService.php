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
            // Le condizioni sono quelle delle linguette dell'elenco dello studio: le stesse dei numeri per stato (`getConteggiStato`).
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
            ->when(!empty($validated['solo_private']), fn ($q) => $q->where('is_private', true))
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
            ->tap(function ($q) use ($haOrdineScelto, $validated, $colonne, $isAdmin) {
                if ($haOrdineScelto) {
                    $this->ordina($q, $validated, $colonne);
                } else {
                    $q->reorder()->orderByDesc('created_at')->orderByDesc('id');
                }

                // Negli elenchi dello studio le segnalazioni «In evidenza» precedono sempre l'ordine scelto o predefinito.
                if ($isAdmin) {
                    $ordini = $q->getQuery()->orders ?? [];
                    $q->getQuery()->orders = null;
                    $q->orderByDesc('is_featured');
                    foreach ($ordini as $ordine) {
                        $q->getQuery()->orders[] = $ordine;
                    }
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
     * Le righe dell'elenco dello studio, prima dei filtri: oggi tutte, perché chi apre l'elenco (`view`) vede tutto
     * (`SegnalazionePolicy::view`). Da qui partono l'elenco, i numeri per stato (`getConteggiStato`) e le azioni in
     * blocco (`SegnalazioniInBlocco`): una restrizione futura, per esempio per condominio, vale per tutti.
     *
     * @return Builder<Segnalazione>
     */
    public function baseDellElencoStudio(): Builder
    {
        return Segnalazione::query();
    }

    /**
     * Build base query for admin users.
     */
    private function buildAdminBaseQuery(): Builder
    {
        return $this->baseDellElencoStudio()->with([
            'anagrafiche.user',
            'createdBy.anagrafica',
            'assignedTo.roles.permissions',
            'assignedTo.permissions',
            'condominio',
        ]);
    }

    /**
     * Una voce del filtro «visibility»: la condizione che l'elenco applica e che i numeri contano.
     *
     * @return (\Closure(Builder<Segnalazione>): mixed)|null
     */
    private static function condizioneDellaVisibilita(string $vis): ?\Closure
    {
        return match ($vis) {
            'published' => fn ($q) => $q->where('is_approved', true)->where('is_published', true),
            'draft' => fn ($q) => $q->where('is_approved', true)->where('is_published', false),
            'pending' => fn ($q) => $q->where('is_approved', false),
            'private' => fn ($q) => $q->where('is_private', true),
            default => null,
        };
    }

    /**
     * I numeri delle linguette dell'elenco dello studio. Contano la stessa base dell'elenco (`baseDellElencoStudio`) con
     * le stesse condizioni dei filtri «stato» e «visibility», senza gli altri filtri: ogni numero è il totale che
     * l'elenco mostra aprendo quella linguetta.
     *
     * @return array{tutte: int, aperte: int, in_lavorazione: int, chiuse: int, da_approvare: int, bozze: int}
     */
    public function getConteggiStato(): array
    {
        $stato = fn (string $stato) => $this->baseDellElencoStudio()->whereIn('stato', [$stato])->count();
        $visibilita = fn (string $vis) => $this->baseDellElencoStudio()->where(self::condizioneDellaVisibilita($vis))->count();

        return [
            'tutte' => $this->baseDellElencoStudio()->count(),
            'aperte' => $stato('aperta'),
            'in_lavorazione' => $stato('in lavorazione'),
            'chiuse' => $stato('chiusa'),
            'da_approvare' => $visibilita('pending'),
            'bozze' => $visibilita('draft'),
        ];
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