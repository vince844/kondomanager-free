<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il diario dell'avvio del container (Coda 625): storage/logs/avvio.json, gli ultimi dieci avvii con i loro passi. Lo chiama
 * avvio.sh; lo legge App\Support\DiarioDellAvvio.
 *
 * Non avvia il programma: serve proprio quando il database è spento o il programma non parte. Carica il solo autoloader per
 * leggere la versione da config/app.php. Il file sta in storage/logs, quindi sul volume e fuori dai backup.
 *
 * Comandi: `nuovo`, `inizio <passo>`, `fatto <passo>`, `fallito <passo> <codice>` (l'uscita del passo arriva da stdin),
 * `processi <passo>` (l'ultimo passo, subito prima di supervisor: da qui l'avvio è riuscito).
 */

const AVVII_TENUTI = 10;
const RIGHE_TENUTE = 30;

/** I segreti dell'ambiente: nelle righe d'errore diventano `***`. */
const SEGRETI = ['DB_PASSWORD', 'APP_KEY', 'INSTALL_ADMIN_PASSWORD', 'MAIL_PASSWORD', 'AWS_SECRET_ACCESS_KEY', 'KM_FLEET_TOKEN'];

$radice = rtrim(getenv('KM_RADICE') ?: dirname(__DIR__, 2), '/');
$cartella = $radice.'/storage/logs';
$file = $cartella.'/avvio.json';
$comando = $argv[1] ?? '';
$nome = $argv[2] ?? '';
$adesso = date('c');

if (! in_array($comando, ['nuovo', 'inizio', 'fatto', 'fallito', 'processi'], true) || ($comando !== 'nuovo' && $nome === '')) {
    fwrite(STDERR, "diario-avvio.php: comando non riconosciuto.\n");
    exit(2);
}

$diario = leggi($file);

if ($comando === 'nuovo' || $diario['avvii'] === []) {
    $diario['avvii'][] = ['versione' => versione(), 'inizio' => $adesso, 'fine' => null, 'esito' => null, 'passi' => []];
    $diario['avvii'] = array_slice($diario['avvii'], -AVVII_TENUTI);
}

if ($comando !== 'nuovo') {
    $avvio = &$diario['avvii'][count($diario['avvii']) - 1];

    if ($comando === 'inizio' || $comando === 'processi') {
        $avvio['passi'][] = ['nome' => $nome, 'inizio' => $adesso, 'fine' => null, 'esito' => null];
    }

    if ($comando === 'processi') {
        $avvio['fine'] = $adesso;
        $avvio['esito'] = 'riuscito';
    }

    if ($comando === 'fatto' || $comando === 'fallito') {
        $ultimo = count($avvio['passi']) - 1;
        if ($ultimo < 0 || $avvio['passi'][$ultimo]['nome'] !== $nome) {
            $avvio['passi'][] = ['nome' => $nome, 'inizio' => $adesso, 'fine' => null, 'esito' => null];
            $ultimo++;
        }
        $avvio['passi'][$ultimo]['fine'] = $adesso;
        $avvio['passi'][$ultimo]['esito'] = $comando;

        if ($comando === 'fallito') {
            $avvio['passi'][$ultimo]['codice'] = (int) ($argv[3] ?? 1);
            $avvio['passi'][$ultimo]['uscita'] = righe((string) stream_get_contents(STDIN));
            $avvio['fine'] = $adesso;
            $avvio['esito'] = 'fallito';
        }
    }
    unset($avvio);
}

if (! scrivi($cartella, $file, $diario)) {
    fwrite(STDERR, "diario-avvio.php: {$file} non si scrive.\n");
    exit(1);
}

/** @return array{avvii: list<array<string, mixed>>} un file assente, rotto o che è un collegamento si ricomincia da zero */
function leggi(string $file): array
{
    if (! is_file($file) || is_link($file)) {
        return ['avvii' => []];
    }
    $letto = json_decode((string) @file_get_contents($file), true);
    $avvii = is_array($letto) && is_array($letto['avvii'] ?? null)
        ? array_values(array_filter($letto['avvii'], fn ($a) => is_array($a) && is_array($a['passi'] ?? null)))
        : [];

    return ['avvii' => $avvii];
}

/** Si scrive in un file nuovo e poi lo si mette al posto di quello di prima: mai a metà, e mai attraverso un collegamento. */
function scrivi(string $cartella, string $file, array $diario): bool
{
    if (! is_dir($cartella) && ! @mkdir($cartella, 0775, true) && ! is_dir($cartella)) {
        return false;
    }
    $json = json_encode($diario, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $nuovo = $cartella.'/.avvio-'.bin2hex(random_bytes(6));
    $h = @fopen($nuovo, 'x');
    if ($h === false) {
        return false;
    }
    $scritto = fwrite($h, $json."\n") !== false;
    fclose($h);
    @chmod($nuovo, 0644);

    if (! $scritto || ! @rename($nuovo, $file)) {
        @unlink($nuovo);

        return false;
    }

    return true;
}

/** @return list<string> le ultime righe dell'uscita di un passo, senza segreti e senza i codici dei colori */
function righe(string $uscita): array
{
    $uscita = (string) preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', $uscita);
    foreach (SEGRETI as $variabile) {
        $valore = getenv($variabile);
        if (is_string($valore) && strlen($valore) >= 3) {
            $uscita = str_replace($valore, '***', $uscita);
        }
    }
    $uscita = (string) preg_replace('/(password=)[^\s;&\'"]+/i', '$1***', $uscita);
    $righe = array_values(array_filter(array_map('rtrim', explode("\n", $uscita)), fn (string $r) => $r !== ''));

    return array_map(fn (string $r) => substr($r, 0, 500), array_slice($righe, -RIGHE_TENUTE));
}

function versione(): ?string
{
    $codice = dirname(__DIR__, 2);
    if (! is_file($codice.'/vendor/autoload.php') || ! is_file($codice.'/config/app.php')) {
        return null;
    }
    try {
        require_once $codice.'/vendor/autoload.php';
        $configurazione = require $codice.'/config/app.php';

        return ($configurazione['version'] ?? '') !== '' ? (string) $configurazione['version'] : null;
    } catch (Throwable) {
        return null;
    }
}
