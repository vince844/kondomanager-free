<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Helpers;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Middleware\RimandaIlCondominoAlPortale;
use App\Models\User;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Helper class for managing redirects and navigation flows
 * 
 * Provides centralized redirect logic for user authentication flows,
 * URL remembering, and intelligent fallback redirects.
 * 
 * @package App\Helpers
 * @static
 */
class RedirectHelper
{
    /**
     * Determine the appropriate home route based on user role and profile status
     *
     * This method handles the post-login/registration redirect logic:
     * - Administrators and collaborators are redirected to admin dashboard
     * - Users without an associated profile are redirected to profile creation
     * - Regular users with profiles are redirected to user dashboard
     *
     * @return string The URL for the appropriate route based on user status
     *
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     *
     * @example
     * // Usage in LoginController or RegisterController
     * public function redirectTo(): string
     * {
     *     return RedirectHelper::userHomeRoute();
     * }
     *
     * @see \App\Http\Controllers\Auth\LoginController
     * @see \App\Http\Controllers\Auth\RegisterController
     */
    public static function userHomeRoute(): string
    {
        $user = Auth::user();
        
        $preferences = null;

        try {
            // Tentiamo di accedere alla relazione.
            // Se la tabella 'user_preferences' non esiste ancora (siamo pre-migrazione),
            // Laravel lancerà una QueryException.
            $preferences = $user->userPreferences;
        } catch (\Illuminate\Database\QueryException $e) {
            // Se siamo qui, significa che c'è un errore DB (es. tabella mancante).
            // Ignoriamo l'errore e lasciamo $prefs a null.
            // Questo permette al login di funzionare anche durante l'aggiornamento.
            $preferences = null;
        }

        // Il resto del codice rimane identico, gestendo il caso in cui $prefs è null
        if (
            $user->hasRole([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value])
            && $preferences // Qui controlliamo se $prefs esiste, quindi non darà errore
            && $preferences->open_condominio_on_login
            && $preferences->default_condominio_id
        ) {
            return route('admin.gestionale.index', [
                'condominio' => $preferences->default_condominio_id,
            ]);
        }

        if (self::entraNelPannello($user)) {
            return route('admin.dashboard');
        }

        if (!$user->anagrafica) {
            return route('user.anagrafiche.create');
        }

        return route('user.dashboard');

    }

    /**
     * Store the current URL as the intended URL for later redirect
     *
     * Useful for remembering the page a user was on before being redirected
     * to authentication or other intermediate pages. Typically used in edit
     * methods to return users to the same page after form submission.
     *
     * @return void
     *
     * @example
     * // In a controller edit method
     * public function edit($id)
     * {
     *     RedirectHelper::rememberUrl();
     *     return view('edit.form');
     * }
     *
     * @see RedirectHelper::backOr()
     * @uses \Illuminate\Routing\Redirector::setIntendedUrl()
     */
    public static function rememberUrl(): void
    {
        redirect()->setIntendedUrl(url()->previous());
    }

    /**
     * Redirect to the intended URL or fallback to a default route
     *
     * This method works in conjunction with rememberUrl() to provide
     * intelligent redirect behavior. It first attempts to redirect to
     * the URL stored by rememberUrl(), then falls back to the provided
     * default route if no intended URL is set.
     *
     * @param string $fallback The fallback route to use if no intended URL is set
     * @param array $with Flash data to include with the redirect
     * @return \Illuminate\Http\RedirectResponse
     *
     * @example
     * // In a controller update method
     * public function update(Request $request, $id)
     * {
     *     // Update logic...
     *     
     *     return RedirectHelper::backOr(
     *         route('items.index'),
     *         ['success' => 'Item updated successfully']
     *     );
     * }
     *
     * @see RedirectHelper::rememberUrl()
     * @uses RedirectHelper::versoLaPaginaChiesta()
     */
    public static function backOr(string $fallback, array $with = []): RedirectResponse
    {
        // `rememberUrl()` salva `url()->previous()`, che viene dall'intestazione Referer: un collegamento da un altro sito
        // aprirebbe quel sito dopo il salvataggio. Il controllo della pagina chiesta lo scarta (Coda 1164).
        return self::versoLaPaginaChiesta($fallback)->with($with);
    }

    /** Amministratore, collaboratore o chi ha «Accesso pannello amministratore»: la stessa regola della pagina iniziale. */
    public static function entraNelPannello(User $user): bool
    {
        return $user->hasRole([Role::AMMINISTRATORE->value, Role::COLLABORATORE->value])
            || $user->checkPermissionTo(Permission::ACCESS_ADMIN_PANEL->value);
    }

    /**
     * Al posto di `redirect()->intended($ripiego)`: la pagina chiesta prima (`url.intended`, tolta dalla sessione come fa Laravel) se la persona
     * può aprirla, altrimenti `$ripiego`. `intended()` ci mandava comunque: il condòmino entrato in un browser dove prima era stata chiesta
     * `/admin/dashboard` riceveva un 403 invece della sua pagina iniziale (Coda 1164).
     */
    public static function versoLaPaginaChiesta(string $ripiego): RedirectResponse
    {
        $chiesta = session()->pull('url.intended');
        $user = Auth::user();

        return redirect()->to(is_string($chiesta) && $user instanceof User && self::paginaApribile($user, $chiesta) ? $chiesta : $ripiego);
    }

    /**
     * Le pagine che ogni persona entrata può aprire senza un ruolo o un permesso della rotta: il link della verifica dell'email, che controllano
     * la firma e `EmailVerificationRequest` (il condòmino creato dallo studio lo apre spesso prima di entrare: dopo l'accesso ci torna e l'email
     * risulta verificata). Le pagine dello studio sull'account (`RimandaIlCondominoAlPortale::RIMANDI`) valgono anche loro: il condòmino lì
     * viene portato alla pagina del portale che dice le stesse cose.
     */
    private const PER_CHIUNQUE_SIA_ENTRATO = ['verification.verify'];

    /**
     * La pagina chiesta si apre solo se:
     * - è di questo sito (`percorsoNelSito`): `//` e `/\` sono un altro sito;
     * - è una pagina dell'applicazione (una rotta GET);
     * - la persona passa i controlli di ruolo e permesso che la rotta ha fra i suoi middleware, con le regole di Spatie
     *   (`role`: un ruolo; `permission`: un permesso; `role_or_permission`: l'uno o l'altro). `can:` vuole i modelli della rotta,
     *   che qui non si leggono: la pagina non si apre;
     * - chi non entra nel pannello, in più, va solo alle pagine del portale (`user.*`), a quelle che un suo ruolo o permesso apre e a quelle
     *   per chiunque sia entrato (`PER_CHIUNQUE_SIA_ENTRATO`, `RimandaIlCondominoAlPortale::RIMANDI`): le altre (utenti, ruoli, impostazioni)
     *   controllano i permessi nel controller e per lui sarebbero un 403.
     * Per chi entra nel pannello, i controlli scritti nel controller non si vedono da qui: decide il controller, come prima. Il caso: un
     * collaboratore che trova come pagina chiesta `/impostazioni/generali` o `/ruoli` ci arriva e vede il 403, come prima della Coda 1164.
     */
    public static function paginaApribile(User $user, string $url): bool
    {
        $percorso = self::percorsoNelSito($url);
        if ($percorso === null) {
            return false;
        }

        try {
            $rotta = app('router')->getRoutes()->match(Request::create($percorso, 'GET'));
        } catch (HttpExceptionInterface|RequestExceptionInterface) {
            // Una pagina che non c'è o che non si apre con GET; o un indirizzo che Symfony rifiuta (una barra rovescia, un a capo).
            return false;
        }

        $unSuoPermesso = false;
        foreach (app('router')->gatherRouteMiddleware($rotta) as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            [$classe, $parametri] = array_pad(explode(':', $middleware, 2), 2, '');
            $nomi = explode('|', explode(',', $parametri)[0]);
            $passa = match ($classe) {
                RoleMiddleware::class => $user->hasAnyRole($nomi),
                PermissionMiddleware::class => $user->canAny($nomi),
                RoleOrPermissionMiddleware::class => $user->canAny($nomi) || $user->hasAnyRole($nomi),
                Authorize::class => false,
                default => null,
            };
            if ($passa === false) {
                return false;
            }
            $unSuoPermesso = $unSuoPermesso || $passa === true;
        }

        $nome = (string) $rotta->getName();

        return $unSuoPermesso || self::entraNelPannello($user) || str_starts_with($nome, 'user.')
            || in_array($nome, self::PER_CHIUNQUE_SIA_ENTRATO, true) || array_key_exists($nome, RimandaIlCondominoAlPortale::RIMANDI);
    }

    /**
     * Il percorso della pagina dentro l'applicazione, o `null` se l'indirizzo è di un altro sito. Un indirizzo intero vale se comincia con una
     * delle radici di questo sito, e si toglie la radice:
     * - quella della richiesta (`request()->root()`: schema, host e la sottocartella, se KondoManager è installato in una, come
     *   `http://studio.example/kondomanager`);
     * - la stessa con l'altro schema, `http` o `https`: dietro un proxy https non scritto in `TRUSTED_PROXIES` la richiesta arriva in http e il
     *   browser, e quindi l'intestazione Referer di `backOr()`, è in https; è sempre lo stesso host;
     * - quella dei link (`url('/')`), che in quel caso dice `https` (`AppServiceProvider` forza lo schema): le pagine chieste salvate con
     *   `route()` sono in https, la richiesta del login in http.
     * Un percorso che comincia con una «/» sola vale com'è: `redirect()->to()` lo mette sotto la radice. Quello che resta deve cominciare con
     * una «/» sola anche lui: `https://studio.example//altro.example` non passa.
     */
    private static function percorsoNelSito(string $url): ?string
    {
        $percorso = null;
        $richiesta = rtrim(request()->root(), '/');
        $altroSchema = preg_replace_callback('#^https?(?=://)#', fn (array $m) => $m[0] === 'https' ? 'http' : 'https', $richiesta);
        foreach (array_unique([$richiesta, $altroSchema, rtrim(url('/'), '/')]) as $radice) {
            if ($url === $radice) {
                return '/';
            }
            if (str_starts_with($url, $radice.'/') || str_starts_with($url, $radice.'?')) {
                $resto = substr($url, strlen($radice));
                $percorso = str_starts_with($resto, '?') ? '/'.$resto : $resto;
                break;
            }
        }
        $percorso ??= $url;

        return preg_match('#^/(?![/\\\\])#', $percorso) === 1 ? $percorso : null;
    }
}
