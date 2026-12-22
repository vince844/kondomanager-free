<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guardia sulle rotte protette dal **solo login** — giro di sicurezza della 1.11.0-beta.39,
 * decisa da Vincenzo il 30/09/2026 (regola in `docs/flusso_di_lavoro_rilascio.md`, «La lente
 * «sicurezza» è fissa»).
 *
 * `/logs`, `/impostazioni/mail` e `/impostazioni/cron` avevano solo `auth` dalla 1.9.0, e i
 * controller nessun controllo: qualunque condòmino col login si faceva consegnare la password SMTP.
 * Nessuno se n'era accorto per tre release, perché niente obbligava a guardare. Questo test obbliga:
 * ogni rotta con `auth` e **senza** un middleware di ruolo o permesso (`role`, `permission`,
 * `role_or_permission`) deve stare nell'elenco qui sotto, con una categoria e un motivo.
 *
 * - `CONTROLLO`: l'autorizzazione sta nel metodo del controller. Il test lo **verifica** leggendo il
 *   sorgente del metodo, commenti esclusi: deve contenere `Gate::authorize`, `Gate::allowIf`/`denyIf`
 *   o `->authorize(`. Non contano `hasPermissionTo`, `hasRole` e `->can(` (possono servire a
 *   scegliere cosa mostrare, come in `segnalazioni.stats`), né `abort_if`/`abort_unless`/`abort(403`
 *   (un 404 su un file, un 403 per un caso solo), né l'`authorize()` della FormRequest (può essere
 *   condizionale e servire più rotte). Togliere il controllo, anche solo commentandolo, fa fallire
 *   il test.
 * - `ACCOUNT`: la rotta agisce solo sull'utente collegato (profilo, password, due fattori,
 *   preferenze, verifica dell'email): non c'è nessun record altrui da proteggere.
 * - `DA_VERIFICARE`: debito noto, da chiudere nel giro completo sulle rotte (roadmap).
 *
 * **Cosa resta scoperto**: il test prova che un controllo **c'è**, non che sia **giusto**. Un
 * `Gate::authorize('view', $x)` su una policy che risponde sì a tutti passa lo stesso: è il caso
 * della PR #48. Quella domanda resta alla lente «sicurezza» della Fase 1-bis. Non guarda nemmeno le
 * rotte già protette da un middleware di ruolo o permesso, né quelle senza `auth`.
 */

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

const ROTTA_CONTROLLO = 'controllo';
const ROTTA_ACCOUNT = 'account';
const ROTTA_DA_VERIFICARE = 'da verificare';

/**
 * Chiave = nome della rotta, oppure «METODI uri» per le poche senza nome.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function elencoRotteSoloLogin(): array
{
    $account = [ROTTA_ACCOUNT, 'agisce solo sull\'utente collegato'];
    $policy = [ROTTA_CONTROLLO, 'policy o Gate nel controller'];
    $gestione = [ROTTA_CONTROLLO, 'gestione dell\'installazione: Gate sul permesso nel controller'];

    return [
        // --- account personale ------------------------------------------------------------
        'appearance'                           => $account,
        // Il redirect risponde a tutti i metodi del router: da Laravel 13.38 fra questi c'è anche QUERY.
        'GET|POST|PUT|PATCH|DELETE|OPTIONS|QUERY settings' => [ROTTA_ACCOUNT, 'redirect a settings/profile'],
        'password.confirm'                     => $account,
        'password.confirm.store'               => $account,
        'password.confirm.stato'               => [ROTTA_ACCOUNT, 'dice solo se la propria sessione ha la password ridigitata da poco'],
        'logout'                               => $account,
        'password.edit'                        => $account,
        'password.update'                      => $account,
        'profile.edit'                         => $account,
        'profile.update'                       => $account,
        'profile.destroy'                      => $account,
        'two-factor.show'                      => $account,
        'two-factor.enable'                    => $account,
        'two-factor.confirm'                   => $account,
        'two-factor.disable'                   => $account,
        'two-factor.regenerate-recovery-codes' => $account,
        'user.settings.notifications.index'    => $account,
        'user.settings.notifications.update'   => $account,
        // Il profilo del portale (1.13.0-beta.5, tappa 11): le tre pagine parlano solo dell'account che chiede, senza id nell'indirizzo; gli avvisi
        // scrivono le preferenze di chi è collegato; le due richieste allo studio sono le sue, e «Annulla» trova solo la propria in attesa (404).
        'user.profilo'                         => $account,
        'user.profilo.accesso'                 => $account,
        'user.profilo.avvisi'                  => $account,
        'user.profilo.avvisi.update'           => $account,
        'user.profilo.eliminazione.store'      => [ROTTA_ACCOUNT, 'la richiesta di eliminare il proprio account, con la propria password'],
        'user.profilo.eliminazione.destroy'    => [ROTTA_ACCOUNT, 'annulla solo la propria richiesta in attesa'],
        'user.profilo.correzione.store'        => [ROTTA_ACCOUNT, 'la richiesta di correggere i propri dati, con un palazzo fra i propri'],
        'user.profilo.correzione.destroy'      => [ROTTA_ACCOUNT, 'annulla solo la propria richiesta aperta'],
        // «La mia posizione» del portale (1.13.0-beta.5, tappa 13): solo le cifre di chi è collegato, nei suoi palazzi (il telaio dà 404 per un altro); la
        // ricevuta e l'estratto conto solo a suo nome, con le cifre del palazzo accese, altrimenti 404 (`PortalePosizioneTest`).
        'user.posizione'                       => [ROTTA_ACCOUNT, 'le cifre della persona collegata, nei suoi palazzi'],
        'user.ricevute.show'                   => [ROTTA_ACCOUNT, 'la copia della ricevuta già emessa a nome della persona collegata, in un suo palazzo; altrimenti 404'],
        'user.estratto-conto'                  => [ROTTA_ACCOUNT, 'l\'estratto conto della persona collegata, in un suo palazzo con le cifre accese; altrimenti 404'],
        // La cifra unica (1.13.0-beta.6, Coda 1054): un bonifico per più rate, con la policy `reportPayment` su ogni promemoria, nel controller; e l'avviso
        // di compensazione (Coda 1147), come la ricevuta (`Beta6_113CifraUnicaSegnalazioneTest`, `Beta6_113CifraUnicaCompensazioneTest`).
        'user.posizione.bonifico'              => [ROTTA_ACCOUNT, 'la segnalazione del bonifico di più rate: ogni promemoria della persona collegata (policy reportPayment), in un suo palazzo con le cifre accese; altrimenti 403 o 404'],
        'user.avvisi-compensazione.show'       => [ROTTA_ACCOUNT, 'la copia dell\'avviso di compensazione già emesso a nome della persona collegata, in un suo palazzo con le cifre accese; altrimenti 404'],
        // Le assemblee del portale (1.13.0-beta.5, tappa 15, decisioni 1539 e 1541): solo quelle dei palazzi della persona collegata, mostrate ai convocati
        // dallo studio; la delega solo a chi è convocato, finché si può; i file solo a chi li riguarda, altrimenti 404 (`PortaleAssembleeTest`).
        'user.assemblee.index'                 => [ROTTA_ACCOUNT, 'le assemblee dei palazzi della persona collegata, mostrate ai convocati'],
        'user.assemblee.show'                  => [ROTTA_ACCOUNT, 'un\'assemblea di un suo palazzo, mostrata ai convocati; altrimenti 404'],
        'user.assemblee.delegabili'            => [ROTTA_ACCOUNT, 'la ricerca fra i convocati della stessa assemblea, solo per chi è convocato e finché le deleghe sono aperte'],
        'user.assemblee.delega.store'          => [ROTTA_ACCOUNT, 'la delega della persona collegata, convocata, con le deleghe dal portale accese e finché si può'],
        'user.assemblee.delega.destroy'        => [ROTTA_ACCOUNT, 'revoca solo la propria delega, finché si può'],
        'user.assemblee.avviso'                => [ROTTA_ACCOUNT, 'la copia della propria convocazione; altrimenti 404'],
        'user.assemblee.delega.file'           => [ROTTA_ACCOUNT, 'il PDF della delega firmata con l\'accesso, solo al delegante e al delegato; altrimenti 404'],
        'user.assemblee.delega.modulo'         => [ROTTA_ACCOUNT, 'il modulo da firmare a mano, solo a chi è convocato e finché si può; altrimenti 404'],
        'user.assemblee.verbale'               => [ROTTA_ACCOUNT, 'il verbale pubblicato nel portale, solo a chi era convocato per tutti i punti; altrimenti 404'],
        'verification.notice'                  => $account,
        'verification.send'                    => $account,
        'verification.verify'                  => [ROTTA_ACCOUNT, 'link firmato di verifica della propria email'],
        // «Avvisa lo studio» dalla pagina d'errore (1.12.0-beta.14, decisione 698 (4)): chi è collegato, senza un permesso; nel controller la firma che lega il
        // codice a chi ha visto la pagina, un avviso per codice, la demo che non ne manda (`AvvisoDellErroreTest`); cinque all'ora sulla rotta.
        'errori.avviso'                        => [ROTTA_CONTROLLO, 'la firma della pagina d\'errore lega il codice a chi l\'ha vista; un avviso per codice; la demo no'],

        // --- debito noto: giro completo sulle rotte ------------------------------------------
        'user.anagrafiche.create' => [ROTTA_DA_VERIFICARE, 'primo accesso di chi non ha un\'anagrafica (CheckHasAnagrafica)'],
        // Dalla tappa 11 della 1.13.0-beta.5 `CreateUserAnagraficaRequest::authorize()` rifiuta chi ha un'anagrafica già collegata a un condominio; chi
        // non è ancora collegato corregge la sua (decisione 987), e i condomini dell'invito si collegano solo alla creazione.
        'user.anagrafiche.store'  => [ROTTA_DA_VERIFICARE, 'CreateUserAnagraficaRequest::authorize(): rifiuta solo chi è già collegato a un condominio; aggiorna la propria'],
        // La Casa della tappa 11 manda i palazzi della persona e il suo palazzo scelto; i riquadri delle segnalazioni, della bacheca, dei documenti e
        // dell'agenda sono `null` finché la tappa 12 non li riempie (con i VIEW_*).
        'user.dashboard'          => [ROTTA_DA_VERIFICARE, 'la Casa: i palazzi della persona; i riquadri arrivano con la tappa 12, che guarda i VIEW_*'],
        'segnalazioni.stats'      => [ROTTA_DA_VERIFICARE, 'hasRole/hasPermissionTo scelgono la query, non autorizzano: niente VIEW_SEGNALAZIONI (i conteggi seguono la regola dell\'elenco; senza anagrafica non va più in errore)'],

        // --- impostazioni, utenti, ruoli, inviti: gestione dell'installazione ------------------
        'impostazioni'                         => $gestione,
        'impostazioni.generali'                => $gestione,
        'impostazioni.generali.store'          => $gestione,
        // «Cancella le aperture registrate» (Coda 594): lo stesso Gate delle impostazioni generali.
        'impostazioni.generali.aperture.destroy' => $gestione,
        // Il logo online (decisione 1341): lo stesso Gate delle impostazioni generali, nella richiesta e nel controller.
        'impostazioni.generali.logo-online'    => $gestione,
        'impostazioni.installazione'           => $gestione,
        // Il registro delle modifiche dello studio (1.12.0-beta.13): «Vede il registro delle modifiche» nel controller, mai i ruoli del portale
        // (`AccessoAlRegistro`, provato da `RegistroModifichePermessiTest`).
        'impostazioni.registro-modifiche'        => [ROTTA_CONTROLLO, 'permesso «Vede il registro delle modifiche» nel controller, mai i ruoli del portale'],
        'impostazioni.registro-modifiche.stampa' => [ROTTA_CONTROLLO, 'permesso «Vede il registro delle modifiche» nel controller, mai i ruoli del portale'],
        'impostazioni.registro-modifiche.stampa.conto' => [ROTTA_CONTROLLO, 'il conto delle righe della stampa: lo stesso permesso della stampa, nel controller'],
        'impostazioni.stampe'                  => $gestione,
        'impostazioni.stampe.store'            => $gestione,
        'impostazioni.backups'                 => $gestione,
        'impostazioni.backups.store'           => $gestione,
        'impostazioni.backups.settings'        => $gestione,
        'impostazioni.backups.password'        => $gestione,
        'impostazioni.backups.step'            => $gestione,
        'impostazioni.backups.download'        => $gestione,
        // La descrizione di un backup cambiata dall'elenco (1.12.0-beta.16): lo stesso Gate delle altre rotte dei backup.
        'impostazioni.backups.update'          => $gestione,
        'impostazioni.backups.destroy'         => $gestione,
        'impostazioni.backups.restore.inspect' => $gestione,
        'impostazioni.backups.restore.start'   => $gestione,
        'GET permessi'                         => $gestione,
        'users.permissions.destroy'            => $gestione,
        'ruoli.index'                          => $gestione,
        'ruoli.create'                         => $gestione,
        'ruoli.store'                          => $gestione,
        'ruoli.edit'                           => $gestione,
        'ruoli.update'                         => $gestione,
        'ruoli.destroy'                        => $gestione,
        'ruoli.permissions.destroy'            => $gestione,
        'utenti.index'                         => $gestione,
        'utenti.create'                        => $gestione,
        'utenti.store'                         => $gestione,
        'utenti.edit'                          => $gestione,
        'utenti.update'                        => $gestione,
        'utenti.destroy'                       => $gestione,
        'utenti.reinvite'                      => $gestione,
        'utenti.suspend'                       => $gestione,
        'utenti.unsuspend'                     => $gestione,
        'utenti.toggle-verification'           => $gestione,
        // Le azioni in blocco dell'elenco (decisione 952): il controllo dell'elenco («Visualizza utenti») nel controller, poi la policy della card
        // per ognuno (`ApplicaInBlocco::aOgnuno`), provate da `UtentiInBloccoTest`.
        'utenti.sospendi-in-blocco'            => $gestione,
        'utenti.riattiva-in-blocco'            => $gestione,
        'utenti.accesso-in-blocco'             => $gestione,
        'utenti.esporta-in-blocco'             => $gestione,
        'inviti.index'                         => $gestione,
        'inviti.create'                        => $gestione,
        'inviti.store'                         => $gestione,
        'inviti.destroy'                       => $gestione,
        // Le azioni in blocco dell'elenco e «Rinnova» della card (decisione 994): «Crea utenti» nel controller, poi la policy della card
        // per ognuno (`ApplicaInBlocco::aOgnuno`, `InvitoPolicy`), provate da `InvitiInBloccoTest`.
        'inviti.elimina-in-blocco'             => $gestione,
        'inviti.rinnova-in-blocco'             => $gestione,
        'inviti.rinnova'                       => $gestione,

        // --- portale del condòmino --------------------------------------------------------
        // Gli allegati: la regola della scheda in `RegoleAllegati`, chiamata dal controller.
        'user.allegati.apri'               => $policy,
        'user.allegati.scarica'            => $policy,
        'user.allegati.update'             => $policy,
        'user.allegati.destroy'            => $policy,
        'user.categorie-documenti.index'   => $policy,
        'user.categorie-documenti.show'    => $policy,
        'user.commenti.update'             => $policy,
        'user.commenti.destroy'            => $policy,
        'user.comunicazioni.index'         => $policy,
        'user.comunicazioni.create'        => $policy,
        'user.comunicazioni.store'         => $policy,
        'user.comunicazioni.show'          => $policy,
        'user.comunicazioni.edit'          => $policy,
        'user.comunicazioni.update'        => $policy,
        'user.comunicazioni.destroy'       => $policy,
        'user.comunicazioni.allegati.store' => $policy,
        // I commenti alle comunicazioni (Coda 559): la regola in `RegoleCommenti`, chiamata dal controller con un Gate.
        'user.comunicazioni.commenti.store' => $policy,
        // La presa visione (Coda 594): la policy della scheda, poi un Gate su chi è destinatario e su ciò che la comunicazione chiede.
        'user.comunicazioni.presa-visione' => $policy,
        'user.documenti.create'            => $policy,
        'user.documenti.store'             => $policy,
        'user.documenti.edit'              => $policy,
        'user.documenti.update'            => $policy,
        'user.documenti.destroy'           => $policy,
        'user.documenti.download'          => $policy,
        'user.eventi.index'                => $policy,
        // «Nel mio calendario» dell'agenda del portale (tappa 12 della 1.13.0-beta.5): la stessa policy dell'agenda (`viewAny`), nel controller.
        'user.eventi.calendario'           => $policy,
        'user.eventi.create'               => $policy,
        'user.eventi.store'                => $policy,
        'user.eventi.edit'                 => $policy,
        'user.eventi.update'               => $policy,
        'user.eventi.destroy'              => $policy,
        'user.eventi.report_payment'       => $policy,
        'user.segnalazioni.index'          => $policy,
        'user.segnalazioni.create'         => $policy,
        'user.segnalazioni.store'          => $policy,
        'user.segnalazioni.show'           => $policy,
        'user.segnalazioni.edit'           => $policy,
        'user.segnalazioni.update'         => $policy,
        'user.segnalazioni.destroy'        => $policy,
        'user.segnalazioni.commenti.store' => $policy,
        'user.segnalazioni.allegati.store' => $policy,
    ];
}

function chiaveDellaRotta(Route $route): string
{
    return $route->getName() ?? implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri();
}

/**
 * @return array<string, Route>
 */
function rotteProtetteDalSoloLogin(): array
{
    $router = app('router');
    $protezioni = [RoleOrPermissionMiddleware::class, PermissionMiddleware::class, RoleMiddleware::class];
    $trovate = [];

    foreach ($router->getRoutes() as $route) {
        $middleware = $router->gatherRouteMiddleware($route);

        if (! in_array(Authenticate::class, $middleware, true)) {
            continue;
        }

        foreach ($middleware as $m) {
            foreach ($protezioni as $protezione) {
                if (str_starts_with($m, $protezione)) {
                    continue 3;
                }
            }
        }

        $trovate[chiaveDellaRotta($route)] = $route;
    }

    return $trovate;
}

function sorgenteDelMetodo(ReflectionMethod $metodo): string
{
    $righe = file($metodo->getFileName());

    return implode('', array_slice($righe, $metodo->getStartLine() - 1, $metodo->getEndLine() - $metodo->getStartLine() + 1));
}

/** Il metodo del controller dietro la rotta, o null per una closure. */
function metodoDellaRotta(Route $route): ?ReflectionMethod
{
    $azione = $route->getActionName();

    if ($azione === 'Closure') {
        return null;
    }

    [$classe, $metodo] = str_contains($azione, '@') ? explode('@', $azione, 2) : [$azione, '__invoke'];

    return new ReflectionMethod($classe, $metodo);
}

/** Il sorgente senza commenti: un controllo commentato non è un controllo. */
function senzaCommenti(string $sorgente): string
{
    $pulito = '';

    foreach (token_get_all("<?php\n".$sorgente) as $token) {
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $pulito .= is_array($token) ? $token[1] : $token;
    }

    return $pulito;
}

function contieneUnControllo(ReflectionMethod $metodo): bool
{
    // Contano solo le forme che bloccano, e solo nel metodo del controller. Non l'authorize() della
    // FormRequest: può essere condizionale e servire più rotte (UserCreateSegnalazioneRequest
    // autorizza in modifica, non in creazione). Non abort_if/abort_unless né abort(403): possono
    // essere un 404 su un file mancante, o un 403 dentro un if che copre un caso solo, e nessuno dei
    // due prova che il controllo principale c'è. Un `if (...) abort(403)` si scrive Gate::denyIf.
    //
    // E conta solo come **istruzione di primo livello del metodo, prima di ogni `if`, `return` o
    // chiusura**: un controllo dentro un ramo, dopo un ritorno anticipato o dentro una funzione che
    // forse non gira non protegge il metodo. Le istruzioni che lo precedono (leggere l'utente,
    // caricare un modello) sono ammesse.
    $cheBlocca = '/^(\\\\?([A-Za-z_]+\\\\)*)?Gate::(authorize|allowIf|denyIf)\b|^\$this->authorize\(/';

    foreach (istruzioniDiPrimoLivello(senzaCommenti(sorgenteDelMetodo($metodo))) as $istruzione) {
        if (preg_match($cheBlocca, $istruzione) === 1) {
            return true;
        }
        if (preg_match('/^(if|elseif|else|return|function|fn|switch|match|foreach|for|while|do|try)\b/i', $istruzione) === 1) {
            return false;
        }
    }

    return false;
}

/**
 * Le istruzioni del corpo del metodo al primo livello, nell'ordine, ciascuna come testo senza spazi in testa.
 * Un blocco (`if (…) { … }`, `try { … }`) è un'istruzione sola, che comincia con la sua parola chiave.
 *
 * @return list<string>
 */
function istruzioniDiPrimoLivello(string $sorgente): array
{
    $token = token_get_all("<?php\n".$sorgente);
    $livello = 0;
    $nelCorpo = false;
    $istruzioni = [];
    $corrente = '';

    foreach ($token as $t) {
        $testo = is_array($t) ? $t[1] : $t;

        if (! $nelCorpo) {
            if ($testo === '{') {
                $nelCorpo = true;
                $livello = 1;
            }
            continue;
        }

        if ($testo === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $livello++;
        } elseif ($testo === '}') {
            $livello--;
            if ($livello === 0) {
                break;
            }
            if ($livello === 1) {
                $corrente .= $testo;
                $istruzioni[] = ltrim($corrente);
                $corrente = '';
                continue;
            }
        }

        if ($livello === 1 && $testo === ';') {
            $istruzioni[] = ltrim($corrente);
            $corrente = '';
            continue;
        }

        $corrente .= $testo;
    }

    return array_values(array_filter($istruzioni, fn ($i) => $i !== ''));
}

test('ogni rotta protetta dal solo login è in elenco, con il suo motivo', function () {
    $nuove = array_diff_key(rotteProtetteDalSoloLogin(), elencoRotteSoloLogin());

    expect(array_keys($nuove))->toBe([], "Rotte con solo `auth` e nessun middleware di ruolo o permesso, non in elenco.\n"
        .'Per ciascuna: aggiungere un middleware (`permission:`, `role_or_permission:`), oppure un controllo nel '
        .'controller e una voce in elencoRotteSoloLogin() con il motivo.');
});

test('l\'elenco non ha voci per rotte che non ci sono più o che hanno ormai un middleware', function () {
    $sparite = array_diff_key(elencoRotteSoloLogin(), rotteProtetteDalSoloLogin());

    expect(array_keys($sparite))->toBe([], 'Voci da togliere da elencoRotteSoloLogin(): la rotta non esiste più o è protetta da un middleware.');
});

/**
 * Le rotte il cui controllo di primo livello viene dopo un ritorno anticipato che è già un rifiuto, con il perché:
 * la guardia le salta, e una voce nuova qui si scrive solo leggendo il metodo.
 */
const CONTROLLO_DOPO_UN_RIFIUTO = [
    // Prima del Gate: nella demo pubblica la rotta risponde 403 a tutti.
    'errori.avviso' => 'il ritorno che precede il controllo è il 403 della demo',
];

test('dove l\'elenco dice «controllo nel controller», il controllo c\'è davvero', function () {
    $rotte = rotteProtetteDalSoloLogin();
    $senza = [];

    foreach (elencoRotteSoloLogin() as $chiave => [$categoria]) {
        if ($categoria !== ROTTA_CONTROLLO || ! isset($rotte[$chiave]) || isset(CONTROLLO_DOPO_UN_RIFIUTO[$chiave])) {
            continue;
        }

        $metodo = metodoDellaRotta($rotte[$chiave]);
        if ($metodo === null || ! contieneUnControllo($metodo)) {
            $senza[] = $chiave;
        }
    }

    expect($senza)->toBe([], 'Rotte in elenco come «controllo nel controller» il cui metodo non contiene nessun controllo di autorizzazione.');
});

test('la guardia stessa: un controllo commentato non conta, uno vero sì', function () {
    $commentato = new class
    {
        public function azione(): void
        {
            // Gate::authorize('update', $x);
            /* abort_unless(false, 403); */
        }
    };
    $vero = new class
    {
        public function azione(): void
        {
            \Illuminate\Support\Facades\Gate::authorize('update', null);
        }
    };
    $soloPerMostrare = new class
    {
        public function azione(): void
        {
            $tutto = auth()->user()?->hasRole('amministratore');
        }
    };

    $soloUn404 = new class
    {
        public function azione(): void
        {
            abort_unless(false, 404);
            if (false) {
                abort(403);
            }
        }
    };
    // La request autorizza solo in modifica: in creazione il controllo deve stare nel controller.
    $soloLaRequest = new class
    {
        public function store(\App\Http\Requests\Segnalazione\UserCreateSegnalazioneRequest $request): void
        {
        }
    };

    // Il controllo dentro un ramo, o dopo un ritorno anticipato, non protegge il metodo; dopo una lettura sì.
    $inUnRamo = new class
    {
        public function azione($x): void
        {
            if ($x) {
                \Illuminate\Support\Facades\Gate::authorize('update', $x);
            }
        }
    };
    $dopoUnRitorno = new class
    {
        public function azione($x)
        {
            if (! $x) {
                return null;
            }
            \Illuminate\Support\Facades\Gate::authorize('update', $x);
        }
    };
    $inUnaChiusura = new class
    {
        public function azione($x): void
        {
            collect([$x])->each(function ($y) {
                \Illuminate\Support\Facades\Gate::authorize('update', $y);
            });
        }
    };
    $dopoUnaLettura = new class
    {
        public function azione($request): void
        {
            $utente = $request->user();
            $this->authorize('update', $utente);
        }

        public function authorize(...$a): void
        {
        }
    };

    expect(contieneUnControllo(new ReflectionMethod($inUnRamo, 'azione')))->toBeFalse()
        ->and(contieneUnControllo(new ReflectionMethod($dopoUnRitorno, 'azione')))->toBeFalse()
        ->and(contieneUnControllo(new ReflectionMethod($inUnaChiusura, 'azione')))->toBeFalse()
        ->and(contieneUnControllo(new ReflectionMethod($dopoUnaLettura, 'azione')))->toBeTrue();

    expect(contieneUnControllo(new ReflectionMethod($commentato, 'azione')))->toBeFalse()
        ->and(contieneUnControllo(new ReflectionMethod($vero, 'azione')))->toBeTrue()
        ->and(contieneUnControllo(new ReflectionMethod($soloPerMostrare, 'azione')))->toBeFalse()
        ->and(contieneUnControllo(new ReflectionMethod($soloUn404, 'azione')))->toBeFalse()
        ->and(contieneUnControllo(new ReflectionMethod($soloLaRequest, 'store')))->toBeFalse();
});
