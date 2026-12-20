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
            'portale' => Gate::allows('create', User::class) ? PortaleCondomini::perLaPagina(PortaleCondomini::INVITI_SPENTI) : null, 'schede' => fn () => \App\Support\Utenti\SchedeDellaSezioneUtenti::per(request()->user()), // la riga solo a chi può invitare; le schede della sezione (decisione 950 (3)). Righe contate: la guida cita la 96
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

        // Le email in minuscolo prima di validare: lo stesso indirizzo scritto con le maiuscole è lo stesso indirizzo (per gli
        // inviti e per gli account), e l'invitato non si ferma sulla regola `lowercase` della registrazione.
        if (is_array($request->input('emails'))) {
            $request->merge(['emails' => array_map(
                fn ($email) => is_string($email) ? Str::lower(trim($email)) : $email,
                $request->input('emails'),
            )]);
        }

        // Fuori dal `try` anche la validazione, per la stessa ragione della guardia: dentro, un indirizzo scritto male
        // diventava «errore durante l'invio» con il ritorno all'elenco utenti (1.11.0-beta.45).
        $request->validate([
            'emails'    => 'required|array|min:1',
            'emails.*'  => 'email',
            'buildings' => 'required|array',
        ], [
            'emails.*.email' => __('users.indirizzo_non_valido'),
        ]);

        // Ogni indirizzo ha il suo esito (Coda 945, decisione 991): chi può ricevere l'invito lo riceve anche se un altro della
        // lista resta fuori. Restano fuori chi ha già un account (il link dell'invito non collega un account che esiste già: lo
        // studio lo collega dalla sua scheda) e chi ha un invito che aspetta ancora. Un invito scaduto e mai accettato, o
        // accettato da un account che non c'è più, lascia il posto a uno nuovo: prima fermava quell'indirizzo per sempre.
        $partiti = [];
        $fuori = [];

        try {

            DB::beginTransaction();

            foreach (array_values(array_unique($request->emails)) as $email) {

                $utente = User::query()->whereRaw('LOWER(email) = ?', [$email])->with('anagrafica')->first();
                if ($utente !== null) {
                    $fuori[] = [
                        'email'       => $email,
                        'motivo'      => $utente->anagrafica ? 'account' : 'account_senza_dati',
                        'scheda_href' => $utente->anagrafica ? route('admin.anagrafiche.show', $utente->anagrafica) : null,
                        'scade_il'    => null,
                    ];
                    continue;
                }

                $precedente = Invito::query()->whereRaw('LOWER(email) = ?', [$email])->first();
                if ($precedente !== null && ! $precedente->isAccepted() && ! $precedente->isExpired()) {
                    $fuori[] = [
                        'email'       => $email,
                        'motivo'      => 'invitato',
                        'scheda_href' => null,
                        'scade_il'    => $precedente->expires_at->toDateString(),
                    ];
                    continue;
                }

                // L'email è unica fra gli inviti: il vecchio si toglie prima di creare il nuovo, e il link della sua mail non
                // apre più niente.
                $precedente?->delete();

                $invito = Invito::create([
                    'email'          => $email,
                    'building_codes' => $request->buildings,
                    'expires_at'     => Carbon::now()->addDays(Invito::GIORNI_DI_VALIDITA),
                ]);

                $invito->notify(new InviteUserNotification($invito));
                AttiSulleUtenze::invito($invito, $precedente !== null ? 'Invito rinnovato' : 'Invito mandato');

                $partiti[] = ['email' => $email, 'rinnovato' => $precedente !== null, 'scade_il' => $invito->expires_at->toDateString()];
            }

            DB::commit();

        } catch (Exception $e) {
            
            DB::rollback();

            Log::error('Error sending invite: ' . $e->getMessage());

            return to_route('utenti.index')->with(
                $this->flashError(__('users.error_send_user_invite'))
            );

        }

        // Si torna sempre all'elenco, anche quando non è partito niente. `message` dice com'è andata in una frase, ed è ciò che l'elenco
        // mostra oggi; `inviti_esito` è la stessa cosa indirizzo per indirizzo, per il cassetto della grafica nuova (decisione 992).
        $messaggio = $fuori === []
            ? $this->flashSuccess(__('users.success_send_user_invite'))
            : $this->flashWarning($this->fraseDellEsito(count($partiti), $fuori));

        return to_route('inviti.index')->with($messaggio + [
            'inviti_esito' => ['partiti' => $partiti, 'fuori' => $fuori],
        ]);

    }

    /**
     * L'esito in una frase: «2 inviti partiti. Rimasti fuori: … ha già un account: …». Una frase per indirizzo, con quello che
     * lo studio può fare.
     *
     * @param list<array{email: string, motivo: string, scheda_href: ?string, scade_il: ?string}> $fuori
     */
    private function fraseDellEsito(int $partiti, array $fuori): string
    {
        $frasi = array_map(fn (array $voce) => __('users.esito_invio.' . $voce['motivo'], [
            'email' => $voce['email'],
            'data'  => $voce['scade_il'] !== null ? Carbon::parse($voce['scade_il'])->format('d/m/Y') : '',
        ]), $fuori);

        return trans_choice('users.esito_invio.partiti', $partiti, ['count' => $partiti])
            . ' ' . __('users.esito_invio.rimasti_fuori') . ' ' . implode(' ', $frasi);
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
