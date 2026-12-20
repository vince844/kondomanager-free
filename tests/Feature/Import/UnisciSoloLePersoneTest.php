<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Import\AnteprimaImport;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

/**
 * «Unisci i N con lo stesso codice fiscale» unisce solo le persone (decisione 1445 (3)).
 *
 * Mario ha importato il condominio da Danea, e poi in archivio l'ha chiamato «Condominio Aurora – Scala B» e ha corretto la via a mano. Carica di
 * nuovo gli stessi file, e preme «Unisci i N con lo stesso codice fiscale»: il pulsante prendeva anche il condominio, e «Unisci» sul condominio
 * riscrive nome e indirizzo con quelli del file. Ora il condominio resta da decidere sulla sua riga, uno per uno, come prima del pulsante. Le altre
 * guardie restano: chi ha solo lo stesso nome resta da decidere, una scelta già presa non cambia. I file sono quelli delle altre prove di
 * importazione (`tests/Fixtures/import/danea`).
 */
function uspUtente(): User
{
    foreach (['Crea condomini', 'Accesso pannello amministratore', 'Importa dati', 'Modifica anagrafiche', 'Modifica condomini'] as $nome) {
        Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }

    $u = User::factory()->create();
    $u->givePermissionTo(['Crea condomini', 'Importa dati', 'Modifica anagrafiche', 'Modifica condomini']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $u;
}

function uspCarica(User $chi): ImportBatch
{
    $file = [];
    foreach (['elenco_unita.xls', 'riparto_consuntivo.xls', 'millesimi_tabelle_miste.xls'] as $nome) {
        $file[] = new UploadedFile(base_path('tests/Fixtures/import/danea/'.$nome), $nome, 'application/vnd.ms-excel', test: true);
    }
    test()->actingAs($chi)->post(route('import.store'), ['file' => $file])->assertSessionHasNoErrors();

    return ImportBatch::latest('id')->first();
}

function uspAnteprima(User $chi, ImportBatch $batch): array
{
    return test()->actingAs($chi)->get(route('import.anteprima', $batch->uuid))->assertOk()->viewData('page')['props']['anteprima'];
}

function uspDecidi(User $chi, ImportBatch $batch, string $chiave, string $scelta): void
{
    test()->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => $chiave, 'scelta' => $scelta])->assertRedirect()->assertSessionHasNoErrors();
}

beforeEach(function () {
    $this->withoutVite();
    test()->seed(TipologieImmobiliSeeder::class);
    Storage::fake('local');
});

it('dopo «Unisci i N» il condominio resta da decidere, e il suo nome e il suo indirizzo non cambiano', function () {
    $mario = uspUtente();

    // La prima importazione crea il condominio; poi Mario lo rinomina e corregge la via.
    $prima = uspCarica($mario);
    foreach (uspAnteprima($mario, $prima)['persone']['da_dividere'] as $d) {
        uspDecidi($mario, $prima, 'soggetto:'.$d['chiave'], 'lascia');
    }
    test()->actingAs($mario)->post(route('import.conferma', $prima->uuid))->assertRedirect(route('import.esito', $prima->uuid));
    $aurora = Condominio::findOrFail($prima->fresh()->condominio_id);
    $aurora->update(['nome' => 'Condominio Aurora – Scala B', 'indirizzo' => 'Via Roma 12, scala B']);

    // Gli stessi file, di nuovo: il condominio e quattro persone hanno lo stesso codice fiscale, altre solo lo stesso nome.
    $seconda = uspCarica($mario);
    $anteprima = uspAnteprima($mario, $seconda);
    $voci = collect($anteprima['collisioni']['voci']);
    $condominio = $voci->firstWhere('cosa', 'condominio');
    $persone = $voci->where('cosa', 'persona')->where('motivo', 'codice_fiscale')->pluck('chiave_decisione');
    expect($condominio['motivo'])->toBe('codice_fiscale')
        ->and($condominio['scelte'])->toContain('unisci')
        ->and($persone->count())->toBeGreaterThan(1);

    uspDecidi($mario, $seconda, AnteprimaImport::UNISCI_STESSO_CODICE_FISCALE, 'unisci');

    // Il pulsante ha preso tutte e solo le persone con lo stesso codice fiscale: il condominio no.
    $decisioni = $seconda->fresh()->decisioni;
    expect($decisioni)->not->toHaveKey($condominio['chiave_decisione'])
        ->and(array_keys($decisioni))->toEqualCanonicalizing($persone->all())
        ->and(array_unique(array_values($decisioni)))->toBe(['unisci']);

    // Il resto lo decide Mario uno per uno, tranne il condominio: la conferma non parte, e il condominio non cambia.
    foreach ($anteprima['persone']['da_dividere'] as $d) {
        uspDecidi($mario, $seconda, 'soggetto:'.$d['chiave'], 'lascia');
    }
    foreach ($voci->where('cosa', '!=', 'condominio')->where('motivo', '!=', 'codice_fiscale') as $v) {
        uspDecidi($mario, $seconda, $v['chiave_decisione'], 'salta');
    }
    test()->actingAs($mario)->post(route('import.conferma', $seconda->uuid))->assertRedirect(route('import.anteprima', $seconda->uuid));
    expect($seconda->fresh()->stato)->toBe(ImportBatch::STATO_IN_CORSO)
        ->and($aurora->fresh()->only(['nome', 'indirizzo']))->toBe(['nome' => 'Condominio Aurora – Scala B', 'indirizzo' => 'Via Roma 12, scala B']);

    // Sulla sua riga sceglie «Lascia com'è»: l'importazione entra, e il condominio resta com'era.
    uspDecidi($mario, $seconda, $condominio['chiave_decisione'], 'salta');
    test()->actingAs($mario)->post(route('import.conferma', $seconda->uuid))->assertRedirect(route('import.esito', $seconda->uuid));
    expect($seconda->fresh()->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and($seconda->fresh()->condominio_id)->toBe($aurora->id)
        ->and($aurora->fresh()->only(['nome', 'indirizzo']))->toBe(['nome' => 'Condominio Aurora – Scala B', 'indirizzo' => 'Via Roma 12, scala B']);
});

it('la scelta sulla riga del condominio vince sul pulsante: «Unisci» deciso lì riscrive nome e indirizzo, come prima', function () {
    $mario = uspUtente();
    $prima = uspCarica($mario);
    foreach (uspAnteprima($mario, $prima)['persone']['da_dividere'] as $d) {
        uspDecidi($mario, $prima, 'soggetto:'.$d['chiave'], 'lascia');
    }
    test()->actingAs($mario)->post(route('import.conferma', $prima->uuid))->assertRedirect(route('import.esito', $prima->uuid));
    $aurora = Condominio::findOrFail($prima->fresh()->condominio_id);
    $comeNelFile = $aurora->only(['nome', 'indirizzo']);
    $aurora->update(['nome' => 'Condominio Aurora – Scala B', 'indirizzo' => 'Via Roma 12, scala B']);

    $seconda = uspCarica($mario);
    $anteprima = uspAnteprima($mario, $seconda);
    $condominio = collect($anteprima['collisioni']['voci'])->firstWhere('cosa', 'condominio')['chiave_decisione'];
    uspDecidi($mario, $seconda, $condominio, 'unisci');
    uspDecidi($mario, $seconda, AnteprimaImport::UNISCI_STESSO_CODICE_FISCALE, 'unisci');
    expect($seconda->fresh()->decisioni[$condominio])->toBe('unisci');

    foreach ($anteprima['persone']['da_dividere'] as $d) {
        uspDecidi($mario, $seconda, 'soggetto:'.$d['chiave'], 'lascia');
    }
    foreach (collect($anteprima['collisioni']['voci'])->where('cosa', '!=', 'condominio')->where('motivo', '!=', 'codice_fiscale') as $v) {
        uspDecidi($mario, $seconda, $v['chiave_decisione'], 'salta');
    }
    test()->actingAs($mario)->post(route('import.conferma', $seconda->uuid))->assertRedirect(route('import.esito', $seconda->uuid));

    expect($aurora->fresh()->only(['nome', 'indirizzo']))->toBe($comeNelFile);
});
