<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Import\AnteprimaImport;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

/**
 * Nella schermata di conferma, un pulsante che decide tante cose insieme: «Unisci i N con lo stesso codice fiscale» e «Dividili tutti».
 *
 * Le sceglie il server: chi è riconosciuto dal solo nome resta da decidere uno per uno, una scelta già presa non cambia, e dove manca il
 * permesso di modificare «Unisci» non si prende. Un nome già diviso resta nella pagina, così si può tornare indietro. I file sono quelli
 * della prova di Danea.
 */
function tdiUtente(bool $puoModificare = true): User
{
    foreach (['Crea condomini', 'Accesso pannello amministratore', 'Importa dati', 'Modifica anagrafiche', 'Modifica condomini'] as $nome) {
        Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }

    $u = User::factory()->create();
    $u->givePermissionTo(['Crea condomini', 'Importa dati', ...($puoModificare ? ['Modifica anagrafiche', 'Modifica condomini'] : [])]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $u;
}

function tdiCarica(User $chi): ImportBatch
{
    $file = [];
    foreach (['elenco_unita.xls', 'riparto_consuntivo.xls', 'millesimi_tabelle_miste.xls'] as $nome) {
        $file[] = new UploadedFile(base_path('tests/Fixtures/import/danea/'.$nome), $nome, 'application/vnd.ms-excel', test: true);
    }
    test()->actingAs($chi)->post(route('import.store'), ['file' => $file])->assertSessionHasNoErrors();

    return ImportBatch::latest('id')->first();
}

function tdiProps(User $chi, ImportBatch $batch): array
{
    return test()->actingAs($chi)->get(route('import.anteprima', $batch->uuid))->assertOk()->viewData('page')['props'];
}

function tdiDecidi(User $chi, ImportBatch $batch, string $chiave, string $scelta): void
{
    test()->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => $chiave, 'scelta' => $scelta])->assertRedirect()->assertSessionHasNoErrors();
}

/** Lo stesso condominio importato una volta, e i suoi file caricati di nuovo: esiste già tutto. */
function tdiSecondaVolta(User $chi): ImportBatch
{
    $prima = tdiCarica($chi);
    foreach (tdiProps($chi, $prima)['anteprima']['persone']['da_dividere'] as $d) {
        tdiDecidi($chi, $prima, 'soggetto:'.$d['chiave'], 'lascia');
    }
    test()->actingAs($chi)->post(route('import.conferma', $prima->uuid))->assertRedirect(route('import.esito', $prima->uuid));
    expect($prima->fresh()->stato)->toBe(ImportBatch::STATO_COMPLETATO);

    return tdiCarica($chi);
}

beforeEach(function () {
    $this->withoutVite();
    test()->seed(TipologieImmobiliSeeder::class);
    Storage::fake('local');
});

it('unisce insieme chi ha lo stesso codice fiscale, lascia da decidere chi ha solo lo stesso nome, e non cambia una scelta già presa', function () {
    $utente = tdiUtente();
    $batch = tdiSecondaVolta($utente);

    $voci = collect(tdiProps($utente, $batch)['anteprima']['collisioni']['voci']);
    $sicure = $voci->where('motivo', 'codice_fiscale')->pluck('chiave_decisione');
    $sulNome = $voci->where('motivo', 'nome')->pluck('chiave_decisione');
    expect($sicure->count())->toBeGreaterThan(2)
        ->and($sulNome)->not->toBeEmpty()
        ->and($voci->where('motivo', 'codice_fiscale')->pluck('cosa')->unique()->all())->toContain('condominio', 'persona');

    // Una scelta già presa, diversa da quella del pulsante.
    $giaScelta = $voci->where('motivo', 'codice_fiscale')->where('cosa', 'persona')->first()['chiave_decisione'];
    tdiDecidi($utente, $batch, $giaScelta, 'salta');

    tdiDecidi($utente, $batch, AnteprimaImport::UNISCI_STESSO_CODICE_FISCALE, 'unisci');

    // Il condominio è fra le collisioni per codice fiscale, ma il pulsante unisce solo le persone: resta da decidere sulla sua riga (decisione
    // 1445 (3)). Le decisioni scritte sono una per persona con lo stesso codice fiscale: le collisioni per codice fiscale meno il condominio.
    $condominio = $voci->where('motivo', 'codice_fiscale')->firstWhere('cosa', 'condominio')['chiave_decisione'];
    $decisioni = $batch->fresh()->decisioni;
    expect($decisioni[$giaScelta])->toBe('salta')
        ->and($sicure->reject(fn ($c) => $c === $giaScelta || $c === $condominio)->map(fn ($c) => $decisioni[$c] ?? null)->unique()->values()->all())->toBe(['unisci'])
        ->and($decisioni)->not->toHaveKey($condominio)
        ->and($decisioni)->toHaveCount($sicure->count() - 1)
        ->and($sulNome->filter(fn ($c) => isset($decisioni[$c]))->all())->toBe([])
        ->and(array_keys($decisioni))->not->toContain(AnteprimaImport::UNISCI_STESSO_CODICE_FISCALE);
});

it('senza il permesso di modificarle, il pulsante non unisce le persone né il condominio', function () {
    $batch = tdiSecondaVolta(tdiUtente());
    $altro = tdiUtente(puoModificare: false);
    $batch->update(['user_id' => $altro->id]);

    tdiDecidi($altro, $batch, AnteprimaImport::UNISCI_STESSO_CODICE_FISCALE, 'unisci');

    expect($batch->fresh()->decisioni ?? [])->toBe([]);
});

it('divide insieme i nomi doppi ancora da decidere; quelli divisi restano nella pagina e si può tornare indietro', function () {
    $utente = tdiUtente();
    $batch = tdiCarica($utente);

    $doppi = collect(tdiProps($utente, $batch)['anteprima']['persone']['da_dividere']);
    expect($doppi->count())->toBeGreaterThan(1)
        ->and(tdiProps($utente, $batch)['anteprima']['persone']['divisi'])->toBe([]);
    $lasciato = $doppi->first();
    tdiDecidi($utente, $batch, 'soggetto:'.$lasciato['chiave'], 'lascia');

    tdiDecidi($utente, $batch, AnteprimaImport::DIVIDI_I_NOMI_DOPPI, 'dividi');

    $persone = tdiProps($utente, $batch)['anteprima']['persone'];
    expect(array_column($persone['da_dividere'], 'chiave'))->toBe([$lasciato['chiave']])
        ->and($persone['divisi'])->toEqualCanonicalizing($doppi->skip(1)->values()->all())
        ->and(array_keys($batch->fresh()->decisioni))->not->toContain(AnteprimaImport::DIVIDI_I_NOMI_DOPPI);

    // Tornare indietro: il nome doppio è di nuovo una persona sola.
    $diviso = $persone['divisi'][0];
    tdiDecidi($utente, $batch, 'soggetto:'.$diviso['chiave'], 'lascia');
    $persone = tdiProps($utente, $batch)['anteprima']['persone'];
    expect(array_column($persone['da_dividere'], 'chiave'))->toContain($diviso['chiave'])
        ->and(array_column($persone['divisi'], 'chiave'))->not->toContain($diviso['chiave']);
});
