<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Providers;

use Illuminate\Support\Facades\Validator;

use App\Models\Segnalazione;
use App\Policies\PermissionPolicy;
use App\Policies\RolePolicy;
use App\Policies\SegnalazionePolicy;
use App\Settings\GeneralSettings;
use App\Support\IndirizzoDeiLimiti;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // `scoped` e non `singleton`: CreditoService memoizza il credito di Rata 0 per la durata
        // della richiesta (lo stesso numero viene chiesto una volta per evento in una lista).
        // Un singleton lo terrebbe anche fra richieste diverse sotto un runtime persistente, e
        // il condòmino tornerebbe a vedere un valore fermo — il difetto che quel calcolo evita.
        $this->app->scoped(\App\Services\Gestionale\CreditoService::class);
        // La carta delle stampe legge il logo una volta per richiesta (o per lavoro della coda), non una volta per PDF.
        $this->app->scoped(\App\Services\PDF\CartaDiStampa::class);
        // Il ricalcolo in prova dei piani dell'apertura si ricorda per la durata della richiesta: una volta per piano, non una per ogni lettura.
        $this->app->scoped(\App\Services\Gestionale\Esercizi\PianiDelNuovoPeriodo::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->suppressReadonlyTouchWarning();

        // Il compito «da moderare» dell'Action inbox segue i modelli, da qualunque pagina cambino (decisioni 445 e 449).
        \App\Services\Gestionale\Inbox\ModerazioneNellInbox::registra();

        // Una scheda eliminata porta via i suoi collegamenti alle delibere, nello stesso gesto (1.12.0-beta.13): la delibera non resta «usata» da niente.
        \App\Services\Assemblee\CollegamentiDelleDelibere::registraLeEliminazioni();

        // ====================================================================
        // LA LUNGHEZZA MINIMA DELLE PASSWORD (Coda 262, decisione 127.1)
        // ====================================================================
        // Dieci caratteri per ogni password nuova o cambiata: registrazione, invito, primo accesso,
        // «password dimenticata», cambio dal profilo e l'amministratore dell'installazione (wizard e
        // `kondomanager:installa`), che usano tutti `Password::defaults()`. Nessun controllo presso un
        // servizio esterno: il programma non chiama nessuno per validare una password. Le password
        // già salvate restano buone: la regola si applica quando se ne sceglie una.
        Password::defaults(fn () => Password::min(10));

        // ====================================================================
        // I LIMITI DI ROTTA, CON NOME (Code 259 e 202)
        // ====================================================================
        // `throttle:6,1` senza nome conta con una chiave sola per indirizzo (per un ospite) o per
        // utente (per chi è collegato), qualunque sia la rotta: le richieste di «password dimenticata»
        // consumavano il limite di chi apriva un invito dallo stesso indirizzo. `modulo` ha lo stesso
        // limite, sei al minuto, ma con la rotta nella chiave.
        //
        // `accesso` e `due-fattori` sono tetti alti sul login e sulla sfida 2FA: i limiti veri stanno
        // in `LoginRequest` e in `TwoFactorAuthChallengeController`, che rispondono con un errore sul
        // modulo; il tetto di rotta risponde 429, senza pagina, solo a chi insiste oltre quei limiti.
        //
        // L'indirizzo è quello dei limiti (`IndirizzoDeiLimiti`): un IPv6 conta per la sua rete /64, che chi
        // ce l'ha riempie come vuole, e i tetti valgono per la rete.
        RateLimiter::for('modulo', fn (Request $request) => Limit::perMinute(6)->by(
            'modulo|'.$request->route()?->uri().'|'.($request->user()?->getAuthIdentifier() ?? IndirizzoDeiLimiti::di($request->ip()))
        ));
        // Le prove della password attuale di chi è collegato (Coda 261): la conferma della password, il
        // cambio della password, il profilo (cambio dell'email ed eliminazione dell'account) e l'avvio
        // del ripristino. Un conto solo per utente, qualunque sia la rotta: sei prove al minuto e trenta
        // all'ora in tutto, ognuno dei due limiti con il suo contatore. Le rotte per gli ospiti restano su
        // `modulo`.
        //
        // ⚠️ L'ora prima del minuto. Il framework controlla i limiti in quest'ordine e risponde con l'attesa
        // (`Retry-After`) del primo che trova esaurito: è quella che dicono la pagina del 429 e la finestra dei
        // backup. Quando finiscono insieme si dice l'attesa dell'ora, che è quella vera tranne nell'ultimo minuto
        // della finestra dell'ora: lì il minuto finisce dopo l'ora, e `Retry-After` è più corto dell'attesa vera di
        // meno di un minuto; le due frasi, che arrotondano i minuti per eccesso, dicono «fra un minuto» e restano
        // vere. Quando è finito solo il minuto, l'ora ha ancora posto (una richiesta fermata non conta) e l'attesa
        // del minuto è quella vera.
        RateLimiter::for('password-attuale', function (Request $request) {
            $chi = $request->user()?->getAuthIdentifier() ?? IndirizzoDeiLimiti::di($request->ip());

            return [
                Limit::perHour(30)->by('password-attuale|ora|'.$chi),
                Limit::perMinute(6)->by('password-attuale|minuto|'.$chi),
            ];
        });
        RateLimiter::for('accesso', fn (Request $request) => Limit::perMinute(60)->by('accesso|'.IndirizzoDeiLimiti::di($request->ip())));
        RateLimiter::for('due-fattori', fn (Request $request) => Limit::perMinute(30)->by('due-fattori|'.IndirizzoDeiLimiti::di($request->ip())));

        // ====================================================================
        // IL LIMITE VERO DI CARICAMENTO NEL MESSAGGIO D'ERRORE
        // ====================================================================
        // La regola `uploaded` scatta quando è PHP ad aver scartato il file, prima che Laravel lo
        // veda: il messaggio non poteva sapere quale fosse il limite, e diceva soltanto che il
        // caricamento «è fallito». Segnalato dal forum il 18/08/2026 da chi provava con un file da
        // 4.376 KB su un server che ne accetta 2 MB. `:limite` lo riempie qui, letto dal server e
        // non scritto a mano da nessuna parte.
        // ⚠️ `etichettaServer()` e non `etichetta()`: quando questa regola scatta è **PHP** ad aver
        // scartato il file, e il nostro tetto di 20 MB non è mai entrato in gioco. Dichiararlo qui
        // portava il limite dei documenti su schermate che ne hanno altri — l'importatore ne annuncia
        // 25 — cioè sostituiva una bugia generica con una bugia informata (revisione della .58).
        //
        // La regola `uploaded` copre però **cinque** codici d'errore di PHP, non solo la dimensione:
        // se il disco è pieno o `upload_tmp_dir` è sparita, dire «il file è troppo grande» manda
        // l'utente a rimpicciolire un file che va benissimo. Il codice vero si legge dal file stesso.
        Validator::replacer('uploaded', function ($messaggio, $attributo, $regola, $parametri, $validatore) {
            $file = data_get($validatore?->getData() ?? [], $attributo);
            $codice = $file instanceof \Illuminate\Http\UploadedFile ? $file->getError() : UPLOAD_ERR_INI_SIZE;

            if (! in_array($codice, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return __('validation.caricamento_interrotto');
            }

            return str_replace(':limite', \App\Support\LimiteCaricamento::etichettaServer(), $messaggio);
        });

        // La regola `uploaded` scatta quando è **PHP** a scartare il file. Quando invece scatta la
        // **nostra** `max:`, Laravel usa il testo predefinito di `validation.max.file`, che parla in
        // kilobyte: «il file non può essere più grande di 20480 kilobytes». È il numero giusto detto
        // nel modo in cui un limite non si dice a una persona — e la schermata accanto, nello stesso
        // momento, lo scrive in megabyte.
        //
        // Sta qui e non in nove `messages()` per la ragione di sempre: una porta nuova nasce già
        // corretta, senza che chi la scrive debba ricordarsene.
        Validator::replacer('max', function ($messaggio, $attributo, $regola, $parametri, $validatore) {
            $valore = data_get($validatore?->getData() ?? [], $attributo);
            $kilobyte = (int) ($parametri[0] ?? 0);

            // ⚠️ Un `replacer` **sostituisce** la sostituzione predefinita di Laravel, non la
            // affianca: restituire il messaggio intatto lascerebbe `:max` scritto in pagina su ogni
            // stringa e ogni numero del programma. Il ramo non-file deve rifare il lavoro che
            // Laravel avrebbe fatto. (Rotto e corretto durante la revisione della .60: il primo
            // giro produceva «nome non può essere più lungo di :max caratteri».)
            if (! $valore instanceof \Illuminate\Http\UploadedFile) {
                return str_replace(':max', (string) ($parametri[0] ?? ''), $messaggio);
            }

            return str_replace(
                [':max kilobytes', ':max kilobyte', ':max'],
                \App\Support\LimiteCaricamento::daKilobyte($kilobyte),
                $messaggio
            );
        });

        // ====================================================================
        // ROTTE INSTALLER
        // ====================================================================
        // Registrate qui e non in bootstrap/app.php: loadRoutesFrom() gira a
        // boot() compiuto, quando ogni provider ha finito register(). È lo
        // schema che usava anche il vendor eii/installer.
        //
        // ⚠️ Fino al 26/08/2026 la ragione dichiarata era un'altra: la macro
        // Route::livewire(), che esiste solo dopo il register() di Livewire e
        // che il closure 'then' di withRouting avrebbe incontrato troppo presto
        // durante `artisan package:discover`. Quella macro non si usa più (il
        // perché sta in routes/installer.php), quindi quella ragione è decaduta:
        // se un giorno queste rotte tornassero in bootstrap/app.php, non sarebbe
        // la macro a impedirlo.
        $this->loadRoutesFrom(base_path('routes/installer.php'));

        // ====================================================================
        // FIX HTTPS (Mixed Content per Reverse Proxy come Altervista/Cloudflare)
        // ====================================================================

        // Se nel .env l'APP_URL inizia con https://, forziamo gli asset in HTTPS.
        // Condizionato allo schema reale della richiesta: forzare SEMPRE, anche
        // quando la richiesta corrente risulta genuinamente http, genera un
        // mismatch tra lo schema della pagina e quello degli endpoint Livewire/
        // asset generati — il browser blocca queste richieste come cross-origin
        // (schema diverso = origin diversa). Osservato realmente su Altervista:
        // pagina servita in http, endpoint Livewire forzato in https, richieste
        // bloccate con errore CORS pur rispondendo 200.
        //
        // NON basta request()->isSecure(): su hosting dietro reverse proxy che
        // termina TLS (Altervista, Cloudflare) rileva lo schema tramite proxy
        // fidato solo se il middleware TrustProxies ha già processato QUESTA
        // richiesta — ma TrustProxies gira nella pipeline dei middleware, DOPO
        // che tutti i Service Provider (questo incluso) hanno già completato
        // boot() (vedi Illuminate\Foundation\Http\Kernel::sendRequestThroughRouter:
        // bootstrap() prima, Pipeline::through($middleware) dopo). Quindi qui
        // isSecure() non può MAI riflettere un proxy fidato, indipendentemente
        // da TRUSTED_PROXIES. Leggiamo perciò l'header diretto, bypassando il
        // meccanismo di trust: accettabile perché il rischio di spoofing è solo
        // estetico (schema sbagliato negli URL generati), non viene usato per
        // decisioni di autenticazione o IP. Verificato su hosting reale
        // (Altervista): nessun header X-Forwarded-Proto/Ssl viene mai visto da
        // TrustProxies in questo punto, qualunque sia TRUSTED_PROXIES.
        $isForwardedHttps = request()->header('X-Forwarded-Proto') === 'https'
            || request()->header('X-Forwarded-Ssl') === 'on';

        // In console (job in coda, comandi artisan) non c'è una request da cui
        // rilevare lo schema reale, quindi si forza comunque in base a APP_URL.
        if (config('app.url') && str_contains(config('app.url'), 'https://')) {
            if ($this->app->runningInConsole() || request()->isSecure() || $isForwardedHttps) {
                URL::forceScheme('https');
            }
        }

        // ====================================================================
        // GESTIONE PROXY (Spostata in bootstrap/app.php per standard Laravel 11)
        // ====================================================================

        // Gli ascoltatori di `Login` — l'ultimo accesso (`App\Listeners\AggiornaUltimoAccesso`) e l'avviso dell'accesso da un
        // dispositivo nuovo (`App\Listeners\AvvisaDispositivoNuovo`, Coda 385) — non si iscrivono qui: li trova la scoperta
        // degli ascoltatori di Laravel in `app/Listeners`, e una seconda iscrizione li fa girare due volte (due scritture e
        // due avvisi per un accesso). `UltimoAccessoUnaVoltaTest` e `AvvisoDispositivoNuovoTest` lo contano. Un solo
        // ascoltatore copre le tre porte (modulo, doppia autenticazione, «ricordami»): passano tutte da `SessionGuard`.

        // Sincronizza la versione dopo ogni migrazione
        Event::listen(MigrationsEnded::class, function () {
            try {
                $settings = app(GeneralSettings::class);
                $settings->version = config('app.version');

                // ====================================================================
                // LINGUA / NOME APP SCELTI IN INSTALLAZIONE (FixedEnvironmentSettings)
                // ====================================================================
                // APP_LOCALE/APP_NAME nel .env non bastano: i valori realmente usati a
                // runtime vengono letti da GeneralSettings (language, app_name) tramite
                // SetLocaleMiddleware/SetAppNameMiddleware, che sovrascrivono la config
                // in memoria su ogni richiesta. Le settings-migration inseriscono sempre
                // un default fisso ('it', config('app.name')). Qui applichiamo la scelta
                // reale dell'utente, salvata nel progress file PRIMA di migrate:fresh
                // (quindi disponibile appena la tabella settings esiste), e puliamo
                // subito i marker per non ri-applicarli su migrazioni future non collegate
                // all'installer (es. update dell'app), il che resetterebbe silenziosamente
                // una lingua o un nome cambiati nel frattempo dall'amministratore tramite
                // Impostazioni generali.
                $progressFile = config('installer.options.progress_file');
                if (File::exists($progressFile)) {
                    $progress = json_decode(File::get($progressFile), true) ?? [];
                    $dirty = false;

                    if (! empty($progress['pending_locale'])) {
                        $settings->language = $progress['pending_locale'];
                        unset($progress['pending_locale']);
                        $dirty = true;
                    }

                    if (! empty($progress['pending_app_name'])) {
                        $settings->app_name = $progress['pending_app_name'];
                        unset($progress['pending_app_name']);
                        $dirty = true;
                    }

                    if ($dirty) {
                        File::put($progressFile, json_encode($progress, JSON_PRETTY_PRINT));
                    }
                }

                $settings->save();
            } catch (\Exception $e) {
                // Ignora se settings non è ancora configurato
                // (prima installazione in corso)
            }
        });

        // ====================================================================
        // NOME APP NEI JOB IN CODA
        // ====================================================================
        // SetAppNameMiddleware copre solo le richieste web: i job in coda (es.
        // notifiche email inviate tramite ShouldQueue) girano in un processo
        // worker separato, senza middleware HTTP. Qui applichiamo lo stesso
        // override di config('app.name') prima che ogni job venga eseguito,
        // così oggetto/corpo delle email (config('app.name') nelle notification
        // e nei template mail di Laravel) riflettono il nome personalizzato.
        Queue::before(function (JobProcessing $event) {
            try {
                $settings = app(GeneralSettings::class);
                if (! empty($settings->app_name)) {
                    config(['app.name' => $settings->app_name]);
                }
            } catch (\Throwable $e) {
                // Se il DB non risponde, resta il valore da .env
            }
        });

        JsonResource::withoutWrapping();
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(Segnalazione::class, SegnalazionePolicy::class);
    }

    /**
     * Alcuni hosting condivisi molto restrittivi (es. Altervista) negano la
     * modifica del mtime (utime) sui file già esistenti. Laravel chiama
     * touch() internamente come pura ottimizzazione della cache delle view
     * compilate (Blade/Livewire) — evita di ricalcolare l'hash del sorgente
     * ad ogni richiesta quando il file compilato è già valido. Se touch()
     * fallisce, PHP solleva un warning che il gestore errori di Laravel
     * converte in eccezione fatale, anche se la cache compilata resta
     * perfettamente valida e utilizzabile. Sopprimiamo SOLO questo avviso
     * specifico, lasciando invariata la gestione di tutti gli altri
     * errori/warning da parte di Laravel.
     */
    private function suppressReadonlyTouchWarning(): void
    {
        $previousHandler = set_error_handler(function (int $errno, string $errstr, string $errfile = '', int $errline = 0) use (&$previousHandler) {
            if ($errno === E_WARNING && str_contains($errstr, 'touch(): Utime failed')) {
                return true;
            }

            return $previousHandler
                ? $previousHandler($errno, $errstr, $errfile, $errline)
                : false;
        });
    }
}
