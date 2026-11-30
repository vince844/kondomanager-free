<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Anagrafica;
use App\Models\ImportBatch;
use App\Models\Saldo;
use App\Services\Import\Canonical\CanonicalSaldiApertura;
use App\Services\Import\ImportContext;
use App\Services\Import\ImportRunner;
use App\Services\Import\Livelli\LivelloCondominio;
use App\Services\Import\Livelli\LivelloEsercizi;
use App\Services\Import\Livelli\LivelloSaldi;
use App\Services\Import\Livelli\LivelloSoggetti;
use App\Services\Import\Livelli\LivelloTabelle;
use App\Services\Import\Livelli\LivelloTitolarita;
use App\Services\Import\Livelli\LivelloUnita;
use App\Services\Import\Parser\AnagraficaMillesimiParser;
use App\Services\Import\Parser\BannerParser;
use App\Services\Import\Parser\ElencoUnitaParser;
use App\Services\Import\Parser\RipartoConsuntivoParser;
use App\Services\Import\ReportRecognizer;
use App\Services\Import\SpreadsheetReader;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Il saldo da importare accanto alle righe di un passaggio (Coda 282).
 *
 * Il livello dei saldi saltava il saldo di una persona se sulla stessa unità, gestione ed esercizio trovava una riga qualsiasi: anche la
 * riga del conguaglio di un passaggio (`subentro_id`) o una legata a un passaggio (`passaggio_id`). Il saldo di apertura non entrava, e
 * l'esito diceva «saltato». Il posto del saldo è lo stesso della scheda dei saldi: quelle righe non lo occupano.
 */
beforeEach(fn () => test()->seed(TipologieImmobiliSeeder::class));

function sdpContesto(): ImportContext
{
    $reader = new SpreadsheetReader;
    $ric = new ReportRecognizer;

    $riparto = $reader->leggi(base_path('tests/Fixtures/import/danea/riparto_consuntivo.xls'))[0];
    $banner = (new BannerParser)->estrai($riparto);
    $saldi = (new RipartoConsuntivoParser)->estrai($riparto, $ric->riconosci($riparto)->rigaIntestazione);
    $elenco = $reader->leggi(base_path('tests/Fixtures/import/danea/elenco_unita.xls'))[0];
    $letto = (new ElencoUnitaParser)->estrai($elenco, $ric->riconosci($elenco)->rigaIntestazione);
    $mill = $reader->leggi(base_path('tests/Fixtures/import/danea/millesimi_tabelle_miste.xls'))[0];
    $millesimi = (new AnagraficaMillesimiParser)->estrai($mill, $ric->riconosci($mill)->rigaIntestazione);

    return (new ImportContext(ImportBatch::create(['sorgente' => 'danea'])))
        ->conCanonico(LivelloCondominio::CHIAVE, $banner['condominio'])
        ->conCanonico(LivelloEsercizi::CHIAVE, $banner['esercizio'])
        ->conCanonico(LivelloSoggetti::CHIAVE, $letto['soggetti'])
        ->conCanonico(LivelloUnita::CHIAVE, [...$millesimi['immobili'], ...$letto['immobili']])
        ->conCanonico(LivelloTitolarita::CHIAVE, $letto['titolarita'])
        ->conCanonico(LivelloTabelle::CHIAVE, $millesimi['tabelle'])
        ->conCanonico(LivelloSaldi::CHIAVE, new CanonicalSaldiApertura(
            righe: $saldi['saldi'],
            totaleRiferimentoCents: $saldi['totale_riferimento_cents'],
            arrotondamentiCents: $saldi['arrotondamenti_cents'],
        ));
}

/** Le decisioni della seconda importazione: condominio, esercizio e persone già in archivio si saltano. */
function sdpDecisioni(): array
{
    $decisioni = ['condominio:00000000001' => 'salta', 'esercizi:2024/2025' => 'salta'];
    foreach (Anagrafica::pluck('codice_fiscale')->filter() as $cf) {
        $decisioni['soggetti:'.$cf] = 'salta';
    }
    foreach (Anagrafica::whereNull('codice_fiscale')->pluck('nome') as $nome) {
        $decisioni['soggetti:nome:'.mb_strtolower($nome)] = 'salta';
    }

    return $decisioni;
}

it('dopo un passaggio, il saldo di apertura della stessa persona, unità e gestione entra accanto alle righe del passaggio', function () {
    (new ImportRunner)->esegui(sdpContesto());

    $gialli = Anagrafica::where('nome', 'GIALLI FRANCESCA')->firstOrFail();
    $importato = Saldo::where('anagrafica_id', $gialli->id)->firstOrFail();
    $posto = $importato->only(['esercizio_id', 'condominio_id', 'gestione_id', 'immobile_id', 'anagrafica_id']);
    $importato->delete();

    // Un passaggio sull'unità, con la sua riga di conguaglio e una riga legata a lui, tutte e due di GIALLI FRANCESCA.
    $riga = DB::table('anagrafica_immobile')->where('immobile_id', $posto['immobile_id'])->value('id');
    $passaggio = DB::table('subentri')->insertGetId([
        'condominio_id' => $posto['condominio_id'], 'immobile_id' => $posto['immobile_id'], 'anagrafica_uscente_id' => $gialli->id,
        'anagrafica_entrante_id' => $gialli->id, 'riga_uscente_id' => $riga, 'riga_entrante_id' => $riga, 'tipologia' => 'proprietario',
        'tipo_passaggio' => 'vendita', 'decorrenza' => '2025-06-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
    Saldo::create([...$posto, 'saldo_iniziale' => 5000, 'origine' => 'automatico', 'subentro_id' => $passaggio]);
    Saldo::create([...$posto, 'saldo_iniziale' => 700, 'origine' => 'manuale', 'passaggio_id' => $passaggio]);

    $esiti = (new ImportRunner)->esegui(sdpContesto(), sdpDecisioni());

    expect($esiti['saldi']->riuscito())->toBeTrue()
        ->and($esiti['saldi']->creati)->toBe(1)
        ->and(Saldo::where('anagrafica_id', $gialli->id)->whereNull('subentro_id')->whereNull('passaggio_id')->value('saldo_iniziale'))->toBe(120284)
        ->and(Saldo::where('anagrafica_id', $gialli->id)->count())->toBe(3);
});

it('il saldo già importato, senza passaggi, occupa ancora il posto: la seconda importazione non lo raddoppia', function () {
    (new ImportRunner)->esegui(sdpContesto());
    $prima = Saldo::count();

    $esiti = (new ImportRunner)->esegui(sdpContesto(), sdpDecisioni());

    expect($esiti['saldi']->creati)->toBe(0)->and(Saldo::count())->toBe($prima);
});
