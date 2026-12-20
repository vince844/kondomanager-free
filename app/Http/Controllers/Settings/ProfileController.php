<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Settings;

use App\Enums\Role as RoleEnum;
use App\Helpers\RouteHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Services\Notifiche\AvvisiDiSicurezza;
use App\Services\Portale\RichiesteDalPortale;
use App\Services\RegistroModifiche\AttiSulleUtenze;
use App\Support\Accesso\CampoTrappola;
use App\Traits\HandleFlashMessages;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    use HandleFlashMessages;

    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            // «Clicca qui per ricevere una nuova email di verifica» passa dal campo trappola come «Rimanda l'email» (Coda 944, decisione 966 (4)).
            'trappola' => CampoTrappola::perLaPagina(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $utente = $request->user();
        $vecchia = $utente->email;

        $utente->fill($request->safe()->only(['name', 'email']));

        $emailCambiata = $utente->isDirty('email');

        if ($emailCambiata) {
            $utente->email_verified_at = null;
        }

        $utente->save();

        // Coda 267: l'avviso va al vecchio indirizzo, l'unico che il titolare legge ancora se il
        // cambio non l'ha fatto lui.
        if ($emailCambiata) {
            app(AvvisiDiSicurezza::class)->emailCambiata($utente, $vecchia);
        }

        // Il condòmino salva da «Il mio profilo» del portale e ci torna; lo studio dalla sua pagina, come prima (1.13.0-beta.5, tappa 11).
        return RouteHelper::getRoutePrefixForUser($utente) === 'user' ? to_route('user.profilo') : to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        // L'installazione non resta senza amministratori: la stessa regola della sospensione,
        // dell'eliminazione e del cambio di ruolo dall'elenco utenti. Da quello stato non si esce
        // dall'interfaccia. L'errore va sotto la password, l'unico campo della finestra; la regola
        // viene prima della password, che così non si prova per un'eliminazione che non può avvenire.
        // Chi non ha il ruolo non è l'ultimo amministratore: la domanda al database la fa solo un
        // amministratore.
        if ($user->hasRole(RoleEnum::AMMINISTRATORE->value) && $user->isUltimoAmministratoreAttivo()) {
            throw ValidationException::withMessages([
                'password' => __('policies.users_last_admin_self'),
            ]);
        }

        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        // Il condòmino non elimina il suo account da solo (decisione 709): la stessa richiesta di «Elimina l'account» del profilo del portale, che
        // lo studio decide. Una DELETE scritta a mano su questo indirizzo non la aggira. Chi ha il pannello elimina come prima (domanda Q1 della tappa
        // 11, «non ora»).
        if (RouteHelper::getRoutePrefixForUser($user) === 'user') {
            app(RichiesteDalPortale::class)->chiediDiEliminare($user);

            return to_route('user.profilo')->with($this->flashSuccess(__('richieste_portale.eliminazione.mandata')));
        }

        // L'atto nel registro, come quando l'elimina l'amministratore dall'elenco utenti: prima del `delete`, nella sua transazione,
        // perché dopo il nome e la persona non ci sono più; e prima dell'uscita, così lo firma chi cancella il suo account.
        DB::transaction(function () use ($user) {
            AttiSulleUtenze::eliminato($user);
            Auth::logout();
            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
