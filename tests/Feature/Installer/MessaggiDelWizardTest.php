<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 760 (3), (4) e (6) — il wizard parla italiano (o inglese) e non mostra testi di sistema.
 *
 * La pagina del wizard non chiede l'accesso: un errore di SQL o di un file non ci deve arrivare così com'è (nomi di
 * percorsi, la query con l'impronta della password). Le connessioni al database hanno tre frasi, una per causa; i guasti
 * senza una frase propria portano un riferimento, e il dettaglio sta nel registro.
 */

use App\Livewire\Installer\CreateAdmin;
use App\Livewire\Installer\InstallerWizard;
use App\Services\Installer\ControlloDatabaseVuoto;
use App\Services\Installer\CreaAmministratore;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;

function mdwFrase(Throwable $e, string $fase = ''): string
{
    $wizard = new InstallerWizard;
    $wizard->stepKey = 'environment';
    $proprieta = new ReflectionProperty($wizard, 'faseDelPasso');
    $proprieta->setValue($wizard, $fase);

    return (new ReflectionMethod($wizard, 'friendlyErrorMessage'))->invoke($wizard, $e);
}

function mdwQuery(string $messaggio): QueryException
{
    return new QueryException('mysql', 'insert into `users` (`password`) values (?)', ['$2y$12$improntasegreta'], new PDOException($messaggio));
}

beforeEach(function () {
    config(['app.debug' => false]);
    App::setLocale('it');
});

it('dice quale guasto di connessione, con una frase italiana per ognuno', function () {
    $credenziali = mdwFrase(mdwQuery("SQLSTATE[HY000] [1045] Access denied for user 'kondo'@'localhost'"), 'migrazioni');
    $database = mdwFrase(mdwQuery("SQLSTATE[HY000] [1049] Unknown database 'kondo'"));
    $irraggiungibile = mdwFrase(new PDOException('SQLSTATE[HY000] [2002] Connection refused'));

    expect($credenziali)->toBe(__('installer.errors.database_credenziali', [], 'it'))->toContain('password')
        ->and($database)->toBe(__('installer.errors.database_inesistente', [], 'it'))
        ->and($irraggiungibile)->toBe(__('installer.errors.database_irraggiungibile', [], 'it'))
        ->and(array_unique([$credenziali, $database, $irraggiungibile]))->toHaveCount(3);
});

it('in inglese le frasi sono in inglese', function () {
    App::setLocale('en');

    expect(mdwFrase(mdwQuery("SQLSTATE[HY000] [1045] Access denied for user 'kondo'@'localhost'")))
        ->toBe(__('installer.errors.database_credenziali', [], 'en'))->toContain('user name or password');
});

it('un guasto senza frase propria porta il riferimento, senza percorsi', function () {
    $frase = mdwFrase(new RuntimeException('/var/www/km/storage/framework: il file non è scrivibile'));

    expect($frase)->not->toContain('/var/www')->toMatch('/[0-9A-F]{6}/');
});

it('le migrazioni, i dati iniziali e il file .env hanno la loro frase, senza il testo di sistema', function (string $fase, string $chiave) {
    $frase = mdwFrase(mdwQuery("SQLSTATE[42S01]: Base table or view already exists: 1050 Table 'users' already exists"), $fase);

    expect($frase)->toBe(__("installer.errors.{$chiave}", [], 'it'))->not->toContain('SQLSTATE')->not->toContain('users');
})->with([
    'le migrazioni' => ['migrazioni', 'migrazioni'],
    'i dati iniziali' => ['seeder', 'seeder'],
    'il file .env' => ['env', 'env'],
]);

it('la frase del database non vuoto resta com\'è', function () {
    expect(mdwFrase(new DomainException('Il database «km» non è vuoto.'), 'migrazioni'))->toBe('Il database «km» non è vuoto.');
});

it('il controllo del database apre la connessione anche sul database che il wizard ha già preparato', function () {
    config(['database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);

    expect(fn () => app(ControlloDatabaseVuoto::class)->controllaCredenziali(
        ['host' => 'h', 'port' => 1, 'database' => '/percorso/che/non/esiste.sqlite', 'username' => 'u', 'password' => 'p'],
        preparatoDalWizard: true,
    ))->toThrow(Exception::class);
});

it('l\'amministratore che non si crea non mostra il testo del database', function () {
    $this->mock(CreaAmministratore::class, fn ($m) => $m->shouldReceive('esegui')->andThrow(mdwQuery('SQLSTATE[23000]: Integrity constraint violation')));

    Livewire::test(CreateAdmin::class)
        ->set('name', 'Mario Rossi')->set('email', 'mario@esempio.it')->set('password', 'segreta-01')->set('password_confirmation', 'segreta-01')
        ->call('completeStep')
        ->assertDispatched('wizard.error', fn (string $nome, array $dati) => ! str_contains($dati[0]['message'], 'SQLSTATE')
            && ! str_contains($dati[0]['message'], 'improntasegreta') && preg_match('/[0-9A-F]{6}/', $dati[0]['message']) === 1);
});

it('«Fine» dice che cosa fa il cron, senza promettere l\'emissione delle rate', function (string $lingua, string $promessaFalsa) {
    expect(__('installer.steps.finish.guide', [], $lingua))->not->toMatch($promessaFalsa)->toContain('cron');
})->with([
    'it' => ['it', '/emissione|rate\b|scadenze/iu'],
    'en' => ['en', '/billing|rate\b|deadlines/i'],
]);

it('la guida del cron nomina la pagina e l\'interruttore come si chiamano nel programma', function (string $lingua) {
    $pagina = __('impostazioni.dialogs.cron_settings_title', [], $lingua);
    $interruttore = __('impostazioni.dialogs.enable_external_scheduler_title', [], $lingua);
    $guida = __('installer.finish.cron_guide.subtitle', [], $lingua).' '.__('installer.finish.cron_guide.webhook_step1', [], $lingua);

    expect(__('installer.finish.cron_guide.subtitle', [], $lingua))->toContain($pagina)
        ->and(__('installer.finish.cron_guide.webhook_step1', [], $lingua))->toContain($pagina)->toContain($interruttore)
        ->and($guida)->not->toContain('> Cron');
})->with(['it', 'en']);
