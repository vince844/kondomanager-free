<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\ImportBatch;
use App\Models\Tabella;
use App\Models\User;
use App\Services\Import\Foglio;
use App\Services\Import\Parser\AnagraficaMillesimiParser;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * I millesimi scritti due volte (Coda 829): due colonne con lo stesso titolo, o due righe della stessa unità.
 *
 * Il file dei millesimi di Danea usa il titolo della colonna come nome della tabella, e il foglio delle tabelle del modello Excel lo stesso:
 * due colonne «SCALE» diventavano una (la seconda nel file di Danea, la prima nel modello), e due righe della stessa unità tenevano l'ultima,
 * in silenzio. Ora le colonne entrano tutte e due, «SCALE» e «SCALE (2)», con un avviso; le righe ripetute con lo stesso valore ne fanno
 * una, con valori diversi fermano la tabella con un errore che dice sigla, righe e valori.
 */
function mrpUtente(): User
{
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    foreach (['Accesso pannello amministratore', 'Importa dati', 'Crea condomini', 'Modifica condomini', 'Modifica anagrafiche'] as $nome) {
        Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo('Accesso pannello amministratore');
    $u = User::factory()->create();
    $u->assignRole($ruolo);
    $u->givePermissionTo(['Importa dati', 'Crea condomini', 'Modifica condomini', 'Modifica anagrafiche']);
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

    return $u->fresh();
}

function mrpLeggi(array $righe): array
{
    return (new AnagraficaMillesimiParser)->estrai(new Foglio('Foglio1', $righe), 0);
}

function mrpCodici(array $rilievi): array
{
    return array_map(fn ($r) => $r->codice, $rilievi);
}

/** Un file di Danea dalla fixture anonima, con le righe (e l'intestazione, se data) sostituite. */
function mrpFile(string $base, array $righe, ?array $intestazione = null): UploadedFile
{
    $libro = IOFactory::load(base_path('tests/Fixtures/import/danea/'.$base));
    $foglio = $libro->getSheet(0);
    $foglio->removeRow(2, max(1, $foglio->getHighestRow()));
    if ($intestazione !== null) {
        $foglio->removeColumn('A', 40);
        $foglio->fromArray([$intestazione], null, 'A1');
    }
    foreach ($righe as $i => $riga) {
        foreach (array_values($riga) as $c => $v) {
            if ($v !== null) {
                $foglio->setCellValueExplicit(Coordinate::stringFromColumnIndex($c + 1).($i + 2), (string) $v, DataType::TYPE_STRING);
            }
        }
    }
    $percorso = tempnam(sys_get_temp_dir(), 'mrp_').'.xls';
    IOFactory::createWriter($libro, 'Xls')->save($percorso);

    return new UploadedFile($percorso, $base, 'application/vnd.ms-excel', test: true);
}

/** Il modello Excel vuoto con due unità, due persone e il foglio delle tabelle dato: `$titoli` sulla riga 6, `$righe` dalla 7. */
function mrpModello(array $titoli, array $righe): UploadedFile
{
    $percorso = tempnam(sys_get_temp_dir(), 'mrpm_').'.xlsx';
    (new \App\Services\Import\ModelloManualeWriter)->scriviSu($percorso);
    $libro = IOFactory::load($percorso);
    $svuota = function (string $nome, int $da) use ($libro) {
        $f = $libro->getSheetByName($nome);
        for ($r = $da; $r <= $da + 40; $r++) {
            foreach (range('A', 'J') as $c) {
                $f->setCellValue($c.$r, null);
            }
        }

        return $f;
    };
    $c = $svuota('0 copertina', 6);
    $r = 6;
    foreach (['condominio' => 'CONDOMINIO DI PROVA', 'codice_fiscale' => '97555000188', 'indirizzo' => 'Via delle Fixture 1, Roma', 'esercizio' => '2026', 'data_inizio' => '01/01/2026', 'data_fine' => '31/12/2026'] as $k => $v) {
        $c->setCellValue('A'.$r, $k);
        $c->setCellValue('B'.$r, $v);
        $r++;
    }
    $svuota('1 unita', 6)->fromArray([['A1', '1', 'A', '1', 'T', 'appartamento'], ['B1', '1', 'B', '2', 'T', 'appartamento']], null, 'A6');
    $svuota('2 persone', 6)->fromArray([['A1', 'ROSSI MARIA', '', 'Via Roma 1, Roma', 'proprietario', 100, '', ''], ['B1', 'VERDI ANNA', '', 'Via Roma 1, Roma', 'proprietario', 100, '', '']], null, 'A6');
    $t = $svuota('3 tabelle', 5);
    $t->fromArray(['unita', ...$titoli], null, 'A6');
    $t->fromArray($righe, null, 'A7');
    $svuota('4 saldi', 6);
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save($percorso);

    return new UploadedFile($percorso, 'modello.xlsx', null, test: true);
}

/** Carica e verifica; con `$conferma` salta le collisioni e conferma. Torna il lotto e le proprietà dell'anteprima e della verifica. */
function mrpImporta(User $chi, array $file, bool $conferma = true): array
{
    test()->actingAs($chi)->post(route('import.store'), ['file' => $file])->assertSessionHasNoErrors()->assertRedirect();
    $batch = ImportBatch::latest('id')->first();
    $verifica = test()->actingAs($chi)->get(route('import.verifica', $batch->uuid))->assertOk()->viewData('page')['props'];
    $props = test()->actingAs($chi)->get(route('import.anteprima', $batch->uuid))->assertOk()->viewData('page')['props'];
    if ($conferma) {
        foreach ($props['anteprima']['collisioni']['voci'] ?? [] as $v) {
            test()->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => $v['chiave_decisione'], 'scelta' => 'salta'])->assertRedirect();
        }
        test()->actingAs($chi)->post(route('import.conferma', $batch->uuid))->assertRedirect();
    }

    return [$batch->fresh(), $props, $verifica];
}

/** Nome della tabella → [descrizione dell'unità → valore]. */
function mrpTabelle(): array
{
    $per = [];
    foreach (DB::table('quote_tabella as q')->join('tabelle as t', 't.id', '=', 'q.tabella_id')->join('immobili as i', 'i.id', '=', 'q.immobile_id')
        ->orderBy('t.id')->orderBy('i.id')->get(['t.nome', 'i.interno', 'q.valore']) as $r) {
        $per[$r->nome][$r->interno] = (float) $r->valore;
    }

    return $per;
}

beforeEach(function () {
    test()->seed(TipologieImmobiliSeeder::class);
    Storage::fake('local');
    $this->withoutVite();
});

it('Danea: due colonne «SCALE» entrano tutte e due, la seconda come «SCALE (2)», con l\'avviso di rinominarle', function () {
    $letto = mrpLeggi([
        ['Palazzina', 'Gruppo', 'Progressivo', 'Proprietario', 'SCALE', 'SCALE'],
        ['1', 'A', '1', 'ROSSI MARIA', '600', '900'],
        ['1', 'A', '2', 'BIANCHI PAOLO', '400', '100'],
    ]);

    expect(array_keys($letto['tabelle']))->toBe(['SCALE', 'SCALE (2)'])
        ->and($letto['tabelle']['SCALE']->quote)->toBe(['1-A-1' => 600.0, '1-A-2' => 400.0])
        ->and($letto['tabelle']['SCALE (2)']->quote)->toBe(['1-A-1' => 900.0, '1-A-2' => 100.0])
        ->and(mrpCodici($letto['esito']->rilievi))->toContain('tabella.colonne_omonime');
});

it('Danea: se il file ha già una colonna «Scale (2)», la seconda «Scale» diventa «Scale (3)»; le maiuscole non contano', function () {
    $letto = mrpLeggi([
        ['Palazzina', 'Gruppo', 'Progressivo', 'Proprietario', 'Scale', 'SCALE', 'Scale (2)'],
        ['1', 'A', '1', 'ROSSI MARIA', '600', '900', '500'],
        ['1', 'A', '2', 'BIANCHI PAOLO', '400', '100', '500'],
    ]);

    expect(array_keys($letto['tabelle']))->toBe(['Scale', 'SCALE (3)', 'Scale (2)']);
});

it('Danea: due righe della stessa unità con valori diversi fermano la tabella e dicono sigla, righe e valori', function () {
    $letto = mrpLeggi([
        ['Palazzina', 'Gruppo', 'Progressivo', 'Proprietario', 'SCALE'],
        ['1', 'A', '1', 'ROSSI MARIA', '600'],
        ['1', 'A', '1', 'BIANCHI PAOLO', '400'],
    ]);

    $errore = collect($letto['esito']->rilievi)->firstWhere('codice', 'tabella.riga_ripetuta');

    expect($errore)->not->toBeNull()
        ->and($errore->severita->value ?? $errore->severita)->toBe('errore')
        ->and($errore->messaggio)->toContain('«1-A-1»')->toContain('600 alla riga 2')->toContain('400 alla riga 3');
});

it('Danea: due righe della stessa unità con lo stesso valore ne fanno una, senza errore', function () {
    $letto = mrpLeggi([
        ['Palazzina', 'Gruppo', 'Progressivo', 'Proprietario', 'SCALE'],
        ['1', 'A', '1', 'ROSSI MARIA', '600'],
        ['1', 'A', '1', 'BIANCHI PAOLO', '600'],
        ['1', 'A', '2', 'VERDI ANNA', '400'],
    ]);

    expect($letto['tabelle']['SCALE']->quote)->toBe(['1-A-1' => 600.0, '1-A-2' => 400.0])
        ->and(mrpCodici($letto['esito']->rilievi))->not->toContain('tabella.riga_ripetuta');
});

it('Danea: le due colonne omonime arrivano in archivio, e la seconda importazione degli stessi file non crea tabelle doppie', function () {
    $chi = mrpUtente();
    $file = fn () => [
        mrpFile('elenco_unita.xls', [
            ['1', 'A', '1', null, '1', null, 'Appartamento', 'Pr', '0', 'ROSSI MARIA', null, 'Via delle Fixture 1', '00100', 'Roma', 'RM'],
            ['1', 'A', '2', null, '2', null, 'Appartamento', 'Pr', '0', 'BIANCHI PAOLO', null, 'Via delle Fixture 1', '00100', 'Roma', 'RM'],
        ]),
        mrpFile('anagrafica_millesimi.xls', [['1', 'A', '1', 'ROSSI MARIA', '600', '900'], ['1', 'A', '2', 'BIANCHI PAOLO', '400', '100']],
            ['Palazzina', 'Gruppo', 'Progressivo', 'Proprietario', 'SCALE', 'SCALE']),
        new UploadedFile(base_path('tests/Fixtures/import/danea/bilancio_consuntivo.xls'), 'bilancio_consuntivo.xls', 'application/vnd.ms-excel', test: true),
    ];

    [$primo] = mrpImporta($chi, $file());
    [$secondo] = mrpImporta($chi, $file());

    expect($primo->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(mrpTabelle())->toBe(['SCALE' => ['1' => 600.0, '2' => 400.0], 'SCALE (2)' => ['1' => 900.0, '2' => 100.0]])
        ->and($secondo->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Tabella::count())->toBe(2);
});

it('modello Excel: due colonne «SCALE» entrano tutte e due, con l\'avviso', function () {
    [$batch] = mrpImporta(mrpUtente(), [mrpModello(['SCALE', 'SCALE'], [['A1', 600, 900], ['B1', 400, 100]])]);

    expect($batch->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(mrpTabelle())->toBe(['SCALE' => ['1' => 600.0, '2' => 400.0], 'SCALE (2)' => ['1' => 900.0, '2' => 100.0]])
        ->and(json_encode($batch->rapporto))->toContain('modello.tabelle_omonime');
});

it('modello Excel: la stessa unità due volte con valori diversi ferma l\'importazione e dice sigla, righe e valori', function () {
    [$batch, $props, $verifica] = mrpImporta(mrpUtente(), [mrpModello(['PROPRIETA'], [['A1', 600], ['B1', 400], ['A1', 50]])], conferma: false);

    $testo = json_encode($verifica, JSON_UNESCAPED_UNICODE);

    expect($props['confermabile'])->toBeFalse()
        ->and($testo)->toContain('tabella.riga_ripetuta')->toContain('«A1»')->toContain('600 alla riga 7')->toContain('50 alla riga 9')
        ->and(Tabella::count())->toBe(0);
});

it('modello Excel: la stessa unità due volte con lo stesso valore ne fa una', function () {
    [$batch] = mrpImporta(mrpUtente(), [mrpModello(['PROPRIETA'], [['A1', 600], ['B1', 400], ['A1', 600]])]);

    expect($batch->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(mrpTabelle())->toBe(['PROPRIETA' => ['1' => 600.0, '2' => 400.0]]);
});
