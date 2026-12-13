<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\ImportBatch;
use App\Models\Palazzina;
use App\Models\QuotaTabella;
use App\Models\Tabella;
use App\Models\User;
use App\Services\Import\Canonical\CanonicalImmobile;
use App\Services\Import\Canonical\CanonicalTabella;
use App\Services\Import\ImportContext;
use App\Services\Import\Livelli\LivelloTabelle;
use App\Services\Import\Livelli\LivelloUnita;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Due unità con lo stesso numero nella stessa palazzina (Code 822 e 597).
 *
 * Danea ripete il progressivo in ogni «gruppo» (la scala), e la colonna «Interno» può ripetersi a ogni scala o a ogni piano. Il
 * riconoscimento per palazzina e interno fondeva le unità: l'importazione si fermava sul vincolo delle quote, oppure, senza il file dei
 * millesimi, si chiudeva con una unità sola e due persone sopra. Due righe dello stesso file sono due unità; fra file diversi la stessa
 * unità si riconosce ancora per palazzina e interno, e quando le candidate sono più d'una decide la descrizione (senza il piano, che il
 * file dei millesimi non porta). Se nemmeno la descrizione basta, l'importazione si ferma e lo dice: non si tira a indovinare.
 */
function usnUtente(): User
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

/** Copia la fixture anonima e sostituisce le righe sotto l'intestazione (e, se data, l'intestazione). */
function usnFile(string $base, array $righe, ?array $intestazione = null): UploadedFile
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
            if ($v === null) {
                continue;
            }
            $foglio->setCellValueExplicit(Coordinate::stringFromColumnIndex($c + 1).($i + 2), (string) $v, DataType::TYPE_STRING);
        }
    }
    $percorso = tempnam(sys_get_temp_dir(), 'usn_').'.xls';
    IOFactory::createWriter($libro, 'Xls')->save($percorso);

    return new UploadedFile($percorso, $base, 'application/vnd.ms-excel', test: true);
}

/** [palazzina, gruppo, progressivo, interno, ruolo, nome] → righe dell'Elenco unità (il piano vuoto). */
function usnElenco(array $unita): UploadedFile
{
    return usnFile('elenco_unita.xls', array_map(fn (array $u) => [
        $u[0], $u[1], $u[2], null, $u[3], null, 'Appartamento', $u[4], '0', $u[5], null, 'Via delle Fixture 1', '00100', 'Roma', 'RM',
    ], $unita));
}

/** [palazzina, gruppo, progressivo, nome, scala A, generale] → righe di Anagrafica + millesimi. */
function usnMillesimi(array $righe): UploadedFile
{
    return usnFile('anagrafica_millesimi.xls', $righe, ['Palazzina', 'Gruppo', 'Progressivo', 'Proprietario', 'Scala A', 'Generale']);
}

function usnBilancio(): UploadedFile
{
    return new UploadedFile(base_path('tests/Fixtures/import/danea/bilancio_consuntivo.xls'), 'bilancio_consuntivo.xls', 'application/vnd.ms-excel', test: true);
}

/** Carica, verifica, salta le collisioni, conferma. */
function usnImporta(User $chi, array $file): ImportBatch
{
    test()->actingAs($chi)->post(route('import.store'), ['file' => $file])->assertSessionHasNoErrors()->assertRedirect();
    $batch = ImportBatch::latest('id')->first();
    test()->actingAs($chi)->get(route('import.verifica', $batch->uuid))->assertOk();
    $props = test()->actingAs($chi)->get(route('import.anteprima', $batch->uuid))->assertOk()->viewData('page')['props'];
    foreach ($props['anteprima']['collisioni']['voci'] ?? [] as $v) {
        test()->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => $v['chiave_decisione'], 'scelta' => 'salta'])->assertRedirect();
    }
    test()->actingAs($chi)->post(route('import.conferma', $batch->uuid))->assertRedirect();

    return $batch->fresh();
}

/** I codici dei rilievi e degli avvisi del rapporto di un lotto, livello per livello. */
function usnCodici(ImportBatch $batch): array
{
    preg_match_all('/"codice":"([a-z_]+\.[a-z_]+)"/', (string) json_encode($batch->rapporto), $m);

    return array_values(array_unique($m[1]));
}

/** Le quote della tabella «Generale», per descrizione dell'unità. */
function usnQuoteGenerale(): array
{
    return DB::table('quote_tabella as q')->join('immobili as i', 'i.id', '=', 'q.immobile_id')->join('tabelle as t', 't.id', '=', 'q.tabella_id')
        ->where('t.nome', 'Generale')->orderBy('i.id')->pluck('q.valore', 'i.descrizione')->map(fn ($v) => (float) $v)->all();
}

/** Un'unità e il contesto di un lotto, per provare un livello da solo. */
function usnContesto(Condominio $condominio): ImportContext
{
    $lotto = ImportBatch::create(['uuid' => (string) Str::uuid(), 'stato' => ImportBatch::STATO_IN_CORSO, 'sorgente' => 'danea', 'user_id' => User::factory()->create()->id]);

    return (new ImportContext($lotto))->risolvi('condominio', $condominio);
}

beforeEach(function () {
    test()->seed(TipologieImmobiliSeeder::class);
    Storage::fake('local');
    $this->withoutVite();
    $this->travelTo('2026-11-27 15:40:00');
});

it('lo stesso progressivo in due gruppi della stessa palazzina: tre unità, cinque quote, nessun errore del database', function () {
    Exceptions::fake();
    $batch = usnImporta(usnUtente(), [
        usnElenco([['1', 'A', '1', null, 'Pr', 'ROSSI MARIA'], ['1', 'A', '2', null, 'Pr', 'BIANCHI PAOLO'], ['1', 'B', '1', null, 'Pr', 'VERDI ANNA']]),
        // La prima colonna è parziale (una sola delle due unità con il numero 1), la seconda le ha tutte e due.
        usnMillesimi([['1', 'A', '1', 'ROSSI MARIA', '500', '400'], ['1', 'A', '2', 'BIANCHI PAOLO', '500', '350'], ['1', 'B', '1', 'VERDI ANNA', null, '250']]),
        usnBilancio(),
    ]);

    Exceptions::assertNotReported(UniqueConstraintViolationException::class);
    expect($batch->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Immobile::count())->toBe(3)
        ->and(QuotaTabella::count())->toBe(5)
        ->and(usnCodici($batch))->toContain('unita.interno_ripetuto');
});

it('la colonna «Interno» ripetuta nella stessa palazzina (due scale): due unità restano due', function () {
    Exceptions::fake();
    usnImporta(usnUtente(), [
        usnElenco([['1', '0', '1', '1', 'Pr', 'ROSSI MARIA'], ['1', '0', '2', '1', 'Pr', 'BIANCHI PAOLO']]),
        usnMillesimi([['1', '0', '1', 'ROSSI MARIA', '500', '500'], ['1', '0', '2', 'BIANCHI PAOLO', '500', '500']]),
        usnBilancio(),
    ]);

    Exceptions::assertNotReported(UniqueConstraintViolationException::class);
    expect(Immobile::count())->toBe(2);
});

it('senza il file dei millesimi le due unità con lo stesso numero restano due, ognuna con la sua persona', function () {
    usnImporta(usnUtente(), [
        usnElenco([['1', 'A', '1', null, 'Pr', 'ROSSI MARIA'], ['1', 'B', '1', null, 'Pr', 'VERDI ANNA']]),
        usnBilancio(),
    ]);

    expect(Immobile::count())->toBe(2)
        ->and(DB::table('anagrafica_immobile')->distinct()->count('immobile_id'))->toBe(2);
});

it('l\'interno ripetuto a ogni piano, stessa palazzina e stesso gruppo: tre unità, ognuna con la sua persona', function () {
    usnImporta(usnUtente(), [
        usnElenco([['1', '0', '1', '1', 'Pr', 'ROSSI MARIA'], ['1', '0', '2', '1', 'Pr', 'BIANCHI PAOLO'], ['1', '0', '3', '1', 'Pr', 'VERDI ANNA']]),
        usnMillesimi([['1', '0', '1', 'ROSSI MARIA', null, '400'], ['1', '0', '2', 'BIANCHI PAOLO', null, '350'], ['1', '0', '3', 'VERDI ANNA', null, '250']]),
        usnBilancio(),
    ]);

    expect(Immobile::count())->toBe(3)
        ->and(DB::table('anagrafica_immobile')->distinct()->count('immobile_id'))->toBe(3);
});

function usnModello(): UploadedFile
{
    $percorso = tempnam(sys_get_temp_dir(), 'usnm_').'.xlsx';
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
    // sigla, palazzina, scala, interno, piano, tipo: due scale, ognuna con il suo interno 1.
    $svuota('1 unita', 6)->fromArray([['A1', '1', 'A', '1', 'T', 'appartamento'], ['B1', '1', 'B', '1', 'T', 'appartamento']], null, 'A6');
    $svuota('2 persone', 6)->fromArray([['A1', 'ROSSI MARIA', '', 'Via Roma 1, Roma', 'proprietario', 100, '', ''], ['B1', 'VERDI ANNA', '', 'Via Roma 1, Roma', 'proprietario', 100, '', '']], null, 'A6');
    $t = $svuota('3 tabelle', 7);
    $t->fromArray(['# tabella', 'PROPRIETA'], null, 'A5');
    $t->fromArray(['unita', 'PROPRIETA'], null, 'A6');
    $t->fromArray([['A1', 600], ['B1', 400]], null, 'A7');
    $svuota('4 saldi', 6);
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save($percorso);

    return new UploadedFile($percorso, 'modello.xlsx', null, test: true);
}

it('il modello compilato a mano: scala A interno 1 e scala B interno 1 sono due unità', function () {
    usnImporta(usnUtente(), [usnModello()]);

    expect(Immobile::count())->toBe(2)->and(QuotaTabella::count())->toBe(2);
});

it('la seconda importazione degli stessi file non crea unità e non sposta nessuno', function () {
    $chi = usnUtente();
    $file = fn () => [
        usnElenco([['1', 'A', '1', null, 'Pr', 'ROSSI MARIA'], ['1', 'A', '2', null, 'Pr', 'BIANCHI PAOLO'], ['1', 'B', '1', null, 'Pr', 'VERDI ANNA']]),
        usnMillesimi([['1', 'A', '1', 'ROSSI MARIA', '500', '400'], ['1', 'A', '2', 'BIANCHI PAOLO', '500', '350'], ['1', 'B', '1', 'VERDI ANNA', null, '250']]),
        usnBilancio(),
    ];
    usnImporta($chi, $file());
    $prima = DB::table('anagrafica_immobile')->orderBy('id')->get(['immobile_id', 'anagrafica_id', 'quota'])->toJson();
    $batch = usnImporta($chi, $file());

    expect($batch->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Immobile::count())->toBe(3)
        ->and(DB::table('anagrafica_immobile')->orderBy('id')->get(['immobile_id', 'anagrafica_id', 'quota'])->toJson())->toBe($prima);
});

it('le sigle del gruppo scritte diversamente nei due file: l\'unità resta una', function () {
    $batch = usnImporta(usnUtente(), [
        usnElenco([['1', 'A', '1', null, 'Pr', 'ROSSI MARIA'], ['1', 'A', '2', null, 'Pr', 'BIANCHI PAOLO']]),
        usnMillesimi([['1', '0', '1', 'ROSSI MARIA', '500', '600'], ['1', '0', '2', 'BIANCHI PAOLO', '500', '400']]),
        usnBilancio(),
    ]);

    expect($batch->stato)->toBe(ImportBatch::STATO_COMPLETATO)->and(Immobile::count())->toBe(2)->and(QuotaTabella::count())->toBe(4);
});

it('i soli millesimi dopo un Elenco unità con il piano, il gruppo B scritto per primo: ognuno sulla sua unità', function () {
    $chi = usnUtente();
    $conPiano = usnFile('elenco_unita.xls', [
        ['1', 'A', '1', '2', null, null, 'Appartamento', 'Pr', '0', 'ROSSI MARIA', null, 'Via delle Fixture 1', '00100', 'Roma', 'RM'],
        ['1', 'B', '1', '2', null, null, 'Appartamento', 'Pr', '0', 'VERDI ANNA', null, 'Via delle Fixture 1', '00100', 'Roma', 'RM'],
    ]);
    usnImporta($chi, [$conPiano, usnBilancio()]);
    $batch = usnImporta($chi, [usnMillesimi([['1', 'B', '1', 'VERDI ANNA', null, '700'], ['1', 'A', '1', 'ROSSI MARIA', null, '300']]), usnBilancio()]);

    expect($batch->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Immobile::count())->toBe(2)
        ->and(usnQuoteGenerale())->toBe([
            'Palazzina 1 · gruppo A · piano 2 · n. 1' => 300.0,
            'Palazzina 1 · gruppo B · piano 2 · n. 1' => 700.0,
        ]);
});

it('i soli millesimi con un gruppo che nessuna delle due unità ha: la verifica lo dice e non si scrive niente', function () {
    $chi = usnUtente();
    usnImporta($chi, [usnElenco([['1', 'A', '1', null, 'Pr', 'ROSSI MARIA'], ['1', 'B', '1', null, 'Pr', 'VERDI ANNA']]), usnBilancio()]);
    $batch = usnImporta($chi, [usnMillesimi([['1', 'C', '1', 'VERDI ANNA', null, '700']]), usnBilancio()]);

    $verifica = test()->actingAs($chi)->get(route('import.verifica', $batch->uuid))->viewData('page')['props'];
    $unita = collect($verifica['livelli'])->firstWhere('chiave', 'unita');

    expect($batch->stato)->not->toBe(ImportBatch::STATO_COMPLETATO)
        ->and($batch->items()->count())->toBe(0)
        ->and(collect($unita['errori'] ?? [])->pluck('codice')->all())->toContain('unita.ambigua')
        ->and(json_encode($unita, JSON_UNESCAPED_UNICODE))->toContain('1-C-1')
        ->and(Immobile::count())->toBe(2)
        ->and(Tabella::count())->toBe(0);
});

it('due unità in archivio con la stessa descrizione e lo stesso interno: il livello si ferma senza scrivere niente', function () {
    $c = Condominio::factory()->create();
    $p = Palazzina::create(['condominio_id' => $c->id, 'name' => '1']);
    foreach (['Unità 1', 'Unità 1 bis'] as $nome) {
        Immobile::create(['condominio_id' => $c->id, 'palazzina_id' => $p->id, 'nome' => $nome, 'descrizione' => 'Palazzina 1 · n. 1', 'interno' => '1', 'attivo' => true]);
    }
    $ctx = usnContesto($c)->conCanonico('unita', [
        '1-0-1' => new CanonicalImmobile('1', '0', '1', interno: '1'),
        '1-0-9' => new CanonicalImmobile('1', '0', '9', interno: '9'),
    ]);

    $esito = (new LivelloUnita)->commit($ctx);

    expect($esito->riuscito())->toBeFalse()
        ->and($esito->rilievi[0]->codice)->toBe('unita.ambigua')
        ->and($esito->rilievi[0]->messaggio)->toContain('1-0-1')
        ->and(Immobile::count())->toBe(2);
});

it('la rete del livello delle tabelle: due chiavi sulla stessa unità si dicono, senza errore del database', function () {
    $c = Condominio::factory()->create();
    $u = Immobile::create(['condominio_id' => $c->id, 'nome' => 'Unità 1', 'descrizione' => 'x', 'interno' => '1', 'attivo' => true]);
    $ctx = usnContesto($c)->risolviMolti('unita', ['1-A-1' => $u, '1-B-1' => $u]);
    $ctx->conCanonico('tabelle', ['Generale' => new CanonicalTabella('Generale', ['1-A-1' => 600.0, '1-B-1' => 400.0])]);

    $esito = (new LivelloTabelle)->commit($ctx);

    expect($esito->riuscito())->toBeFalse()
        ->and($esito->rilievi[0]->codice)->toBe('tabella.unita_doppia')
        ->and(Tabella::count())->toBe(0);
});

it('la stessa unità scritta in due file: la tabella con tutte le unità non risulta parziale, quella con una sì e dice il numero vero (Coda 1033)', function () {
    $c = Condominio::factory()->create();
    [$u1, $u2] = array_map(fn ($n) => Immobile::create(['condominio_id' => $c->id, 'nome' => "Unità {$n}", 'descrizione' => "Unità {$n}", 'interno' => (string) $n, 'attivo' => true]), [1, 2]);
    $ctx = usnContesto($c)->risolviMolti('unita', ['1-A-1' => $u1, '1-A-2' => $u2, '1-0-1' => $u1]);
    $ctx->conCanonico('tabelle', [
        'Generale' => new CanonicalTabella('Generale', ['1-A-1' => 600.0, '1-A-2' => 400.0]),
        'Scala' => new CanonicalTabella('Scala', ['1-A-1' => 1000.0]),
    ]);

    $esito = (new LivelloTabelle)->commit($ctx);

    expect($esito->riuscito())->toBeTrue()
        ->and(array_values(array_map(fn ($r) => $r->messaggio, array_filter($esito->avvisi, fn ($r) => $r->codice === 'tabella.parziale'))))->toBe(['«Scala» riguarda 1 unità su 2.']);
});
