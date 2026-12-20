<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Fornitori\Anagrafiche;

use App\Services\RegistroModifiche\RegistroModifiche;
use App\Enums\RuoloRappresentanteFornitore;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fornitore\Anagrafica\CreateFornitoreAnagraficaRequest;
use App\Http\Resources\Anagrafica\AnagraficaConIndirizzoResource;
use App\Models\Anagrafica;
use App\Models\Fornitore;
use App\Support\Fornitori\TestaDelFornitore;
use App\Traits\HandleFlashMessages;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Controller for managing anagrafiche (contacts) associated with suppliers.
 *
 * This controller handles CRUD operations for the relationships between suppliers
 * and anagrafiche (contacts/references), allowing to associate, view and remove
 * contacts and references from suppliers.
 */
class FornitoreAnagraficaController extends Controller
{
    use HandleFlashMessages;

    /**
     * I referenti del fornitore, con la finestra «Aggiungi un referente» chiusa (decisione 947).
     *
     * Le persone che si possono scegliere e i ruoli arrivano solo quando la finestra si apre: la pagina li chiede con
     * `router.reload({ only: ['anagrafiche'] })`, e la rubrica intera non viaggia con ogni apertura della linguetta.
     *
     * @since v1.8.0
     */
    public function index(Fornitore $fornitore): Response
    {
        // I referenti si leggono con la scheda del fornitore, e si aggiungono e si tolgono modificandolo (Coda 402).
        Gate::authorize('view', $fornitore);

        return $this->pagina($fornitore, aggiunta: false);
    }

    /**
     * L'indirizzo di «Aggiungi referente» di prima: apre la stessa pagina dei referenti con la finestra già aperta
     * (decisione 947 (2)), così un segnalibro o un collegamento vecchio continua a portare dove serve.
     *
     * @since v1.8.0
     */
    public function create(Fornitore $fornitore): Response
    {
        Gate::authorize('update', $fornitore);

        return $this->pagina($fornitore, aggiunta: true);
    }

    /**
     * La pagina «Referenti»: le persone legate al fornitore con il loro ruolo, i recapiti e se hanno un accesso.
     */
    private function pagina(Fornitore $fornitore, bool $aggiunta): Response
    {
        $referenti = $fornitore->referenti()
            ->orderBy('nome')
            ->get(['anagrafiche.id', 'anagrafiche.nome', 'anagrafiche.email', 'anagrafiche.telefono', 'anagrafiche.cellulare', 'anagrafiche.user_id'])
            ->map(fn (Anagrafica $persona) => [
                'id'        => $persona->id,
                'nome'      => $persona->nome,
                'ruolo'     => RuoloRappresentanteFornitore::tryFrom((string) $persona->pivot->ruolo)?->label()
                    ?? ($persona->pivot->ruolo ?: null),
                'email'     => $persona->email,
                'telefono'  => $persona->telefono,
                'cellulare' => $persona->cellulare,
                'ha_accesso' => $persona->user_id !== null,
            ])
            ->values();

        // Chi è già referente non compare fra le scelte; la tendina mostra il nome e, sotto, l'indirizzo (Coda 408).
        $scelte = fn () => AnagraficaConIndirizzoResource::collection(
            Anagrafica::whereDoesntHave('fornitori', fn ($query) => $query->where('fornitore_id', $fornitore->id))
                ->orderBy('nome')
                ->get(['id', 'nome', 'indirizzo'])
        );

        return Inertia::render('fornitori/anagrafiche/AnagraficheList', [
            'fornitore'   => ['id' => $fornitore->id, 'ragione_sociale' => $fornitore->ragione_sociale],
            'testa'       => TestaDelFornitore::per($fornitore),
            'referenti'   => $referenti,
            // Dall'enum e non da una lista scritta a mano nella pagina: la stessa lista serve anche alla creazione del
            // fornitore.
            'ruoli'       => RuoloRappresentanteFornitore::opzioni(),
            'anagrafiche' => $aggiunta ? $scelte() : Inertia::optional($scelte),
            'apriAggiunta' => $aggiunta,
        ]);
    }

    /**
     * Associate a new anagrafica with the supplier.
     *
     * Creates a relationship in the anagrafica_fornitore pivot table between the
     * supplier and the selected anagrafica, including the role specified by the user.
     *
     * @param CreateFornitoreAnagraficaRequest $request The validated request data
     * @param Fornitore $fornitore The supplier to associate the anagrafica with
     * @return RedirectResponse Redirect to the list with success or error message
     * @since v1.8.0
     */
    public function store(CreateFornitoreAnagraficaRequest $request, Fornitore $fornitore): RedirectResponse
    {
        Gate::authorize('update', $fornitore);

        $data = $request->validated();

        try {
            
            RegistroModifiche::legame($fornitore, 'referenti', 'Rappresentanti', fn () => $fornitore->referenti()->attach($data['anagrafica_id'], [
                'ruolo' => $data['ruolo']
            ]));

            return to_route('admin.fornitori.anagrafiche.index', [
                'fornitore' => $fornitore->id,
            ])->with($this->flashSuccess(__('fornitori.success_attach_anagrafica')));

        } catch (\Throwable $e) {

            Log::error('Error attaching anagrafica to fornitore', [
                'fornitore' => $fornitore->id,
                'error'     => $e->getMessage(),
            ]);

            return to_route('admin.fornitori.anagrafiche.index', [
                'fornitore' => $fornitore->id,
            ])->with($this->flashError(__('fornitori.error_attach_anagrafica')));
        }
    }

    /**
     * Remove the association between an anagrafica and a supplier.
     *
     * Deletes the relationship in the anagrafica_fornitore pivot table, removing
     * the reference from the supplier without deleting either the anagrafica or the supplier.
     *
     * @param Fornitore $fornitore The supplier to remove the anagrafica from
     * @param Anagrafica $anagrafica The anagrafica to dissociate
     * @return RedirectResponse Redirect to the list with success or error message
     * @since v1.8.0
     */
    public function destroy(Fornitore $fornitore, Anagrafica $anagrafica): RedirectResponse
    {
        Gate::authorize('update', $fornitore);

        try {

            RegistroModifiche::legame($fornitore, 'referenti', 'Rappresentanti', fn () => $fornitore->referenti()->detach($anagrafica->id));

            return to_route('admin.fornitori.anagrafiche.index', [
                'fornitore' => $fornitore->id,
            ])->with($this->flashSuccess(__('fornitori.success_detach_anagrafica')));

        } catch (\Throwable $e) {

            Log::error('Error detaching anagrafica from fornitore', [
                'fornitore'  => $fornitore->id,
                'anagrafica' => $anagrafica->id,
                'error'      => $e->getMessage(),
            ]);

            return to_route('admin.fornitori.anagrafiche.index', [
                'fornitore' => $fornitore->id,
            ])->with($this->flashError(__('fornitori.error_detach_anagrafica')));
        }
    }
}