<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\CondominioService;
use App\Services\Import\Controlli\ControlliPostImport;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

/**
 * La nota «nasce terminato» si legge una volta sola (decisione 1445 (2)).
 *
 * Il condominio «Fixture» ha il 2025/2026 in corso, e Mario carica il riparto del 2024/2025: l'anno entra terminato, e i saldi vanno nel 2025/2026.
 * La nota che lo dice la scrive la verifica sul condominio, prima della conferma, e la ripete la scrittura sugli esercizi: l'esito, «Da controllare»
 * e il PDF del rapporto la mostravano due volte. Ora il rapporto la tiene una volta, quella della scrittura; la verifica la dice ancora prima di
 * scrivere. I file sono quelli delle altre prove di importazione (`tests/Fixtures/import/danea`).
 */
function ntuUtente(): User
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
function ntuImporta(User $chi): ImportBatch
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

it('l\'anno passato importato: la nota «nasce terminato» una volta nell\'esito, in «Da controllare» e nel PDF', function () {
    $fixture = Condominio::create(['nome' => 'Fixture', 'codice_fiscale' => '00000000001', 'indirizzo' => 'Via Prova 1']);
    $inCorso = Esercizio::create(['condominio_id' => $fixture->id, 'nome' => 'Esercizio 2025/2026', 'descrizione' => 'Esercizio 2025/2026',
        'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31', 'stato' => Esercizio::IN_CORSO]);
    app(CondominioService::class)->createDefaultGestione($fixture, $inCorso);
    $mario = ntuUtente();

    $lotto = ntuImporta($mario);
    expect($lotto->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Esercizio::where('condominio_id', $fixture->id)->where('nome', '2024/2025')->value('stato'))->toBe(Esercizio::TERMINATO);

    // Il rapporto: una volta, sugli esercizi, dalla scrittura.
    $nelRapporto = collect($lotto->rapporto['livelli'])->flatMap(fn (array $l) => collect($l['avvisi'])
        ->where('codice', 'esercizi.nasce_terminato')->map(fn (array $a) => $l['livello'].'/'.$a['origine']))->values()->all();
    expect($nelRapporto)->toBe(['esercizi/scrittura']);

    // «Da controllare» del condominio: una voce, con una nota sola, fra «Solo per saperlo».
    $voci = collect((new ControlliPostImport)->perLotto($lotto))->where('codice', 'esercizi.nasce_terminato')->values();
    expect($voci)->toHaveCount(1)
        ->and($voci[0]['quante'])->toBe(1)
        ->and($voci[0]['stato'])->toBe('nota')
        ->and($voci[0]['titolo'])->toContain('nasce terminato, perché il condominio ha già un esercizio in corso');

    // L'esito: la stessa voce una volta, e una volta la frase negli avvisi della riga.
    $esito = test()->actingAs($mario)->get(route('import.esito', $lotto->uuid))->assertOk()->viewData('page')['props'];
    expect(collect($esito['controlli'])->where('codice', 'esercizi.nasce_terminato'))->toHaveCount(1)
        ->and(collect($esito['rapporto']['livelli'])->sum(fn (array $l) => collect($l['avvisi'])->where('codice', 'esercizi.nasce_terminato')->count()))->toBe(1);

    // Il PDF, letto con `pdftotext`: la frase una volta.
    if (trim((string) shell_exec('command -v pdftotext')) === '') {
        $this->markTestSkipped('pdftotext non c\'è su questa macchina.');
    }
    $pdf = test()->actingAs($mario)->get(route('import.rapporto', $lotto->uuid))->assertOk()->getContent();
    $file = tempnam(sys_get_temp_dir(), 'ntu_');
    file_put_contents($file, $pdf);
    $testo = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' - 2>/dev/null'));
    @unlink($file);
    expect(substr_count($testo, 'nasce terminato'))->toBe(1);
});

it('la verifica la dice ancora prima di scrivere, sul condominio', function () {
    $fixture = Condominio::create(['nome' => 'Fixture', 'codice_fiscale' => '00000000001', 'indirizzo' => 'Via Prova 1']);
    $inCorso = Esercizio::create(['condominio_id' => $fixture->id, 'nome' => 'Esercizio 2025/2026', 'descrizione' => 'Esercizio 2025/2026',
        'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31', 'stato' => Esercizio::IN_CORSO]);
    app(CondominioService::class)->createDefaultGestione($fixture, $inCorso);
    $mario = ntuUtente();

    $file = [];
    foreach (['elenco_unita.xls', 'riparto_consuntivo.xls', 'millesimi_tabelle_miste.xls'] as $nome) {
        $file[] = new UploadedFile(base_path('tests/Fixtures/import/danea/'.$nome), $nome, 'application/vnd.ms-excel', test: true);
    }
    test()->actingAs($mario)->post(route('import.store'), ['file' => $file])->assertSessionHasNoErrors();

    $letto = app(\App\Services\Import\ImportVerificaService::class)->verifica(ImportBatch::latest('id')->first());
    expect(collect($letto['esiti']['condominio']->rilievi)->where('codice', 'esercizi.nasce_terminato'))->toHaveCount(1);
});
