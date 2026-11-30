<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Console\Commands;

use App\Services\UpdateService;
use Illuminate\Console\Command;

/**
 * I requisiti del server, presi dall'unica lista (`config/installer.php`), da portare dove il programma non arriva: il blocco
 * `requirements` di `latest.json`, che la pagina di aggiornamento delle installazioni vecchie legge, e con `--php` le due righe del
 * file di setup a file singolo. Si incollano, non si riscrivono a mano. Non scrive niente.
 */
class RequisitiCommand extends Command
{
    protected $signature = 'kondomanager:requisiti
                            {--php : Le righe PHP per il file di setup, invece del blocco per latest.json}';

    protected $description = 'Stampa i requisiti del server (PHP ed estensioni) per latest.json e per il file di setup';

    public function handle(): int
    {
        $requisiti = UpdateService::requisiti();

        if ($this->option('php')) {
            $estensioni = implode(', ', array_map(fn (string $e) => "'{$e}'", $requisiti['extensions']));
            $this->line("define('MIN_PHP_VERSION', '{$requisiti['php']}');");
            $this->line("\$requiredExt = [{$estensioni}];");

            return self::SUCCESS;
        }

        $this->line('"requirements": '.json_encode($requisiti, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
