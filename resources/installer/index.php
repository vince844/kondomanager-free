<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * KondoManager Auto-Update Engine - v14.2 Bridge (Root Aware)
 * QUESTO FILE È GESTITO DA GIT - NON CONTIENE HASH/URL HARDCODED
 * Funziona SOLO in modalità aggiornamento automatico via Laravel bridge
 * Posizione: resources/installer/index.php
 * Attivazione: copiato in public/km-update.php da UpdateService quando necessario
 * @version 14.2.0
 * @author KondoManager Team
 * @date 4 Novembre 2026
 *
 * IL FILE DI SCAMBIO
 * - Laravel lo scrive in storage/app/update_bridge.json della radice del progetto:
 *   contiene il token, e sta sotto storage/, che l'.htaccess del setup nega e che
 *   con la radice del sito su public/ è fuori dal web.
 * - Questo file lo cerca solo lì, nella radice del progetto: la cartella che
 *   contiene artisan, cioè la sua stessa dove la cartella pubblica coincide con la
 *   radice, altrimenti quella sopra. Un file con lo stesso nome in qualunque altra
 *   posizione non vale.
 *
 * CHI AVVIA L'AGGIORNAMENTO
 * - Lo avvia solo un invio (POST) con il token che Laravel ha scritto nel file di
 *   scambio, confrontato con hash_equals, finché il file di scambio non è scaduto
 *   (security.expires_at, letto una volta prima dello scarico).
 *   Un invio con un altro token riceve una pagina 403 e non tocca né il file di
 *   scambio, né questo file, né i file di lavoro di un aggiornamento in corso.
 * - La pagina aperta senza invio non avvia niente: rimanda alla dashboard e
 *   all'installatore a file singolo.
 * - Un errore durante l'aggiornamento chiude il ponte: il file di scambio si
 *   cancella, questo file si riduce alla firma 410 Gone che la finalizzazione
 *   riconosce, e la schermata indica l'installatore a file singolo. Si riparte
 *   dalla dashboard, che prepara un ponte nuovo.
 *
 * NOVITÀ v14.2 (rispetto alla v14.1)
 * 1. Un invio valido non si ferma se la pagina si chiude: l'aggiornamento è
 *    una sola richiesta, e senza ignore_user_abort PHP la interrompe alla
 *    prima scrittura dopo la chiusura, lasciando i file a metà. Resta la
 *    richiesta di non chiudere la pagina, ma chiuderla non è più un danno.
 * 2. Il blocco dei proxy fidati nel .env non porta più con sé le righe
 *    DB_CHARSET, DB_COLLATION e DB_ENGINE: servivano a MySQL 5.5, il
 *    programma richiede MySQL 5.7 o MariaDB 10.3 e usa utf8mb4 di serie.
 *    Dove un .env le ha già sotto un blocco nostro, le toglie
 *    UpgradePatchServiceProvider; quelle che l'installatore a file singolo
 *    scrive in un altro punto del .env restano.
 *
 * NOVITÀ v14.0 (rispetto alla v13.2 "Proxy Aware")
 * 1. La radice del progetto non è più __DIR__ ma arriva da paths.base dentro
 *    update_bridge.json, che Laravel scrive conoscendola con certezza. Fino alla
 *    v13.2 il bridge veniva copiato in base_path('index.php') e ogni percorso
 *    pendeva dalla cartella in cui si trovava: funziona solo dove la cartella
 *    pubblica coincide con la radice del progetto — gli hosting condivisi, grazie
 *    all'.htaccess. Su ogni installazione con il document root su public/ (VPS,
 *    container, vhost Apache, l'immagine Docker standard) il POST di avvio
 *    finiva sul front controller di Laravel e l'aggiornamento non partiva.
 *    Ora il file vive in public/km-update.php e sa dove sta il progetto.
 * 2. La radice si cerca in due cartelle esplicite, non con una ricerca, e il
 *    JSON in una posizione sola (vedi «Il file di scambio», sopra).
 * 3. Eliminati i percorsi relativi: backup, ripristino e patch del .env usavano
 *    la cartella di lavoro del processo, che ora non è più la radice — con il
 *    file in public/ avrebbero lavorato in silenzio sulla cartella sbagliata.
 * 4. Rimozione degli assets compilati della versione precedente da public/build,
 *    dopo l'health check (vedi il commento alla fase 6-bis per il perché
 *    dell'ordine).
 * 5. Autodistruzione con ripiego: se la cancellazione non riesce, il file si
 *    riscrive come 410 Gone con una firma che la finalizzazione riconosce.
 */

// ============================================================================
// 1. ENVIRONMENT OPTIMIZATION
// ============================================================================
if (function_exists('apache_setenv')) @apache_setenv('no-gzip', 1);
@ini_set('zlib.output_compression', 0);
@ini_set('implicit_flush', 1);
for ($i = 0; $i < ob_get_level(); $i++) { @ob_end_clean(); }
ob_implicit_flush(1);

$nonce = bin2hex(random_bytes(16));

header('Content-Encoding: none');
header('X-Accel-Buffering: no');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'unsafe-inline'; img-src 'self' data:;");

error_reporting(E_ALL);
ini_set('display_errors', 0);
@set_time_limit(900);
ini_set('memory_limit', '512M');

// ============================================================================
// 1-bis. IDENTITÀ VISIVA
// Lo stesso linguaggio delle schermate dell'aggiornamento nel gestionale: un
// riquadro con intestazione, corpo e barra in fondo, chiaro o scuro secondo il
// sistema di chi guarda. Il piè di pagina sta sotto il riquadro.
// Foglio unico condiviso dalle tre schermate (errore bridge, avvio, avanzamento).
// ============================================================================

$logo = <<<SVG
<span class="chipico" aria-hidden="true"><svg class="logo-svg" viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></span>
SVG;

$footer = <<<HTML
<p class="powered-footer">
    Powered by <a href="https://www.kondomanager.com" target="_blank" rel="noopener noreferrer">Kondomanager</a>
    &mdash;
    <a href="https://github.com/vince844/kondomanager-free" target="_blank" rel="noopener noreferrer">Software Open Source (AGPL-3.0) per la gestione condominiale</a>
</p>
HTML;

// Il rimando all'installatore a file singolo: la ripresa che vale anche quando il
// gestionale non risponde. Lo mostrano la schermata senza file di scambio, la
// pagina aperta senza invio, il rifiuto del token e la schermata d'errore.
$rimandoInstallatore = <<<HTML
<div class="hint">
    <strong>L'aggiornamento non riparte?</strong>
    <p>Puoi aggiornare con il <a href="https://kondomanager.com/docs/aggiornare-kondomanager.html#mano" target="_blank" rel="noopener">file standalone di setup</a>
    (sempre l'ultima versione ufficiale): va bene sia per una nuova installazione sia per
    aggiornarne una esistente &mdash; riconosce da solo il caso dalla presenza del file
    <span class="code">.env</span> e, in aggiornamento, <strong>preserva database, storage
    e configurazione</strong>, sostituendo i soli file di sistema. Al termine ti riporta su
    <span class="code">/system/upgrade/finalize</span>.</p>
</div>
HTML;

// Ciò che resta di questo file quando il ponte si chiude e non si può cancellare:
// le due firme che SystemUpgradeController::cleanupInstallerJunk() riconosce.
const PONTE_NEUTRALIZZATO = "<?php // KondoManager Auto-Update Engine\nheader('HTTP/1.1 410 Gone');\n";

/**
 * La pagina che non avvia niente: dice da dove si avvia l'aggiornamento e indica
 * l'installatore a file singolo, poi chiude la risposta.
 *
 * @param int    $codice codice HTTP della risposta
 * @param string $avviso il riquadro in testa (HTML già pronto)
 */
function paginaDiRimando(int $codice, string $avviso): void
{
    global $css, $logo, $footer, $rimandoInstallatore;

    http_response_code($codice);

    echo <<<HTML
    <!DOCTYPE html>
    <html lang="it">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>KondoManager &mdash; Motore di aggiornamento</title>
        <style>{$css}</style>
    </head>
    <body>
        <div class="installer-card">
            <div class="header">
                {$logo}
                <div>
                    <h1>Motore di aggiornamento</h1>
                    <p class="tagline">Questo file funziona solo in modalità aggiornamento automatico.</p>
                </div>
            </div>

            <div class="corpo">
                {$avviso}

                <p class="tagline">
                    Avvia l'aggiornamento dalla <a href="/system/upgrade">dashboard di Kondomanager</a>.
                </p>

                {$rimandoInstallatore}
            </div>
        </div>

        {$footer}
    </body>
    </html>
    HTML;

    exit;
}

$css = <<<CSS
:root { color-scheme: light dark; --bg: #f8fafc; --card: #ffffff; --b: #e2e8f0; --b2: #f1f5f9; --t: #0f172a; --t2: #334155; --t3: #64748b; --soft: #f8fafc;
  --am-bg: #fffbeb; --am-b: #fde68a; --am-t: #92400e; --em-bg: #ecfdf5; --em-b: #a7f3d0; --em-t: #065f46; --ro-bg: #fff1f2; --ro-b: #fecdd3; --ro-t: #9f1239; --sk-bg: #f0f9ff; --sk-b: #bae6fd; --sk-t: #075985; }
@media (prefers-color-scheme: dark) { :root { --bg: #020617; --card: #0f172a; --b: #1e293b; --b2: #1e293b; --t: #f8fafc; --t2: #cbd5e1; --t3: #94a3b8; --soft: #0b1222;
  --am-bg: #451a0333; --am-b: #78350f; --am-t: #fcd34d; --em-bg: #022c2233; --em-b: #065f46; --em-t: #6ee7b7; --ro-bg: #4c051933; --ro-b: #881337; --ro-t: #fda4af; --sk-bg: #082f4955; --sk-b: #075985; --sk-t: #7dd3fc; } }
* { box-sizing: border-box; }
body { font: 14px/1.5 ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Inter, Roboto, sans-serif; background: var(--bg); color: var(--t); min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; padding: 16px; margin: 0; }
.installer-card { background: var(--card); width: 100%; max-width: 560px; border: 1px solid var(--b); border-radius: 14px; box-shadow: 0 20px 50px rgba(15,23,42,.10); overflow: hidden; }
.header { padding: 18px 22px 14px; border-bottom: 1px solid var(--b2); display: flex; gap: 12px; align-items: flex-start; }
.chipico { width: 36px; height: 36px; border-radius: 9px; display: flex; align-items: center; justify-content: center; background: var(--t); color: var(--card); flex-shrink: 0; }
.logo-svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
h1 { font-size: 17px; font-weight: 600; color: var(--t); margin: 0; line-height: 1.35; }
.tagline { color: var(--t3); font-size: 13px; line-height: 1.5; margin: 2px 0 0; }
.corpo { padding: 16px 22px; display: flex; flex-direction: column; gap: 14px; }
.corpo > * { margin: 0; }
.intro-text { color: var(--t3); font-size: 13px; line-height: 1.6; }
.update-alert, .error-alert { border: 1px solid; border-radius: 10px; padding: 10px 12px; font-size: 13px; }
.update-alert { background: var(--sk-bg); border-color: var(--sk-b); color: var(--sk-t); }
.error-alert { background: var(--ro-bg); border-color: var(--ro-b); color: var(--ro-t); }
.progress-header { display: flex; justify-content: space-between; margin-bottom: 6px; font-size: 13px; }
#pct-text { font-weight: 700; font-variant-numeric: tabular-nums; }
.progress-track { background: var(--b2); height: 8px; border-radius: 99px; overflow: hidden; }
.progress-fill { background: var(--t); height: 100%; width: 0%; transition: width 0.4s ease; }
.progress-fill.error { background: var(--ro-t); }
.log-window { max-height: 240px; overflow-y: auto; font-size: 13px; color: var(--t2); }
.log-window:empty { display: none; }
.log-entry { display: flex; gap: 10px; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--b2); }
.log-entry:last-child { border-bottom: 0; color: var(--t); font-weight: 500; }
.icon-ok, .icon-err { width: 18px; height: 18px; border-radius: 50%; border: 1.5px solid; display: inline-flex; align-items: center; justify-content: center; font-size: 10px; flex-shrink: 0; }
.icon-ok { background: var(--em-bg); border-color: var(--em-b); color: var(--em-t); }
.icon-err { background: var(--ro-bg); border-color: var(--ro-b); color: var(--ro-t); }
#final-msg { font-size: 13px; color: var(--t2); }
#final-msg p { margin: 4px 0 0; }
.barra-fondo { padding: 12px 22px; border-top: 1px solid var(--b); background: var(--soft); font-size: 12px; color: var(--t3); }
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 32px; padding: 0 12px; background: var(--t); color: var(--card); border: 1px solid var(--t); border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; text-decoration: none; }
.btn:disabled { opacity: .4; cursor: not-allowed; }
a { color: var(--t); font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
a:hover { color: var(--t2); }
.code { background: var(--b2); padding: 1px 6px; border-radius: 6px; font-size: 0.92em; color: var(--t); font-weight: 600; }
.hint { background: var(--soft); border: 1px solid var(--b); border-radius: 10px; padding: 10px 12px; text-align: left; }
.hint strong { color: var(--t); font-size: 13px; }
.hint p { color: var(--t3); font-size: 12px; line-height: 1.6; margin: 4px 0 0; }
.powered-footer { width: 100%; max-width: 560px; text-align: center; color: var(--t3); font-size: 12px; margin: 0; padding: 0 8px; }
.powered-footer a { color: var(--t3); font-weight: 500; text-decoration: none; }
.powered-footer a:hover { color: var(--t); text-decoration: underline; }
CSS;

// ============================================================================
// 2. BRIDGE VALIDATION (CRITICAL)
// ============================================================================

function logTech(string $msg) {
    // Finché la radice non è nota si scrive accanto al file: serve a registrare
    // anche i guasti che avvengono PRIMA di sapere dove sia il progetto.
    $dir = defined('KM_ROOT') ? KM_ROOT : __DIR__;
    @file_put_contents($dir . '/install.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
}

// CRITICAL: This file REQUIRES a bridge to operate.
// Il file di scambio sta in FILE_DI_SCAMBIO della radice del progetto (vedi
// «Il file di scambio» in testa), e si cerca solo lì. La radice è la cartella
// che contiene artisan: quella di questo file, dove la cartella pubblica
// coincide con la radice, altrimenti quella sopra (di solito questo file vive
// dentro public/, dove artisan non c'è). Due cartelle esplicite, non una ricerca.
const FILE_DI_SCAMBIO = 'storage/app/update_bridge.json';

$radiceDelProgetto = null;

foreach ([__DIR__, dirname(__DIR__)] as $radiceCandidata) {
    if (is_file($radiceCandidata . '/artisan')) {
        $radiceDelProgetto = $radiceCandidata;
        break;
    }
}

$bridgeFile = $radiceDelProgetto !== null ? $radiceDelProgetto . '/' . FILE_DI_SCAMBIO : null;

if ($radiceDelProgetto === null) {
    logTech("FATAL: Project root not found - no artisan next to this file or in the folder above");
    paginaDiRimando(503, '<div class="error-alert">Radice del progetto non trovata: manca <span class="code">artisan</span> in questa cartella e in quella sopra.</div>');
}

if (!file_exists($bridgeFile)) {
    logTech("FATAL: Bridge file missing - cannot proceed");
    paginaDiRimando(503, '<div class="error-alert">File mancante: <span class="code">' . FILE_DI_SCAMBIO . '</span></div>');
}

$bridge = json_decode(file_get_contents($bridgeFile), true);

if (empty($bridge['package']['version'])) {
    logTech("FATAL: Invalid bridge structure");
    die("Bridge file corrupted. Regenerate from Laravel.");
}

// ============================================================================
// 3. CONFIGURATION (From Bridge)
// ============================================================================

// --- RADICE DEL PROGETTO ---------------------------------------------------
// Non si deduce e non si indovina: la scrive Laravel dentro il JSON, che è
// l'unico a saperla con certezza (base_path()). Le altre due possibilità sono
// ripieghi in ordine di attendibilità:
//   1. paths.base dal JSON, se punta ancora a un'installazione vera
//   2. la radice con artisan in cui si è trovato il JSON ($radiceDelProgetto, sopra)
// Il controllo su artisan serve al caso in cui l'installazione sia stata
// spostata dopo che il bridge era già stato preparato: meglio la posizione
// reale di un percorso assoluto ormai vecchio.
$rootFromBridge = $bridge['paths']['base'] ?? null;

if (is_string($rootFromBridge) && is_file(rtrim($rootFromBridge, '/') . '/artisan')) {
    define('KM_ROOT', rtrim($rootFromBridge, '/'));
} else {
    define('KM_ROOT', $radiceDelProgetto);
}

define('PACKAGE_URL',     $bridge['package']['url']);
define('PACKAGE_HASH',    $bridge['package']['hash']);
define('APP_VERSION',     $bridge['package']['version']);
define('MIN_PHP_VERSION', $bridge['requirements']['php'] ?? '8.4.1');

// Exclude items (preserved on server - NOT touched)
// Il file di scambio sta sotto storage/: lo copre la voce 'storage'.
$excludeItems = $bridge['package']['exclude'] ?? [
    '.env',
    'storage',
    'public/uploads',
    'public/storage',
    'install.log',
    'bootstrap/cache',
    '_km_safe_zone'
];

define('LOG_FILE', KM_ROOT . '/install.log');
define('ZIP_FILE', KM_ROOT . '/update_temp.zip');
define('TEMP_DIR', KM_ROOT . '/_update_temp_' . time());
define('BACKUP_DIR', KM_ROOT . '/_km_safe_zone');

$bridgeToken = $bridge['security']['token'] ?? null;

logTech("=== AUTO-UPDATE ENGINE v14.2 ===");
logTech("Project root: " . KM_ROOT);
logTech("Target version: " . APP_VERSION);
logTech("Package URL: " . PACKAGE_URL);
logTech("Package hash: " . substr(PACKAGE_HASH, 0, 16) . '...');
logTech("Excluded items: " . count($excludeItems));

// ============================================================================
// 4. LOCALIZATION
// ============================================================================

$langs = [
    'it' => [
        'title' => 'Aggiornamento sistema',
        'welcome' => 'Aggiornamento in corso',
        'tagline' => 'Versione di arrivo: v%s',
        'btn_text' => 'Avvia aggiornamento',
        'step_start' => 'Inizializzazione...',
        'step_down' => 'Download pacchetto v%s...',
        'step_down_prog' => 'Download: %s MB / %s MB',
        'step_hash' => 'Verifica integrità (SHA256)...',
        'step_backup' => 'Backup configurazione (.env)...',
        'step_unzip' => 'Estrazione archivio...',
        'step_install' => 'Applicazione aggiornamento...',
        'step_opcache' => 'Pulizia cache PHP (OPcache)...',
        'step_health' => 'Verifica integrità sistema...',
        'step_clean' => 'Pulizia file temporanei...',
        'step_done' => 'Aggiornamento completato!',
        'step_rollback' => 'ERRORE! Ripristino backup...',
        'err_generic' => 'Errore: %s',
        'err_csrf' => 'Token di sicurezza non valido.',
        'err_expired' => "L'avvio dell'aggiornamento è scaduto: riavvialo dalla dashboard.",
        'err_php' => 'Richiesto PHP %s o superiore (rilevato %s). Aggiorna PHP dal pannello hosting.',
        'msg_rollback_ok' => 'Backup ripristinato correttamente.',
        'msg_rollback_ko' => 'ATTENZIONE: Rollback fallito. Verifica manualmente.',
    ],
    'en' => [
        'title' => 'System update',
        'welcome' => 'Update in progress',
        'tagline' => 'Target version: v%s',
        'btn_text' => 'Start update',
        'step_start' => 'Initializing...',
        'step_down' => 'Downloading package v%s...',
        'step_down_prog' => 'Download: %s MB / %s MB',
        'step_hash' => 'Verifying integrity (SHA256)...',
        'step_backup' => 'Backing up configuration (.env)...',
        'step_unzip' => 'Extracting archive...',
        'step_install' => 'Applying update...',
        'step_opcache' => 'Clearing PHP cache (OPcache)...',
        'step_health' => 'System integrity check...',
        'step_clean' => 'Cleaning temporary files...',
        'step_done' => 'Update completed!',
        'step_rollback' => 'ERROR! Restoring backup...',
        'err_generic' => 'Error: %s',
        'err_csrf' => 'Invalid security token.',
        'err_expired' => 'The update launch has expired: start it again from the dashboard.',
        'err_php' => 'PHP %s or higher is required (detected %s). Please upgrade PHP.',
        'msg_rollback_ok' => 'Backup restored successfully.',
        'msg_rollback_ko' => 'WARNING: Rollback failed. Check manually.',
    ]
];

function getLang() {
    return substr($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'en', 0, 2) === 'it' ? 'it' : 'en';
}

/**
 * Traduzione con segnaposto.
 *
 * L'iniezione automatica di APP_VERSION è una comodità per le stringhe di tipo
 * "Versione di arrivo: v%s", ma va applicata SOLO quando il chiamante non passa
 * argomenti propri: prima scattava sempre, e produceva due difetti seri proprio
 * sul percorso d'errore dell'aggiornamento.
 *
 *   - `sprintf(t('err_generic'), $e->getMessage())` mostrava "Errore: 1.10.0-beta.x"
 *     al posto del guasto reale, che restava leggibile solo in install.log.
 *   - `t('err_php')` ha DUE segnaposto: con un solo argomento iniettato
 *     `vsprintf` solleva ValueError. Con display_errors=0 significa pagina
 *     bianca — e quel ramo si raggiunge quando l'hosting ha PHP troppo vecchio,
 *     cioè quando quel messaggio è l'unica cosa che serve leggere.
 *
 * Il pareggiamento finale degli argomenti rende la funzione incapace di
 * sollevare: in un aggiornatore, la schermata d'errore non può essere essa
 * stessa una fonte di errori fatali.
 */
function t(string $key, mixed ...$args) {
    global $langs;
    $txt = $langs[getLang()][$key] ?? $key;

    $needed = substr_count($txt, '%s');
    if ($needed === 0) return $txt;

    if (empty($args)) $args = [APP_VERSION];
    $args = array_pad(array_slice($args, 0, $needed), $needed, '');

    return vsprintf($txt, $args);
}

// ============================================================================
// 5. HELPER FUNCTIONS
// ============================================================================

function safeRmdir(string $dir) {
    if (!is_dir($dir)) return false;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $op = $file->isDir() ? 'rmdir' : 'unlink';
        @$op($file->getRealPath());
    }
    return @rmdir($dir);
}

function performRollback() {
    logTech("ROLLBACK: Initiated");
    if (!is_dir(BACKUP_DIR)) {
        logTech("ROLLBACK: No backup found");
        return false;
    }
    
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(BACKUP_DIR, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    foreach ($items as $item) {
        $rel = substr($item->getPathname(), strlen(BACKUP_DIR) + 1);
        $target = KM_ROOT . '/' . $rel;
        
        if ($item->isDir()) {
            if (!is_dir($target)) @mkdir($target, 0755, true);
        } else {
            @copy($item->getPathname(), $target);
        }
    }
    
    logTech("ROLLBACK: Completed");
    return true;
}

function sendProgress(float|int $pct, string $msg, string $status='current', bool $replace=false) {
    global $nonce;
    $pct = round($pct);
    $msg = addslashes($msg);
    $rep = $replace ? 'true' : 'false';
    echo "<script nonce='{$nonce}'>updateProgress({$pct}, '{$msg}', '{$status}', {$rep});</script>";
    echo str_repeat(' ', 4096);
    if (ob_get_level() > 0) ob_flush();
    flush();
}

/**
 * Chiude il ponte: cancella il file di scambio e riduce questo file alla firma
 * 410 Gone, che la finalizzazione riconosce e rimuove. Da qui l'aggiornamento
 * riparte solo dalla dashboard, che prepara un ponte nuovo, o dall'installatore
 * a file singolo.
 */
function chiudiIlPonte(string $bridgeFile): void
{
    if (file_exists($bridgeFile) && @unlink($bridgeFile)) {
        logTech("Bridge file removed");
    }

    if (@file_put_contents(__FILE__, PONTE_NEUTRALIZZATO) !== false) {
        // La versione compilata di questo file esce dalla cache degli script
        // (OPcache), anche dove i file non si ricontrollano.
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(__FILE__, true);
        }
        logTech("Installer closed: neutralised in place (410 Gone)");
    } else {
        logTech("WARNING: Installer could not be neutralised");
    }
}

// ============================================================================
// 6. UI (GET Request)
// ============================================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $avviso = version_compare(PHP_VERSION, MIN_PHP_VERSION, '<')
        ? '<div class="error-alert">' . t('err_php', MIN_PHP_VERSION, PHP_VERSION) . '</div>'
        : '<div class="update-alert">' . t('tagline', APP_VERSION) . '</div>';

    paginaDiRimando(200, $avviso);
}

// ============================================================================
// 6-bis. IL TOKEN (POST Request)
// ============================================================================
// Il ponte accetta solo il token che Laravel ha scritto nel file di scambio.
// Il confronto vuole due stringhe (hash_equals solleva TypeError su un array) e
// un token del file di scambio non vuoto. Un invio rifiutato riceve la pagina di
// rimando con 403 e non tocca nessun file: né il file di scambio, né questo, né
// i file di lavoro di un aggiornamento in corso.
$postedToken = $_POST['token'] ?? null;

$tokenValido = is_string($bridgeToken) && $bridgeToken !== ''
    && is_string($postedToken)
    && hash_equals($bridgeToken, $postedToken);

if (!$tokenValido) {
    logTech("Rejected: token does not match the bridge file");
    paginaDiRimando(403, '<div class="error-alert">' . t('err_csrf') . '</div>');
}

// Da qui l'aggiornamento è partito: la pagina che lo ha avviato può chiudersi (la scheda
// chiusa, il timeout del server web o del proxy), ma l'esecuzione deve arrivare in fondo.
// Senza questa riga PHP si accorge della pagina chiusa alla prima scrittura (le righe di
// avanzamento) e interrompe lo script fra due passi: la copia dei file resta a metà, il
// rollback e l'autodistruzione, che stanno nel catch e in una funzione di chiusura
// registrata più sotto, non partono. Sta dopo il confronto del token perché una pagina
// aperta senza invio, o un invio rifiutato, non avviano niente e non devono cambiare
// come PHP tratta la loro risposta.
ignore_user_abort(true);

// ============================================================================
// 7. EXECUTION (POST Request) - UI AGGIORNATA STYLE V12.4
// ============================================================================
?>
<!DOCTYPE html>
<html lang="<?= getLang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= t('title') ?></title>
    <style><?= $css ?></style>
</head>
<body>
    <div class="installer-card">
        <div class="header">
            <?= $logo ?>
            <div>
                <h1><?= t('welcome') ?></h1>
                <p class="tagline"><?= t('tagline') ?></p>
            </div>
        </div>

        <div class="corpo">
            <div class="progress-container">
                <div class="progress-header">
                    <span>Avanzamento</span>
                    <span id="pct-text">0%</span>
                </div>
                <div class="progress-track">
                    <div class="progress-fill" id="progress-bar"></div>
                </div>
            </div>

            <div class="log-window" id="log-box"></div>
            <div id="final-msg" style="display:none; text-align:center;"></div>
        </div>

        <div class="barra-fondo">Non chiudere questa pagina fino al completamento.</div>
    </div>

    <?= $footer ?>

<script nonce="<?= $nonce ?>">
function updateProgress(p, m, s, replaceLast = false) {
    const bar = document.getElementById('progress-bar');
    const pctText = document.getElementById('pct-text');
    const log = document.getElementById('log-box');
    bar.style.width = p + '%';
    pctText.innerText = Math.round(p) + '%';
    if (replaceLast && log.lastElementChild) {
        log.lastElementChild.innerHTML = '• ' + m;
    } else {
        const entry = document.createElement('div');
        entry.className = 'log-entry';
        let icon = '•';
        if (s === 'success') icon = '<span class="icon-ok">✓</span>';
        if (s === 'error') icon = '<span class="icon-err">✕</span>';
        entry.innerHTML = icon + ' ' + m;
        log.appendChild(entry);
        log.scrollTop = log.scrollHeight;
    }
    if (s === 'error') {
        bar.classList.add('error');
    }
}
function showFinal(url) {
    const el = document.getElementById('final-msg');
    el.style.display = 'block';
    el.innerHTML = '<p style="color:#16a34a; font-weight:bold;">Operazione completata.</p><p>Reindirizzamento in corso...<br>Se non vieni reindirizzato, <a href="'+url+'">clicca qui</a>.</p>';
}
function showFailure(html) {
    const el = document.getElementById('final-msg');
    el.style.display = 'block';
    el.innerHTML = html;
}
</script>

<?php
flush();

$backupCreated = false;

try {
    // La scadenza del file di scambio si legge una volta, qui, prima dello scarico:
    // l'esecuzione può durare fino a 15 minuti (set_time_limit) e il file di scambio
    // ne vale 10, quindi rileggerla durante la corsa fermerebbe un aggiornamento
    // partito in tempo. Senza scadenza leggibile il file di scambio vale come scaduto.
    $scadenza = $bridge['security']['expires_at'] ?? null;

    if (!is_int($scadenza) || time() > $scadenza) {
        throw new Exception(t('err_expired'));
    }

    sendProgress(5, t('step_start'));

    // ============================================================================
    // PHASE 1: DOWNLOAD
    // ============================================================================
    
    if (version_compare(PHP_VERSION, MIN_PHP_VERSION, '<')) {
        throw new Exception(t('err_php', MIN_PHP_VERSION, PHP_VERSION));
    }

    sendProgress(10, t('step_down', APP_VERSION));
    
    $fp = fopen(ZIP_FILE, 'wb');
    $ch = curl_init(PACKAGE_URL);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 600,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => function($r, $ds, $d) {
            if ($ds > 0) {
                static $last = 0;
                $current = $d / 1048576;
                if ($current - $last >= 1) {
                    $pct = 10 + ($d / $ds) * 30;
                    $msg = sprintf("Download: %.1f MB / %.1f MB", $current, $ds/1048576);
                    sendProgress($pct, $msg, 'current', true);
                    $last = $current;
                }
            }
        }
    ]);
    
    if (!curl_exec($ch)) {
        $error = curl_error($ch);
        fclose($fp);
        @unlink(ZIP_FILE);
        throw new Exception("Download failed: {$error}");
    }
    
    fclose($fp);
    
    logTech("Download completed: " . filesize(ZIP_FILE) . " bytes");

    // ============================================================================
    // PHASE 2: INTEGRITY CHECK
    // ============================================================================
    
    sendProgress(40, t('step_hash'));
    
    $calculated = hash_file('sha256', ZIP_FILE);
    
    if (!hash_equals(PACKAGE_HASH, $calculated)) {
        logTech("Hash mismatch - Expected: " . PACKAGE_HASH);
        logTech("Hash mismatch - Calculated: " . $calculated);
        @unlink(ZIP_FILE);
        throw new Exception("Security error: Hash mismatch!");
    }
    
    logTech("Integrity verified");

    // ============================================================================
    // PHASE 3: BACKUP (Minimal - Only .env)
    // ============================================================================
    
    sendProgress(45, t('step_backup'));
    
    @mkdir(BACKUP_DIR, 0755, true);
    
    // Percorsi espliciti, non relativi: la cartella di lavoro del processo e'
    // quella di QUESTO file, che dalla 1.10 sta dentro public/ e quindi non e'
    // la radice. Con i percorsi relativi il backup del .env non veniva fatto e
    // il ripristino piu' sotto non trovava nulla, in silenzio.
    if (file_exists(KM_ROOT . '/.env')) {
        @copy(KM_ROOT . '/.env', BACKUP_DIR . '/.env');
        logTech("Backed up: .env (" . filesize(KM_ROOT . '/.env') . " bytes)");
    }
    
    $backupCreated = true;

    // ============================================================================
    // PHASE 4: EXTRACTION
    // ============================================================================
    
    sendProgress(50, t('step_unzip'));
    
    $zip = new ZipArchive();
    if ($zip->open(ZIP_FILE) !== true) {
        throw new Exception("Cannot open ZIP archive");
    }
    
    @mkdir(TEMP_DIR, 0755, true);
    $zip->extractTo(TEMP_DIR);
    $zip->close();
    
    logTech("Extraction completed");

    // ============================================================================
    // PHASE 5: DEPLOYMENT (with Exclude Logic)
    // ============================================================================
    
    sendProgress(70, t('step_install'));
    
    // Detect ZIP structure
    $sourceDir = TEMP_DIR;
    $files = array_diff(scandir(TEMP_DIR), ['.', '..', '__MACOSX']);
    
    if (count($files) === 1 && is_dir(TEMP_DIR . '/' . reset($files))) {
        $sourceDir = TEMP_DIR . '/' . reset($files);
        logTech("Nested structure detected: " . reset($files));
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    $deployed = 0;
    $skipped = 0;
    
    foreach ($iterator as $item) {
        $relativePath = substr($item->getPathname(), strlen($sourceDir) + 1);
        
        if (str_starts_with($relativePath, '__MACOSX')) continue;
        
        // Check exclude items
        $isExcluded = false;
        foreach ($excludeItems as $excluded) {
            if ($relativePath === $excluded || str_starts_with($relativePath, $excluded . '/')) {
                $isExcluded = true;
                break;
            }
        }
        
        if ($isExcluded) {
            $skipped++;
            if ($skipped <= 5) logTech("SKIPPED: {$relativePath}");
            continue;
        }
        
        $targetPath = KM_ROOT . '/' . $relativePath;
        
        if ($item->isDir()) {
            if (!is_dir($targetPath)) @mkdir($targetPath, 0755, true);
        } else {
            $targetDir = dirname($targetPath);
            if (!is_dir($targetDir)) @mkdir($targetDir, 0755, true);
            
            if (file_exists($targetPath)) {
                @chmod($targetPath, 0777);
                @unlink($targetPath);
            }
            
            if (@copy($item->getPathname(), $targetPath)) {
                @chmod($targetPath, 0644);
                $deployed++;
            } else {
                logTech("WARNING: Failed to deploy {$relativePath}");
            }
        }
    }
    
    logTech("Deployment: {$deployed} files deployed, {$skipped} excluded");

    // ============================================================================
    // PHASE 6: POST-INSTALL
    // ============================================================================
    
    sendProgress(85, t('step_opcache'));
    
    if (function_exists('opcache_reset')) {
        @opcache_reset();
        logTech("OPcache reset successful");
    }

    sendProgress(88, t('step_health'));
    
    $criticalFiles = ['artisan', 'public/index.php', 'config/app.php'];
    $missing = [];
    
    foreach ($criticalFiles as $file) {
        if (!file_exists(KM_ROOT . '/' . $file)) {
            $missing[] = $file;
        }
    }
    
    if (!empty($missing)) {
        throw new Exception("Critical files missing: " . implode(', ', $missing));
    }
    
    logTech("Health check passed");

    // ============================================================================
    // PHASE 6-bis: ASSETS DELLA VERSIONE PRECEDENTE
    // ============================================================================
    // Vite mette l'hash del contenuto nel nome dei file compilati: quelli della
    // versione precedente non vengono sovrascritti da quelli nuovi e nessuno li
    // toglie. Il sito serve comunque quelli giusti — il manifest è aggiornato —
    // ma la cartella cresce a ogni aggiornamento (su un caso reale beta.46 →
    // beta.50 erano 375 file morti).
    //
    // Gira QUI, dopo l'health check, e non prima del deploy: svuotare
    // public/build in anticipo significherebbe che un aggiornamento interrotto a
    // metà lascia il sito senza alcun asset, cioè una pagina bianca al posto di
    // una versione vecchia ma funzionante. Le tre guardie (il pacchetto deve
    // avere la sua public/build col manifest, e il manifest dev'essere arrivato)
    // fanno sì che nel dubbio non si cancelli niente.
    $buildSrc = $sourceDir . '/public/build';
    $buildDst = KM_ROOT . '/public/build';

    if (is_dir($buildSrc) && is_file($buildSrc . '/manifest.json') && is_file($buildDst . '/manifest.json')) {
        $attesi = [];
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($buildSrc, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        ) as $f) {
            if ($f->isFile()) $attesi[substr($f->getPathname(), strlen($buildSrc) + 1)] = true;
        }

        // Prima si elenca, poi si cancella: modificare l'albero mentre lo si
        // percorre è il modo classico per saltare qualche voce.
        $daRimuovere = [];
        $cartelle = [];
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($buildDst, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        ) as $f) {
            if ($f->isDir()) { $cartelle[] = $f->getPathname(); continue; }
            $rel = substr($f->getPathname(), strlen($buildDst) + 1);
            if (!isset($attesi[$rel])) $daRimuovere[] = $f->getPathname();
        }

        $rimossi = 0;
        foreach ($daRimuovere as $p) if (@unlink($p)) $rimossi++;
        foreach ($cartelle as $d) @rmdir($d); // fallisce da sé se non è vuota

        logTech("Stale assets removed from public/build: {$rimossi}");
    } else {
        logTech("Stale asset cleanup skipped: build folder or manifest missing");
    }

    // ============================================================================
    // PHASE 7: CLEANUP
    // ============================================================================
    
    sendProgress(95, t('step_clean'));
    
    safeRmdir(TEMP_DIR);
    @unlink(ZIP_FILE);

    // PULIZIA FILE OBSOLETI (Vecchie versioni)
    $obsoletePaths = [
        KM_ROOT . '/tests',
        KM_ROOT . '/docs',
        KM_ROOT . '/docker',
        KM_ROOT . '/index.php.installed',
    ];

    foreach ($obsoletePaths as $path) {
        if (is_dir($path)) {
            safeRmdir($path);
            logTech("Removed obsolete directory: " . basename($path));
        } elseif (file_exists($path)) {
            @unlink($path);
            logTech("Removed obsolete file: " . basename($path));
        }
    }
    
    // Laravel cache clearing
    //
    // Si cancella TUTTO ciò che finisce in .php dentro bootstrap/cache, e non un
    // elenco di nomi. L'elenco c'era, ed era sbagliato: conteneva `routes.php`,
    // che è il nome usato da Laravel fino alla 6 — dalla 7 la cache delle rotte
    // si chiama `routes-v7.php`. Restavano quindi sul server, da prima
    // dell'aggiornamento, `routes-v7.php`, `events.php` e `settings.php`.
    //
    // Il costo non è teorico: se `bootstrap/cache` è preservato dal deploy, i file
    // restano quelli di prima e il risultato è codice nuovo con la tabella delle
    // rotte vecchia — `route:list` fallisce cercando un controller che non esiste
    // più, e le rotte nate nella versione nuova non esistono. Chi aggiorna dal
    // pannello non ha una console per accorgersene né per uscirne.
    //
    // ⚠️ Se sia preservato **non lo decide questo file**: l'elenco delle esclusioni
    // arriva dal bridge (`$bridge['package']['exclude']`, riga 226), cioè dal
    // `latest.json` remoto; la lista qui sotto è solo il ripiego per quando il
    // bridge non ne porta una. Quindi `bootstrap/cache` è escluso davvero soltanto
    // se sta anche nel `latest.json` della release — da verificare a ogni rilascio.
    // ✅ Verificato il 27/08/2026 sul manifest pubblicato della 1.10.0: `bootstrap/cache`
    //    c'è. Quindi la cartella è davvero preservata, e questa cancellazione toglie i
    //    file della versione precedente.
    // In entrambi i casi la cancellazione qui è giusta: se la cartella è preservata
    // toglie i file vecchi, se è sovrascritta toglie quelli appena depositati, che
    // sono comunque cache da rifare.
    //
    // Tutti questi file sono rigenerabili: Laravel li ricostruisce da solo alla
    // prima richiesta (`PackageManifest::build()` per packages/services) o al
    // prossimo `optimize`. Il `.gitignore` della cartella non è un `.php` e
    // sopravvive. Un elenco scritto a mano invece invecchia in silenzio ogni
    // volta che il framework rinomina un file, ed è già successo una volta.
    $cacheDir = KM_ROOT . '/bootstrap/cache';
    $cleared = 0;

    // `scandir()` e non `glob()`: glob interpreta il percorso come uno SCHEMA, quindi
    // su un'installazione il cui percorso contiene una parentesi quadra — es.
    // /home/utente/km[test] — restituisce un array vuoto anche con i file tutti lì, e
    // la pulizia non avverrebbe, in silenzio. Sarebbe una regressione rispetto al
    // vecchio codice a nomi letterali, che in quel percorso funzionava. Misurato.
    foreach (is_dir($cacheDir) ? (scandir($cacheDir) ?: []) : [] as $nome) {
        if (substr($nome, -4) !== '.php') {
            continue;
        }

        if (@unlink("{$cacheDir}/{$nome}")) {
            $cleared++;
            logTech("Cleared Laravel cache: {$nome}");
        }
    }

    logTech("Cleared {$cleared} Laravel cache files");
    
    // View cache
    $viewDir = KM_ROOT . '/storage/framework/views';
    if (is_dir($viewDir)) {
        $viewsCleared = 0;
        foreach (glob("{$viewDir}/*.php") as $view) {
            if (@unlink($view)) $viewsCleared++;
        }
        logTech("Cleared {$viewsCleared} compiled views");
    }
    
    // Restore .env
    if (file_exists(BACKUP_DIR . '/.env')) {
        @copy(BACKUP_DIR . '/.env', KM_ROOT . '/.env');
        logTech("Restored: .env");

        // ------------------------------------------------------------------
        // PROXY FIDATI
        // ------------------------------------------------------------------
        // Un .env che non nomina TRUSTED_PROXIES riceve lo stesso blocco che
        // scrive UpgradePatchServiceProvider: TRUSTED_PROXIES=PRIVATE_SUBNETS,
        // che config/trustedproxy.php espande nelle sole reti private e loopback.

        $envContent = file_get_contents(KM_ROOT . '/.env');
        
        // Verifica se la variabile manca (evita duplicati)
        if (strpos($envContent, 'TRUSTED_PROXIES') === false) {
            
            // 1. Rilevamento Nome (Altervista, ecc.)
            $host = $_SERVER['HTTP_HOST'] ?? '';
            $isRestricted = (@disk_free_space(KM_ROOT) === false) || 
                            (strpos($host, 'altervista') !== false) ||
                            (strpos($host, '.av') !== false) ||
                            (strpos($host, 'infinityfree') !== false) ||
                            (strpos($host, 'rf.gd') !== false) || 
                            (strpos($host, 'netsons') !== false);

            // 2. Rilevamento Tecnico (Proxy Headers)
            $isBehindProxy = !empty($_SERVER['HTTP_X_FORWARDED_FOR']) || 
                             !empty($_SERVER['HTTP_X_FORWARDED_PROTO']) || 
                             !empty($_SERVER['HTTP_CF_CONNECTING_IP']);

            if ($isRestricted || $isBehindProxy) {
                logTech("Upgrade Patch: Proxy environment detected ($host) - Writing TRUSTED_PROXIES=PRIVATE_SUBNETS");

                $patch  = "\n\n# --- KondoManager: proxy fidati (scritto automaticamente) ---\n";
                $patch .= "# Serve dietro un reverse proxy (hosting condiviso, nginx/apache davanti a php-fpm)\n";
                $patch .= "# perché Laravel riconosca https e l'indirizzo IP reale di chi visita.\n";
                $patch .= "# PRIVATE_SUBNETS si fida solo di proxy su reti private o loopback: da internet non è\n";
                $patch .= "# falsificabile. Se il tuo proxy ha un IP pubblico, scrivi qui la sua lista esplicita.\n";
                $patch .= "TRUSTED_PROXIES=PRIVATE_SUBNETS\n";

                // Nessuna riga DB_CHARSET, DB_COLLATION o DB_ENGINE: fino alla v14.1 si
                // aggiungevano qui sotto, per MySQL 5.5. Portavano la connessione a utf8
                // (3 byte per carattere) e ogni tabella creata mentre c'erano nasceva
                // utf8, mentre config/database.php usa utf8mb4 di serie. I motori richiesti
                // (MySQL 5.7, MariaDB 10.3) hanno già utf8mb4 e ROW_FORMAT=DYNAMIC.

                file_put_contents(KM_ROOT . '/.env', $patch, FILE_APPEND);
            } else {
                logTech("Upgrade Patch: Standard environment - No changes needed to .env");
            }
        } else {
            logTech("Upgrade Patch: TRUSTED_PROXIES already defined - Skipping patch"); 
        }
    }
    
    safeRmdir(BACKUP_DIR);
    
    // Remove bridge
    if (file_exists($bridgeFile)) {
        @unlink($bridgeFile);
        logTech("Bridge file removed");
    }

    // ============================================================================
    // PHASE 8: SELF-DESTRUCT
    // ============================================================================
    
    register_shutdown_function(function() {
        if (@unlink(__FILE__)) {
            logTech("Installer self-destructed");
            return;
        }

        // Se i permessi non consentono la cancellazione, il file resta
        // raggiungibile dal web: senza più il JSON mostrerebbe per sempre la
        // schermata "bridge mancante". Lo si neutralizza sul posto, e la firma
        // qui sotto è quella che SystemUpgradeController::cleanupInstallerJunk()
        // cerca per rimuoverlo alla finalizzazione.
        @file_put_contents(__FILE__, PONTE_NEUTRALIZZATO);
        logTech("Installer self-destruct failed: neutralised in place (410 Gone)");
    });

    sendProgress(100, t('step_done'), 'success');
    
    $redirect = '/system/upgrade/finalize';
    echo "<script nonce='{$nonce}'>showFinal('{$redirect}'); setTimeout(() => { window.location.href = '{$redirect}'; }, 2500);</script>";

} catch (\Throwable $e) {
    // \Throwable e non solo \Exception: PHP 8.4 solleva \Error/\TypeError/\ValueError
    // in punti imprevisti, e quelli NON discendono da \Exception. Con display_errors=0
    // un errore del genere ucciderebbe lo script in silenzio a metà aggiornamento,
    // dando l'impressione che i file si scarichino ma non si venga mai reindirizzati —
    // e senza far scattare il rollback qui sotto. Stesso irrobustimento già applicato
    // al setup standalone.
    logTech("FATAL ERROR: " . $e->getMessage());
    sendProgress(100, t('err_generic', $e->getMessage()), 'error');
    
    if ($backupCreated) {
        sendProgress(100, t('step_rollback'), 'error');
        if (performRollback()) {
            logTech("Rollback successful");
        } else {
            logTech("Rollback failed");
        }
    }
    
    @unlink(ZIP_FILE);
    if (isset($tempDir) && is_dir($tempDir)) {
        safeRmdir($tempDir);
    }

    // Un errore chiude il ponte (vedi chiudiIlPonte) e la schermata dice da dove
    // si riparte: la dashboard, o l'installatore a file singolo se il gestionale
    // non risponde.
    chiudiIlPonte($bridgeFile);

    $ripresa = '<p class="tagline" style="text-align:center">Per riprovare, avvia di nuovo l\'aggiornamento dalla '
        . '<a href="/system/upgrade">dashboard di Kondomanager</a>.</p>' . $rimandoInstallatore;
    $ripresaJs = json_encode($ripresa, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo "<script nonce='{$nonce}'>showFailure({$ripresaJs});</script>";
}
?>
</body>
</html>