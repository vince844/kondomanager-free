<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Import\AnteprimaImport;
use App\Services\Import\Foglio;
use App\Services\Import\ImportVerificaService;
use App\Services\Import\Parser\BannerParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/**
 * Coda 1103 (decisione 1404), il punto (2): la testata `Esercizio straordinario ""`, con le virgolette vuote. Prima la regola della testata voleva
 * almeno un carattere fra le virgolette: il tipo si perdeva, e il file prendeva la strada dell'ordinario (secondo le date, un messaggio che parlava
 * d'altro, o un secondo esercizio senza i saldi). Adesso il tipo resta, e il nome lo fanno le date: nella gestione, nella verifica e nell'anteprima.
 *
 * La testata è quella del file di prova dello straordinario (`riparto_straordinario.xls`), con le virgolette svuotate: la prova passa dal file, non da
 * un esercizio costruito a mano.
 */
function vvUtente(): User
{
    foreach (['Crea condomini', 'Modifica condomini', 'Accesso pannello amministratore', 'Importa dati'] as $nome) {
        Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }
    $u = User::factory()->create();
    $u->givePermissionTo(['Crea condomini', 'Modifica condomini', 'Importa dati']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $u;
}

/** Il file dello straordinario con la testata dell'esercizio riscritta. */
function vvFileConTestata(string $testata): string
{
    $libro = IOFactory::load(base_path('tests/Fixtures/import/danea/riparto_straordinario.xls'));
    $libro->getActiveSheet()->setCellValue('I3', $testata);
    $file = tempnam(sys_get_temp_dir(), 'vv_').'.xls';
    IOFactory::createWriter($libro, 'Xls')->save($file);

    return $file;
}

/** @return array{canonici: array, esiti: array} */
function vvVerifica(string $testata): array
{
    Storage::fake('local');
    test()->actingAs(vvUtente())->post(route('import.store'), [
        'file' => [new UploadedFile(vvFileConTestata($testata), 'riparto_straordinario.xls', 'application/vnd.ms-excel', test: true)],
    ]);

    return app(ImportVerificaService::class)->verifica(ImportBatch::query()->latest('id')->first());
}

it('1103 (2): «Esercizio straordinario ""» resta uno straordinario, e la verifica e l\'anteprima dicono il nome delle date', function () {
    $letto = vvVerifica('Esercizio straordinario ""');
    $e = $letto['canonici']['esercizi'];

    expect($e->tipo)->toBe('straordinario')
        ->and($e->etichetta)->toBe('')
        ->and($e->nome())->toBe('Straordinario dal 01/01/2026 al 31/12/2026');

    $avviso = collect($letto['esiti'])->flatMap(fn ($x) => $x->rilievi)->first(fn ($r) => $r->codice === 'esercizio.straordinario_in_gestione_dedicata');
    expect($avviso?->messaggio)->toBe('Il file è di un esercizio straordinario: «Straordinario dal 01/01/2026 al 31/12/2026».');

    $anteprima = (new AnteprimaImport)->costruisci($letto['canonici'])['condominio']['esercizio'];
    expect($anteprima['etichetta'])->toBe('Straordinario dal 01/01/2026 al 31/12/2026')
        ->and($anteprima['straordinario'])->toBeTrue()->and($anteprima['senza_nome'])->toBeTrue();
});

it('1103 (2): con il nome scritto tutto resta com\'era', function () {
    $letto = vvVerifica('Esercizio straordinario "TETTO 2026"');

    expect($letto['canonici']['esercizi']->tipo)->toBe('straordinario')
        ->and($letto['canonici']['esercizi']->nome())->toBe('TETTO 2026');
});

it('1103 (2): «Esercizio ordinario ""» prende il tipo, e l\'etichetta la fanno le date come senza virgolette', function () {
    $testata = fn (string $esercizio) => new Foglio('Foglio1', [
        ['Consuntivo ripartizioni per unità / anagrafica'], [],
        ['Condominio Prova - C. Fisc. 00321760282', null, $esercizio],
        ['Via Roma, 15 - 35100 Padova (PD)', null, 'Periodo: 01/11/2024 - 31/10/2025'],
    ]);

    $vuote = (new BannerParser)->estrai($testata('Esercizio ordinario ""'))['esercizio'];
    $senza = (new BannerParser)->estrai($testata('Esercizio'))['esercizio'];

    expect($vuote->tipo)->toBe('ordinario')
        ->and($vuote->etichetta)->toBe('2024/2025')
        ->and($senza->etichetta)->toBe('2024/2025')
        ->and($senza->tipo)->toBeNull();

    // Lo straordinario con le virgolette vuote: nessuna etichetta, il nome dalle date.
    $straordinario = (new BannerParser)->estrai($testata('Esercizio straordinario ""'))['esercizio'];
    expect($straordinario->eStraordinario())->toBeTrue()
        ->and($straordinario->nome())->toBe('Straordinario dal 01/11/2024 al 31/10/2025');
});
