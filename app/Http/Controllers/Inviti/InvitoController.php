<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Inviti;

use App\Services\RegistroModifiche\AttiSulleUtenze;
use App\Http\Controllers\Controller;
use App\Http\Resources\Inviti\InvitoResource;
use App\Models\Condominio;
use App\Models\Invito;
use App\Models\User;
use App\Support\PortaleCondomini;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Notifications\InviteUserNotification;
use App\Traits\HandleFlashMessages;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Response;

class InvitoController extends Controller
{
    use HandleFlashMessages;

    /**
     * Display a listing of the inviti.
     *
     * This method retrieves all `Invito` records from the database and formats them 
     * using the `InvitoResource`. The result is then passed to a Vue component via Inertia.js.
     *
     * @return \Inertia\Response
     */
    public function index(): Response
    {
        // Un invito in sospeso è l'indirizzo email di una persona in ingresso: leggerlo è vedere
        // gli utenti, e serve lo stesso permesso.
        Gate::authorize('view', User::class);

        return Inertia::render('inviti/ElencoInviti', [
            'inviti' => InvitoResource::collection(Invito::all()),
            // Portale spento: al posto di «Invita» la riga che dice perché e il collegamento all'interruttore.
            'portale' => PortaleCondomini::perLaPagina(PortaleCondomini::INVITI_SPENTI),
        ]); 
    }

    /**
     * Show the form to create a new invito.
     *
     * This method returns a response that renders the 'inviti/NuovoInvito' Vue component.
     * It also passes a list of all `Condominio` records to the Vue component, which can 
     * be used to display available buildings for the invito creation form.
     *
     * @return \Inertia\Response
     */
    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('inviti/NuovoInvito',[
            'buildings' => Condominio::all(),
            'portale'   => PortaleCondomini::perLaPagina(PortaleCondomini::INVITI_SPENTI),
        ]);
    }

    /**
     * Store a newly created inviti in the database and send an invite notification.
     *
     * This method handles the form submission to create new inviti. It validates the incoming request,
     * processes each email address, creates an `Invito` record, and sends an email invite notification.
     * A transaction is used to ensure all operations succeed or fail together.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     * 
     * @throws \Exception
     */
    public function store(Request $request): RedirectResponse
    {
        // ⚠️ **Fuori dal `try`**, come in tutte le guardie di questa famiglia: il `catch` qui
        // sotto trasformerebbe un divieto in un messaggio d'errore generico.
        //
        // Invitare **è** creare un utente, spostato nel tempo: l'invito parte come email a un
        // indirizzo scelto da chi preme, e chi accetta entra nell'installazione. Senza guardia
        // chiunque poteva spedire inviti con il nostro dominio.
        Gate::authorize('create', User::class);

        // Portale spento: l'invito porterebbe un condòmino in un portale che non c'è. Non si crea e non parte, e la
        // risposta dice perché (dopo il permesso: chi non può invitare riceve il divieto di sempre).
        if (PortaleCondomini::spento()) {
            return to_route('inviti.index')->with($this->flashWarning(PortaleCondomini::INVITI_SPENTI));
        }

        // Le email in minuscolo prima di validare: `unique` vede così anche lo stesso indirizzo
        // scritto con le maiuscole, e l'invitato non si ferma sulla regola `lowercase` della
        // registrazione.
        if (is_array($request->input('emails'))) {
            $request->merge(['emails' => array_map(
                fn ($email) => is_string($email) ? Str::lower(trim($email)) : $email,
                $request->input('emails'),
            )]);
        }

        // Fuori dal `try` anche la validazione, per la stessa ragione della guardia: dentro, «questo
        // indirizzo è già invitato» diventava «errore durante l'invio» con il ritorno all'elenco
        // utenti (1.11.0-beta.45).
        $request->validate([
            'emails'    => 'required|array|min:1',
            'emails.*'  => 'email|unique:inviti,email',
            'buildings' => 'required|array',
        ], [
            'emails.*.email'  => __('users.indirizzo_non_valido'),
            'emails.*.unique' => __('users.invito_gia_presente'),
        ]);

        try {

            DB::beginTransaction();

            // Loop through each email and create an invite
            foreach ($request->emails as $email) {
                
                $invito = Invito::create([
                    'email'          => $email,
                    'building_codes' => $request->buildings,
                    'expires_at'     => Carbon::now()->addDays(Invito::GIORNI_DI_VALIDITA),
                ]);

                $invito->notify(new InviteUserNotification($invito));
                AttiSulleUtenze::invito($invito, 'Invito mandato');

            }

            DB::commit();

            return to_route('inviti.index')->with(
                $this->flashSuccess(__('users.success_send_user_invite'))
            );

        } catch (Exception $e) {
            
            DB::rollback();

            Log::error('Error sending invite: ' . $e->getMessage());

            return to_route('utenti.index')->with(
                $this->flashError(__('users.error_send_user_invite'))
            );

        }

    }

    /**
     * Remove the specified invito from the database.
     *
     * This method attempts to delete the specified `Invito` record from the database.
     * If successful, it redirects the user back with a success message. 
     * In case of any errors during the deletion process, an error message is logged, 
     * and the user is redirected back with an error message.
     *
     * @param \App\Models\Invito $inviti
     * @return \Illuminate\Http\RedirectResponse
     * 
     * @throws \Exception
     */
    public function destroy(Invito $inviti): RedirectResponse
    {
        // Chi può invitare può revocare l'invito. Senza guardia, cancellarlo era sabotaggio
        // dell'accoglienza alla portata di chiunque.
        Gate::authorize('create', User::class);

        try {

            \Illuminate\Support\Facades\DB::transaction(function () use ($inviti) {
                AttiSulleUtenze::invito($inviti, 'Invito revocato');
                $inviti->delete();
            });

            return back()->with(
                $this->flashSuccess(__('users.success_delete_user_invite'))
            );

        } catch (\Exception $e) {
            
            Log::error('Error deleting invito: ' . $e->getMessage());

            return back()->with(
                $this->flashError(__('users.error_delete_user_invite'))
            );
        }

    }
}
