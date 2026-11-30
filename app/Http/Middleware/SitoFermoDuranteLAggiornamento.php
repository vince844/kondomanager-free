<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Services\UpdateService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * La pagina di attesa mentre un aggiornamento non è finito (Coda 760 (2)): fra i file nuovi e le migrazioni il programma gira sullo schema vecchio.
 *
 * La vede (503) chi è entrato e **non** è amministratore, quando:
 *  - il ponte dell'aggiornamento è vivo ({@see UpdateService::isUpgradeInProgress()}: scade da sé), oppure
 *  - l'aggiornamento dal pannello è acceso e la versione scritta nel database è più vecchia di quella dei file (le migrazioni le lancia
 *    l'amministratore dalla pagina di conferma).
 *
 * L'amministratore passa: è lui che finisce. Chi non è entrato passa: deve poter entrare. Passano sempre le strade per entrare, uscire, aggiornare,
 * ripristinare, installare, il controllo di salute, il webhook del pianificatore e «Avvisa lo studio» delle pagine d'errore.
 *
 * Un errore nella lettura non blocca: meglio lasciar passare che chiudere fuori tutti per un guasto momentaneo. Per questo qui non si usa
 * `AggiornamentoNonFinito::adesso()`, che davanti a un errore risponde «non finito» (per la coda e il pianificatore è la scelta giusta).
 *
 * Nella lista delle priorità sta prima della ricerca delle schede della rotta (`bootstrap/app.php`): sullo schema vecchio non si cerca niente.
 */
class SitoFermoDuranteLAggiornamento
{
    /** Le strade che restano aperte anche ad aggiornamento non finito. */
    public const SEMPRE_APERTE = [
        'login',
        'logout',
        'two-factor-challenge',
        'system/upgrade',
        'system/upgrade/*',
        'ripristino',
        'ripristino/*',
        'install',
        'install/*',
        'up',
        'system/run-scheduler',
        'errori/avviso',
    ];

    /** Ogni quanto la pagina si ricarica da sola. */
    private const SECONDI = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(...self::SEMPRE_APERTE) || ! $this->deveAspettare()) {
            return $next($request);
        }

        // Una chiamata dalla pagina che aspetta JSON riceve la frase, non una pagina.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            $frase = __('errors.aggiornamento_titolo').'. '.__('errors.aggiornamento_messaggio');

            return response()->json(['message' => $frase], Response::HTTP_SERVICE_UNAVAILABLE, ['Retry-After' => (string) self::SECONDI]);
        }

        return response()
            ->view('errors.aggiornamento-in-corso', ['secondi' => self::SECONDI], Response::HTTP_SERVICE_UNAVAILABLE)
            ->header('Retry-After', (string) self::SECONDI);
    }

    private function deveAspettare(): bool
    {
        try {
            $utente = Auth::user();

            if ($utente === null || $utente->hasRole(Role::AMMINISTRATORE->value)) {
                return false;
            }

            return app(UpdateService::class)->isUpgradeInProgress() || $this->databaseIndietro();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Aggiornamento dal pannello acceso e versione del database più vecchia di quella dei file. Vuota o assente: non si sa, quindi no. */
    private function databaseIndietro(): bool
    {
        if (config('installer.run_installer', false) !== true) {
            return false;
        }

        $versione = DB::table('settings')->where('group', 'general')->where('name', 'version')->value('payload');
        $versione = is_string($versione) ? json_decode($versione, true) : null;

        return is_string($versione) && $versione !== '' && version_compare((string) config('app.version'), $versione, '>');
    }
}
