<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Auth;

use App\Actions\TwoFactorAuth\TogliLaVerificaSeIlSegretoNonSiLegge;
use App\Helpers\RedirectHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\PortaleCondomini;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request, GeneralSettings $settings): Response
    {
        return Inertia::render('auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            // Portale spento: niente «Registrati», la registrazione è chiusa (`CheckUserRegistration`).
            'can_register'     => $settings->user_frontend_registration && PortaleCondomini::acceso(),
            'status'           => $request->session()->get('status'),
            // I rifiuti (link non più buono, invito già usato o scaduto) in un riquadro loro: lo
            // `status` è verde ed è per le conferme (1.11.0-beta.45).
            'avviso'           => $request->session()->get('avviso'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        // Il limite dei tentativi si guarda prima della password, anche per gli account con la 2FA
        // (Coda 259): il ramo qui sotto confronta la password da sé, e a blocco scattato non deve
        // rispondere in modo diverso alla password giusta. Le password sbagliate le conta
        // `authenticate()`, dove cade anche quel ramo quando la password non è quella giusta.
        $request->ensureIsNotRateLimited();

        $user = User::where('email', $request->email)->first();

        // If this user exists, password is correct, and 2FA is enabled, we want to redirect to the 2FA challenge
        if ($user && $user->two_factor_confirmed_at && Hash::check($request->password, $user->password)) {

            // Questo ramo **salta** `LoginRequest::authenticate()`, quindi salta anche il controllo
            // sulla sospensione che vive lì: senza questa guardia i sospesi con la doppia
            // autenticazione — cioè, prevedibilmente, gli amministratori — resterebbero scoperti.
            if ($user->suspended()) {
                throw ValidationException::withMessages([
                    'email' => trans('auth.suspended'),
                ]);
            }

            // Chiave dell'applicazione cambiata: il segreto non si legge più e nessun codice può andare bene. Qui la password è giusta e l'account non è
            // sospeso, quindi la verifica si toglie e l'accesso prosegue come per chi non l'ha.
            if (! app(TogliLaVerificaSeIlSegretoNonSiLegge::class)($user)) {
                // Lo stato «password giusta» per la sfida: chi, se ricordarlo, da quando (vale dieci minuti,
                // `EnsureTwoFactorChallengeSession`) e quanti codici sbagliati ha già speso (cinque lo chiudono).
                $request->session()->put([
                    'login.id' => $user->getKey(),
                    'login.remember' => $request->boolean('remember'),
                    'login.at' => now()->getTimestamp(),
                    'login.tentativi' => 0,
                ]);

                return redirect()->route('two-factor.challenge');
            }
        }

        // Otherwise, proceed with normal authentication
        $request->authenticate();

        $request->session()->regenerate();

        return RedirectHelper::versoLaPaginaChiesta(RedirectHelper::userHomeRoute());

    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
