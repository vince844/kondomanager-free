<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * `kondomanager:stats` (1.11.0-beta.33): i numeri dell'installazione per chi la ospita. Il test
 * fissa le chiavi del JSON — sono ciò che uno script legge — e che i conteggi contino le cose
 * giuste: i dimostrativi a parte, i byte dalla colonna `file_size`.
 */

use App\Models\Condominio;
use App\Models\Documento;
use App\Models\User;
use App\Services\Documenti\SpazioDocumenti;
use App\Support\DiarioDellAvvio;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

it('stampa un JSON con le chiavi attese e i conteggi giusti', function () {
    Condominio::factory()->count(2)->create(['is_demo' => false]);
    Condominio::factory()->create(['is_demo' => true]);
    $autore = User::factory()->create();
    foreach ([1000, 2500] as $byte) {
        Documento::create(['name' => 'd', 'path' => 'documenti/'.$byte.'.pdf', 'mime_type' => 'application/pdf', 'file_size' => $byte, 'is_published' => true, 'is_approved' => true, 'created_by' => $autore->id]);
    }
    config(['kondomanager.limite_condomini' => 5, 'kondomanager.limite_spazio_mb' => 100]);

    Artisan::call('kondomanager:stats', ['--json' => true]);
    $json = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($json))->toBe(['versione', 'condomini', 'condomini_dimostrativi', 'unita', 'documenti', 'byte_documenti', 'limite_condomini', 'limite_spazio_mb', 'disco_documenti', 'documenti_stato', 'ultimo_avvio'])
        ->and($json['condomini'])->toBe(2)
        ->and($json['condomini_dimostrativi'])->toBe(1)
        ->and($json['documenti'])->toBe(2)
        ->and($json['byte_documenti'])->toBe(3500)
        ->and($json['limite_condomini'])->toBe(5)
        ->and($json['limite_spazio_mb'])->toBe(100)
        ->and($json['disco_documenti'])->toBe('local')
        ->and($json['versione'])->toBe(config('app.version'));
});

it('il limite di spazio è in byte, e zero o assente vuol dire nessun limite', function () {
    config(['kondomanager.limite_spazio_mb' => 0]);
    expect(app(SpazioDocumenti::class)->limiteByte())->toBeNull();

    config(['kondomanager.limite_spazio_mb' => 2]);
    expect(app(SpazioDocumenti::class)->limiteByte())->toBe(2 * 1024 * 1024);

    config()->offsetUnset('kondomanager');
    expect(app(SpazioDocumenti::class)->limiteByte())->toBeNull();
});

// ─── Coda 625: l'ultimo avvio del contenitore ─────────────────────────────────────────────────────────────────

/** Un diario con un avvio fermo a un passo, con le righe d'errore che i numeri non devono portare. */
function statsDiarioFallito(): DiarioDellAvvio
{
    $file = sys_get_temp_dir().'/km-stats-avvio-'.uniqid().'.json';
    file_put_contents($file, json_encode(['avvii' => [['versione' => '1.12.0', 'inizio' => '2026-11-30T02:12:00+00:00', 'fine' => '2026-11-30T02:12:20+00:00', 'esito' => 'fallito', 'passi' => [
        ['nome' => 'Aggiornamento del database', 'inizio' => '2026-11-30T02:12:10+00:00', 'fine' => '2026-11-30T02:12:20+00:00', 'esito' => 'fallito', 'codice' => 1, 'uscita' => ['SQLSTATE riga riservata']],
    ]]]]));

    test()->fileDelDiario = $file;

    return new DiarioDellAvvio($file);
}

afterEach(fn () => isset($this->fileDelDiario) ? @unlink($this->fileDelDiario) : null);

it('porta l\'ultimo avvio, senza le righe d\'errore; senza diario è null', function () {
    Artisan::call('kondomanager:stats', ['--json' => true]);
    expect(json_decode(Artisan::output(), true)['ultimo_avvio'])->toBeNull();

    $this->app->instance(DiarioDellAvvio::class, statsDiarioFallito());
    Artisan::call('kondomanager:stats', ['--json' => true]);
    $uscita = Artisan::output();

    expect(json_decode($uscita, true)['ultimo_avvio'])->toMatchArray(['versione' => '1.12.0', 'passo' => 'Aggiornamento del database', 'esito' => 'fallito', 'codice' => 1])
        ->and($uscita)->not->toContain('riservata');

    // Senza --json la tabella si stampa lo stesso.
    expect(Artisan::call('kondomanager:stats'))->toBe(0);
    expect(Artisan::output())->toContain('Aggiornamento del database');
});

it('se il database non risponde dice comunque l\'ultimo avvio, ed esce con errore', function () {
    // È il caso del contenitore fermo perché la password del database è sbagliata: l'ultimo avvio serve proprio lì.
    $this->app->instance(DiarioDellAvvio::class, statsDiarioFallito());
    config(['database.connections.assente' => ['driver' => 'sqlite', 'database' => '/percorso/che/non/esiste.sqlite', 'prefix' => ''], 'database.default' => 'assente']);
    DB::setDefaultConnection('assente');

    try {
        $codice = Artisan::call('kondomanager:stats', ['--json' => true]);
        $json = json_decode(Artisan::output(), true);
    } finally {
        config(['database.default' => 'sqlite']);
        DB::setDefaultConnection('sqlite');
    }

    expect($codice)->toBe(1)
        ->and($json['versione'])->toBe(config('app.version'))
        ->and($json['ultimo_avvio']['passo'])->toBe('Aggiornamento del database')
        ->and($json['errore'])->toContain('database')
        ->and($json)->not->toHaveKey('condomini');
});
