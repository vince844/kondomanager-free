<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;

/**
 * UpdateService
 *
 * Gestisce l'intero ciclo di vita degli aggiornamenti automatici di KondoManager.
 *
 * FLUSSO PRINCIPALE:
 *   1. checkRemoteVersion()   → interroga il server remoto e popola la cache notifiche
 *   2. hasUpdateAvailable()   → la UI legge la cache per mostrare il badge
 *   3. prepareForUpgrade()    → valida i requisiti, scrive il bridge, attiva l'installer
 *   4. L'installer (public/km-update.php) esegue il deploy e si autodistrugge
 *   5. SystemUpgradeController::finalize() pulisce cache e allinea il DB
 *
 * MODALITÀ OPERATIVE:
 *   - Auto-update  (run_installer = true):  flusso completo abilitato
 *   - Solo avviso  (run_installer = false e kondomanager.controllo_versione_nuova):
 *                                           l'immagine Docker; solo il passo 1 e il 2,
 *                                           niente ponte né installer (si cambia immagine)
 *   - Manuale      (run_installer = false): questo service è disabilitato,
 *                                           l'utente aggiorna via FTP/setup.php
 *
 * @see resources/installer/index.php  Bridge installer (v14.2)
 * @see SystemUpgradeController        Controller post-update
 */
class UpdateService
{
    /**
     * Endpoint remoto che espone latest.json.
     * Struttura attesa:
     *   {
     *     "latest_stable": "1.9.0",
     *     "releases": [
     *       {
     *         "version": "1.9.0",
     *         "url": "...",
     *         "hash": "sha256...",
     *         "requirements": { "php": "8.4.1", "extensions": [...] },   // il blocco di `kondomanager:requisiti`
     *         "exclude": [...]
     *       }
     *     ]
     *   }
     */
    private const UPDATE_URL = 'https://kondomanager.com/packages/latest.json';

    /**
     * Percorso relativo alla root del progetto del file di scambio.
     * Viene scritto da prepareForUpgrade() e letto dall'installer PHP, che lo
     * cerca solo qui. Viene cancellato dall'installer al termine dell'aggiornamento.
     *
     * Contiene il token del ponte, quindi sta sotto storage/: l'.htaccess del
     * setup nega storage/, e con la radice del sito su public/ è fuori dal web.
     * Non in storage/app/public, che public/storage rende pubblica.
     */
    private const BRIDGE_FILE = 'storage/app/update_bridge.json';

    /**
     * Un file con il nome del file di scambio nella radice del progetto non vale:
     * l'installer non lo legge e isUpgradeInProgress() non lo conta.
     * prepareForUpgrade(), isUpgradeInProgress() e la finalizzazione dell'aggiornamento
     * (SystemUpgradeController::run, che gira anche per chi aggiorna a mano) lo tolgono.
     */
    private const ROOT_BRIDGE_FILE = 'update_bridge.json';

    /**
     * Percorso del file installer master, versionato in Git.
     * Non viene mai eseguito direttamente da qui — viene COPIATO nella cartella
     * pubblica da activateInstaller() e da lì eseguito via browser.
     */
    private const MASTER_PATH = 'resources/installer/index.php';

    /**
     * Nome con cui il bridge viene copiato dentro public/.
     *
     * PERCHÉ IN public/ E NON IN ROOT (cambiato nella 1.10):
     * fino alla 1.9 il bridge veniva copiato in base_path('index.php') e il
     * browser mandato su /index.php. Funziona solo dove la cartella pubblica del
     * server coincide con la radice del progetto — gli hosting condivisi, grazie
     * all'.htaccess che l'installer scrive. Su qualsiasi installazione con il
     * document root su public/ (VPS, container, vhost Apache scritto bene, la
     * nostra stessa immagine Docker) quel POST finiva invece sul front controller
     * di Laravel: l'aggiornamento non partiva, e restavano a terra il bridge e il
     * file JSON.
     *
     * Dentro public/ l'indirizzo funziona su ENTRAMBI i mondi: sui vhost perché
     * quella È la cartella servita, sugli hosting condivisi perché la regola di
     * riscrittura che fa funzionare tutto il sito manda /km-update.php su
     * public/km-update.php.
     *
     * Il nome NON può essere index.php: sarebbe il front controller di Laravel,
     * verrebbe sovrascritto dal deploy e poi cancellato dall'autodistruzione.
     */
    private const INSTALLER_FILE = 'km-update.php';

    // -------------------------------------------------------------------------
    // Chiavi cache — persistenti (Cache::forever) finché:
    //   - non viene trovato aggiornamento → clearUpdateCache()
    //   - la cache globale viene svuotata (cache:clear)
    // -------------------------------------------------------------------------

    /** Flag booleano: true se esiste una versione più recente della corrente */
    private const CACHE_UPDATE_AVAILABLE = 'system.update_available';

    /** Stringa con il numero di versione remota disponibile (es. "1.9.0") */
    private const CACHE_REMOTE_VERSION   = 'system.remote_version';

    // =========================================================================
    // CONFIGURAZIONE
    // =========================================================================

    /**
     * Indica se gli aggiornamenti automatici sono abilitati per questa installazione.
     *
     * Il flag lo decide il pacchetto, non il wizard: lo zip pubblicato porta
     * `run_installer` a true (lo script di build attiva quella riga), il repository
     * lo tiene a false. Dalla 1.11.0-beta.32 la variabile `INSTALLER_ENABLED`, se
     * presente, vince sul letterale (container, o opt-out durevole nel `.env`).
     *
     * @return bool
     */
    public function isAutoUpdateEnabled(): bool
    {
        return config('installer.run_installer', false) === true;
    }

    /**
     * Il solo avviso «è uscita una versione nuova?», senza aggiornamento automatico: l'immagine Docker, dove l'aggiornamento è
     * un'immagine nuova (`CONTROLLO_VERSIONE_NUOVA`, mai dove gli aggiornamenti li fa chi gestisce l'installazione).
     */
    public function controllaSoloLaVersione(): bool
    {
        return ! $this->isAutoUpdateEnabled() && (bool) config('kondomanager.controllo_versione_nuova', false);
    }

    /** Questa installazione chiede `latest.json`? Con l'aggiornamento automatico, o con il solo avviso. */
    public function controllaLaVersione(): bool
    {
        return $this->isAutoUpdateEnabled() || $this->controllaSoloLaVersione();
    }

    // =========================================================================
    // CHECK REMOTO
    // =========================================================================

    /**
     * Interroga il server remoto per verificare la disponibilità di aggiornamenti.
     *
     * - Se questa installazione non controlla la versione (né aggiornamento automatico
     *   né solo avviso), esce immediatamente (no HTTP call).
     * - Confronta latest_stable con la versione locale (config('app.version')).
     * - Se c'è una versione più recente, popola la cache notifiche e restituisce
     *   l'array della release (usato poi da prepareForUpgrade).
     * - Se non ci sono aggiornamenti, pulisce la cache per nascondere eventuali
     *   badge rimasti da un check precedente.
     *
     * Timeout HTTP: 5 secondi (non bloccante per l'utente in caso di server lento).
     *
     * @return array|null  Array della release disponibile, oppure null se aggiornato
     */
    public function checkRemoteVersion(): ?array
    {
        if (!$this->controllaLaVersione()) {
            Log::info('Auto-update disabled - manual installation detected');
            return null;
        }

        try {
            $response = Http::timeout(5)->get(self::UPDATE_URL);
            if (!$response->successful()) return null;

            $data = $response->json();

            $current = config('app.version');
            $latest  = $data['latest_stable'] ?? null;

            if (!$latest || version_compare($latest, $current, '<=')) {
                // Versione locale già aggiornata — rimuovi badge dalla UI
                $this->clearUpdateCache();
                return null;
            }

            // Recupera i dettagli completi della release dal array releases[]
            $release = collect($data['releases'] ?? [])->firstWhere('version', $latest);

            if ($release) {
                $this->setUpdateAvailable($latest);
            }

            return $release;

        } catch (\Exception $e) {
            // Fallimento silenzioso: rete assente, timeout, JSON malformato, ecc.
            // Non mostriamo errori all'utente, riproveremo al prossimo check.
            Log::warning('Update check failed: ' . $e->getMessage());
            return null;
        }
    }

    // =========================================================================
    // CACHE NOTIFICHE
    // =========================================================================

    /**
     * Persiste in cache il fatto che esiste una versione più recente.
     *
     * Usa Cache::forever per non avere scadenze automatiche:
     * il dato rimane finché non viene esplicitamente rimosso da clearUpdateCache()
     * (es. dopo aggiornamento completato o se la versione torna uguale).
     *
     * @param string $version  Versione remota disponibile (es. "1.9.0")
     */
    public function setUpdateAvailable(string $version): void
    {
        Cache::forever(self::CACHE_UPDATE_AVAILABLE, true);
        Cache::forever(self::CACHE_REMOTE_VERSION, $version);

        Log::info('Update available cached', [
            'version' => $version,
            'current' => config('app.version'),
        ]);
    }

    /**
     * Rimuove i flag di aggiornamento dalla cache.
     *
     * Chiamato in due casi:
     *   1. checkRemoteVersion() → nessun aggiornamento trovato
     *   2. SystemUpgradeController::finalize() → aggiornamento completato
     */
    public function clearUpdateCache(): void
    {
        Cache::forget(self::CACHE_UPDATE_AVAILABLE);
        Cache::forget(self::CACHE_REMOTE_VERSION);

        Log::info('Update cache cleared');
    }

    /**
     * Controlla se c'è un aggiornamento disponibile (lettura cache per la UI).
     *
     * Usato dal layout / widget dashboard per mostrare il badge di notifica
     * senza fare una chiamata HTTP ad ogni page load. La versione ricordata si
     * confronta di nuovo con quella in esecuzione: dopo un'immagine nuova la
     * cache nel database resta, e senza il confronto annuncerebbe la versione
     * che gira già fino al controllo successivo.
     *
     * @return bool
     */
    public function hasUpdateAvailable(): bool
    {
        return Cache::get(self::CACHE_UPDATE_AVAILABLE, false)
            && version_compare($this->getRemoteVersion(), (string) config('app.version'), '>');
    }

    /** La versione nuova da annunciare, o null: solo dove si controlla, e solo se è più recente di quella in esecuzione. */
    public function versioneNuova(): ?string
    {
        return $this->controllaLaVersione() && $this->hasUpdateAvailable() ? $this->getRemoteVersion() : null;
    }

    /**
     * Restituisce la versione remota disponibile (lettura cache per la UI).
     *
     * @return string  Versione (es. "1.9.0") o stringa vuota se non disponibile
     */
    public function getRemoteVersion(): string
    {
        return Cache::get(self::CACHE_REMOTE_VERSION, '');
    }

    // =========================================================================
    // REQUISITI
    // =========================================================================

    /**
     * I requisiti di una release: quelli del manifest, e per ciò che il manifest non dice quelli di `config/installer.php`, l'unica
     * lista del programma. Il ripiego deve dire la verità del codice: uno più permissivo lascerebbe passare e romperebbe **dopo** aver
     * scritto i file.
     *
     * @param  array<string, mixed>  $delManifesto
     * @return array{php: string, extensions: list<string>}
     */
    public static function requisiti(array $delManifesto = []): array
    {
        return array_merge([
            'php' => (string) config('installer.requirements.php'),
            'extensions' => array_values(config('installer.requirements.extensions', [])),
        ], array_filter($delManifesto, fn ($valore) => $valore !== null));
    }

    // =========================================================================
    // PREPARAZIONE AGGIORNAMENTO
    // =========================================================================

    /**
     * Prepara il sistema per l'aggiornamento automatico via Bridge.
     *
     * SEQUENZA:
     *   1. Verifica che gli auto-update siano abilitati e che un aggiornamento non sia già partito
     *   2. Verifica presenza hash SHA256 nel pacchetto remoto
     *   3. Verifica compatibilità versione PHP (blocca prima di toccare file)
     *   4. Genera il token del ponte (il file di scambio vale 10 minuti)
     *   5. Scrive il file di scambio (BRIDGE_FILE) con tutti i parametri per
     *      l'installer, e toglie un update_bridge.json dalla radice del progetto
     *   6. Copia l'installer master in public/ (vedi INSTALLER_FILE)
     *
     * Il controller mostra poi la pagina di lancio, che invia il token
     * all'installer con un POST.
     *
     * @param array $release  Array della release (da checkRemoteVersion())
     * @return array          ['token' => string, 'url' => string] per la pagina di lancio
     *
     * @throws \Exception  Se auto-update disabilitato, un aggiornamento è già partito,
     *                     hash mancante, PHP incompatibile, o installer master non trovato
     */
    public function prepareForUpgrade(array $release): array
    {
        // Layer 3: controllo service-level (doppio rispetto al middleware di rotta)
        if (!$this->isAutoUpdateEnabled()) {
            throw new \Exception('Gli aggiornamenti automatici non sono disponibili per installazioni manuali.');
        }

        // Un secondo «Avvia» (due schede, un doppio clic) cambierebbe il token del primo, che si fermerebbe sul ponte. Il ponte scaduto non conta.
        if ($this->isUpgradeInProgress()) {
            throw new \Exception('Un aggiornamento è già partito: aspetta che finisca.');
        }

        // L'hash SHA256 è obbligatorio per la verifica di integrità del pacchetto
        if (empty($release['hash'])) {
            throw new \Exception("Hash di sicurezza mancante per la versione " . $release['version']);
        }

        // Verifica PHP PRIMA di scrivere qualsiasi file:
        // se l'utente è su una versione incompatibile, blocchiamo qui con un
        // messaggio leggibile nella UI Laravel, senza rischio di deploy parziale.
        $requisiti = self::requisiti($release['requirements'] ?? []);
        $minPhp = $requisiti['php'];

        if (version_compare(PHP_VERSION, $minPhp, '<')) {
            throw new \Exception(
                "PHP {$minPhp} richiesto. Versione attuale: " . PHP_VERSION .
                " — Aggiorna PHP sul tuo hosting prima di procedere."
            );
        }

        // Il token che il ponte accetta: lo legge dal file di scambio, insieme alla scadenza.
        $token = bin2hex(random_bytes(32));

        $bridgeData = [
            'security' => [
                'token'        => $token,
                'expires_at'   => time() + 600,   // 10 minuti
                'initiated_by' => Auth::id() ?? 'system',
            ],
            'package' => [
                'version' => $release['version'],
                'url'     => $release['url'],
                'hash'    => $release['hash'],
                // Lista file/cartelle da NON sovrascrivere durante il deploy.
                // Se non specificata nel JSON remoto, usa i default sicuri.
                // Il file di scambio sta sotto storage/: lo copre la voce 'storage'.
                'exclude' => $release['exclude'] ?? [
                    '.env',
                    'storage',
                    'public/uploads',
                    'public/storage',
                    'install.log',
                    'bootstrap/cache',
                ],
            ],
            'requirements' => $requisiti,
            // La radice del progetto la sa Laravel: gliela diciamo invece di
            // lasciargliela dedurre dalla posizione in cui si trova. Il bridge sta
            // dentro public/, quindi __DIR__ NON è la radice, e indovinare è
            // esattamente ciò che vogliamo togliere di mezzo.
            'paths' => [
                'base'   => base_path(),
                'public' => public_path(),
            ],
        ];

        // Scrive il bridge — da questo momento l'installer ha tutto il necessario
        File::put(base_path(self::BRIDGE_FILE), json_encode($bridgeData, JSON_PRETTY_PRINT));
        chmod(base_path(self::BRIDGE_FILE), 0644);

        $this->removeRootBridgeFile();

        // La risposta «il database è a posto» che `CheckForPendingUpdates` tiene per cinque minuti: dimenticata, così l'amministratore che
        // era sulla dashboard viene mandato alla conferma appena i file sono nuovi.
        Cache::forget('system.needs_upgrade');

        // Copia il bridge dentro public/ (vedi INSTALLER_FILE)
        $this->activateInstaller();

        Log::info('Update bridge created', [
            'version'      => $release['version'],
            'initiated_by' => $bridgeData['security']['initiated_by'],
        ]);

        return [
            'token' => $token,
            'url'   => url('/' . self::INSTALLER_FILE),
        ];
    }

    // =========================================================================
    // ATTIVAZIONE INSTALLER
    // =========================================================================

    /**
     * Copia il Bridge installer (versionato in Git) dentro la cartella pubblica.
     *
     * Il file master in resources/installer/index.php NON viene mai eseguito
     * direttamente — questa copia è quella che gestisce il deploy e poi si
     * autodistrugge al termine (register_shutdown_function).
     *
     * Vedi la costante INSTALLER_FILE per il perché della destinazione.
     *
     * @throws \Exception  Se il file master non esiste, o se la cartella
     *                     pubblica non è scrivibile (meglio fermarsi qui che
     *                     mandare l'utente su un indirizzo che darà 404)
     */
    private function activateInstaller(): void
    {
        $master = base_path(self::MASTER_PATH);
        $target = public_path(self::INSTALLER_FILE);

        if (!File::exists($master)) {
            throw new \Exception("Impossibile trovare l'installer master in: " . self::MASTER_PATH);
        }

        if (!is_writable(dirname($target))) {
            throw new \Exception("La cartella public non è scrivibile: impossibile avviare l'aggiornamento automatico.");
        }

        File::copy($master, $target);
        chmod($target, 0644);

        Log::info('Installer activated', ['path' => $target]);
    }

    // =========================================================================
    // STATO AGGIORNAMENTO
    // =========================================================================

    /**
     * Verifica se un aggiornamento è attualmente in corso.
     *
     * Usato dal middleware/controller per mostrare una schermata di attesa
     * e impedire operazioni concorrenti durante il deploy.
     *
     * Controlla **un** segnale: la presenza del file di scambio (BRIDGE_FILE) con un token non
     * ancora scaduto. Un bridge scaduto viene ignorato e cancellato, così un lancio non andato a
     * buon fine non blocca la pagina per sempre. Un `update_bridge.json` nella radice del progetto
     * non conta e si toglie (ROOT_BRIDGE_FILE).
     *
     * *(Fino al 27/08/2026 i segnali erano due: il secondo cercava dei file di lock temporanei
     * «creati dall'installer». Non li creava nessuno — vedi il commento nel corpo.)*
     *
     * @return bool
     */
    public function isUpgradeInProgress(): bool
    {
        $this->removeRootBridgeFile();

        $bridge = base_path(self::BRIDGE_FILE);

        if (File::exists($bridge)) {
            // Il bridge da solo non basta a dire "in corso": se il lancio non è
            // andato a buon fine (l'utente ha chiuso la pagina, l'indirizzo non
            // rispondeva) quel file resta lì per sempre e la pagina aggiornamenti
            // resta bloccata su "aggiornamento in corso" senza via d'uscita.
            // Il token ha già una scadenza dichiarata: usiamola.
            $data = json_decode((string) File::get($bridge), true);
            // Senza scadenza (un file scritto a metà) vale quella di un lancio, dieci minuti da quando è stato scritto:
            // da qui dipende anche la pagina di attesa, che altrimenti resterebbe per sempre.
            $expiresAt = $data['security']['expires_at'] ?? (File::lastModified($bridge) + 600);

            if (time() <= (int) $expiresAt) {
                return true;
            }

            Log::info('Stale update bridge ignored and removed', ['expired_at' => $expiresAt]);
            File::delete($bridge);
        }

        // ⚠️ Qui c'era un secondo controllo, e toglierlo non indebolisce niente:
        //
        //     return ! empty(glob(sys_get_temp_dir().'/km_lock_*.lock'));
        //
        // Cercava un file che **questo prodotto non ha mai scritto**. Verificato su tutta la
        // cronologia: `km_lock_` compare in un solo file — questo — dal primo commit del lavoro
        // sull'aggiornamento automatico (`3c0ea2ac`). Era il residuo di un meccanismo pensato e
        // mai costruito.
        //
        // Non era però inerte, ed è per questo che è stato tolto invece che lasciato lì. Il
        // `glob` non guardava l'età e non qualificava il proprietario: su un hosting condiviso
        // `sys_get_temp_dir()` è comune a più siti, quindi **qualunque** file con quel nome —
        // vecchio di sei mesi, o di qualcun altro — bloccava l'aggiornamento **per sempre**. E
        // lo bloccava in silenzio: la pagina mostra il pulsante grigio e non dice perché, e chi
        // sta su hosting condiviso non ha una console per andare a guardare.
        //
        // Trovato il 27/08/2026 da uno screenshot di un amministratore su Altervista, fermo con
        // «Scarica e Installa» disabilitato mentre PHP e requisiti erano a posto.
        //
        // Un aggiornamento davvero in corso è quello che ha un bridge valido e non scaduto: lo
        // dice il controllo qui sopra, che ha una scadenza dichiarata ed è l'unico che il codice
        // di questo prodotto alimenta davvero.
        return false;
    }

    /**
     * Toglie un `update_bridge.json` dalla radice del progetto (vedi ROOT_BRIDGE_FILE): il file
     * di scambio sta in BRIDGE_FILE, e nella radice un file con quel nome non serve a niente.
     * Il registro dice «tolto» solo se il file è stato tolto davvero; se resta (proprietario
     * diverso, cartella non scrivibile) lo dice con un avviso.
     */
    public function removeRootBridgeFile(): void
    {
        $fileNellaRadice = base_path(self::ROOT_BRIDGE_FILE);

        if (! File::exists($fileNellaRadice)) {
            return;
        }

        if (File::delete($fileNellaRadice)) {
            Log::info('Update bridge file in the project root removed');
        } else {
            Log::warning('Update bridge file in the project root could not be removed');
        }
    }
}