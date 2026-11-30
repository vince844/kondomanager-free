<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # L'avvio del contenitore dice dove si ferma e resta acceso (Coda 236 e 625)
 *
 * Qui gira l'entrypoint vero (`docker/production/entrypoint.sh`) con `sh` e con `dash`, che è lo `sh` dell'immagine, in una
 * cartella temporanea. Al posto dei programmi che sul computer di chi prova non ci sono (`runuser`, `chown`, `nginx`,
 * `supervisord`) e di `artisan` ci sono comandi finti che annotano le chiamate; il diario lo scrive lo script vero, con il PHP
 * vero, e lo legge la classe che lo mostra nella pagina e in `kondomanager:stats`.
 *
 * ## Che cosa non copre
 *
 * `runuser`, `supervisord` e `nginx` veri, e il comportamento di Docker con `HEALTHCHECK` e `restart`: si provano nel flusso
 * dell'immagine, con il passo «Avvio che non riesce».
 */

use App\Support\DiarioDellAvvio;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/** Una radice finta del contenitore, con i comandi finti in `bin/`. */
function eafAmbiente(): string
{
    $radice = sys_get_temp_dir().'/km-avvio-'.uniqid();
    File::ensureDirectoryExists($radice.'/bin');
    File::ensureDirectoryExists($radice.'/radice/public/storage');

    // `runuser -u www-data -- comando`: le tre parole si tolgono. `php artisan X` non parte: si annota e, se è il comando da far
    // fallire, risponde con un errore che porta anche la password dell'ambiente.
    File::put($radice.'/bin/runuser', <<<'SH'
#!/bin/sh
shift 3
if [ "$1" = php ] && [ "$2" = artisan ]; then
    shift 2
    echo "$@" >> "$EAF_CARTELLA/artisan.log"
    if [ "$1" = "${EAF_FALLISCE:-nessuno}" ]; then
        echo "riga di errore di $1"
        echo "password=in-chiaro DB_PASSWORD vale $DB_PASSWORD" >&2
        exit 3
    fi
    exit 0
fi
if [ "$1" = php ]; then
    shift
    exec "$EAF_PHP" "$@"
fi
exec "$@"
SH);
    foreach (['nginx', 'supervisord'] as $nome) {
        File::put($radice."/bin/{$nome}", "#!/bin/sh\necho \"\$@\" >> \"\$EAF_CARTELLA/{$nome}.log\"\n");
    }
    File::put($radice.'/bin/chown', "#!/bin/sh\nexit 0\n");
    foreach (['runuser', 'nginx', 'supervisord', 'chown'] as $nome) {
        chmod($radice."/bin/{$nome}", 0755);
    }

    return $radice;
}

/** @param array<string, string> $variabili */
function eafAvvia(string $shell, string $ambiente, array $variabili = []): Process
{
    $processo = new Process([$shell, base_path('docker/production/entrypoint.sh')], null, $variabili + [
        'PATH' => $ambiente.'/bin:'.getenv('PATH'),
        'KM_RADICE' => $ambiente.'/radice',
        'KM_AVVIO' => base_path('docker/production/avvio.sh'),
        'KM_DIARIO' => base_path('docker/production/diario-avvio.php'),
        'EAF_CARTELLA' => $ambiente,
        'EAF_PHP' => PHP_BINARY,
        'EAF_FALLISCE' => 'nessuno',
        'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
        'DB_PASSWORD' => 'segreta-del-database',
        'KM_DOPO_UN_AVVIO_FERMO' => 'resta',
    ], null, 60);
    $processo->run();

    return $processo;
}

function eafChiamate(string $ambiente, string $nome): string
{
    return File::exists($ambiente."/{$nome}.log") ? File::get($ambiente."/{$nome}.log") : '';
}

/** @return array<string, mixed> l'ultimo avvio scritto nel diario */
function eafDiario(string $ambiente): array
{
    $diario = json_decode(File::get($ambiente.'/radice/storage/logs/avvio.json'), true, flags: JSON_THROW_ON_ERROR);

    return end($diario['avvii']);
}

dataset('shell dell\'avvio', fn () => array_filter([
    'sh' => 'sh',
    'dash' => is_executable('/bin/dash') ? '/bin/dash' : null,
]));

beforeEach(fn () => $this->ambiente = eafAmbiente());
afterEach(fn () => File::deleteDirectory($this->ambiente));

it('un avvio riuscito percorre tutti i passi, passa il comando a supervisor e il diario lo dice', function (string $shell) {
    $processo = eafAvvia($shell, $this->ambiente);

    expect($processo->getExitCode())->toBe(0)
        ->and(eafChiamate($this->ambiente, 'supervisord'))->toContain('-c /etc/supervisor/supervisord.conf')
        ->and(eafChiamate($this->ambiente, 'nginx'))->toBe('')
        ->and(eafChiamate($this->ambiente, 'artisan'))->toContain('kondomanager:installa --attendi=600')
        ->toContain('kondomanager:aggiorna')->toContain('kondomanager:verifica-persistenza')->toContain('optimize');

    $avvio = eafDiario($this->ambiente);
    expect(array_column($avvio['passi'], 'nome'))->toBe([
        'Chiave dell\'applicazione', 'Cartelle', 'Pulizia delle cache', 'Database e installazione', 'Aggiornamento del database', 'Spazio dei documenti', 'Cache', 'Processi',
    ])->and($avvio['esito'])->toBe('riuscito')
        ->and($avvio['versione'])->toBe(config('app.version'))
        ->and(array_unique(array_column(array_slice($avvio['passi'], 0, -1), 'esito')))->toBe(['fatto']);

    // La catena: lo stesso file che l'entrypoint ha scritto lo legge chi lo mostra.
    $letto = (new DiarioDellAvvio($this->ambiente.'/radice/storage/logs/avvio.json'))->ultimoAvvio();
    expect($letto['esito'])->toBe('riuscito')->and($letto['passo'])->toBe('Processi');
})->with('shell dell\'avvio');

it('un passo che fallisce ferma l\'avvio, lo dice, e al posto di supervisor parte nginx che risponde 503', function (string $shell) {
    $processo = eafAvvia($shell, $this->ambiente, ['EAF_FALLISCE' => 'kondomanager:aggiorna']);

    expect($processo->getErrorOutput())->toContain('AVVIO FERMO al passo “Aggiornamento del database” (codice 3)')
        ->toContain('riavvialo')
        // L'uscita del comando scorre nel registro del contenitore mentre la si tiene per il diario.
        ->and($processo->getOutput())->toContain('riga di errore di kondomanager:aggiorna')
        ->and(eafChiamate($this->ambiente, 'nginx'))->toContain('-c /etc/nginx/avvio-fermo.conf')
        ->and(eafChiamate($this->ambiente, 'supervisord'))->toBe('')
        ->and(eafChiamate($this->ambiente, 'artisan'))->not->toContain('optimize')->not->toContain('kondomanager:verifica-persistenza');

    $avvio = eafDiario($this->ambiente);
    $ultimo = end($avvio['passi']);
    expect($avvio['esito'])->toBe('fallito')
        ->and($ultimo['nome'])->toBe('Aggiornamento del database')
        ->and($ultimo['esito'])->toBe('fallito')
        ->and($ultimo['codice'])->toBe(3)
        ->and(implode("\n", $ultimo['uscita']))->toContain('riga di errore di kondomanager:aggiorna')
        // Le righe d'errore nel file non portano password.
        ->not->toContain('segreta-del-database')->not->toContain('in-chiaro');

    $letto = (new DiarioDellAvvio($this->ambiente.'/radice/storage/logs/avvio.json'))->ultimoAvvio();
    expect($letto['esito'])->toBe('fallito')->and($letto['passo'])->toBe('Aggiornamento del database')->and($letto['codice'])->toBe(3);
})->with('shell dell\'avvio');

it('con KM_DOPO_UN_AVVIO_FERMO=esci il contenitore esce con errore, come prima', function (string $shell) {
    $processo = eafAvvia($shell, $this->ambiente, ['EAF_FALLISCE' => 'kondomanager:installa', 'KM_DOPO_UN_AVVIO_FERMO' => 'esci']);

    expect($processo->getExitCode())->toBe(1)
        ->and($processo->getErrorOutput())->toContain('AVVIO FERMO al passo “Database e installazione”')
        ->and(eafChiamate($this->ambiente, 'nginx'))->toBe('')
        ->and(eafChiamate($this->ambiente, 'supervisord'))->toBe('');
})->with('shell dell\'avvio');

it('senza APP_KEY si ferma al primo passo, senza chiamare artisan', function (string $shell) {
    $processo = eafAvvia($shell, $this->ambiente, ['APP_KEY' => '']);

    expect($processo->getOutput())->toContain('APP_KEY manca')
        ->and($processo->getErrorOutput())->toContain('AVVIO FERMO al passo “Chiave dell\'applicazione”')
        ->and(eafChiamate($this->ambiente, 'artisan'))->toBe('')
        ->and(eafChiamate($this->ambiente, 'nginx'))->toContain('-c /etc/nginx/avvio-fermo.conf')
        ->and(eafDiario($this->ambiente)['esito'])->toBe('fallito');
})->with('shell dell\'avvio');

it('un passo fatto di più comandi si ferma al primo che fallisce', function (string $shell) {
    // `storage` è un file: il primo `mkdir` delle cartelle non riesce. Se la funzione andasse avanti, l'ultimo comando
    // riuscirebbe e l'errore passerebbe in silenzio.
    File::put($this->ambiente.'/radice/storage', 'non è una cartella');

    $processo = eafAvvia($shell, $this->ambiente);

    expect($processo->getErrorOutput())->toContain('AVVIO FERMO al passo “Cartelle”')
        ->and(eafChiamate($this->ambiente, 'supervisord'))->toBe('')
        ->and(eafChiamate($this->ambiente, 'nginx'))->toContain('avvio-fermo.conf');
})->with('shell dell\'avvio');

it('nell\'entrypoint nessun comando di artisan sta fuori da un passo', function () {
    $righe = preg_replace('/^\s*#.*$/m', '', File::get(base_path('docker/production/entrypoint.sh')));
    preg_match_all('/^(\w+)\(\) \{\n(.*?)^\}/ms', $righe, $funzioni, PREG_SET_ORDER);

    $fuori = $righe;
    foreach ($funzioni as [$tutta, $nome, $corpo]) {
        $fuori = str_replace($tutta, '', $fuori);
        if (str_contains($corpo, 'artisan ')) {
            expect($righe)->toMatch('/^passo "[^"]+" '.$nome.'$/m');
        }
    }

    $fuoriDaUnPasso = array_values(array_filter(explode("\n", $fuori), fn (string $r) => str_contains($r, 'artisan') && ! str_starts_with($r, 'passo ')));
    expect($fuoriDaUnPasso)->toBe([]);
});

it('l\'immagine porta le funzioni dell\'avvio e la configurazione di nginx per l\'avvio fermo', function () {
    $dockerfile = File::get(base_path('Dockerfile'));
    $nginx = File::get(base_path('docker/production/nginx-avvio-fermo.conf'));

    expect($dockerfile)->toContain('COPY docker/production/avvio.sh /usr/local/lib/kondomanager/avvio.sh')
        ->toContain('COPY docker/production/nginx-avvio-fermo.conf /etc/nginx/avvio-fermo.conf')
        ->and(File::get(base_path('docker/production/entrypoint.sh')))->toContain('/usr/local/lib/kondomanager/avvio.sh')
        ->toContain('KM_ATTESA_DATABASE:-600')
        ->and($nginx)->toContain('daemon off;')->toContain('listen 80 default_server;')
        ->toContain('return 503 \'{"status":"avvio non riuscito"}\';')
        // Niente PHP: la risposta è fissa e non porta dettagli.
        ->not->toContain('fastcgi')->not->toContain('root ');
});

it('con la cartella temporanea di sistema non scrivibile l\'avvio fermo si dice lo stesso, invece di uscire in silenzio', function (string $shell) {
    File::ensureDirectoryExists($this->ambiente.'/radice/storage/framework');
    // Come un contenitore in sola lettura senza /tmp: `mktemp -d` senza modello non riesce.
    File::put($this->ambiente.'/bin/mktemp', "#!/bin/sh\n[ \"\$#\" -eq 1 ] && [ \"\$1\" = -d ] && exit 1\nexec /usr/bin/mktemp \"\$@\"\n");
    chmod($this->ambiente.'/bin/mktemp', 0755);
    $processo = eafAvvia($shell, $this->ambiente, ['EAF_FALLISCE' => 'kondomanager:aggiorna']);

    expect($processo->getErrorOutput())->toContain('AVVIO FERMO al passo “Aggiornamento del database” (codice 3)')
        ->and(eafChiamate($this->ambiente, 'nginx'))->toContain('avvio-fermo.conf');
})->with('shell dell\'avvio');

it('lo start-period del controllo di salute copre l\'attesa del database', function () {
    preg_match('/--start-period=(\d+)s/', File::get(base_path('Dockerfile')), $periodo);
    preg_match('/KM_ATTESA_DATABASE:-(\d+)\}/', File::get(base_path('docker/production/entrypoint.sh')), $attesa);

    expect((int) $periodo[1])->toBeGreaterThanOrEqual((int) $attesa[1]);
});
