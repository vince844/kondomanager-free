<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services;

use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Evento;
use App\Models\User;
use App\Services\Assemblee\AccessoAlleAssemblee;
use App\Services\Gestionale\Inbox\CompitoDaModerare;
use Carbon\Carbon;
use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Recurr\Rule;
use Recurr\Transformer\ArrayTransformer;
use Recurr\Transformer\ArrayTransformerConfig;
use Recurr\Transformer\Constraint\BetweenConstraint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Builder;

/**
 * Service per la gestione e l'espansione degli eventi e delle loro ricorrenze.
 *
 * Questa classe si occupa di unire eventi singoli (one-time) ed eventi ricorrenti 
 * (basati su RRULE) per un dato intervallo temporale. Gestisce inoltre lo scoping
 * dei permessi e della visibilità: discrimina tra la visualizzazione completa
 * per gli Amministratori (con task operativi come l'emissione delle rate) e la 
 * visualizzazione limitata per i Condòmini (filtrata per anagrafica e condominio).
 */
class RecurrenceService
{
    private const MAX_DAYS = 365;

    /**
     * Recupera gli eventi (singoli e ricorrenti) per i prossimi giorni, unificati.
     * Applica controlli di visibilità in base al ruolo (Admin vs Condòmino).
     *
     * @param int $days Giorni di ricerca (default 7)
     * @param array $filters Filtri (date_from, date_to, search, category_id, ecc.); con `in_corso` anche gli eventi cominciati prima e non ancora
     *                       finiti, nella lettura dello studio
     * @param int|null $page Pagina per impaginazione
     * @param int|null $perPage Elementi per pagina
     * @param Anagrafica|null $anagrafica Anagrafica dell'utente loggato
     * @param Collection|null $condominioIds ID dei condomini associati
     * @return Collection|LengthAwarePaginator
     */
    public function getEventsInNextDays(
        int $days = 7,
        array $filters = [],
        ?int $page = null,
        ?int $perPage = null,
        ?Anagrafica $anagrafica = null,
        ?Collection $condominioIds = null
    ): Collection|LengthAwarePaginator {
        // Adesso come l'agenda scrive le ore, cioè come si leggono a Roma (decisione 1443 (1)). Con l'ora di Greenwich alle 11:00 di Roma la riunione delle
        // 10:30 era ancora fra le «Scadenze imminenti» della dashboard, del condòmino e di «Le mie scadenze»; d'estate lo scarto era di due ore.
        $now = DateHelper::adessoComeSiLegge();
        $start = !empty($filters['date_from']) ? Carbon::parse($filters['date_from']) : $now;
        $end = !empty($filters['date_to']) ? Carbon::parse($filters['date_to']) : $now->copy()->addDays(min($days, self::MAX_DAYS));

        if ($this->isAdmin()) {
            $oneTimeEvents = $this->getOneTimeEvents($start, $end, $filters);
            $recurringEvents = $this->getRecurringEvents($start, $end, $filters);
        } else {
            $oneTimeEvents = $this->getUserScopedOneTimeEvents($start, $end, $filters, $anagrafica, $condominioIds);
            $recurringEvents = $this->getUserScopedRecurringEvents($start, $end, $filters, $anagrafica, $condominioIds);
        }

        $combined = $oneTimeEvents->concat($recurringEvents)->sortBy('occurs_at')->values();

        return $page && $perPage
            ? $this->paginateResults($combined, $page, $perPage)
            : $combined;
    }

    /**
     * Le date che una persona vede nell'agenda del portale (1.13.0-beta.5, tappa 12), fra due istanti: le regole del condòmino qui sotto, per
     * chiunque guardi. Chi ha il pannello e un'anagrafica vede nel portale solo ciò che vede un condòmino (D3 della tappa 11): `getEventsInNextDays()`
     * gli mostrerebbe l'agenda dello studio, e per questo il portale non la usa. Le rate non pagate restano anche se scadute, come prima.
     */
    public function perIlPortale(Carbon $inizio, Carbon $fine, Anagrafica $anagrafica, Collection $condominioIds): Collection
    {
        return $this->getUserScopedOneTimeEvents($inizio, $fine, [], $anagrafica, $condominioIds)
            ->concat($this->getUserScopedRecurringEvents($inizio, $fine, [], $anagrafica, $condominioIds))
            ->sortBy('occurs_at')
            ->values();
    }

    /**
     * Gli eventi che questa persona ha scritto dal portale e gli altri non vedono ancora, fra due istanti: li mostra solo a lei la pagina dell'agenda, con il
     * loro segno. Da approvare, oppure approvati e rimasti «Solo lo studio» perché chi li ha scritti non può pubblicarli; per chi può, «Solo lo studio» è una scelta.
     */
    public function propriNonUsciti(Carbon $inizio, Carbon $fine, User $autore): Collection
    {
        $pubblica = $autore->hasPermissionTo(Permission::PUBLISH_EVENTS->value);
        $eventi = Evento::query()
            ->with(['ricorrenza', 'categoria', 'condomini', 'anagrafiche'])
            ->where('created_by', $autore->id)
            ->where(fn (Builder $q) => $q->where('is_approved', false)
                ->when(! $pubblica, fn (Builder $z) => $z->orWhere('visibility', 'hidden')))
            ->where(fn (Builder $q) => $q->whereNotNull('recurrence_id')->orWhereBetween('start_time', [$inizio, $fine]))
            ->get()
            ->filter(fn (Evento $e) => CompitoDaModerare::eUnEventoDellAgenda($e));

        return $eventi->flatMap(function (Evento $e) use ($inizio, $fine) {
            if ($e->recurrence_id !== null) {
                return $this->expandRecurringEvent($e, $inizio, $fine, []);
            }
            $copia = clone $e;
            $copia->occurs_at = $copia->start_time;

            return [$copia];
        })->sortBy('occurs_at')->values();
    }

    /**
     * Helper cross-database per l'estrazione JSON sicura (evita errori su SQLite nei test).
     */
    private function getMetaExtractSql(string $key): string
    {
        return \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite'
            ? "JSON_EXTRACT(`meta`, '$.\"{$key}\"')"
            : "CONVERT(JSON_UNQUOTE(JSON_EXTRACT(`meta`, '$.\"{$key}\"')) USING utf8mb4)";
    }

    /**
     * Recupera eventi singoli (non ricorrenti) per l'Admin, con visibilità globale.
     */
    private function getOneTimeEvents(Carbon $start, Carbon $end, array $filters): Collection
    {
        $query = Evento::query()
            ->whereNull('recurrence_id')
            ->where(fn (Builder $q) => $this->visibiliAllAmministratore($q))
            ->with('categoria', 'condomini', 'anagrafiche');

        $query->where(function ($q) use ($start, $end, $filters) {
            $q->whereBetween('start_time', [$start, $end])
              ->when(! empty($filters['in_corso']), fn (Builder $c) => $c
                  ->orWhere(fn (Builder $p) => $p->where('start_time', '<', $start)->where('end_time', '>', $start)))
              ->orWhere(function ($sub) {
                  // whereJsonContains è universale: gestisce MySQL e MariaDB senza whereRaw fragili
                  $sub->whereJsonContains('meta->requires_action', true)
                      ->whereRaw(
                          $this->getMetaExtractSql('type') . " = ?",
                          ['emissione_rata']
                      );
              });
        });

        $this->applyFilters($query, $filters);

        return $query->get()->map(function ($event) {
            $copy = clone $event;
            $copy->occurs_at = $copy->start_time;
            return $copy;
        });
    }

    /**
     * Recupera eventi ricorrenti con filtri di visibilità per l'utente (condòmino/fornitore).
     */
    private function getUserScopedRecurringEvents(Carbon $s, Carbon $e, array $f, ?Anagrafica $a, ?Collection $c): Collection
    {
        $q = Evento::query()
            ->whereNotNull('recurrence_id')
            ->with(['ricorrenza', 'categoria', 'condomini', 'anagrafiche'])
            ->where('is_approved', true)
            ->where('visibility', 'public');

        $this->applyFilters($q, $f);

        $q->where(function ($qq) use ($a, $c) {
            $qq->whereHas('anagrafiche', fn($z) => $z->where('anagrafica_id', $a?->id))
               ->orWhere(function ($z) use ($c) {
                   $z->whereDoesntHave('anagrafiche')
                     ->whereHas('condomini', fn($x) => $x->whereIn('condominio_id', $c));
               });
        });

        return $q->get()->flatMap(fn($ev) => $this->expandRecurringEvent($ev, $s, $e, $f));
    }

    /**
     * Recupera eventi singoli con filtri di visibilità per l'utente (condòmino/fornitore).
     * Esclude le scadenze rate già saldate da oltre 30 giorni.
     */
    private function getUserScopedOneTimeEvents(
        Carbon $start,
        Carbon $end,
        array $filters,
        ?Anagrafica $anagrafica,
        ?Collection $condominioIds
    ): Collection {
        $query = Evento::query()
            ->whereNull('recurrence_id')
            ->with('categoria', 'condomini', 'anagrafiche')
            ->where('is_approved', true)
            ->where('visibility', '!=', 'hidden');

        $query->where(function ($q) use ($start, $end) {
            $q->whereBetween('start_time', [$start, $end])
              ->orWhere(function ($sub) {
                  $sub->whereRaw(
                          $this->getMetaExtractSql('type') . " = ?",
                          ['scadenza_rata_condomino']
                      )
                      ->where(function ($statusQuery) {
                          $statusQuery
                              ->whereRaw(
                                  $this->getMetaExtractSql('status') . " != ?",
                                  ['paid']
                              )
                              ->orWhere(function ($paidQuery) {
                                  $paidQuery
                                      ->whereRaw(
                                          $this->getMetaExtractSql('status') . " = ?",
                                          ['paid']
                                      )
                                      ->where('updated_at', '>=', now()->subDays(30));
                              });
                      });
              });
        });

        $this->applyFilters($query, $filters);

        $query->where(function ($q) use ($anagrafica, $condominioIds) {
            $q->whereHas('anagrafiche', fn($k) => $k->where('anagrafica_id', $anagrafica?->id))
              ->orWhere(function ($sub) use ($condominioIds) {
                  $sub->where('visibility', 'public')
                      ->whereHas('condomini', fn($k) => $k->whereIn('condominio_id', $condominioIds))
                      ->whereDoesntHave('anagrafiche');
              });
        });

        return $query->get()->map(function ($event) {
            $copy = clone $event;
            $copy->occurs_at = $copy->start_time;
            return $copy;
        });
    }

    /**
     * Recupera ed espande gli eventi ricorrenti per l'Admin (visibilità globale).
     */
    private function getRecurringEvents(Carbon $start, Carbon $end, array $filters): Collection
    {
        $query = Evento::query()
            ->whereNotNull('recurrence_id')
            ->where(fn (Builder $q) => $this->visibiliAllAmministratore($q))
            ->with(['ricorrenza', 'categoria', 'condomini', 'anagrafiche']);

        $this->applyFilters($query, $filters);

        return $query->get()->flatMap(fn($event) => $this->expandRecurringEvent($event, $this->inizioDellaLettura($event, $start, $filters), $end, $filters));
    }

    /**
     * Con `in_corso` (il calendario, Coda 1055) una serie si legge da prima dell'inizio chiesto, di quanto dura un suo evento: la data cominciata il giorno
     * prima e non ancora finita c'è. Chi chiama toglie quelle già finite.
     */
    private function inizioDellaLettura(Evento $event, Carbon $start, array $filters): Carbon
    {
        if (empty($filters['in_corso']) || ! $event->start_time || ! $event->end_time) {
            return $start;
        }

        return $start->copy()->subSeconds((int) abs($event->start_time->diffInSeconds($event->end_time)));
    }

    /**
     * Gli eventi che l'agenda dell'amministratore mostra: quelli non nascosti, e fra i nascosti i promemoria che l'amministratore ha messo nell'agenda
     * («Ricordamelo», «Mettilo in agenda»: tipo `promemoria`) e i compiti aperti spostati da un «Ricordamelo» in attesa, nel giorno scelto. Gli altri compiti
     * dell'Inbox restano fuori dall'agenda, come prima. Il promemoria a parte di un compito che non c'è più o che il programma ha chiuso da solo non si mostra:
     * il compito è fatto. Ai condòmini niente di questo (le loro letture sono a parte).
     *
     * Le azioni in blocco dell'agenda (`EventiInBloccoController`) lavorano solo dentro queste righe: per questo è pubblico, e prende chi guarda.
     */
    public function visibiliAllAmministratore(Builder $query, ?User $chi = null): void
    {
        // Le sedute solo a chi vede le assemblee (1.13.0-beta.5): la regola della card dell'assemblea, `AccessoAlleAssemblee::vede()`.
        $vedeLeSedute = AccessoAlleAssemblee::vede($chi ?? Auth::user());

        $query->where('eventi.visibility', '!=', 'hidden')
            // Gli eventi «Solo lo studio» scritti a mano nell'agenda (decisione 935 (3)): nascosti al portale, non allo studio.
            // Sono quelli senza `meta` e senza un tipo di compito; i compiti dell'Inbox hanno sempre l'uno e l'altro.
            // Senza un legame (`eventable`), come `EventoPolicy::eDAgenda()`: una voce scritta dal programma per un'altra scheda non passa di qui.
            ->orWhere(fn (Builder $s) => $s->where('eventi.visibility', 'hidden')
                ->whereNull('eventi.meta')
                ->whereNull('eventi.eventable_type')
                ->where(fn (Builder $t) => $t->whereNull('eventi.tipo')->orWhere('eventi.tipo', \App\Enums\EventoTipo::AGENDA->value)))
            // Le sedute delle assemblee (`AgendaDellAssemblea`): nascoste al portale (decisione 452 (4)), scritte per lo studio. Solo a chi vede le assemblee.
            ->when($vedeLeSedute, fn (Builder $q) => $q->orWhere(fn (Builder $s) => $s->where('eventi.visibility', 'hidden')
                ->where('eventi.eventable_type', (new \App\Models\Assemblee\Assemblea())->getMorphClass())))
            ->orWhere(fn (Builder $p) => $p->where('eventi.tipo', \App\Enums\EventoTipo::PROMEMORIA->value)
                ->whereNotExists(fn ($r) => $r->selectRaw('1')->from('risposte_promemoria as rp')
                    ->leftJoin('eventi as compito', 'compito.id', '=', 'rp.evento_id')
                    ->where('rp.argomento', 'compito')
                    ->whereColumn('rp.promemoria_evento_id', 'eventi.id')
                    // Chiuso con la regola delle Inbox (`Evento::scopeCompitiAperti`): la colonna, o `meta.requires_action` non vero (la sopravvenienza
                    // chiusa da `GeneratePianoRateAction` scrive solo il `meta`).
                    ->where(fn ($c) => $c->whereNull('rp.evento_id')->orWhere('compito.is_completed', true)
                        ->orWhereNull('compito.meta->requires_action')
                        ->orWhereJsonDoesntContain('compito.meta->requires_action', true))))
            ->orWhere(fn (Builder $c) => $c->where('eventi.is_completed', false)
                ->whereIn('eventi.id', fn ($r) => $r->select('rp.promemoria_evento_id')->from('risposte_promemoria as rp')
                    ->where('rp.argomento', 'compito')
                    ->where('rp.stato', 'ricordamelo')
                    ->whereColumn('rp.promemoria_evento_id', 'rp.evento_id')));
    }

    /**
     * Crea un clone "virtuale" dell'evento originale posizionato nella data della ricorrenza.
     */
    private function buildOccurrenceClone(Evento $original, Carbon $occursAt): Evento
    {
        $clone = $original->replicate();
        $clone->id = $original->id;
        $clone->occurs_at = $occursAt;
        $clone->start_time = $occursAt;

        if ($original->start_time && $original->end_time) {
            $duration = $original->start_time->diff($original->end_time);
            $clone->end_time = $occursAt->copy()->add($duration);
        }

        return $clone;
    }

    /**
     * Espande una singola RRULE in una Collection di eventi clone (occorrenze reali).
     */
    private function expandRecurringEvent(Evento $event, Carbon $start, Carbon $end, array $filters): Collection
    {
        $rec = $event->ricorrenza;
        if (!$rec?->rrule) return collect();

        $timezone = $rec->timezone ?? config('app.timezone');
        $exceptions = $event->eccezioni()
            ->where('is_deleted', true)
            ->whereBetween('exception_date', [$start, $end])
            ->get()
            ->pluck('exception_date')
            ->map(fn($date) => Carbon::parse($date)->format('Y-m-d H:i:s'))
            ->toArray();

        try {
            $rule = new Rule($rec->rrule, new \DateTime($event->start_time, new \DateTimeZone($timezone)));

            // Recurr si ferma a 732 date contate dall'inizio della serie, non della lettura: una serie giornaliera cominciata più di due anni prima
            // spariva dall'elenco, dalle card, dal calendario e dalla dashboard (decisione 1443 (2)). Ora le date prima della lettura non si contano
            // (il terzo argomento di `transform`), la lettura si ferma alla sua ultima data e il limite vale per le date lette, fino all'ultimo giorno.
            // Una regola con COUNT (l'agenda non lo scrive) conta ogni data dall'inizio, come vuole la regola: lì il limite è il COUNT.
            $conCount = $rule->getCount() !== null;
            $config = new ArrayTransformerConfig();
            $config->setVirtualLimit(max(732, $conCount ? (int) $rule->getCount() : (int) $start->diffInDays($end, true) + 2));
            if (strtolower($rec->frequency) === 'monthly') {
                $config->enableLastDayOfMonthFix();
            }
            $transformer = new ArrayTransformer($config);

            $constraint = new BetweenConstraint(
                new \DateTime($start, new \DateTimeZone($timezone)),
                new \DateTime($end, new \DateTimeZone($timezone)),
                true
            );

            $occurrences = $transformer->transform($rule, $constraint, $conCount);

            return collect($occurrences)
                ->map(fn($occurrence) => $this->buildOccurrenceClone($event, Carbon::instance($occurrence->getStart())))
                ->filter(fn($occurrence) =>
                    $this->isNotException($occurrence, $exceptions) &&
                    $this->passesSearchFilter($occurrence, $filters['search'] ?? null)
                );

        } catch (\Exception $e) {
            Log::warning("Invalid RRULE for event ID {$event->id}: {$e->getMessage()}");
            return collect();
        }
    }

    /**
     * Verifica se un'occorrenza è valida, cioè se non ricade in un'eccezione (es. cancellata).
     */
    private function isNotException(Evento $event, array $exceptions): bool
    {
        return !in_array($event->occurs_at->format('Y-m-d H:i:s'), $exceptions);
    }

    /**
     * Applica filtri testuali o per categoria alla query Builder degli Eventi.
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (!empty($filters['title'])) {
            $query->where('title', 'like', '%' . $filters['title'] . '%');
        }

        if (!empty($filters['search'])) {
            $query->where('title', 'like', '%' . $filters['search'] . '%');
        }

        if (!empty($filters['category_id']) && is_array($filters['category_id'])) {
            $query->whereIn('category_id', $filters['category_id']);
        }

        if (!empty($filters['condominio_id'])) {
            $condominioId = (int) $filters['condominio_id'];
            $query->whereHas('condomini', fn (Builder $q) => $q->where('condomini.id', $condominioId));
        }

        if (!empty($filters['exclude_type'])) {
            $query->where(function ($q) use ($filters) {
                $q->whereRaw(
                        $this->getMetaExtractSql('type') . " != ?",
                        [$filters['exclude_type']]
                    )
                  ->orWhereNull('meta')
                  ->orWhereRaw("JSON_EXTRACT(`meta`, '$.\"type\"') IS NULL");
            });
        }
    }

    /**
     * Filtra manualmente a valle (in memory) se le ricorrenze espansive devono essere filtrate per testo.
     */
    private function passesSearchFilter(Evento $event, ?string $search): bool
    {
        if (empty($search)) return true;
        $search = strtolower($search);
        return str_contains(strtolower($event->title), $search)
            || str_contains(strtolower($event->description ?? ''), $search);
    }

    /**
     * Trasforma una Collection unificata in un Paginator per il frontend.
     */
    private function paginateResults(Collection $items, int $page, int $perPage): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()]
        );
    }

    /**
     * Verifica se l'utente attualmente autenticato ha i privilegi di Amministratore o Collaboratore.
     */
    private function isAdmin(): bool
    {
        $user = Auth::user();
        if (!$user) return false;

        return $user->hasRole([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value])
            || $user->checkPermissionTo(Permission::ACCESS_ADMIN_PANEL->value);
    }
}