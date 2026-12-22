<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Segnalazioni\Utenti;

use App\Services\RegistroModifiche\RegistroModifiche;
use App\Enums\Permission;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Events\Segnalazioni\NotifyAdminOfCreatedSegnalazione;
use App\Http\Controllers\Controller;
use App\Http\Requests\Segnalazione\UserCreateSegnalazioneRequest;
use App\Http\Resources\Condominio\CondominioOptionsResource;
use App\Http\Resources\Portale\SegnalazionePortaleResource;
use App\Models\Anagrafica;
use App\Models\Segnalazione;
use App\Http\Requests\Portale\MandaSegnalazioneDalPortaleRequest;
use App\Support\Portale\SegnalazioniDelPortale;
use App\Support\Portale\TelaioDelPortale;
use Illuminate\Http\Request;
use App\Services\Allegati\AllegatoService;
use App\Services\Notifiche\DestinatariNotifica;
use App\Services\SegnalazioneService;
use App\Support\Allegati\RegoleAllegati;
use App\Traits\HandleFlashMessages;
use App\Traits\HandlesUserCondominioData;
use App\Traits\HasAnagrafica;
use App\Traits\PaginaElenco;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;
use Illuminate\Support\Facades\DB;

class SegnalazioneController extends Controller
{
    use HasAnagrafica, HandleFlashMessages, HandlesUserCondominioData, PaginaElenco;

    /**
     * Create a new controller instance.
     *
     * @param  \App\Services\SegnalazioneService $segnalazioneService
     */
    public function __construct(
        private SegnalazioneService $segnalazioneService,
    ) {}
    
    /**
     * L'elenco delle segnalazioni del portale (1.13.0-beta.5, tappa 12): «Le tue» e «Del condominio» del palazzo scelto, con il filtro dello stato e
     * la ricerca. Le prop sono quelle di `PaginaSegnalazioni` ({@see SegnalazioniDelPortale::elenco()}). Decisione 134.4: l'elenco si apre anche a
     * chi vede solo le proprie.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('elencoNelPortale', Segnalazione::class);

        return Inertia::render('portale/segnalazioni/Elenco', SegnalazioniDelPortale::elenco($request));
    }

    /**
     * «Nuova» da un'altra pagina (la Casa): l'elenco con la finestra «Nuova segnalazione» già aperta.
     */
    public function create(Request $request): Response
    {
        Gate::authorize('create', Segnalazione::class);
        Gate::authorize('elencoNelPortale', Segnalazione::class);

        return Inertia::render('portale/segnalazioni/Elenco', SegnalazioniDelPortale::elenco($request, apriLaNuova: true));
    }

    /**
     * «Manda la segnalazione» (`SegnalazioneDaMandare`): nel palazzo dell'indirizzo, aperta, con «Dove», l'urgenza (B4) e chi la vede. Una privata
     * si collega all'anagrafica di chi la manda, come prima. Le foto si caricano con le regole degli allegati; lo studio riceve il suo avviso.
     */
    public function store(MandaSegnalazioneDalPortaleRequest $request): RedirectResponse
    {
        Gate::authorize('create', Segnalazione::class);
        $palazzo = TelaioDelPortale::scelto($request);
        abort_if($palazzo === null, 404);

        $user = $request->user();
        $dati = $request->validated();

        if ($request->hasFile('allegati')) {
            abort_unless($user->hasPermissionTo(RegoleAllegati::permesso('segnalazioni', 'carica')), 403);
        }

        $pubblica = $user->hasPermissionTo(Permission::PUBLISH_SEGNALAZIONI->value);
        $privata = ! (bool) $dati['pubblica'];

        try {
            DB::beginTransaction();

            $segnalazione = Segnalazione::create([
                'subject' => $dati['titolo'],
                'description' => $dati['descrizione'],
                'dove' => $dati['dove'],
                // Il posto a parole solo con «Altro» (decisione 1601).
                'dove_altro' => $dati['dove'] === 'altro' ? trim((string) ($dati['dove_altro'] ?? '')) : null,
                'priority' => $dati['urgente'] ? 'urgente' : 'media',
                'stato' => 'aperta',
                'is_private' => $privata,
                'condominio_id' => $palazzo,
                'created_by' => $user->id,
                'is_approved' => $pubblica,
                'is_published' => $pubblica,
            ]);

            if ($privata) {
                $anagrafica = $this->getUserAnagrafica();
                RegistroModifiche::legame($segnalazione, 'anagrafiche', 'Persone', fn () => $segnalazione->anagrafiche()->attach($anagrafica));
            }

            if ($request->hasFile('allegati')) {
                abort_unless(RegoleAllegati::puoCaricare($user, $segnalazione), 403);
                app(AllegatoService::class)->carica($user, $segnalazione, (array) $request->file('allegati', []), inCreazione: true);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            if ($e instanceof \Illuminate\Validation\ValidationException
                || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                || $e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                throw $e;
            }

            Log::error('Error user creating user segnalazione: ' . $e->getMessage());

            return to_route('user.segnalazioni.index', ['condominio' => $palazzo])->with($this->flashError(__('segnalazioni.error_create_ticket')));
        }

        NotifyAdminOfCreatedSegnalazione::dispatch($segnalazione);

        // Il messaggio dice chi la vede, con le parole della scheda (`portale.segnalazioni.scheda.chi_la_vede`): una privata non aspetta
        // nessuna approvazione per essere vista dagli altri (D4 dello scettico della tappa 12).
        return to_route('user.segnalazioni.index', ['condominio' => $palazzo])->with($this->flashSuccess(
            __('portale.segnalazioni.mandata.' . SegnalazioniDelPortale::chiLaVede($segnalazione))
        ));
    }

    /**
     * La scheda della segnalazione nel portale (`PaginaSegnalazione`, {@see SegnalazioniDelPortale::scheda()}). La policy dice chi la apre: la
     * privata di un vicino non si apre neanche con l'id scritto nell'indirizzo.
     */
    public function show(Request $request, Segnalazione $segnalazione): Response
    {
        Gate::authorize('show', $segnalazione);

        return Inertia::render('portale/segnalazioni/Segnalazione', SegnalazioniDelPortale::scheda($request, $segnalazione));
    }

    /**
     * Show the form for editing the specified segnalazione.
     *
     * This method handles the process of displaying the edit form for a specific segnalazione. It first checks if the user is authorized
     * to update the segnalazione using `Gate::authorize`. Then, it ensures the user is authenticated and has an associated `anagrafica`.
     * After that, it fetches the related condomini for the user's anagrafica. The segnalazione is loaded with necessary relationships such 
     * as `createdBy`, `assignedTo`, `condominio`, and `anagrafiche` to provide all required data for editing.
     * Finally, it renders the edit form using Inertia.js, passing the segnalazione data and available condomini for selection in the view.
     *
     * @param  \App\Models\Segnalazione $segnalazione  The segnalazione model to be edited.
     * @return \Inertia\Response Returns an Inertia.js response to render the UserSegnalazioniEdit page with the segnalazione data and available condomini.
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException  If the user is not authorized to update the segnalazione, an authorization exception is thrown.
     * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException  If the user is not authenticated or does not have an associated anagrafica.
     */
    public function edit(Segnalazione $segnalazione): Response
    {
        Gate::authorize('update', $segnalazione);
        
        $anagrafica = $this->getUserAnagrafica();
        $condomini = $anagrafica->condomini;
        
        $segnalazione->loadMissing(['createdBy.anagrafica', 'condominio']);

        return Inertia::render('segnalazioni/user/SegnalazioniEdit', [
            'segnalazione'  => new SegnalazionePortaleResource($segnalazione),
            'condomini'     => CondominioOptionsResource::collection($condomini)
        ]);
    }

    /**
     * Update the specified segnalazione in storage.
     *
     * This method handles the update operation for an existing segnalazione. It first ensures the user is authorized to update the segnalazione
     * using `Gate::authorize`. After validating the request data, it attempts to update the segnalazione with the provided information. 
     * If successful, a success message is flashed and the user is redirected to the index page. If any error occurs during the update process,
     * the transaction is caught, and an error message is logged while the user is redirected with an error notification.
     *
     * @param  \App\Http\Requests\Segnalazione\UserCreateSegnalazioneRequest $request  The request containing validated data for updating the segnalazione.
     * @param  \App\Models\Segnalazione  $segnalazione The segnalazione model to be updated.
     * @return \Illuminate\Http\RedirectResponse Returns a redirect response to the user.segnalazioni.index route with a success or error message.
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException If the user is not authorized to update the segnalazione, an authorization exception is thrown.
     * @throws \Exception If an error occurs during the update process, an exception is thrown and logged.
     */
    public function update(UserCreateSegnalazioneRequest $request, Segnalazione $segnalazione): RedirectResponse
    {
        Gate::authorize('update', $segnalazione);

        $validated = $request->validated(); 

        // Coda 304: togliere «privata» dal portale la rende di chi è indirizzata. Il collegamento
        // dell'autore l'ha messo la creazione di una privata (`store`), e tenuto la lascerebbe
        // indirizzata a lui solo: la vedrebbe solo lui, mentre la guida «Chi la vede» e il lucchetto
        // che sparisce dicono il condominio. Si toglie come lo toglie «Rendi pubblica»; le persone a
        // cui l'amministratore l'ha indirizzata restano. Un autore che non è nel palazzo lo tiene:
        // senza, non la vedrebbe più nemmeno lui.
        $togliePrivata = $segnalazione->is_private
            && array_key_exists('is_private', $validated)
            && ! $validated['is_private'];

        // Chi la vede prima del salvataggio, solo quando «privata» si toglie: per chi non la vedeva è
        // come una prima pubblicazione (decisione 134.5, la stessa regola di «Rendi pubblica»).
        $destinatariPrima = $togliePrivata
            ? app(DestinatariNotifica::class)->perModello($segnalazione)
            : null;

        try {

            DB::transaction(function () use ($segnalazione, $validated, $togliePrivata) {
                // Coda 303: chi modifica sta in `updated_by`, non in `created_by` (che la richiesta di
                // modifica non porta più).
                $segnalazione->update($validated + ['updated_by' => Auth::id()]);

                $anagraficaAutore = $segnalazione->createdBy?->anagrafica;

                if ($togliePrivata && $anagraficaAutore !== null
                    && $anagraficaAutore->condomini()->whereKey($segnalazione->condominio_id)->exists()) {
                    RegistroModifiche::legame($segnalazione, 'anagrafiche', 'Persone', fn () => $segnalazione->anagrafiche()->detach($anagraficaAutore->id));
                }
            });

        } catch (\Exception $e) {

            Log::error('Error user updating segnalazione: ' . $e->getMessage());

            return to_route('user.segnalazioni.index')->with(
                $this->flashError(__('segnalazioni.error_update_ticket'))
            );

        }

        // L'avviso sta fuori dalla transazione, come negli altri controller: una mail che non parte non
        // fa tornare indietro una modifica che il database ha accettato, e il messaggio lo dice.
        if ($destinatariPrima !== null) {
            try {
                $this->avvisaChiNonLaVedeva($segnalazione, $destinatariPrima);
            } catch (\Throwable $e) {
                Log::error('Error notifying residents of segnalazione ID ' . $segnalazione->id . ' no longer private: ' . $e->getMessage());

                return to_route('user.segnalazioni.index')->with(
                    $this->flashWarning(__('segnalazioni.privacy.error_notify_residents'))
                );
            }
        }

        return to_route('user.segnalazioni.index')->with(
            $this->flashSuccess(__('segnalazioni.success_update_ticket'))
        );
    }

    /**
     * «Nuova segnalazione» a chi la vede per la prima volta dopo che l'autore ha tolto «privata»: la
     * platea dopo il salvataggio meno quella di prima, come in `SegnalazioneRendiPubblicaController`.
     * L'autore non è mai fra i nuovi: è lui che l'ha resa visibile, e non riceve né l'annuncio della
     * propria né «resa pubblica». Il listener filtra preferenze e permesso.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $destinatariPrima
     */
    private function avvisaChiNonLaVedeva(Segnalazione $segnalazione, $destinatariPrima): void
    {
        $destinatariDopo = app(DestinatariNotifica::class)->perModello($segnalazione->fresh());

        $dellAutore = $segnalazione->created_by === null
            ? collect()
            : Anagrafica::where('user_id', $segnalazione->created_by)->pluck('id');

        $nuovi = $destinatariDopo->diff($destinatariPrima)->diff($dellAutore)->values()->all();

        if ($nuovi !== []) {
            DestinatariDaAvvisare::dispatch($segnalazione, $nuovi, 'nuovo');
        }
    }

    /**
     * Elimina una segnalazione specifica se l'utente ha l'autorizzazione.
     *
     * Questa funzione verifica i permessi tramite il Gate 'delete', tenta di eliminare
     * la segnalazione dal database e restituisce una risposta di redirect con un messaggio
     * di successo o di errore, a seconda dell'esito dell'operazione.
     *
     * @param  \App\Models\Segnalazione $segnalazione  L'istanza della segnalazione da eliminare
     * @return \Illuminate\Http\RedirectResponse Risposta con redirect alla pagina precedente, con messaggio flash
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException Se l'utente non è autorizzato
     */
    public function destroy(Segnalazione $segnalazione): RedirectResponse
    {
        Gate::authorize('delete', $segnalazione);

        try {

            $segnalazione->delete();

            return back()->with(
                $this->flashSuccess(__('segnalazioni.success_delete_ticket'))
            );

        } catch (\Exception $e) {
            
            Log::error('Error user deleting segnalazione: ' . $e->getMessage());

             return back()->with(
                $this->flashError(__('segnalazioni.error_delete_ticket'))
            );

        }
    }
}
