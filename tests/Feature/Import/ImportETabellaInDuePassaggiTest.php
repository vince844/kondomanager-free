<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'importazione non scrive dentro una tabella in due passaggi (issue #75).
 *
 * I millesimi di una tabella in due passaggi li scrive il programma, dal valore degli edifici e dalle tabelle interne. Un file dei millesimi
 * con una tabella dello stesso nome non deve cambiarli: `LivelloTabelle` salta una tabella che c'è già, e questa prova tiene fermo che lo fa
 * anche quando la tabella è in due passaggi, senza toccarne né la forma né i valori.
 */

use App\Models\ImportBatch;
use App\Models\QuotaTabella;
use App\Models\Tabella;
use App\Services\Import\Canonical\CanonicalCondominio;
use App\Services\Import\ImportContext;
use App\Services\Import\ImportRunner;
use App\Services\Import\Livelli\LivelloCondominio;
use App\Services\Import\Livelli\LivelloTabelle;
use App\Services\Import\Livelli\LivelloUnita;
use App\Services\Import\Parser\AnagraficaMillesimiParser;
use App\Services\Import\ReportRecognizer;
use App\Services\Import\SpreadsheetReader;
use Database\Seeders\TipologieImmobiliSeeder;

beforeEach(fn () => test()->seed(TipologieImmobiliSeeder::class));

function itdpContesto(): ImportContext
{
    $fogli = (new SpreadsheetReader)->leggi(base_path('tests/Fixtures/import/danea/millesimi_tabelle_miste.xls'));
    $letto = (new AnagraficaMillesimiParser)->estrai($fogli[0], (new ReportRecognizer)->riconosci($fogli[0])->rigaIntestazione);

    return (new ImportContext(ImportBatch::create(['sorgente' => 'danea'])))
        ->conCanonico(LivelloCondominio::CHIAVE, new CanonicalCondominio(nome: 'Millesimi Prova', codiceFiscale: '00321760282', indirizzo: 'Via Roma 15'))
        ->conCanonico(LivelloUnita::CHIAVE, $letto['immobili'])
        ->conCanonico(LivelloTabelle::CHIAVE, $letto['tabelle']);
}

it('un file con una tabella dello stesso nome salta la tabella in due passaggi, e i suoi millesimi restano quelli del programma', function () {
    (new ImportRunner)->esegui(itdpContesto(), [], ['condominio', 'unita', 'tabelle']);
    $tabella = Tabella::query()->where('nome', 'idraulico')->sole();
    // La tabella diventa in due passaggi, con valori che il file non ha: se l'importazione li riscrivesse, si vedrebbe.
    $tabella->forceFill(['formazione' => Tabella::DUE_PASSAGGI])->save();
    QuotaTabella::query()->where('tabella_id', $tabella->id)->update(['valore' => 12.34567]);
    $quote = QuotaTabella::query()->where('tabella_id', $tabella->id)->count();

    $esiti = (new ImportRunner)->esegui(itdpContesto(), ['condominio:00321760282' => 'salta'], ['condominio', 'unita', 'tabelle']);

    expect($esiti['tabelle']->riuscito())->toBeTrue()
        ->and($esiti['tabelle']->creati)->toBe(0)
        ->and($tabella->refresh()->inDuePassaggi())->toBeTrue()
        ->and(QuotaTabella::query()->where('tabella_id', $tabella->id)->count())->toBe($quote)
        ->and(QuotaTabella::query()->where('tabella_id', $tabella->id)->pluck('valore')->map(fn ($v) => (float) $v)->unique()->values()->all())->toBe([12.34567])
        ->and(Tabella::query()->where('nome', 'idraulico')->count())->toBe(1);
});
