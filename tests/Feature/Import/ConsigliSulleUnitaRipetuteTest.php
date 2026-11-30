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

function curUtente(): User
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
function curFile(string $base, array $righe, ?array $intestazione = null): UploadedFile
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
    $percorso = tempnam(sys_get_temp_dir(), 'cur_').'.xls';
    IOFactory::createWriter($libro, 'Xls')->save($percorso);

    return new UploadedFile($percorso, $base, 'application/vnd.ms-excel', test: true);
}

/** [palazzina, gruppo, progressivo, interno, ruolo, nome] → righe dell'Elenco unità (il piano vuoto). */
function curElenco(array $unita): UploadedFile
{
    return curFile('elenco_unita.xls', array_map(fn (array $u) => [
        $u[0], $u[1], $u[2], null, $u[3], null, 'Appartamento', $u[4], '0', $u[5], null, 'Via delle Fixture 1', '00100', 'Roma', 'RM',
    ], $unita));
}

/** [palazzina, gruppo, progressivo, nome, scala A, generale] → righe di Anagrafica + millesimi. */
function curMillesimi(array $righe): UploadedFile
{
    return curFile('anagrafica_millesimi.xls', $righe, ['Palazzina', 'Gruppo', 'Progressivo', 'Proprietario', 'Scala A', 'Generale']);
}

function curBilancio(): UploadedFile
{
    return new UploadedFile(base_path('tests/Fixtures/import/danea/bilancio_consuntivo.xls'), 'bilancio_consuntivo.xls', 'application/vnd.ms-excel', test: true);
}

/** Carica, verifica, salta le collisioni, conferma. */
function curImporta(User $chi, array $file): ImportBatch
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
function curCodici(ImportBatch $batch): array
{
    preg_match_all('/"codice":"([a-z_]+\.[a-z_]+)"/', (string) json_encode($batch->rapporto), $m);

    return array_values(array_unique($m[1]));
}

/** Le quote della tabella «Generale», per descrizione dell'unità. */
function curQuoteGenerale(): array
{
    return DB::table('quote_tabella as q')->join('immobili as i', 'i.id', '=', 'q.immobile_id')->join('tabelle as t', 't.id', '=', 'q.tabella_id')
        ->where('t.nome', 'Generale')->orderBy('i.id')->pluck('q.valore', 'i.descrizione')->map(fn ($v) => (float) $v)->all();
}

/** Un'unità e il contesto di un lotto, per provare un livello da solo. */
function curContesto(Condominio $condominio): ImportContext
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



it('l\'avviso dell\'interno ripetuto dice di cambiare il nome, non l\'interno, e non torna alla seconda importazione', function () {
    $chi = curUtente();
    $primo = curImporta($chi, [curDueGruppi(), curBilancio()]);
    $avviso = collect($primo->rapporto['livelli'] ?? [])->flatMap(fn ($l) => $l['avvisi'] ?? [])->firstWhere('codice', 'unita.interno_ripetuto');
    expect(json_encode($avviso, JSON_UNESCAPED_UNICODE))->toContain('cambia il nome')->not->toContain('cambia il nome o l\'interno');

    Immobile::query()->get()->each(fn ($i) => $i->update(['nome' => 'X '.$i->id]));
    $secondo = curImporta($chi, [curDueGruppi(), curBilancio()]);
    expect($secondo->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Immobile::count())->toBe(2)
        ->and(curCodici($secondo))->not->toContain('unita.interno_ripetuto');
});

it('l\'unità ambigua dice la descrizione che cerca e non consiglia di cambiare gli interni', function () {
    $chi = curUtente();
    curImporta($chi, [curDueGruppi(), curBilancio()]);
    Immobile::where('descrizione', 'Palazzina 1 · gruppo A · n. 1')->update(['descrizione' => 'Scala A int. 1']);
    Immobile::where('descrizione', 'Palazzina 1 · gruppo B · n. 1')->update(['descrizione' => 'Scala B int. 1']);
    $batch = curImporta($chi, [curDueGruppi(), curBilancio()]);
    $verifica = test()->actingAs($chi)->get(route('import.verifica', $batch->uuid))->viewData('page')['props'];
    $testo = json_encode(collect($verifica['livelli'])->firstWhere('chiave', 'unita'), JSON_UNESCAPED_UNICODE);

    expect($batch->stato)->not->toBe(ImportBatch::STATO_COMPLETATO)
        ->and($testo)->toContain('unita.ambigua')
        ->and($testo)->toContain('«Palazzina 1 · gruppo A · n. 1»')
        ->and($testo)->not->toContain('interni diversi');
});

it('una chiave che non è un testo nella PUT della decisione si rifiuta, senza errore del server', function () {
    $chi = curUtente();
    test()->actingAs($chi)->post(route('import.store'), ['file' => [curDueGruppi()]]);
    $batch = ImportBatch::latest('id')->first();

    test()->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => ['x'], 'scelta' => 'salta'])->assertSessionHasErrors('chiave');
});

function curDueGruppi() { return curElenco([['1', 'A', '1', null, 'Pr', 'ROSSI MARIA'], ['1', 'B', '1', null, 'Pr', 'VERDI ANNA']]); }
