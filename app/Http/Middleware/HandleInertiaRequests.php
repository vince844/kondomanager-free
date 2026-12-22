<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Middleware;

use App\Http\Resources\User\UserResource;
use App\Services\Commenti\CommentiPaginaService;
use App\Support\Allegati\RegoleAllegati;
use App\Support\FunzioniInstallazione;
use Closure;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;
use App\Services\Gestionale\InboxService;
use App\Settings\PrintSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use App\Services\UpdateService;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * La cronologia del browser dopo «Esci» (1.13.0-beta.6, Coda 1206). Inertia scrive i dati di ogni pagina nella cronologia: chi usava il computer dopo
     * Anna Verdi premeva «indietro» e rileggeva la sua Casa.
     *
     * - Le pagine di chi ha fatto l'accesso ci vanno **cifrate**, con una chiave che sta solo nella scheda del browser.
     * - Ogni pagina per ospiti **butta la chiave**: ci si arriva con «Esci», con una sessione scaduta, con un account sospeso o eliminato, e da lì le pagine
     *   di prima non si leggono più. «Indietro» le chiede al server, che manda all'accesso.
     *
     * **La cifratura si chiede solo dove il browser la sa fare.** Senza https, e non su localhost, il browser non ha gli strumenti per cifrare, e Inertia non
     * ripiega: la scrittura della cronologia resta appesa e nessun collegamento apre più niente (un'installazione nella rete dell'ufficio, Coda 601). Il
     * segno sicuro è `Sec-Fetch-Site`, che il browser manda solo agli indirizzi di cui si fida, gli stessi dove sa cifrare: non dipende da come è
     * configurato il proxy, come invece `isSecure()`. Dove non c'è, «indietro» lo ferma la guardia di `resources/js/lib/cronologiaDopoLUscita.ts`.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $dentro = Auth::hasUser();
        Inertia::encryptHistory($dentro && $request->headers->has('Sec-Fetch-Site'));
        if (! $dentro && $request->isMethod('GET')) {
            Inertia::clearHistory();
        }

        return parent::handle($request, $next);
    }

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Il nome dello studio in cima alla barra del menu, solo a chi ha fatto l'accesso; null se non è scritto: allora la barra mostra il nome del programma.
            'studio_nome' => fn () => $request->user() ? self::nomeStudio() : null,
            // Il logo e l'icona online (decisione 1341): anche per chi non è entrato, perché il logo sta sopra le pagine di accesso. Ognuno null se non
            // c'è: allora le pagine mostrano il «Km».
            'logo_online' => fn () => \App\Http\Controllers\Impostazioni\ImpostazioniLogoOnlineController::perLePagine(),

            // La versione, lo stato degli aggiornamenti (più giù) e la mappa delle funzioni vanno solo
            // a chi ha fatto l'accesso: le pagine per ospiti (pagina iniziale, login, registrazione,
            // «password dimenticata», reset) non li portano, nemmeno nel sorgente: da queste pagine la
            // versione di un'installazione non si legge senza accesso. Per un ospite `null`; chi li legge
            // (piè di pagina, intestazione, impostazioni, aggiornamento) sta dietro l'accesso (Coda 342,
            // decisione 127.6).
            'version' => fn () => $request->user() ? config('app.version') : null,
            // La demo pubblica dalla configurazione (`kondomanager.demo`): con `artisan optimize` la variabile IS_DEMO letta qui con env() valeva sempre falso (1.12.0-beta.14).
            'is_demo' => (bool) config('kondomanager.demo', false),

            // Coda 493 (decisione 687): l'indirizzo dei termini del servizio, se l'istanza l'ha impostato (vuoto di serie), per la finestra «Note legali» che sta
            // anche nelle pagine per ospiti. Solo un indirizzo web: altro non diventa un collegamento.
            'termini_del_servizio_url' => fn () => preg_match('#^https?://#i', (string) config('kondomanager.termini_del_servizio_url')) ? config('kondomanager.termini_del_servizio_url') : null,

            // Cosa questa installazione sa fare (aggiornamenti in app, pianificatore esterno,
            // backup, archiviazione esterna): una mappa sola, vedi App\Support\FunzioniInstallazione.
            'funzioni' => fn () => $request->user() ? FunzioniInstallazione::mappa() : null,
            
            // Dati per Vue I18n
            'locale' => app()->getLocale(),

            // I valori che il selettore righe-per-pagina può offrire. Condivisi una volta invece
            // che scritti a mano nel componente: erano già divergenti — il menu partiva da 15
            // mentre il valore predefinito era 10, così chi si spostava a 50 non trovava più
            // l'opzione per tornare indietro. Una lista sola, e non può succedere di nuovo.
            'paginazione' => [
                'consentite' => config('pagination.consentite') ?? [],
            ],

            'auth.user' => fn () => $request->user()
                ? new UserResource($request->user())
                : null,

            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                'scoperti_warning' => fn () => $request->session()->get('scoperti_warning'),
                // B2, cancello (2): la risoluzione per periodo ha cambiato dei destinatari.
                'destinatari_warning' => fn () => $request->session()->get('destinatari_warning'),
                // …e, se il cancello è scattato rimuovendo una voce dal piano, quale voce: la rimozione riparte da lì.
                'destinatari_warning_detach' => fn () => $request->session()->get('destinatari_warning_detach'),
                // B2, S5: l'avviso verde dopo «Registra passaggio», con le due azioni del §6.4.
                'passaggio_registrato' => fn () => $request->session()->get('passaggio_registrato'),
                // Chiave separata e non accodata a `message`: il banner del flash viene
                // dipinto e subito cancellato dal modale di conferma che gli si sostituisce
                // (verificato a video sulla beta.46). Il suggerimento deve poter arrivare
                // dove l'amministratore guarda davvero, cioè dentro quel modale.
                'suggerimento_crediti' => fn () => $request->session()->get('suggerimento_crediti'),
                // Decisione 34 (1.11.0-beta.42): che cosa ha fatto l'emissione, contato sulle rate andate a giornale. Stessa
                // ragione del suggerimento: lo legge il modale dell'emissione.
                'esito_emissione' => fn () => $request->session()->get('esito_emissione'),
                // Coda 945 (decisione 991): l'esito dell'invio degli inviti, indirizzo per indirizzo; lo leggerà il cassetto dell'elenco nella grafica nuova
                // (decisione 992). Oggi l'elenco mostra la frase del `message`.
                'inviti_esito' => fn () => $request->session()->get('inviti_esito'),
                // Decisione 1125: l'esercizio da aprire (l'etichetta, il dal e l'al) del rifiuto «apri il 2027», fuori dagli errori del modulo, dove la frase
                // è una riga sola (scettico della tappa 2, B7). Lo leggerà il pulsante «Apri il 2027» della tappa 3.
                'esercizio_da_aprire' => fn () => $request->session()->get('esercizio_da_aprire'),
                // Coda 956 (decisioni 1281, 1287, 1288): la finestra «Da quando valgono?» che un cambio di millesimi, di tabelle o di percentuali di una voce
                // chiede con un esercizio non in corso; la pagina la mostra e rimanda la stessa richiesta con la scelta (`dal`).
                'da_quando' => fn () => $request->session()->get('da_quando'),
                // Il ritorno dopo «Apri il 2027» (1.13.0-beta.2, tappa 3): i nomi dell'esercizio aperto e di quello terminato, accanto alla frase del `message`.
                'esercizio_aperto' => fn () => $request->session()->get('esercizio_aperto'),
            ],

            // La strada della chiusura (1.13.0-beta.3, tappa 5) sopra le schede del rendiconto: solo nelle pagine del rendiconto e solo per l'esercizio che la strada
            // segue; altrove null. Una sola lettura qui invece di una per ogni controller delle schede.
            'strada_chiusura' => fn () => \App\Services\Gestionale\Esercizi\StradaDellaChiusura::perLaPaginaDelRendiconto($request),

            // «Torna all'apertura del 2027» nell'intestazione delle pagine dove portano i collegamenti del passo 1 del wizard (decisione 1229 (1)).
            'torna_all_apertura' => fn () => \App\Services\Gestionale\Esercizi\TornaAllApertura::per($request),

            'csrf_token' => fn () => $request->user() 
                ? csrf_token() 
                : null,

            'back_url' => fn () => $request->method() === 'GET'
                ? url()->previous()
                : null,

            // Il numero dei compiti dello studio, solo a chi ha il pannello: lo legge solo la dashboard del pannello, e a un condòmino non serve (decide il
            // pannello, non il ruolo: la regola di `RegoleAllegati::haPannello`).
            'inbox_count' => $request->user() && RegoleAllegati::haPannello($request->user()) ? Cache::remember('inbox_count_' . $request->user()->id, now()->addMinutes(10), function () use ($request) {

                // --- IL FIX FONDAMENTALE ---
                // Se la colonna 'meta' non esiste, non eseguire la query.
                // Così anche la tabella delle risposte, che la regola dei compiti aperti legge: prima della migrazione, niente numero.
                if (!Schema::hasColumn('eventi', 'meta') || !Schema::hasTable('risposte_promemoria')) {
                    return 0;
                }

                // I compiti aperti con il giorno arrivato (oggi compreso, nel giorno dell'amministratore), i bonifici segnalati e le segnalazioni che questo
                // utente può aprire: la regola dell'Action inbox, scritta in un posto (`FasceDeiCompiti`, `CompitoDellaSegnalazione::chiVede`).
                return InboxService::numeroPerIlMenu(\App\Services\Gestionale\Inbox\CompitoDellaSegnalazione::chiVede($request->user()), \App\Services\Gestionale\Inbox\CompitoDaModerare::chiVede($request->user()));
            }) : 0,

            'allegati_in_attesa' => fn () => Schema::hasTable('documenti')
                ? RegoleAllegati::conteggioInAttesa($request->user())
                : 0,

            // Come gli allegati, per la voce «Commenti»: quelli che aspettano e che chi guarda può approvare.
            'commenti_in_attesa' => fn () => $request->user() && RegoleAllegati::haPannello($request->user()) && Schema::hasTable('commenti')
                ? app(CommentiPaginaService::class)->numeroInAttesa($request->user())
                : 0,

            // Stato degli aggiornamenti: solo con l'accesso, come la versione (Coda 342).
            'system_update' => function () use ($request) {
                if (! $request->user()) {
                    return null;
                }

                $updateService = app(UpdateService::class);

                return [
                    // Senza aggiornamento automatico (nel contenitore) il solo controllo della versione nuova.
                    'available' => $updateService->isAutoUpdateEnabled()
                        ? $updateService->hasUpdateAvailable()
                        : $updateService->versioneNuova() !== null,
                    'new_version' => $updateService->getRemoteVersion(),
                    'current_version' => config('app.version'),
                ];
            },

        ];
    }

    private static function nomeStudio(): ?string
    {
        try {
            $studio = trim((string) app(PrintSettings::class)->studio_nome);
        } catch (\Throwable) {
            return null;
        }

        return $studio !== '' ? $studio : null;
    }

}