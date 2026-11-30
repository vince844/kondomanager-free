<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Livewire\Installer\CreateAdmin;
use App\Livewire\Installer\Finish;
use App\Livewire\Installer\FixedEnvironmentSettings;
use App\Livewire\Installer\MailSettings;
use App\Livewire\Installer\ServerRequirements;
use App\Livewire\Installer\Welcome;

$impostazioni = [

    'app_name' => 'KondoManager',
    'run_installer' => false,

    // Il segno di una copia dei sorgenti presa con git (la cartella `.git`, o il file `.git` di un worktree): se c'è, con
    // l'aggiornamento dal pannello spento la pagina degli aggiornamenti dice di usare il comando del README, non il file di setup.
    'segno_dei_sorgenti' => base_path('.git'),

    /*
    |--------------------------------------------------------------------------
    | Lingue disponibili per la selezione al momento dell'installazione
    |--------------------------------------------------------------------------
    | Chiave = codice locale (usato in APP_LOCALE e nella cartella lang/),
    | valore = etichetta mostrata nel wizard.
    */
    'available_locales' => [
        'it' => 'Italiano',
        'en' => 'English',
        'es' => 'Español',
        'pt' => 'Português',
    ],

    /*
    |--------------------------------------------------------------------------
    | Installation Steps
    |--------------------------------------------------------------------------
    | Define the steps of the installer wizard.
    | Each step has:
    | - key: unique identifier
    | - label: human-readable name
    | - component/controller: which Livewire component or controller handles it
    | - optional: whether this step can be skipped
    */

    'steps' => [
        [
            'key' => 'welcome',
            'label' => 'Benvenuto',
            'description' => 'Iniziare',
            'component' => Welcome::class,
        ],
        [
            'key' => 'requirements',
            'label' => 'Requisiti del server',
            'description' => 'Assicurarsi che tutti i requisiti necessari siano soddisfatti',
            'component' => ServerRequirements::class,
        ],
        [
            'key' => 'environment',
            'label' => 'Impostazioni ambientali',
            'description' => 'Raccogliere le impostazioni ambientali',
            'component' => FixedEnvironmentSettings::class,
        ],
        [
            'key' => 'mail',
            'label' => 'Impostazioni di posta',
            'description' => 'Impostazioni della posta in uscita',
            'component' => MailSettings::class,
            'optional' => true,
        ],
        [
            'key' => 'admin',
            'label' => 'Crea amministratore',
            'description' => 'Crea utente amministratore',
            'component' => CreateAdmin::class,
            'optional' => false,
        ],
        [
            'key' => 'finish',
            'label' => 'Fine',
            'description' => 'Completa la configurazione',
            'component' => Finish::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Server Requirements
    |--------------------------------------------------------------------------
    */
    /*
     * ⚠️ **Questa è l'unica lista dei requisiti: chi sta sotto viene respinto, e chi non c'è passa.**
     *
     * La leggono il passo «Requisiti del server» e il benvenuto del wizard, il ripiego dell'aggiornamento
     * e della sua pagina (`UpdateService::requisiti()`) e il comando `kondomanager:requisiti`, che la stampa
     * per `latest.json` e per il file di setup. I tre README la ripetono.
     *
     * Il minimo vero si legge da `composer.lock` — tutto Symfony chiede `>=8.4.1` — e fra le estensioni ci
     * sono quelle che i pacchetti di **runtime** dichiarano `ext-*` e che un PHP standard non garantisce.
     * `tests/Feature/System/RequisitiDichiaratiTest.php` rifà quel conto a ogni esecuzione della suite e
     * fallisce se questa lista scende sotto il vero. In più: `pdo_mysql` (il database), `curl` (il file
     * dell'aggiornamento e il file di setup scaricano il pacchetto con curl), `dom`, `simplexml`,
     * `xmlreader`, `xmlwriter` e `iconv` (l'importazione dei fogli di calcolo; su Debian e Ubuntu arrivano
     * a parte).
     *
     * `gd` mancava fino alla beta.77, e lo pretende **mpdf**, cioè il motore di ogni PDF del
     * programma: un hosting senza `gd` superava questo controllo e poi falliva su ogni stampa.
     */
    'requirements' => [
        'php' => '8.4.1',
        'extensions' => [
            'bcmath',
            'ctype',
            'curl',
            'dom',
            'fileinfo',
            'gd',
            'iconv',
            'intl',
            'json',
            'mbstring',
            'openssl',
            'pdo',
            'pdo_mysql',
            'simplexml',
            'tokenizer',
            'xml',
            'xmlreader',
            'xmlwriter',
            'zip',
        ],
        'permissions' => [
            'storage/' => 'writable',
            'bootstrap/cache/' => 'writable',
            'storage/app/' => 'writable',
            'storage/framework/' => 'writable',
            'storage/logs/' => 'writable',
            '.env' => 'writable',
        ],
        'environment' => [
            'production' => true,  // True for production, False for Local
            'debug' => false, // Set debug
            'database' => true,  // Ask for database details. Set to false if there is no database.
            'mail' => true,
        ],
        'link_storage' => true,  // True to link storage
        /*
        | Database Seeding Logic
        | Set 'enabled' to true to run seeders after migrations.
        | If 'classes' is empty, the default DatabaseSeeder will be executed.
        */
        'seeding' => [
            'enabled' => true,
            'classes' => [
                // \Database\Seeders\RoleAndPermissionSeeder::class,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Installer Options
    |--------------------------------------------------------------------------
    */
    'options' => [
        'verify_admin_email' => true, // Set to true to set the admin email as verified in the database
        'lock_file' => storage_path('installed.lock'),
        'progress_file' => storage_path('install-progress.json'),
        'redirect_after_install' => '/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Spatie Permission Integration
    |--------------------------------------------------------------------------
    */
    'spatie' => [
        'enabled' => true, // Set to false to disable role assignment
        'admin_role' => 'amministratore', // The role name to assign to the new admin
    ],

];

/*
|--------------------------------------------------------------------------
| INSTALLER_ENABLED: lo stesso interruttore, ma dall'ambiente
|--------------------------------------------------------------------------
|
| `run_installer` qui sopra è un letterale, e deve restarlo in quella forma: lo script che
| costruisce lo zip pubblicato lo porta a `true` sostituendo quella riga, e nel repository resta
| `false` (chi installa dai sorgenti non ha wizard, controllo aggiornamenti né aggiornamento
| automatico: sono le tre cose che leggono questa chiave).
|
| In un container il codice è dentro l'immagine e non si ritocca: l'interruttore arriva
| dall'ambiente. Se `INSTALLER_ENABLED` è presente vince sul letterale; se manca, vale il
| letterale e non cambia niente per nessuno. Vale anche per chi si autoospita e vuole un'opzione
| che sopravviva agli aggiornamenti: il `.env` è fra i file preservati, `config/` no.
*/
$installerEnabled = env('INSTALLER_ENABLED');

if ($installerEnabled !== null && $installerEnabled !== '') {
    $impostazioni['run_installer'] = filter_var($installerEnabled, FILTER_VALIDATE_BOOL);
}

return $impostazioni;
