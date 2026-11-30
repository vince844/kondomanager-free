<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Support\Pianificatore\LavoriRecuperabili;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Il recupero dei lavori saltati: un portatile chiuso alle 04:00 UTC non fa il controllo degli aggiornamenti; alla prima `schedule:run` dopo, il recupero
 * lo esegue una volta sola. Cinque lavori a orario si recuperano; quelli di ogni minuto o di ogni cinque minuti no. Il promemoria delle convocazioni si legge
 * con il fuso di Roma. Un lavoro che gira all'ora giusta scrive il suo segno: niente doppio giro.
 *
 * Che cosa NON copre: il contenitore fermo a cavallo di un orario (si prova con l'immagine vera).
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake();
});

/** Conta le partenze di un lavoro pianificato, agganciandosi a lui. */
function rdlConta(string $nome): object
{
    $conto = new stdClass();
    $conto->n = 0;
    $evento = collect(app(Schedule::class)->events())->firstWhere('description', $nome);
    expect($evento)->not->toBeNull($nome);
    $evento->before(function () use ($conto) {
        $conto->n++;
    });

    return $conto;
}

test('i cinque lavori a orario si recuperano; il battito, la pubblicazione delle programmate e il sigillo no; il recupero è registrato dopo tutti, prima del blocco del ripristino', function () {
    expect(LavoriRecuperabili::NOMI)->toBe(['check-updates', 'system-prune', 'pulizia-cache-scaduta', 'conserva-registro-modifiche', 'promemoria-convocazioni']);
    $nomi = collect(app(Schedule::class)->events())->pluck('description')->all();
    expect($nomi)->toContain('recupero-lavori-saltati', 'battito')
        ->and(end($nomi))->toBe('recupero-lavori-saltati');
});

test('ultimo controllo degli aggiornamenti ieri alle 03:00 UTC, adesso le 09:10: il recupero lo esegue una volta; al giro dopo non lo riesegue', function () {
    $this->travelTo(Carbon::parse('2026-12-02 09:10:00', 'UTC'));
    LavoriRecuperabili::segna('check-updates', Carbon::parse('2026-12-01 03:00:00', 'UTC'));
    $conto = rdlConta('check-updates');

    $this->artisan('schedule:run')->assertSuccessful();
    expect($conto->n)->toBe(1)
        ->and(LavoriRecuperabili::ultimoGiro('check-updates')?->getTimestamp())->toBe(now()->getTimestamp());

    $this->travel(1)->minutes();
    $this->artisan('schedule:run')->assertSuccessful();
    expect($conto->n)->toBe(1);
});

test('saltato tre giorni di fila: una sola esecuzione', function () {
    $this->travelTo(Carbon::parse('2026-12-05 09:10:00', 'UTC'));
    LavoriRecuperabili::segna('check-updates', Carbon::parse('2026-12-01 04:00:00', 'UTC'));
    $conto = rdlConta('check-updates');

    $this->artisan('schedule:run')->assertSuccessful();
    $this->travel(1)->minutes();
    $this->artisan('schedule:run')->assertSuccessful();

    expect($conto->n)->toBe(1);
});

test('il promemoria delle convocazioni si legge con il fuso di Roma', function () {
    // Le 08:15 di Roma sono le 07:15 UTC. Ieri è girato alle 08:30 UTC; adesso sono le 07:20 UTC: quello di oggi è saltato.
    $this->travelTo(Carbon::parse('2026-12-02 07:20:00', 'UTC'));
    LavoriRecuperabili::segna('promemoria-convocazioni', Carbon::parse('2026-12-01 08:30:00', 'UTC'));
    $conto = rdlConta('promemoria-convocazioni');

    $this->artisan('schedule:run')->assertSuccessful();

    expect($conto->n)->toBe(1);
});

test('un lavoro che gira all\'ora giusta scrive il suo segno: il recupero non lo rifà nello stesso giro', function () {
    $this->travelTo(Carbon::parse('2026-12-02 04:00:00', 'UTC'));
    LavoriRecuperabili::segna('check-updates', Carbon::parse('2026-12-01 04:00:00', 'UTC'));
    $conto = rdlConta('check-updates');

    $this->artisan('schedule:run')->assertSuccessful();

    expect($conto->n)->toBe(1);
});

test('la prima volta, senza un segno, il recupero scrive il segno e non esegue niente', function () {
    $this->travelTo(Carbon::parse('2026-12-02 09:10:00', 'UTC'));
    $conto = rdlConta('check-updates');

    $this->artisan('schedule:run')->assertSuccessful();

    expect($conto->n)->toBe(0)
        ->and(LavoriRecuperabili::ultimoGiro('check-updates'))->not->toBeNull();
});

test('dubbio 5: lo svuotamento delle cache alla fine di un aggiornamento non toglie i segni del recupero', function () {
    $quando = now()->subDays(2);
    LavoriRecuperabili::segna('check-updates', $quando);

    app(\App\Services\System\SystemFinalizer::class)->clearSystemCaches();

    expect(LavoriRecuperabili::ultimoGiro('check-updates')?->getTimestamp())->toBe($quando->getTimestamp());
});
