<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Middleware;

use App\Services\RegistroModifiche\Autore;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use App\Services\Restore\RestoreMode;
use App\Services\Sistema\SvuotaLaCoda;
use App\Support\Allegati\RegoleAllegati;
use App\Support\Pianificatore\AggiornamentoNonFinito;
use App\Support\Pianificatore\StatoDelPianificatore;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Il pianificatore alle richieste, per chi installa sul proprio computer (ServBay, dallo zip): nessun cron, nessun worker. Con «Pianificatore interno»
 * acceso, **dopo la risposta** (`terminate`: con PHP-FPM la pagina è già partita) a una richiesta di chi lavora:
 *
 * - `schedule:run` al più una volta al minuto, con la sorgente «richiesta» (il battito la scrive); il segno del minuto è lo stesso del webhook
 *   ({@see StatoDelPianificatore::unGiroAlMinuto()});
 * - ciò che fanno coda e pianificatore lo firma «Il programma», con la persona fuori dalla guardia per la durata del giro;
 * - la coda svuotata a ogni richiesta che trova lavori in attesa ({@see SvuotaLaCoda}), così l'Action inbox si aggiorna alla richiesta dopo un incasso.
 *
 * Sotto lo stesso blocco del webhook (`scheduler_running`): mai due giri insieme fra le due vie. Non fa niente:
 * - per chi non ha il pannello (i condòmini), per gli ospiti, sulla rotta del webhook e su quelle del ripristino;
 * - con un cron vero vivo (battito «system» di meno di due minuti e mezzo);
 * - nel contenitore (lo fanno girare i suoi processi) e dove il pianificatore lo gestisce chi ospita l'installazione;
 * - durante un ripristino o un aggiornamento non ancora finito ({@see AggiornamentoNonFinito}; lo dice anche il servizio che svuota).
 *
 * Ogni errore si cattura e va nel registro, mai a video: la risposta è già data.
 */
final class PianificatoreAlleRichieste
{
    public const BLOCCO = 'scheduler_running';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (! $this->deveGirare($request)) {
                return;
            }
            $this->gira();
        } catch (\Throwable $e) {
            Log::error('Il pianificatore alle richieste non è riuscito', ['errore' => $e->getMessage()]);
        }
    }

    private function deveGirare(Request $request): bool
    {
        if ((bool) config('kondomanager.container') || (bool) config('kondomanager.pianificatore_dell_installazione', false)) {
            return false;
        }
        if ($request->is('system/run-scheduler', 'ripristino', 'ripristino/*', 'system/upgrade*', 'up')) {
            return false;
        }
        $utente = $request->user();
        if ($utente === null || ! RegoleAllegati::haPannello($utente)) {
            return false;
        }
        if (! StatoDelPianificatore::pianificatoreInternoAcceso() || app(RestoreMode::class)->active()) {
            return false;
        }
        if (AggiornamentoNonFinito::adesso()) {
            return false;
        }

        return ! StatoDelPianificatore::cronVeroVivo();
    }

    /**
     * Il giro, sotto il blocco comune. Per la sua durata la persona della richiesta non è in sessione e l'autore è «Il programma»: ciò che fanno coda e
     * pianificatore non è un gesto di chi ha aperto la pagina (il registro delle modifiche, gli avvisi che escludono l'autore). Poi tutto torna com'era.
     */
    private function gira(): void
    {
        $inizio = microtime(true);
        $blocco = Cache::lock(self::BLOCCO, 50);
        if (! $blocco->get()) {
            return;
        }

        $sessione = $this->togliLaPersona();
        ContestoDelRegistro::apriAutore(Autore::programma('pianificato', 'lavoro pianificato'));
        try {
            StatoDelPianificatore::unGiroAlMinuto('richiesta');

            if (StatoDelPianificatore::lavoriInAttesa() > 0) {
                app(SvuotaLaCoda::class)->svuota(microtime(true) - $inizio);
            }
        } finally {
            ContestoDelRegistro::chiudiAutore();
            $this->rimettiLaPersona($sessione);
            $blocco->release();
        }
    }

    /**
     * Toglie la persona dalla guardia per la durata del giro, senza toccare la sessione salvata: la guardia la rileggerebbe dalla sessione o dal cookie
     * «ricordami», quindi si tolgono per il giro la chiave della sessione e la richiesta della guardia, e si rimettono dopo.
     *
     * @return array{guardia: mixed, utente: mixed, chiave: ?string, id: mixed, richiesta: mixed}
     */
    private function togliLaPersona(): array
    {
        $guardia = Auth::guard();
        $stato = ['guardia' => $guardia, 'utente' => $guardia->user(), 'chiave' => null, 'id' => null, 'richiesta' => null];
        if ($guardia instanceof SessionGuard) {
            $stato['chiave'] = $guardia->getName();
            $stato['id'] = $guardia->getSession()->get($stato['chiave']);
            $stato['richiesta'] = $guardia->getRequest();
            $guardia->getSession()->forget($stato['chiave']);
            $guardia->setRequest(Request::create('/'));
        }
        if (method_exists($guardia, 'forgetUser')) {
            $guardia->forgetUser();
        }

        return $stato;
    }

    /** @param array{guardia: mixed, utente: mixed, chiave: ?string, id: mixed, richiesta: mixed} $stato */
    private function rimettiLaPersona(array $stato): void
    {
        $guardia = $stato['guardia'];
        if ($guardia instanceof SessionGuard) {
            if ($stato['id'] !== null) {
                $guardia->getSession()->put($stato['chiave'], $stato['id']);
            }
            if ($stato['richiesta'] !== null) {
                $guardia->setRequest($stato['richiesta']);
            }
        }
        if ($stato['utente'] !== null) {
            $guardia->setUser($stato['utente']);
        }
    }
}
