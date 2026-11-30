<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * `kondomanager:battito`: lo stato dell'installazione, in soli numeri, mandato a chi la ospita.
 *
 * Parte solo con le due variabili che chi ospita mette nell'ambiente (`KM_SAAS_URL`, `KM_FLEET_TOKEN`): chi si installa il programma da sé non
 * manda niente. Solo in https, con tempi brevi, senza seguire reindirizzamenti; non fallisce mai e non legge la risposta. Sette campi: versione,
 * commit, code in attesa e fallite, migrazioni da applicare, unità immobiliari, spazio dei documenti. Nessun nome, indirizzo o dominio.
 *
 * ## Cosa questo file NON copre
 *
 * La registrazione nel pianificatore (`routes/console.php`) e l'altra parte della conversazione.
 */

use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Immobile;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

const BDI_TOKEN = 'segreto-del-battito-0123456789';

beforeEach(function () {
    Cache::flush();
    config([
        'kondomanager.battito_url' => 'https://flotta.example/',
        'kondomanager.battito_token' => BDI_TOKEN,
    ]);
});

/** `config/kondomanager.php` riletto con queste variabili d'ambiente (`null` = assente). */
function bdiConfigurazioneCon(array $ambiente): array
{
    $prima = [];
    foreach ($ambiente as $chiave => $valore) {
        $prima[$chiave] = [$_ENV[$chiave] ?? null, $_SERVER[$chiave] ?? null];
        if ($valore === null) {
            unset($_ENV[$chiave], $_SERVER[$chiave]);
        } else {
            $_ENV[$chiave] = $_SERVER[$chiave] = $valore;
        }
    }

    try {
        return require config_path('kondomanager.php');
    } finally {
        foreach ($prima as $chiave => [$env, $server]) {
            unset($_ENV[$chiave], $_SERVER[$chiave]);
            if ($env !== null) {
                $_ENV[$chiave] = $env;
            }
            if ($server !== null) {
                $_SERVER[$chiave] = $server;
            }
        }
    }
}

it('legge l\'indirizzo e il token dalle due variabili d\'ambiente, e di serie sono vuoti', function () {
    $senza = bdiConfigurazioneCon(['KM_SAAS_URL' => null, 'KM_FLEET_TOKEN' => null]);
    $con = bdiConfigurazioneCon(['KM_SAAS_URL' => 'https://flotta.example', 'KM_FLEET_TOKEN' => BDI_TOKEN]);

    expect((string) $senza['battito_url'])->toBe('')
        ->and((string) $senza['battito_token'])->toBe('')
        ->and($con['battito_url'])->toBe('https://flotta.example')
        ->and($con['battito_token'])->toBe(BDI_TOKEN);
});

it('senza una delle due variabili non parte niente', function (?string $url, ?string $token) {
    Http::fake();
    config(['kondomanager.battito_url' => $url, 'kondomanager.battito_token' => $token]);

    expect(Artisan::call('kondomanager:battito'))->toBe(0);
    Http::assertNothingSent();
})->with([
    'nessuna delle due' => [null, null],
    'solo l\'indirizzo' => ['https://flotta.example', null],
    'solo il token' => [null, BDI_TOKEN],
    'indirizzo vuoto' => ['', BDI_TOKEN],
]);

it('con le due variabili manda una richiesta sola, con il token nell\'intestazione e i soli sette campi', function () {
    $opzioni = [];
    Http::fake(function (Request $richiesta, array $o) use (&$opzioni) {
        $opzioni = $o;

        return Http::response(['status' => 'acknowledged'], 200);
    });

    $condominio = Condominio::factory()->create();
    foreach (['1', '2'] as $interno) {
        Immobile::create(['condominio_id' => $condominio->id, 'nome' => "Interno {$interno}", 'interno' => $interno]);
    }
    $autore = User::factory()->create();
    Documento::create(['name' => 'd', 'path' => 'documenti/x.pdf', 'mime_type' => 'application/pdf', 'file_size' => 4096, 'is_published' => true, 'is_approved' => true, 'created_by' => $autore->id]);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

    expect(Artisan::call('kondomanager:battito'))->toBe(0);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $richiesta) {
        $dati = $richiesta->data();

        return $richiesta->method() === 'POST'
            && $richiesta->url() === 'https://flotta.example/api/v1/fleet/heartbeat'
            && $richiesta->hasHeader('Authorization', 'Bearer '.BDI_TOKEN)
            && $richiesta->hasHeader('Accept', 'application/json')
            && array_keys($dati) === ['versione', 'commit', 'code_in_attesa', 'code_fallite', 'migrazioni_pendenti', 'unita_immobiliari', 'storage_bytes']
            && $dati['versione'] === config('app.version')
            && $dati['commit'] === null
            && $dati['code_in_attesa'] === 1
            && $dati['code_fallite'] === 1
            && $dati['migrazioni_pendenti'] === false
            && $dati['unita_immobiliari'] === 2
            && $dati['storage_bytes'] === 4096;
    });

    // Tempi brevi e nessun reindirizzamento seguito: il battito non rallenta niente e il token non va altrove.
    expect($opzioni['connect_timeout'] ?? null)->toBe(2)
        ->and($opzioni['timeout'] ?? null)->toBe(3)
        ->and($opzioni['allow_redirects'] ?? null)->toBeFalse();
});

it('dice che ci sono migrazioni da applicare quando una manca nel registro', function () {
    Http::fake();
    DB::table('migrations')->where('id', DB::table('migrations')->max('id'))->delete();

    Artisan::call('kondomanager:battito');

    Http::assertSent(fn (Request $richiesta) => $richiesta->data()['migrazioni_pendenti'] === true);
});

it('nessun campo porta un nome, un indirizzo email o un dominio', function () {
    Http::fake();
    config(['app.url' => 'https://studio-riservato.example', 'app.name' => 'Studio Riservato']);
    Condominio::factory()->create(['nome' => 'Condominio Segreto', 'indirizzo' => 'Via Nascosta 7']);
    User::factory()->create(['name' => 'Persona Riservata', 'email' => 'persona.riservata@example.org']);

    Artisan::call('kondomanager:battito');

    Http::assertSent(function (Request $richiesta) {
        $corpo = $richiesta->body();
        foreach (['studio-riservato', 'Studio Riservato', 'Condominio Segreto', 'Via Nascosta', 'Persona Riservata', 'persona.riservata'] as $vietato) {
            if (str_contains($corpo, $vietato)) {
                return false;
            }
        }

        return true;
    });
});

it('in http non manda niente: il token non viaggia in chiaro', function (string $indirizzo) {
    Http::fake();
    config(['kondomanager.battito_url' => $indirizzo]);

    expect(Artisan::call('kondomanager:battito'))->toBe(0);
    Http::assertNothingSent();
})->with(['http://flotta.example', 'ftp://flotta.example', 'flotta.example', 'https:///senza-host']);

it('un reindirizzamento non si segue', function () {
    Http::fake(['*' => Http::response('', 302, ['Location' => 'https://altrove.example/x'])]);

    expect(Artisan::call('kondomanager:battito'))->toBe(0);
    Http::assertSentCount(1);
});

it('un errore o una risposta negativa non sollevano, scrivono una riga di registro all\'ora e non il token', function (string $caso) {
    Http::fake(function () use ($caso) {
        if ($caso === 'rete') {
            throw new ConnectionException('cURL error 28: tempo scaduto verso https://flotta.example con '.BDI_TOKEN);
        }

        return Http::response(['error' => 'no'], 429);
    });
    Log::spy();

    expect(Artisan::call('kondomanager:battito'))->toBe(0)
        ->and(Artisan::call('kondomanager:battito'))->toBe(0);

    Log::shouldHaveReceived('warning')->once()->withArgs(function (...$argomenti) {
        return ! str_contains(json_encode($argomenti), BDI_TOKEN);
    });

    // Dopo un'ora si può scrivere di nuovo.
    $this->travel(61)->minutes();
    Artisan::call('kondomanager:battito');
    Log::shouldHaveReceived('warning')->twice();
})->with(['rete', 'risposta 429']);
