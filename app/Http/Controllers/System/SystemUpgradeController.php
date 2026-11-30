<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Services\Backup\BackupManager;
use App\Services\Backup\Exceptions\BackupInProgressException;
use App\Services\System\SystemFinalizer;
use App\Services\UpdateService;
use App\Settings\GeneralSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class SystemUpgradeController extends Controller
{
    /**
     * Dashboard aggiornamenti
     * Gestisce la visualizzazione della pagina principale degli aggiornamenti.
     * Controlla se la funzione di auto-update è abilitata per questa installazione
     * e recupera le informazioni sull'ultima versione disponibile e sullo stato
     * di un eventuale aggiornamento già in corso.
     */
    public function index(UpdateService $service)
    {
        // GATE: Verifica se auto-update è abilitato
        if (! $service->isAutoUpdateEnabled()) {
            // Dove gli aggiornamenti li fa chi gestisce l'installazione non c'è niente da fare: niente procedura manuale.
            if ((bool) config('kondomanager.aggiornamenti_dell_installazione', false)) {
                return Inertia::render('system/upgrade/Disabled', [
                    'reason' => 'gestita',
                    'versione_nuova' => null,
                    'message' => 'Gli aggiornamenti li fa chi gestisce l\'installazione. Non devi fare niente.',
                ]);
            }

            // Con il solo avviso (immagine Docker) la pagina dice che si aggiorna cambiando l'immagine, con la versione trovata
            // dall'ultimo controllo giornaliero: qui non si chiama fuori.
            $soloAvviso = $service->controllaSoloLaVersione();
            $nuova = $soloAvviso ? $service->versioneNuova() : null;
            // Una copia dei sorgenti presa con git si aggiorna dal terminale: il file di setup sui suoi file non va usato.
            $daGit = ! $soloAvviso && file_exists((string) config('installer.segno_dei_sorgenti'));

            return Inertia::render('system/upgrade/Disabled', [
                'reason' => match (true) {
                    $soloAvviso => 'immagine',
                    $daGit => 'sorgenti',
                    default => 'manual_installation',
                },
                'versione_nuova' => $nuova,
                'message' => match (true) {
                    $nuova !== null => "È uscita la {$nuova}: aggiorna l'immagine.",
                    $soloAvviso => 'Qui si aggiorna cambiando l\'immagine. Una volta al giorno il programma controlla se è uscita una versione nuova.',
                    $daGit => 'Questa installazione è una copia dei sorgenti presa con git: si aggiorna dal terminale.',
                    default => 'Gli aggiornamenti automatici non sono disponibili per installazioni manuali. Per aggiornare, segui la procedura manuale.',
                },
            ]);
        }

        $release = $service->checkRemoteVersion();

        return Inertia::render('system/upgrade/Index', [
            'currentVersion' => config('app.version'),
            'availableRelease' => $release,
            'inProgress' => $service->isUpgradeInProgress(),
            'requisiti' => $this->requisitiMancanti($release),
        ]);
    }

    /**
     * Cosa manca a questo server per reggere la versione offerta.
     *
     * **Esiste perché l'ordine era al contrario.** La pagina proponeva l'aggiornamento e il
     * controllo scattava **dopo il clic**, dentro `prepareForUpgrade()`: l'amministratore vedeva
     * offrirsi qualcosa che non poteva avere, e lo scopriva provando. Nulla di rotto — il controllo
     * sta prima di qualunque scrittura — ma un ordine che fa perdere tempo e fiducia.
     *
     * ⚠️ **E le estensioni non le controllava nessuno**, su questa strada. `UpdateService` le
     * trasporta nel bridge ma non le verifica, e `extension_loaded()` lo chiama solo l'installer di
     * una macchina nuova. Chi *aggiorna* su un hosting senza `gd` passava tutti i controlli e poi
     * non stampava più niente — `gd` è ciò su cui poggia mpdf, cioè ogni PDF del programma. Questo
     * è il primo punto del percorso di aggiornamento in cui quella domanda viene fatta.
     *
     * Ritorna `null` quando non c'è niente da segnalare, così la pagina non deve saperlo.
     *
     * @return array{php: array{richiesto: string, attuale: string}|null, estensioni: list<string>}|null
     */
    private function requisitiMancanti(?array $release): ?array
    {
        if (! $release) {
            return null;
        }

        // Il ripiego è lo stesso di `UpdateService`: per ciò che il manifest non dice, i requisiti veri
        // del codice. Un ripiego generoso qui vorrebbe dire dare via libera a un aggiornamento che poi
        // non parte.
        $requisiti = UpdateService::requisiti($release['requirements'] ?? []);
        $phpRichiesto = $requisiti['php'];
        $php = version_compare(PHP_VERSION, $phpRichiesto, '<')
            ? ['richiesto' => $phpRichiesto, 'attuale' => PHP_VERSION]
            : null;

        $estensioni = array_values(array_filter(
            $requisiti['extensions'],
            fn ($ext) => ! extension_loaded($ext)
        ));

        if (! $php && empty($estensioni)) {
            return null;
        }

        return ['php' => $php, 'estensioni' => $estensioni];
    }

    /**
     * Lancio aggiornamento
     * Inizializza il processo di aggiornamento automatico.
     * Verifica l'effettiva disponibilità di una nuova release, prepara i file necessari
     * (come il bridge di aggiornamento) e genera un token di sicurezza. Ritorna la vista
     * che guiderà l'utente al trigger effettivo del download/installazione.
     */
    public function launch(UpdateService $service)
    {
        // GATE: Verifica auto-update abilitato
        if (! $service->isAutoUpdateEnabled()) {
            return back()->withErrors([
                'msg' => 'Gli aggiornamenti automatici non sono disponibili. Usa la procedura manuale.',
            ]);
        }

        $release = $service->checkRemoteVersion();

        if (! $release) {
            return back()->withErrors(['msg' => 'Nessun aggiornamento disponibile.']);
        }

        try {
            $bridge = $service->prepareForUpgrade($release);

            return Inertia::render('system/upgrade/Launch', [
                // L'indirizzo lo decide il service insieme alla posizione del
                // file: qui non si ricostruisce a mano, o le due cose divergono.
                'actionUrl' => $bridge['url'],
                'token' => $bridge['token'],
                'version' => $release['version'],
            ]);

        } catch (\Exception $e) {
            Log::error('Upgrade launch failed', [
                'error' => $e->getMessage(),
                'version' => $release['version'] ?? 'unknown',
            ]);

            return back()->withErrors(['msg' => \App\Support\Errori\MessaggioPerLaPagina::di($e, 'SystemUpgradeController@launch')]);
        }
    }

    /**
     * Conferma post-aggiornamento
     * Punto di arrivo dopo che i file fisici sono stati sostituiti dal processo di update.
     * Confronta la versione registrata nel database con quella attuale dei file di sistema
     * per determinare se è necessario eseguire il processo di finalizzazione (migrazioni).
     */
    public function confirm(GeneralSettings $settings, UpdateService $service)
    {
        $dbVersion = $settings->version ?? '0.0.0';
        $fileVersion = config('app.version');

        return Inertia::render('system/upgrade/Confirm', [
            'currentVersion' => $dbVersion,
            'newVersion' => $fileVersion,
            'needsUpgrade' => version_compare($fileVersion, $dbVersion, '>'),
            'canBackup' => $this->preUpgradeBackupAvailable($dbVersion),
            // Solo con l'aggiornamento dal pannello gli altri vedono la pagina di attesa (`SitoFermoDuranteLAggiornamento`).
            'paginaDiAttesa' => $service->isAutoUpdateEnabled(),
        ]);
    }

    /**
     * Il backup di sicurezza gira PRIMA delle migrazioni, quindi può contare
     * solo sull'infrastruttura backup GIÀ presente nel database che sta per
     * essere migrato — non su quella che le migrazioni in arrivo creeranno.
     *
     * Chi aggiorna da una versione anteriore alla 1.10 quella tabella non ce
     * l'ha, e non gliela creiamo al volo: il primo aggiornamento alla 1.10
     * resta senza rete automatica — esattamente come ogni aggiornamento fatto
     * fino ad oggi — e la pagina di conferma gli chiede una copia del database
     * dal pannello dell'hosting.
     *
     * Il controllo si riapre da solo: dalla 1.11 in poi si aggiorna partendo
     * da una 1.10.0 o successiva, la tabella c'è, e il backup automatico torna
     * disponibile senza che nessuno debba ricordarsi di togliere un interruttore.
     */
    private function preUpgradeBackupAvailable(string $dbVersion): bool
    {
        // ⚠️ Qui c'era anche `version_compare($dbVersion, '1.10.0', '>=')`, tolto il 27/08/2026.
        //
        // Rispondeva alla stessa domanda di `hasTable`, ma peggio. La ragione scritta sopra —
        // «chi aggiorna da una versione anteriore alla 1.10 quella tabella non ce l'ha» — descrive
        // esattamente `hasTable`, che è la verifica diretta; il confronto di versione ne era un
        // **proxy**, e un proxy sbagliato: `version_compare('1.10.0-beta.77', '1.10.0', '>=')` è
        // **falso**, quindi ogni installazione che ha girato una beta della 1.10 restava senza rete
        // pur avendo la tabella dalla beta.11. Sono i tester, cioè chi aggiorna per primo e più
        // spesso.
        //
        // Toglierlo non indebolisce nulla, e non dipende dal fatto che tutti abbiano già migrato:
        // chi arriva alla 1.11 partendo ancora dalla 1.9.1 — e c'è chi salta le versioni — la
        // tabella non ce l'ha, quindi `hasTable` lo esclude lo stesso. La difesa viene da lì.
        //
        // Il caso residuo delle beta fra la .11 e la .12, che hanno la tabella senza le colonne
        // `type`/`encrypted`, è già coperto da `ensureBackupsMetadataColumns()`, che gira prima del
        // backup proprio per quello. Con il proxy tolto quella difesa diventa l'unica, che è come
        // dovrebbe essere: una difesa nascosta dietro un cancello più stretto non si esercita mai.
        return Schema::hasTable('backups');
    }

    /**
     * Avvia un backup di sicurezza (solo database) PRIMA delle migrazioni.
     * Endpoint dedicato al flusso di aggiornamento: protetto dal ruolo
     * amministratore (gruppo rotte upgrade), indipendente dal permesso e dal
     * kill-switch della feature backup — è una rete di sicurezza, non la
     * funzione backup dell'utente. Il frontend poi lo fa avanzare via
     * backupStep() finché non è completato, quindi lancia le migrazioni.
     */
    public function backupStart(BackupManager $manager, GeneralSettings $settings): JsonResponse
    {
        // Stessa condizione della pagina di conferma: le due parti non possono
        // discordare su quando il backup pre-aggiornamento è disponibile.
        abort_unless(
            $this->preUpgradeBackupAvailable($settings->version ?? '0.0.0'),
            409,
            'Infrastruttura di backup non disponibile.'
        );

        // Il backup di sicurezza gira PRIMA delle migrazioni: se si aggiorna da
        // una versione anteriore alla beta.12, la tabella backups non ha ancora
        // le colonne type/encrypted usate dal motore di backup. Le allineiamo
        // qui (sola infrastruttura, nessun dato utente toccato) per non fallire.
        $this->ensureBackupsMetadataColumns();

        // Un backup di sicurezza già in corso (ripresa dopo un reload): riusalo.
        $running = $manager->runningBackup();

        if ($running !== null) {
            return response()->json(['backup' => $this->presentUpgradeBackup($running)]);
        }

        try {
            // Si descrive da sé (Coda 836), per distinguerlo nell'elenco dai backup fatti a mano.
            $backup = $manager->start(Auth::user(), [
                'type' => Backup::TYPE_DB_ONLY,
                'description' => __('impostazioni.backup_description.before_upgrade', ['version' => config('app.version')]),
            ]);
        } catch (BackupInProgressException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['backup' => $this->presentUpgradeBackup($backup)]);
    }

    public function backupStep(Backup $backup, BackupManager $manager): JsonResponse
    {
        $manager->runStep($backup);

        return response()->json(['backup' => $this->presentUpgradeBackup($backup->refresh())]);
    }

    /**
     * Allinea le colonne di metadati della tabella backups: type/encrypted,
     * introdotte nella beta.12, e description (1.12.0-beta.16, Coda 836).
     * Serve al solo backup di sicurezza pre-upgrade,
     * che gira prima delle migrazioni: aggiornando da una versione più vecchia
     * quelle colonne non esistono ancora e la creazione del record fallirebbe
     * con "Unknown column". È idempotente e non tocca alcun dato utente; la
     * migration dedicata resta la fonte di verità e diventa un no-op quando poi
     * verrà eseguita (è guardata con hasColumn).
     */
    private function ensureBackupsMetadataColumns(): void
    {
        if (! Schema::hasColumn('backups', 'type')) {
            Schema::table('backups', function (Blueprint $table) {
                $table->string('type', 20)->default('full')->after('status');
            });
        }

        if (! Schema::hasColumn('backups', 'encrypted')) {
            Schema::table('backups', function (Blueprint $table) {
                $table->boolean('encrypted')->default(false)->after('type');
            });
        }

        // La stessa guardia della migrazione `add_description_to_backups_table`, che poi diventa un no-op.
        if (! Schema::hasColumn('backups', 'description')) {
            Schema::table('backups', function (Blueprint $table) {
                $colonna = $table->string('description', 200)->nullable()->after('encrypted');

                if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $colonna->charset('utf8mb4')->collation('utf8mb4_unicode_ci');
                }
            });
        }
    }

    /**
     * Proiezione minima del backup di sicurezza per la barra di avanzamento
     * della pagina di conferma aggiornamento.
     */
    private function presentUpgradeBackup(Backup $backup): array
    {
        return [
            'uuid' => $backup->uuid,
            'status' => $backup->status->value,
            'percent' => $backup->progress['percent'] ?? 0,
            'error' => $backup->error,
        ];
    }

    /**
     * Finalizzazione aggiornamento
     * Il cuore del processo post-sostituzione file. Applica le modifiche strutturali
     * necessarie (migrazioni del database), allinea la versione nel database, pulisce
     * tutte le cache di sistema per evitare inconsistenze e infine rimuove i file
     * temporanei creati durante il processo di aggiornamento.
     *
     * Con `riprova_saltati` («Riprova i passi saltati», dalla pagina delle novità) rilancia
     * soltanto i passi che l'ultimo aggiornamento non è riuscito a fare.
     */
    public function run(Request $request, SystemFinalizer $finalizer, UpdateService $updateService)
    {
        if ($request->boolean('riprova_saltati')) {
            $finalizer->riprovaPassiSaltati();

            return Redirect::route('system.upgrade.changelog');
        }

        try {
            Log::info('Upgrade finalization started');

            // Migrazioni con retry + versione DB + cache + storage link:
            // logica condivisa con il ripristino dei backup (SystemFinalizer,
            // vedi docs/ripristino_backup_design.md §7-bis).
            $finalizer->finalize();

            Log::info('Upgrade middleware cache invalidated');

            // Cleanup specifici del processo di auto-update
            $this->cleanupInstallerJunk();
            // Un update_bridge.json nella radice non vale: si toglie anche con l'aggiornamento automatico spento.
            $updateService->removeRootBridgeFile();
            $this->cleanupOldBackups();

            Log::info('Upgrade completed successfully', [
                'version' => config('app.version'),
            ]);

            return Redirect::route('system.upgrade.changelog')
                ->with('success', 'Sistema aggiornato con successo!');

        } catch (\Exception $e) {
            // La causa (la migrazione, con file e riga) e l'eccezione intera: il registro scrive anche la traccia di quella originale (Coda 238).
            Log::error('Upgrade finalization failed', [
                'error' => $e->getMessage(),
                'causa' => $e->getPrevious() ? $this->doveHaFallito($e->getPrevious()) : null,
                'exception' => $e,
            ]);

            return Redirect::back()
                ->withErrors(['msg' => 'Errore durante la finalizzazione: '.\App\Support\Errori\MessaggioPerLaPagina::di($e, 'SystemUpgradeController@run')]);
        }
    }

    /**
     * Changelog
     * Mostra le novità introdotte dall'aggiornamento appena installato,
     * caricando i dati dal file JSON corrispondente alla versione corrente e alla lingua.
     */
    public function showChangelog(GeneralSettings $settings, SystemFinalizer $finalizer)
    {
        return Inertia::render('system/upgrade/Changelog', [
            'log' => $this->getChangelog($settings),
            // I passi che l'aggiornamento non è riuscito a fare, con ciò che manca finché non riescono; null se sono riusciti tutti.
            'esito_aggiornamento' => $finalizer->esitoPerLaPagina(),
        ]);
    }

    /**
     * HELPERS
     */

    /**
     * La classe dell'eccezione e il punto in cui è nata. Di una query fallita il punto di Laravel (`Connection.php`) non dice niente: se
     * nella traccia c'è un file delle migrazioni (`database/migrations` o `database/settings`), vale quello, con la sua riga.
     */
    private function doveHaFallito(\Throwable $causa): string
    {
        $passi = [['file' => $causa->getFile(), 'line' => $causa->getLine()], ...$causa->getTrace()];

        foreach ($passi as $passo) {
            if (preg_match('#[/\\\\]database[/\\\\](migrations|settings)[/\\\\]#', $passo['file'] ?? '')) {
                return get_class($causa).' in '.$passo['file'].':'.$passo['line'];
            }
        }

        return get_class($causa).' in '.$causa->getFile().':'.$causa->getLine();
    }

    /**
     * Rimuove eventuali script "ponte" o file di setup lasciati dal processo di
     * auto-update nella root del progetto o nella cartella public, controllando il loro
     * contenuto per non eliminare per sbaglio file legittimi.
     */
    private function cleanupInstallerJunk(): void
    {
        $paths = [
            // Posizione attuale del bridge (dalla 1.10).
            public_path('km-update.php'),
            // Posizioni storiche: il bridge fino alla 1.9 veniva copiato nella
            // radice, e il setup standalone si carica ancora lì.
            base_path('index.php'),
            public_path('index.php'),
        ];

        // 'Auto-Update Engine' è l'intestazione del bridge, '410 Gone' il
        // segnaposto che il setup standalone lascia quando non riesce a
        // cancellarsi. Prima c'era 'Bridge-Only', che il bridge non ha mai
        // contenuto: la pulizia non lo riconosceva e una copia rimasta indietro
        // restava lì per sempre — nella radice di un hosting condiviso, per
        // giunta, dove ha la precedenza su Laravel e manda in errore il sito.
        $firme = ['Auto-Update Engine', '410 Gone', 'Bridge-Only'];

        foreach ($paths as $path) {
            if (! file_exists($path)) {
                continue;
            }

            $content = (string) @file_get_contents($path);

            foreach ($firme as $firma) {
                if (str_contains($content, $firma)) {
                    @unlink($path);
                    Log::info('Installer junk removed: '.$path);
                    break;
                }
            }
        }
    }

    /**
     * Recupera il contenuto del changelog associato alla versione corrente.
     * Cerca prima la versione tradotta in base alla lingua impostata; se non la trova,
     * tenta un fallback sull'italiano e, in ultima istanza, genera un payload di default.
     * Le novità non si scrivono in spagnolo: chi l'ha scelto le legge in inglese.
     */
    private function getChangelog(GeneralSettings $settings): array
    {
        $version = config('app.version');
        $lang = $settings->language ?? 'it';

        $path = resource_path("data/changelogs/{$lang}/{$version}.json");

        if (! file_exists($path) && $lang === 'es') {
            $path = resource_path("data/changelogs/en/{$version}.json");
        }

        if (! file_exists($path)) {
            $path = resource_path("data/changelogs/it/{$version}.json");
        }

        if (! file_exists($path)) {
            return [
                'date' => date('d/m/Y'),
                'version' => $version,
                'features' => ['Aggiornamento di sistema completato.'],
            ];
        }

        // 1. Leggiamo e decodifichiamo il JSON
        $parsedJson = json_decode(file_get_contents($path), true) ?? [];

        // 2. Se il file JSON è un semplice array di stringhe (manca la chiave 'features')
        if (is_array($parsedJson) && ! isset($parsedJson['features'])) {
            return [
                'date' => date('d/m/Y'),
                'version' => $version,
                'features' => $parsedJson, // Inseriamo tutto il JSON dentro features
            ];
        }

        // 3. Se il JSON era già strutturato, facciamo comunque un fallback sicuro
        return [
            'date' => $parsedJson['date'] ?? date('d/m/Y'),
            'version' => $parsedJson['version'] ?? $version,
            'features' => $parsedJson['features'] ?? [],
        ];
    }

    /**
     * Elimina le vecchie directory di backup create durante precedenti processi di
     * aggiornamento, mantenendo solo quelle più recenti (create da meno di 24 ore)
     * per evitare di saturare lo spazio su disco.
     */
    private function cleanupOldBackups(): void
    {
        try {
            $backups = glob(base_path('_km_safe_zone*'));

            foreach ($backups as $dir) {
                if (is_dir($dir) && (time() - filemtime($dir) > 86400)) {
                    File::deleteDirectory($dir);
                    Log::info('Old backup removed', ['path' => basename($dir)]);
                }
            }

        } catch (\Exception $e) {
            Log::warning('Backup cleanup failed', ['error' => $e->getMessage()]);
        }
    }
}
