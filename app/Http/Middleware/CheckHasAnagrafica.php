<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Helpers\RouteHelper;
use App\Traits\HandleFlashMessages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckHasAnagrafica
{
    use HandleFlashMessages;

    /**
     * Le pagine del portale leggono i palazzi dall'anagrafica collegata all'account: senza, gli elenchi
     * e la dashboard andavano in errore 500 (decisione 134.4). Chi non ce l'ha non arriva alle pagine:
     * - chi ha il pannello (l'amministratore, il collaboratore, un ruolo su misura con l'accesso) va alla
     *   dashboard del pannello, la sua casa, che non chiede un'anagrafica, senza avvisi (decisione 838);
     * - gli altri vanno alla pagina dove completano i loro dati, la stessa dove li manda l'accesso
     *   (`RedirectHelper::userHomeRoute`), e una frase dice perché.
     * Chi ha il pannello **e** un'anagrafica passa come chiunque abbia un'anagrafica.
     *
     * Il condòmino (ruolo `utente`) con un'anagrafica non collegata a un condominio entra su «Benvenuto», che dice che cosa
     * succede e gli lascia completare i dati, finché lo studio non lo collega (la 987 del registro delle decisioni): lo rimanda
     * l'ingresso del portale, la Casa, non le altre pagine, che restano aperte a chi è stato scollegato da un palazzo (segnala
     * ancora il pagamento delle sue rate, corregge le sue segnalazioni). Il fornitore e gli altri ruoli passano come prima.
     *
     * «Ha il pannello» è la stessa domanda che sceglie il prefisso degli indirizzi e dei pulsanti delle
     * mail (`RouteHelper::getRoutePrefixForUser`): un pulsante che porta al portale lo riceve solo chi
     * questo middleware non rimanda al pannello.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        // Il condòmino con un'anagrafica non collegata a un condominio entra su «Benvenuto», che dice che cosa succede (la 987 del registro delle
        // decisioni). Lo rimanda solo l'ingresso del portale, la Casa: le altre pagine restano aperte come prima, perché chi è stato scollegato
        // da un palazzo segnala ancora il pagamento delle sue rate e corregge le sue segnalazioni. Gli altri ruoli passano come prima.
        if ($user !== null && $user->anagrafica && $request->routeIs('user.dashboard')
            && $user->hasRole(Role::UTENTE->value) && ! $user->anagrafica->condomini()->exists()) {
            return redirect()->route('user.anagrafiche.create');
        }
        if ($user === null || $user->anagrafica) {
            return $next($request);
        }

        if (RouteHelper::getRoutePrefixForUser($user) === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->route('user.anagrafiche.create')->with(
            $this->flashWarning(__('anagrafiche.account_without_anagrafica'))
        );
    }
}
