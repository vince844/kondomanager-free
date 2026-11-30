<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il flusso che costruisce e pubblica l'immagine, e le stack Docker di sviluppo
 *
 * Prove statiche di `.github/workflows/immagine.yml` (Code 388, 768 e 236): le azioni su Node 24, la versione dentro l'immagine
 * uguale al tag, il primo avvio, l'aggiornamento dalla versione pubblicata e un avvio che non riesce, tutti prima del push. Più
 * le due stack di sviluppo (Node 22, Coda 388) e i compose (Coda 760, punto 10).
 *
 * ## Che cosa non copre
 *
 * Il flusso eseguito: gira su GitHub, a mano dalla pagina «Actions» o a ogni tag.
 */

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

function fiFlusso(): array
{
    return Yaml::parseFile(base_path('.github/workflows/immagine.yml'));
}

/** @return array<string, array<string, mixed>> i passi del flusso, per nome (o per azione), nell'ordine */
function fiPassi(): array
{
    $passi = [];
    foreach (fiFlusso()['jobs']['immagine']['steps'] as $passo) {
        $passi[$passo['name'] ?? $passo['uses']] = $passo;
    }

    return $passi;
}

function fiScript(string $passo): string
{
    $passi = fiPassi();
    expect($passi)->toHaveKey($passo);

    return (string) ($passi[$passo]['run'] ?? '');
}

it('le azioni del flusso sono alle versioni per Node 24 o più nuove', function () {
    $minime = ['actions/checkout' => 7, 'docker/setup-buildx-action' => 4, 'docker/build-push-action' => 7, 'docker/login-action' => 4];

    $usate = collect(fiFlusso()['jobs']['immagine']['steps'])->pluck('uses')->filter()->values();
    expect($usate->map(fn ($u) => explode('@', $u)[0])->sort()->values()->all())->toBe(collect($minime)->keys()->sort()->values()->all());

    foreach ($usate as $azione) {
        [$nome, $versione] = explode('@', $azione);
        expect((int) ltrim($versione, 'v'))->toBeGreaterThanOrEqual($minime[$nome]);
    }
});

it('il checkout porta tutta la storia, e a mano si può scegliere da quale versione aggiornare', function () {
    $flusso = fiFlusso();
    $checkout = collect($flusso['jobs']['immagine']['steps'])->first(fn ($p) => str_starts_with($p['uses'] ?? '', 'actions/checkout'));

    expect($checkout['with']['fetch-depth'] ?? null)->toBe(0)
        ->and($flusso['on']['workflow_dispatch']['inputs'] ?? [])->toHaveKey('da_versione');
});

it('le prove vengono tutte prima del login e del push', function () {
    $ordine = array_keys(fiPassi());
    $indice = fn (string $nome) => array_search($nome, $ordine, true);

    foreach (['Versione dentro l\'immagine', 'GD legge i JPG', 'Primo avvio vero, con installazione dalle variabili', 'Aggiornamento dalla versione pubblicata', 'Avvio che non riesce'] as $passo) {
        expect($indice($passo))->not->toBeFalse($passo)->toBeLessThan($indice('Login su ghcr.io'));
    }
    expect($indice('Login su ghcr.io'))->toBeLessThan($indice('Push'));
});

it('su un tag la versione di config/app.php, di package.json e le novità sono quelle del tag', function () {
    $script = fiScript('Versione dentro l\'immagine');

    expect($script)->toContain('GITHUB_REF_NAME#v')->toContain('GITHUB_REF_TYPE')->toContain('exit 1')
        ->toContain('package.json')->toContain('resources/data/changelogs/')->toContain('::warning::');

    // Il PHP che gira dentro l'immagine, eseguito qui sui sorgenti: dice la versione del programma.
    preg_match("/-r '\n(.*?)\n\s*'\)/s", $script, $php);
    expect($php)->not->toBeEmpty();
    $processo = new Process([PHP_BINARY, '-r', $php[1]], base_path());
    $processo->mustRun();

    expect(explode(' ', trim($processo->getOutput()))[0])->toBe(config('app.version'));
});

it('il primo avvio aspetta fino a cinque minuti, e si ferma prima se l\'avvio è fermo', function () {
    $script = fiScript('Primo avvio vero, con installazione dalle variabili');

    expect($script)->toContain('seq 1 150')->toContain('sleep 2')->toContain('avvio non riuscito')->toContain('stats --json');
});

it('l\'aggiornamento parte dalla versione pubblicata, sugli stessi database e volume, e non salta niente', function () {
    $script = fiScript('Aggiornamento dalla versione pubblicata');

    expect($script)->toContain('versionsort.suffix=-beta')->toContain('docker pull "$IMMAGINE:$da"')->toContain('CREATE DATABASE kondo_agg')
        ->toContain('km-agg-storage:/var/www/storage')->toContain("'SALTATO|FAIL'")->toContain('kondomanager:stats --json')
        ->and(substr_count($script, 'attendi_up km-agg'))->toBe(2);
});

it('un avvio che non riesce lascia il contenitore acceso, con 503, la causa e il diario', function () {
    $script = fiScript('Avvio che non riesce');

    expect($script)->toContain('DB_PASSWORD=sbagliata')->toContain('{{.State.Running}}')->toContain('{"status":"avvio non riuscito"}')
        ->toContain("rifiuta l'accesso")->toContain('AVVIO FERMO al passo “Database e installazione”')
        ->toContain('storage/logs/avvio.json')->toContain('"passo": "Database e installazione"');
});

it('Coda 388 — nessun Dockerfile del repository usa più Node 20', function (string $file, string $linea) {
    $dockerfile = File::get(base_path($file));

    expect($dockerfile)->not->toMatch('/setup_20\.x|node:20/')->toContain($linea);
})->with([
    'l\'immagine di produzione' => ['Dockerfile', 'node:22-bookworm-slim'],
    'la stack di sviluppo' => ['docker/standard/Dockerfile', 'setup_22.x'],
    'FrankenPHP' => ['docker/frankenphp/Dockerfile', 'setup_22.x'],
]);

it('Coda 760 (10) — i compose non promettono Octane e non dichiarano volumi che nessuno monta', function (string $file) {
    $compose = Yaml::parseFile(base_path($file));
    $montati = collect($compose['services'])->flatMap(fn ($s) => $s['volumes'] ?? [])->map(fn ($v) => explode(':', $v)[0])->unique();

    expect(File::get(base_path($file)))->not->toContain('APP_RUNTIME')->not->toContain('Octane')
        ->and(array_values(array_diff(array_keys($compose['volumes'] ?? []), $montati->all())))->toBe([]);
})->with(['docker-compose.yml', 'docker-compose-franken.yml']);

it('Coda 760 (10) — le guide di sviluppo dicono FrankenPHP nel modo classico, senza Octane', function (string $lingua) {
    expect(File::get(base_path("docs/docker_local_dev.{$lingua}.md")))->not->toContain('Laravel Octane')->toContain('Octane');
})->with(['it', 'en', 'es', 'pt']);
