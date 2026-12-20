<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\ImportBatch;
use App\Models\Saldo;
use App\Models\User;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

/**
 * Annullare la prima importazione di un condominio quando dopo ne sono entrate altre (decisione 1445 (1)).
 *
 * Lunedì Mario importa Aurora: nasce il condominio, con 5 saldi. Poi toglie un saldo a mano, e martedì importa di nuovo gli stessi file: il saldo
 * rientra con la seconda importazione. Mercoledì annulla la prima. Sparisce il condominio, e con lui anche il saldo della seconda: la finestra di
 * conferma diceva «4 saldi», e ne sparivano 5. Ora nomina anche le importazioni fatte dopo, con il giorno, l'ora e quello che hanno portato, e
 * annullare resta possibile. I file sono quelli delle altre prove di importazione (`tests/Fixtures/import/danea`).
 */
function acdUtente(): User
{
    foreach (['Crea condomini', 'Accesso pannello amministratore', 'Importa dati', 'Modifica anagrafiche', 'Modifica condomini', 'Elimina condomini'] as $nome) {
        Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }

    $u = User::factory()->create();
    $u->givePermissionTo(['Crea condomini', 'Importa dati', 'Modifica anagrafiche', 'Modifica condomini', 'Elimina condomini']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $u;
}

/** I tre file di Danea caricati e confermati, con «Lascia com'è» sui nomi doppi e «salta» sulle cose che esistono già. */
function acdImporta(User $chi): ImportBatch
{
    $file = [];
    foreach (['elenco_unita.xls', 'riparto_consuntivo.xls', 'millesimi_tabelle_miste.xls'] as $nome) {
        $file[] = new UploadedFile(base_path('tests/Fixtures/import/danea/'.$nome), $nome, 'application/vnd.ms-excel', test: true);
    }
    test()->actingAs($chi)->post(route('import.store'), ['file' => $file])->assertSessionHasNoErrors();
    $batch = ImportBatch::latest('id')->first();

    $anteprima = test()->actingAs($chi)->get(route('import.anteprima', $batch->uuid))->assertOk()->viewData('page')['props']['anteprima'];
    foreach ($anteprima['persone']['da_dividere'] as $d) {
        test()->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => 'soggetto:'.$d['chiave'], 'scelta' => 'lascia'])->assertSessionHasNoErrors();
    }
    foreach ($anteprima['collisioni']['voci'] as $v) {
        $scelta = collect(['salta', 'lascia', 'unisci'])->first(fn (string $s) => in_array($s, $v['scelte'], true));
        test()->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => $v['chiave_decisione'], 'scelta' => $scelta])->assertSessionHasNoErrors();
    }
    test()->actingAs($chi)->post(route('import.conferma', $batch->uuid))->assertRedirect(route('import.esito', $batch->uuid));

    return $batch->fresh();
}

/** Il verdetto dell'annullamento, come lo riceve la pagina dell'esito. */
function acdAnnullamento(User $chi, ImportBatch $lotto): array
{
    return test()->actingAs($chi)->get(route('import.esito', $lotto->uuid))->assertOk()->viewData('page')['props']['annullamento'];
}

beforeEach(function () {
    $this->withoutVite();
    test()->seed(TipologieImmobiliSeeder::class);
    Storage::fake('local');
});

it('la finestra nomina le importazioni fatte dopo, con il giorno, l\'ora e i saldi che hanno portato; e annullare resta possibile', function () {
    $mario = acdUtente();
    $prima = acdImporta($mario);
    $condominio = $prima->condominio_id;

    // Con una sola importazione non c'è niente da nominare.
    expect(acdAnnullamento($mario, $prima)['dopo'])->toBe([]);

    // Un saldo tolto a mano: la seconda importazione degli stessi file lo riporta.
    Saldo::where('condominio_id', $condominio)->orderBy('id')->first()->delete();
    $seconda = acdImporta($mario);
    // La terza trova tutto com'è: entra nel condominio, e non porta niente di nuovo.
    $terza = acdImporta($mario);
    expect([$seconda->stato, $terza->stato])->toBe([ImportBatch::STATO_COMPLETATO, ImportBatch::STATO_COMPLETATO])
        ->and([$seconda->condominio_id, $terza->condominio_id])->toBe([$condominio, $condominio]);

    $verdetto = acdAnnullamento($mario, $prima);
    $quando = fn (ImportBatch $b, string $formato) => DateHelper::istanteUtente($b->completato_at, $formato);

    expect($verdetto['possibile'])->toBeTrue()
        ->and($verdetto['conteggi']['saldi'])->toBe(4)
        ->and($verdetto['dopo'])->toBe([
            ['giorno' => $quando($seconda, 'd/m/Y'), 'ora' => $quando($seconda, 'H:i'), 'conteggi' => ['saldi' => 1]],
            ['giorno' => $quando($terza, 'd/m/Y'), 'ora' => $quando($terza, 'H:i'), 'conteggi' => []],
        ])
        // I numeri della finestra sono quelli che spariscono davvero: 4 della prima e 1 della seconda, i 5 saldi del condominio.
        ->and($verdetto['conteggi']['saldi'] + collect($verdetto['dopo'])->sum(fn ($d) => $d['conteggi']['saldi'] ?? 0))
        ->toBe(Saldo::where('condominio_id', $condominio)->count());

    test()->actingAs($mario)->delete(route('import.annulla', $prima->uuid))->assertRedirect()->assertSessionHasNoErrors();

    expect(Condominio::find($condominio))->toBeNull()
        ->and(Saldo::where('condominio_id', $condominio)->count())->toBe(0)
        ->and($prima->fresh()->stato)->toBe(ImportBatch::STATO_ANNULLATO);

    // Le importazioni fatte dopo restano come ricevuta: completate, senza condominio, e non si annullano più.
    foreach ([$seconda, $terza] as $dopo) {
        expect($dopo->fresh()->only(['stato', 'condominio_id']))->toBe(['stato' => ImportBatch::STATO_COMPLETATO, 'condominio_id' => null])
            ->and(acdAnnullamento($mario, $dopo)['possibile'])->toBeFalse();
    }
});
