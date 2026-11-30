<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Livewire\Installer;

use App\Services\Installer\ControlloDatabaseVuoto;
use App\Services\Installer\PreparaDatabase;
use App\Services\Installer\ScriviImpostazioni;
use App\Support\Errori\CausaDellaConnessione;
use App\Support\Errori\MessaggioPerLaPagina;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Wizard di installazione — orchestratore nativo KondoManager.
 *
 * Sostituisce eii/laravel-installer: referenziato direttamente per nome-classe
 * in routes/installer.php (nessun alias Livewire), quindi è sempre questo
 * codice a girare, sia alla primissima installazione pulita sia rientrando
 * nel wizard — a differenza del precedente setup, dove un vincolo di checksum
 * sullo snapshot DOM costringeva a usare la classe del vendor in quel caso.
 *
 * Punti di attenzione mantenuti dalle versioni precedenti:
 * 1. updateEnvSettings() viene chiamata PRIMA di migrate e seed, così i
 *    sotto-processi Artisan leggono sempre le credenziali corrette dal .env.
 * 2. Purge della cache Spatie Permission dopo migrate:fresh, necessaria perché
 *    su DB esistente la cache contiene permessi stale dopo migrate:fresh,
 *    causando errori silenti nel seeder.
 */
class InstallerWizard extends Component
{
    public string $stepKey;

    public Collection $steps;

    public int $currentIndex = 0;

    public array $progress = [];

    public bool $canProceed = true;

    public bool $skippable = false;

    public bool $showWaitScreen = false;

    /** A che punto è il passo in corso (`env`, `migrazioni`, `seeder`): dice quale frase dare se fallisce. */
    protected string $faseDelPasso = '';

    public function mount(string $step)
    {
        $this->steps = collect(config('installer.steps'));
        $this->stepKey = $step;
        $this->currentIndex = $this->steps->search(fn ($s) => $s['key'] === $this->stepKey);
        $this->skippable = $this->steps[$this->currentIndex]['optional'] ?? false;

        if ($this->currentIndex === false) {
            abort(404, 'Invalid installer step.');
        }

        $this->loadProgress();

        if (isset($this->progress['raw_env_data'])) {
            if (isset($this->progress['error'])) {
                session()->flash('installer.error', $this->progress['error']);
                unset($this->progress['error']);
                $this->saveProgress();
            } else {
                $this->progress['data']['environment'] = $this->progress['raw_env_data'];
                unset($this->progress['raw_env_data']);
                $this->progress['current_step'] = 'environment';
                $this->saveProgress();

                $savedIndex = $this->steps->search(fn ($s) => $s['key'] === 'environment');
                $nextStepRoute = $this->steps[$savedIndex + 1]['key'];

                return $this->redirect(route('install.step', $nextStepRoute));
            }
        }

        $savedStep = $this->progress['current_step'] ?? null;
        $savedIndex = $this->steps->search(fn ($s) => $s['key'] === $savedStep);

        if ($savedIndex !== false && $this->currentIndex > $savedIndex + 1) {
            $nextStepRoute = $this->steps[$savedIndex + 1]['key'];

            return $this->redirect(route('install.step', $nextStepRoute));
        }
    }

    #[On('wizard.error')]
    public function handleError(array $payload): void
    {
        session()->flash('installer.error', $payload['message']);
        $this->canProceed = false;
    }

    #[On('wizard.canProceed')]
    public function enableNext(): void
    {
        $this->canProceed = true;
    }

    #[On('wizard.cannotProceed')]
    public function disableNext(): void
    {
        $this->canProceed = false;
    }

    public function completeStep(): void
    {
        $this->dispatch('completeStep', $this->stepKey);
    }

    public function skipStep(): void
    {
        $this->saveStep();
    }

    #[Layout('installer.layouts.installer')]
    public function render()
    {
        return view('installer.installer-wizard', [
            'step' => $this->steps[$this->currentIndex],
            'steps' => $this->steps,
            'currentIndex' => $this->currentIndex,
        ]);
    }

    #[On('wizard.stepCompleted')]
    public function saveStep($payload = [])
    {
        $this->showWaitScreen = true;
        $this->faseDelPasso = '';

        $progressFile = config('installer.options.progress_file');
        $progress = File::exists($progressFile)
            ? json_decode(File::get($progressFile), true)
            : ['data' => []];

        try {
            if ($this->stepKey === 'environment') {
                $this->runEnvironmentSetup($payload['data']);

                // `$progress` è stato letto prima del passo, e il file si riscrive da lì: il database appena preparato non deve perdersi.
                if (isset($this->progress[ControlloDatabaseVuoto::CHIAVE_PROGRESSO])) {
                    $progress[ControlloDatabaseVuoto::CHIAVE_PROGRESSO] = $this->progress[ControlloDatabaseVuoto::CHIAVE_PROGRESSO];
                }
            }

            // Solo se lo step è stato davvero compilato (non saltato): altrimenti
            // $payload['data'] è assente e runMailSetup([]) forzerebbe comunque
            // MAIL_MAILER a 'smtp' (fallback in updateMailSettings()) al posto del
            // default sicuro 'log' di .env.example, con host/porta/credenziali
            // vuoti — un mailer "attivo" ma non configurato, peggio di uno che
            // si limita a loggare le email finché non vengono configurate da
            // Impostazioni > Mail.
            if ($this->stepKey === 'mail' && ! empty($payload['data'])) {
                $this->faseDelPasso = 'env';
                $this->runMailSetup($payload['data']);
            }

            if (! empty($payload)) {
                $progress['data'][$this->stepKey] = $payload;
            }

            $progress['current_step'] = $this->stepKey;
            File::put($progressFile, json_encode($progress, JSON_PRETTY_PRINT));

            $nextStepKey = $this->getNextStepKey();
            $redirectUrl = config('installer.options.redirect_after_install', '/');

            return $this->redirect(route('install.step', $nextStepKey ?? $redirectUrl));

        } catch (\Throwable $th) {
            Log::error("Installer Failed at step [{$this->stepKey}]: ".$th->getMessage(), [
                'exception' => $th,
            ]);

            $friendlyMessage = $this->friendlyErrorMessage($th);
            $progress['error'] = $friendlyMessage;
            File::put($progressFile, json_encode($progress, JSON_PRETTY_PRINT));
            $this->showWaitScreen = false;
            session()->flash('installer.error', $friendlyMessage);
        }
    }

    private function getNextStepKey(): ?string
    {
        return $this->steps[$this->currentIndex + 1]['key'] ?? null;
    }

    private function loadProgress(): void
    {
        $progressFile = config('installer.options.progress_file');
        $this->progress = File::exists($progressFile)
            ? json_decode(File::get($progressFile), true)
            : [
                'current_step' => $this->steps[0]['key'],
                'data' => [],
            ];
        $this->saveProgress();
    }

    private function saveProgress(): void
    {
        File::put(config('installer.options.progress_file'), json_encode($this->progress, JSON_PRETTY_PRINT));
    }

    private function runEnvironmentSetup(array $data): void
    {
        if (config('installer.requirements.environment.database')) {
            if (empty($data['db_database'])) {
                throw new \DomainException(__('installer.errors.nome_database_mancante'));
            }

            // =====================================================
            // STEP 0: il database dev'essere vuoto (Coda 755 (3)). `migrate:fresh` cancella
            // tutte le tabelle di un database che ha la tabella `migrations`, anche quelle di
            // un altro programma: si controlla con una connessione a parte, PRIMA di scrivere
            // il .env e di lanciare qualsiasi cosa. Il passo ripetuto sul database che il
            // wizard ha appena preparato passa.
            // =====================================================
            $controllo = app(ControlloDatabaseVuoto::class);
            $progressFile = (string) config('installer.options.progress_file');
            $databaseDelWizard = $controllo->preparatoDalWizard(
                $progressFile,
                (string) ($data['db_host'] ?? ''),
                (string) ($data['db_port'] ?? 3306),
                (string) $data['db_database'],
            );
            $controllo->controllaCredenziali([
                'host' => (string) ($data['db_host'] ?? ''),
                'port' => $data['db_port'] ?? 3306,
                'database' => (string) $data['db_database'],
                'username' => $data['db_username'] ?? null,
                'password' => $data['db_password'] ?? null,
            ], $databaseDelWizard);

            // =====================================================
            // STEP 1: Scrivi subito il .env con le credenziali reali.
            // Deve essere il PRIMO passo — così migrate:fresh e db:seed
            // leggono sempre le credenziali corrette dal .env anche
            // nei sotto-processi Artisan che rileggono il file dal disco.
            // =====================================================
            $this->faseDelPasso = 'env';
            $this->updateEnvSettings($data);

            Artisan::call('config:clear');
            config([
                'database.connections.mysql.host' => $data['db_host'],
                'database.connections.mysql.port' => $data['db_port'] ?? 3306,
                'database.connections.mysql.database' => $data['db_database'],
                'database.connections.mysql.username' => $data['db_username'],
                'database.connections.mysql.password' => $data['db_password'],
            ]);
            DB::purge('mysql');
            DB::reconnect('mysql');

            // Migrazioni, purge della cache dei permessi, seeder e storage:link vivono in
            // App\Services\Installer\PreparaDatabase, condiviso con `km:install`
            // (1.11.0-beta.32): qui, come sempre, con migrate:fresh — il wizard lavora su un
            // database che dichiara vuoto.
            $prepara = app(PreparaDatabase::class);
            $this->faseDelPasso = 'migrazioni';
            $prepara->migra(fresh: true, databaseDelWizard: $databaseDelWizard);
            $prepara->pulisciCache(fresh: true);
            $this->faseDelPasso = 'seeder';
            $prepara->seed();
            $this->faseDelPasso = '';

            // La tabella delle impostazioni c'è: la risposta a «Dove installi KondoManager?» diventa i due interruttori.
            $this->scriviDoveInstalli($data['dove_installi'] ?? null);

            // Il database è preparato: se il passo si ripete su questo stesso database, non si ferma.
            $controllo->ricordaDatabasePreparato(
                $progressFile,
                (string) ($data['db_host'] ?? ''),
                (string) ($data['db_port'] ?? 3306),
                (string) $data['db_database'],
            );
            $this->progress[ControlloDatabaseVuoto::CHIAVE_PROGRESSO] = $controllo->impronta(
                (string) ($data['db_host'] ?? ''),
                (string) ($data['db_port'] ?? 3306),
                (string) $data['db_database'],
            );
        }

        app(PreparaDatabase::class)->collegaStorage();

        // NON richiamare updateEnvSettings qui — già fatto all'inizio del metodo
        $this->progress['raw_env_data'] = $data;
        $this->saveProgress();
    }

    /** La regola è una sola, condivisa con `km:install`: {@see ScriviImpostazioni::dove()}. Un passo d'ambiente senza risposta non cambia niente. */
    private function scriviDoveInstalli(?string $dove): void
    {
        app(ScriviImpostazioni::class)->dove($dove);
    }

    private function runMailSetup(array $data): void
    {
        // Bug del vendor: riusava la chiave 'raw_env_data' (pensata solo per lo step
        // 'environment', vedi il controllo in mount()) anche qui, causando un loop di
        // redirect infinito mail -> admin -> mail: mount() vedeva 'raw_env_data' residuo,
        // lo trattava come dati dello step environment, sovrascriveva data.environment e
        // rimandava sempre allo step successivo ad 'environment' (cioè 'mail'). saveStep()
        // già salva correttamente questi dati in progress['data']['mail'], quindi qui
        // basta scrivere il .env, senza toccare il progress file.
        //
        // NOTA: le credenziali scritte qui in .env vengono già usate correttamente
        // da App\Providers\MailConfigServiceProvider::applyEnvFallback() finché
        // l'admin non configura Impostazioni > Mail da database — quella pagina
        // mostra già un badge "Configurazione .env" in questo caso, quindi non è
        // necessario duplicare la scrittura anche su App\Settings\MailSettings.
        $this->updateMailSettings($data);
    }

    private function updateEnvSettings(array $data): void
    {
        $envPath = base_path('.env');
        $env = File::exists($envPath) ? File::get($envPath) : '';
        $quoteIfNeeded = fn ($value) => preg_match('/\s/', $value ?? '') ? '"'.addslashes($value).'"' : $value;

        $pairs = [
            'APP_NAME' => $quoteIfNeeded($data['app_name'] ?? config('installer.app_name', 'KondoManager')),
            'APP_ENV' => config('installer.requirements.environment.production') ? 'production' : 'local',
            'APP_DEBUG' => config('installer.requirements.environment.debug') ? 'true' : 'false',
            'APP_URL' => $data['app_url'] ?? '',
            'APP_LOCALE' => $data['app_locale'] ?? config('app.locale', 'it'),
            'DB_CONNECTION' => $data['db_connection'] ?? 'mysql',
            'DB_HOST' => $data['db_host'] ?? '127.0.0.1',
            'DB_PORT' => $data['db_port'] ?? '3306',
            'DB_DATABASE' => $data['db_database'] ?? '',
            'DB_USERNAME' => $data['db_username'] ?? '',
            'DB_PASSWORD' => $data['db_password'] ?? '',
        ];

        foreach ($pairs as $key => $value) {
            // #?[ \t]* tollera righe commentate (es. "# DB_HOST=...") lasciate come placeholder
            // in .env.example: le sostituisce/scommenta invece di duplicarle in append.
            // preg_replace_callback (non preg_replace) perché $value è un valore
            // utente non fidato: se contenesse "$" seguito da una cifra (comune in
            // password come "Pass$1word"), preg_replace lo interpreterebbe come
            // backreference e lo rimuoverebbe silenziosamente dalla stringa scritta
            // su .env — riprodotto: preg_replace corrompe "Pass$1word" in "Password".
            $pattern = "/^#?[ \t]*{$key}=.*$/m";
            $env = preg_match($pattern, $env)
                ? preg_replace_callback($pattern, fn () => "{$key}={$value}", $env)
                : $env.PHP_EOL."{$key}={$value}";
        }

        File::put($envPath, trim($env));
    }

    private function updateMailSettings(array $data): void
    {
        $envPath = base_path('.env');
        $env = File::exists($envPath) ? File::get($envPath) : '';
        $quoteIfNeeded = fn ($value) => preg_match('/\s/', $value ?? '') ? '"'.addslashes($value).'"' : $value;

        $pairs = [
            'MAIL_MAILER' => $data['mail_mailer'] ?? 'smtp',
            'MAIL_HOST' => $data['mail_host'] ?? '',
            'MAIL_PORT' => $data['mail_port'] ?? '',
            'MAIL_USERNAME' => $data['mail_username'] ?? '',
            'MAIL_PASSWORD' => $data['mail_password'] ?? '',
            // Illuminate\Mail\MailManager legge 'scheme' (non 'encryption') per
            // decidere il tipo di cifratura: 'smtps' per TLS implicito (porta 465),
            // altrimenti vuoto per lasciare l'auto-detect di Laravel in base alla
            // porta (STARTTLS opportunistico, il caso comune per la porta 587).
            'MAIL_SCHEME' => ($data['mail_encryption'] ?? 'tls') === 'ssl' ? 'smtps' : '',
            'MAIL_FROM_ADDRESS' => $data['mail_from_address'] ?? '',
            'MAIL_FROM_NAME' => $quoteIfNeeded($data['mail_from_name'] ?? ''),
        ];

        foreach ($pairs as $key => $value) {
            // #?[ \t]* tollera righe commentate lasciate come placeholder in .env.example.
            // preg_replace_callback (non preg_replace): vedi commento in updateEnvSettings(),
            // stesso rischio di corruzione se una password mail contiene "$" + cifra.
            $pattern = "/^#?[ \t]*{$key}=.*$/m";
            $env = preg_match($pattern, $env)
                ? preg_replace_callback($pattern, fn () => "{$key}={$value}", $env)
                : $env.PHP_EOL."{$key}={$value}";
        }

        File::put($envPath, trim($env));
    }

    /**
     * Che cosa leggere nella pagina del wizard, che non chiede l'accesso: le frasi scritte per chi installa, nella sua lingua; per
     * il resto un riferimento, e il testo di sistema nel solo registro.
     */
    private function friendlyErrorMessage(\Throwable $th): string
    {
        // Le frasi che il programma scrive per chi installa (il database non vuoto, il nome mancante) restano come sono.
        if ($th instanceof \DomainException && ! str_contains($th->getMessage(), 'SQLSTATE')) {
            return $th->getMessage();
        }

        if ($th instanceof \PDOException || str_contains($th->getMessage(), 'SQLSTATE')) {
            $chiave = match (CausaDellaConnessione::di($th)['tipo']) {
                CausaDellaConnessione::CREDENZIALI => 'database_credenziali',
                CausaDellaConnessione::DATABASE => 'database_inesistente',
                CausaDellaConnessione::IRRAGGIUNGIBILE, CausaDellaConnessione::HOST, CausaDellaConnessione::SOCKET,
                CausaDellaConnessione::INTERROTTA, CausaDellaConnessione::TROPPE_CONNESSIONI => 'database_irraggiungibile',
                default => null,
            };

            if ($chiave !== null) {
                return __("installer.errors.{$chiave}");
            }
        }

        if (in_array($this->faseDelPasso, ['env', 'migrazioni', 'seeder'], true)) {
            return __("installer.errors.{$this->faseDelPasso}");
        }

        return MessaggioPerLaPagina::guasto($th, 'installazione: passo '.$this->stepKey);
    }
}
