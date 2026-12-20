<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\ImportBatch;
use App\Models\Saldo;
use App\Models\User;
use App\Services\CondominioService;
use App\Services\Import\SaltatiDelLotto;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

/**
 * Un saldo che non è entrato perché la sua posizione aveva già un'altra cifra non «c'era già» (Coda 1040).
 *
 * La pagina dell'esito racconta ogni riga con tre conti (`SaltatiDelLotto`): c'erano già, ripetuti nei file, non entrati. Il livello dei saldi non
 * registra i saldi saltati, e prima tutti si contavano «c'erano già»: accanto al badge «cifre diverse, da controllare» la riga diceva «4 c'erano già»
 * anche per il saldo che in archivio ha un'altra cifra. Il PDF del rapporto li dice saltati, con la stessa parola del badge; la pagina deve dire la
 * stessa cosa. I file sono quelli delle altre prove di importazione (`tests/Fixtures/import/danea`).
 */
function sccUtente(): User
{
    foreach (['Crea condomini', 'Accesso pannello amministratore', 'Importa dati', 'Modifica anagrafiche', 'Modifica condomini'] as $nome) {
        Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }

    $u = User::factory()->create();
    $u->givePermissionTo(['Crea condomini', 'Importa dati', 'Modifica anagrafiche', 'Modifica condomini']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $u;
}

/** I tre file di Danea caricati e confermati, con «Lascia com'è» sui nomi doppi e «salta» sulle cose che esistono già. */
function sccImporta(User $chi): ImportBatch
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

beforeEach(function () {
    $this->withoutVite();
    test()->seed(TipologieImmobiliSeeder::class);
    Storage::fake('local');
});

it('gli stessi file caricati di nuovo: un saldo entra, uno ha un\'altra cifra e non entra, gli altri c\'erano già con la stessa cifra', function () {
    $utente = sccUtente();
    $prima = sccImporta($utente);
    expect($prima->stato)->toBe(ImportBatch::STATO_COMPLETATO);

    // Dopo la prima importazione: un saldo tolto a mano (rientra), e uno corretto a mano (€ 100,00 in più: la cifra del file non è più quella).
    $saldi = Saldo::where('condominio_id', $prima->condominio_id)->orderBy('id')->get();
    expect($saldi)->toHaveCount(5);
    $saldi[0]->delete();
    $saldi[1]->update(['saldo_iniziale' => $saldi[1]->saldo_iniziale + 10000]);

    $seconda = sccImporta($utente);
    $livello = collect($seconda->rapporto['livelli'])->firstWhere('livello', 'saldi');

    expect($seconda->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and([$livello['creati'], $livello['saltati']])->toBe([1, 4])
        ->and(collect($livello['avvisi'])->firstWhere('codice', 'saldi.posto_gia_occupato')['messaggio'])->toStartWith('1 posizione ha già un saldo con una cifra diversa')
        ->and(SaltatiDelLotto::perLivello($seconda)['saldi'])->toBe(['gia' => 3, 'ripetuti' => 0, 'fuori' => 1]);

    // La pagina dell'esito riceve gli stessi conti, e fra le cose da controllare c'è la voce con le due cifre.
    $esito = test()->actingAs($utente)->get(route('import.esito', $seconda->uuid))->assertOk()->viewData('page')['props'];
    expect($esito['saltati']['saldi'])->toBe(['gia' => 3, 'ripetuti' => 0, 'fuori' => 1])
        ->and(collect($esito['controlli'])->firstWhere('codice', 'saldi.posto_gia_occupato')['stato'])->toBe('aperto');
});

it('nell\'esercizio in corso, con l\'anno passato: le posizioni con un\'altra cifra non sono entrate, quelle con la stessa sì, c\'erano già', function () {
    $lotto = ImportBatch::create([
        'sorgente' => 'danea', 'stato' => ImportBatch::STATO_COMPLETATO, 'condominio_id' => Condominio::factory()->create()->id,
        'rapporto' => ['livelli' => [
            ['livello' => 'condominio', 'creati' => 0, 'uniti' => 1, 'saltati' => 0, 'avvisi' => []],
            ['livello' => 'saldi', 'creati' => 0, 'uniti' => 0, 'saltati' => 5, 'avvisi' => [[
                'codice' => 'saldi.posto_occupato_nell_in_corso',
                'messaggio' => '2 posizioni con una cifra diversa già nell\'esercizio in corso, e il saldo del file non è entrato: Mario Rossi su Interno 4: '
                    .'€ 120,00 già nell\'esercizio in corso, € 150,00 nel file; Anna Bianchi su Interno 5: € 80,00 già nell\'esercizio in corso, € 0,00 nel file. '
                    .'Le altre 3 hanno la stessa cifra.',
            ]]],
        ]],
    ]);

    expect(SaltatiDelLotto::perLivello($lotto)['saldi'])->toBe(['gia' => 3, 'ripetuti' => 0, 'fuori' => 2]);
});

it('l\'anno passato caricato di nuovo, con due saldi dell\'esercizio in corso cambiati a mano: il conto legge l\'avviso vero', function () {
    // Il condominio «Fixture» ha il 2025/2026 in corso; il riparto del 2024/2025 entra terminato, e i suoi saldi nell'esercizio in corso.
    $fixture = Condominio::create(['nome' => 'Fixture', 'codice_fiscale' => '00000000001', 'indirizzo' => 'Via Prova 1']);
    $inCorso = Esercizio::create(['condominio_id' => $fixture->id, 'nome' => 'Esercizio 2025/2026', 'descrizione' => 'Esercizio 2025/2026',
        'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31', 'stato' => Esercizio::IN_CORSO]);
    app(CondominioService::class)->createDefaultGestione($fixture, $inCorso);
    $utente = sccUtente();
    $prima = sccImporta($utente);
    expect($prima->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Saldo::where('esercizio_id', $inCorso->id)->count())->toBe(5);

    // Due saldi dell'esercizio in corso cambiati a mano: uno a € 500,00 di debito, uno a € 50,00 di credito.
    $saldi = Saldo::where('esercizio_id', $inCorso->id)->orderBy('id')->get();
    $saldi[0]->update(['saldo_iniziale' => 50000]);
    $saldi[1]->update(['saldo_iniziale' => -5000]);

    // Gli stessi file di nuovo: nessun saldo entra; due hanno un'altra cifra, tre la stessa.
    $seconda = sccImporta($utente);
    $livello = collect($seconda->rapporto['livelli'])->firstWhere('livello', 'saldi');
    $avviso = collect($livello['avvisi'])->firstWhere('codice', 'saldi.posto_occupato_nell_in_corso');

    // La frase è quella che scrive `LivelloSaldi`: se un giorno non comincia più con il numero, il conto qui sotto cambia e la prova diventa rossa.
    expect($seconda->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and([$livello['creati'], $livello['saltati']])->toBe([0, 5])
        ->and($avviso)->not->toBeNull()
        ->and(SaltatiDelLotto::perLivello($seconda)['saldi'])->toBe(['gia' => 3, 'ripetuti' => 0, 'fuori' => 2]);

    $esito = test()->actingAs($utente)->get(route('import.esito', $seconda->uuid))->assertOk()->viewData('page')['props'];
    expect($esito['saltati']['saldi'])->toBe(['gia' => 3, 'ripetuti' => 0, 'fuori' => 2]);
});
