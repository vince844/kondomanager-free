<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Immobile;
use App\Models\ImportBatch;
use App\Models\ImportBatchItem;
use App\Models\Saldo;
use App\Services\CondominioService;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\Import\AnnullamentoImportazione;
use App\Services\Import\AnteprimaImport;
use App\Services\Import\Canonical\CanonicalCapitolo;
use App\Services\Import\Canonical\CanonicalEsercizio;
use App\Services\Import\Canonical\CanonicalSaldiApertura;
use App\Services\Import\Canonical\CanonicalStrutturaSpese;
use App\Services\Import\Canonical\CanonicalVoceSpesa;
use App\Services\Import\ImportContext;
use App\Services\Import\ImportRunner;
use App\Services\Import\Livelli\LivelloCapitoli;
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
use Carbon\CarbonImmutable;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(fn () => test()->seed(TipologieImmobiliSeeder::class));

/**
 * Tappa 4a: l'anno passato importato (decisioni 1104, 1120, 1121, 1123, 1122; S07 e D19).
 *
 * I file di prova sono quelli veri dell'importazione: l'anno è il «2024/2025» (dal 01/11/2024 al 31/10/2025) del condominio «Fixture» (codice fiscale
 * 00000000001). Il condominio che c'è già ha l'esercizio in corso dopo di lui, e la scelta «salta» sul condominio lo usa com'è.
 */
function t4aImportazione(?CanonicalEsercizio $anno = null): ImportContext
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
        ->conCanonico(LivelloEsercizi::CHIAVE, $anno ?? $banner['esercizio'])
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

/** Il condominio «Fixture» con i suoi esercizi (nome, dal, al, stato); il primo con stato in corso riceve l'ordinaria. */
function t4aFixtureCon(array $esercizi): Condominio
{
    $c = Condominio::create(['nome' => 'Fixture', 'codice_fiscale' => '00000000001', 'indirizzo' => 'Via Prova 1']);
    foreach ($esercizi as [$nome, $dal, $al, $stato]) {
        $e = Esercizio::create(['condominio_id' => $c->id, 'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $stato]);
        if ($stato === Esercizio::IN_CORSO || $stato === Esercizio::APPROVATO) {
            app(CondominioService::class)->createDefaultGestione($c, $e);
        }
    }

    return $c;
}

function t4aDecisioni(): array
{
    return ['condominio:00000000001' => 'salta'];
}

function t4aAnnoDelFile(string $nome, string $dal, string $al): CanonicalEsercizio
{
    return new CanonicalEsercizio($nome, CarbonImmutable::parse($dal), CarbonImmutable::parse($al), 'ordinario');
}

it('il 2024/2025 importato con il 2025/2026 in corso nasce terminato, e i saldi vanno nell\'in corso con l\'origine', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $inCorso = Esercizio::where('condominio_id', $c->id)->first();

    $esiti = (new ImportRunner)->esegui(t4aImportazione(), t4aDecisioni());

    foreach (['condominio', 'esercizi', 'soggetti', 'unita', 'titolarita', 'tabelle', 'saldi'] as $livello) {
        expect($esiti[$livello]->riuscito())->toBeTrue("il livello «{$livello}» non è passato");
    }

    $anno = Esercizio::where('condominio_id', $c->id)->where('nome', '2024/2025')->first();
    expect($anno->stato)->toBe(Esercizio::TERMINATO)
        ->and(Esercizio::where('condominio_id', $c->id)->where('stato', Esercizio::IN_CORSO)->count())->toBe(1)
        // Nei saldi dell'anno importato non c'è niente; tutti nell'in corso, con l'anno importato come origine.
        ->and(Saldo::where('esercizio_id', $anno->id)->count())->toBe(0)
        ->and(Saldo::where('esercizio_id', $inCorso->id)->count())->toBeGreaterThan(0)
        ->and(Saldo::where('esercizio_id', $inCorso->id)->where('esercizio_origine_id', $anno->id)->where('origine_dichiarata', 'esercizio')->count())
        ->toBe(Saldo::count());

    // € 1.202,84 di debito di Gialli Francesca (come dal riparto): 120284 centesimi, a debito, nell'in corso.
    $gialli = Saldo::whereHas('anagrafica', fn ($q) => $q->where('nome', 'GIALLI FRANCESCA'))->first();
    expect($gialli->saldo_iniziale)->toBe(120284)
        ->and((int) $gialli->esercizio_id)->toBe((int) $inCorso->id)
        // La gestione dei saldi è l'ordinaria dell'in corso.
        ->and($gialli->gestione->tipo)->toBe('ordinaria')
        ->and($gialli->gestione->esercizi()->whereKey($inCorso->id)->exists())->toBeTrue();

    // Un avviso lo dice, con il nome dell'esercizio in corso.
    $avviso = collect($esiti['esercizi']->avvisi)->first(fn ($a) => $a->codice === 'esercizi.nasce_terminato');
    expect($avviso->messaggio)->toContain('nasce terminato')->and($avviso->messaggio)->toContain('i saldi entrano nell\'esercizio in corso');
});

it('con un 2025/2026 approvato e il 2026/2027 in corso il 2024/2025 nasce bloccato, e i saldi non entrano: il 2025/2026 sta in mezzo', function () {
    $c = t4aFixtureCon([
        ['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::APPROVATO],
        ['Esercizio 2026/2027', '2026-11-01', '2027-10-31', Esercizio::IN_CORSO],
    ]);
    $inCorso = Esercizio::where('condominio_id', $c->id)->where('stato', Esercizio::IN_CORSO)->first();

    $esiti = (new ImportRunner)->esegui(t4aImportazione(), t4aDecisioni());

    $anno = Esercizio::where('condominio_id', $c->id)->where('nome', '2024/2025')->first();
    expect($esiti['esercizi']->riuscito())->toBeTrue()
        ->and($anno->stato)->toBe(Esercizio::BLOCCATO)
        ->and($esiti['saldi']->riuscito())->toBeFalse()
        ->and(Saldo::where('esercizio_id', $inCorso->id)->count())->toBe(0);
});

it('senza un esercizio in corso che li riceva i saldi di un anno bloccato non entrano, e lo dice', function () {
    t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::APPROVATO]]);

    $esiti = (new ImportRunner)->esegui(t4aImportazione(), t4aDecisioni());

    expect($esiti['esercizi']->riuscito())->toBeTrue()
        ->and($esiti['saldi']->riuscito())->toBeFalse()
        ->and($esiti['saldi']->prerequisitiMancanti[0]->codice)->toBe('saldi.esercizio_chiuso')
        ->and(Saldo::count())->toBe(0);
});

it('il 2026/2027 importato con il 2025/2026 in corso si rifiuta, con la frase e il nome dell\'esercizio da aprire', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);

    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2026/2027', '2026-11-01', '2027-10-31')), t4aDecisioni());

    $rilievo = $esiti['esercizi']->rilievi[0];
    expect($esiti['esercizi']->riuscito())->toBeFalse()
        ->and($rilievo->codice)->toBe('esercizi.da_aprire')
        ->and($rilievo->messaggio)->toContain('«2026/2027»')->and($rilievo->messaggio)->toContain('«Esercizio 2025/2026»')
        ->and($rilievo->rimedio)->toContain('Apri il 2026/2027')->and($rilievo->rimedio)->toContain('01/11/2026')
        ->and(Esercizio::where('condominio_id', $c->id)->count())->toBe(1)
        ->and(Saldo::count())->toBe(0);
});

it('un anno che si accavalla a un esercizio approvato si rifiuta; con uno terminato resta un avviso', function () {
    $c = t4aFixtureCon([
        ['Esercizio 2024', '2024-01-01', '2024-12-31', Esercizio::APPROVATO],
        ['Esercizio 2025', '2025-01-01', '2025-12-31', Esercizio::IN_CORSO],
    ]);

    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2023/2024', '2023-07-01', '2024-06-30')), t4aDecisioni());

    expect($esiti['esercizi']->riuscito())->toBeFalse()
        ->and($esiti['esercizi']->rilievi[0]->codice)->toBe('esercizi.sovrapposto_chiuso')
        ->and(Esercizio::where('condominio_id', $c->id)->count())->toBe(2);
});

it('l\'anteprima dice prima che l\'anno nasce terminato e che i saldi vanno nell\'in corso, con il nome dell\'esercizio', function () {
    t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $ctx = t4aImportazione();
    $canonici = [LivelloCondominio::CHIAVE => $ctx->canonico(LivelloCondominio::CHIAVE), LivelloEsercizi::CHIAVE => $ctx->canonico(LivelloEsercizi::CHIAVE)];

    $e = (new AnteprimaImport)->costruisci($canonici)['condominio']['esercizio'];
    expect($e['stato'])->toBe('terminato')
        ->and($e['saldi_in'])->toBe('Esercizio 2025/2026')
        ->and($e['frase_stato'])->toBe('L\'esercizio «2024/2025» nasce terminato, perché il condominio ha già un esercizio in corso: i saldi entrano nell\'esercizio in corso, l\'«Esercizio 2025/2026», con l\'esercizio «2024/2025» come esercizio d\'origine.');

    // Un anno dopo l'in corso: lo dice prima di scrivere.
    $dopo = (new AnteprimaImport)->costruisci([LivelloCondominio::CHIAVE => $canonici[LivelloCondominio::CHIAVE],
        LivelloEsercizi::CHIAVE => t4aAnnoDelFile('2026/2027', '2026-11-01', '2027-10-31')])['condominio']['esercizio'];
    expect($dopo['stato'])->toBe('rifiutato')->and($dopo['frase_stato'])->toContain('viene dopo l\'«Esercizio 2025/2026»');

    // Un condominio che non c'è ancora: niente da dire.
    Condominio::query()->delete();
    $nuovo = (new AnteprimaImport)->costruisci($canonici)['condominio']['esercizio'];
    expect($nuovo['frase_stato'])->toBeNull()->and($nuovo['saldi_in'])->toBeNull();
});

it('il preventivo dell\'in corso non cambia: le voci nuove entrano a zero, quelle che c\'erano non si toccano', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $inCorso = Esercizio::where('condominio_id', $c->id)->first();
    $piano = $c->gestioni()->first()->pianoConto ?? \App\Models\Gestionale\PianoConto::create(['gestione_id' => $c->gestioni()->first()->id,
        'condominio_id' => $c->id, 'nome' => 'Piano dei conti']);
    $mastro = \App\Services\Gestionale\CreazioneDellaVoce::contoContabile((int) $c->id, 'standard', 'spesa');
    $capitolo = Conto::create(['piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro, 'parent_id' => null, 'is_capitolo' => true, 'nome' => 'PULIZIE',
        'tipo' => 'spesa', 'importo' => 0]);
    $voce = Conto::create(['piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro, 'parent_id' => $capitolo->id, 'is_capitolo' => false,
        'nome' => 'Pulizia scale', 'tipo' => 'spesa', 'importo' => 300000]);

    // Il preventivo dell'in corso, com'è: € 3.000,00 di Pulizia scale.
    $totale = fn () => (int) Conto::where('piano_conto_id', $piano->id)->where('is_capitolo', false)->sum('importo');
    expect($totale())->toBe(300000);

    $ctx = new ImportContext(ImportBatch::create(['sorgente' => 'danea']));
    $ctx->conCanonico(LivelloEsercizi::CHIAVE, t4aAnnoDelFile('2024/2025', '2024-11-01', '2025-10-31'));
    $ctx->conCanonico(LivelloCapitoli::CHIAVE, new CanonicalStrutturaSpese([
        // Un capitolo che c'è già (con una voce che c'era e una nuova, ai suoi € 1.800,00 di consuntivo) e uno nuovo.
        new CanonicalCapitolo('PULIZIE', [new CanonicalVoceSpesa('Pulizia scale', 180000)], 180000),
        new CanonicalCapitolo('ASSICURAZIONE', [new CanonicalVoceSpesa('Polizza globale', 216700)], 216700),
    ], 396700));
    $ctx->risolvi(LivelloCondominio::CHIAVE, $c);

    expect((new LivelloEsercizi)->commit($ctx)->riuscito())->toBeTrue();
    $esito = (new LivelloCapitoli)->commit($ctx);

    expect($esito->riuscito())->toBeTrue()
        // Il capitolo «PULIZIE» c'era già e si salta; ASSICURAZIONE entra con la sua voce.
        ->and($esito->creati)->toBe(2)->and($esito->saltati)->toBe(1)
        // Il preventivo dell'in corso è lo stesso di prima, centesimo per centesimo.
        ->and($totale())->toBe(300000)
        ->and((int) $voce->fresh()->importo)->toBe(300000)
        ->and(ImportoDellaVoce::nellEsercizio($voce->id, $inCorso))->toBe(300000)
        ->and(Conto::where('piano_conto_id', $piano->id)->where('nome', 'Polizza globale')->first()->importo)->toBe(0)
        // La cifra del consuntivo sta nella descrizione, dove nessun calcolo la legge.
        ->and(Conto::where('nome', 'Polizza globale')->first()->descrizione)->toContain('2.167,00');

    $codici = collect($esito->avvisi)->pluck('codice');
    expect($codici)->toContain('capitoli.nell_anno_in_corso');

    // La frase dice «dell'esercizio», non «di l'esercizio» (Coda 1128 (a)).
    expect(collect($esito->avvisi)->firstWhere('codice', 'capitoli.nell_anno_in_corso')->messaggio)
        ->toBe('Il piano dei conti è della gestione, la stessa dell\'«Esercizio 2025/2026», che è in corso: le voci nuove ci compaiono a € 0,00.');
});

it('la cascata del regime A toglie i saldi di ogni esercizio del condominio, anche quelli nell\'in corso con l\'origine nell\'anno terminato', function () {
    $c = Condominio::create(['nome' => 'Importato', 'codice_fiscale' => '00000000009', 'indirizzo' => 'Via Nuova 2']);
    $terminato = Esercizio::create(['condominio_id' => $c->id, 'nome' => '2024/2025', 'data_inizio' => '2024-11-01', 'data_fine' => '2025-10-31', 'stato' => Esercizio::TERMINATO]);
    $inCorso = Esercizio::create(['condominio_id' => $c->id, 'nome' => '2025/2026', 'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31', 'stato' => Esercizio::IN_CORSO]);
    $g = app(CondominioService::class)->createDefaultGestione($c, $inCorso);
    $immobile = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => 'T4A-1', 'nome' => 'Interno 1', 'interno' => '1']);

    $saldo = Saldo::create(['esercizio_id' => $inCorso->id, 'condominio_id' => $c->id, 'gestione_id' => $g->id, 'immobile_id' => $immobile->id, 'anagrafica_id' => null,
        'saldo_iniziale' => 32000, 'origine' => 'importato', 'origine_dichiarata' => 'esercizio', 'esercizio_origine_id' => $terminato->id]);

    $lotto = ImportBatch::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'condominio_id' => $c->id, 'sorgente' => 'manual',
        'stato' => ImportBatch::STATO_COMPLETATO, 'completato_at' => now()]);
    foreach ([['condominio', $c], ['esercizi', $terminato], ['saldi', $saldo]] as [$livello, $entita]) {
        ImportBatchItem::create(['import_batch_id' => $lotto->id, 'livello' => $livello, 'importabile_type' => $entita::class, 'importabile_id' => $entita->id,
            'azione' => ImportBatchItem::AZIONE_CREATO]);
    }

    $verdetto = (new AnnullamentoImportazione)->verdetto($lotto);
    expect($verdetto->possibile)->toBeTrue()->and($verdetto->conteggi['saldi'])->toBe(1);

    (new AnnullamentoImportazione)->esegui($lotto);

    expect(Saldo::count())->toBe(0)
        ->and(Esercizio::where('condominio_id', $c->id)->count())->toBe(0)
        ->and(Condominio::whereKey($c->id)->exists())->toBeFalse()
        ->and($lotto->fresh()->stato)->toBe(ImportBatch::STATO_ANNULLATO);
});

it('la verifica dice prima, con un avviso, che l\'anno nasce terminato; e con un errore che un anno dopo l\'in corso si rifiuta', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    foreach (['Crea condomini', 'Modifica condomini', 'Accesso pannello amministratore', 'Importa dati'] as $nome) {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }
    $utente = \App\Models\User::factory()->create();
    $utente->givePermissionTo(['Crea condomini', 'Modifica condomini', 'Importa dati']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    // Il condominio c'è già, con il 2025/2026 in corso: il file porta il 2024/2025.
    t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    test()->actingAs($utente)->post(route('import.store'), ['file' => [new \Illuminate\Http\UploadedFile(
        base_path('tests/Fixtures/import/danea/riparto_consuntivo.xls'), 'riparto_consuntivo.xls', 'application/vnd.ms-excel', test: true)]]);

    $letto = app(\App\Services\Import\ImportVerificaService::class)->verifica(ImportBatch::query()->latest('id')->first());
    $rilievi = collect($letto['esiti'])->flatMap(fn ($e) => $e->rilievi)->keyBy('codice');

    expect($rilievi)->toHaveKey('esercizi.nasce_terminato')
        ->and($rilievi['esercizi.nasce_terminato']->severita->value)->toBe('avviso')
        ->and($rilievi['esercizi.nasce_terminato']->messaggio)->toContain('«Esercizio 2025/2026»');

    // Con l'in corso che finisce prima dell'anno del file, l'anno si rifiuta già qui.
    Esercizio::query()->update(['data_inizio' => '2023-11-01', 'data_fine' => '2024-10-31']);
    $letto = app(\App\Services\Import\ImportVerificaService::class)->verifica(ImportBatch::query()->latest('id')->first());
    $errore = collect($letto['esiti'])->flatMap(fn ($e) => $e->rilievi)->first(fn ($r) => $r->codice === 'esercizi.da_aprire');

    expect($errore)->not->toBeNull()->and($errore->severita->value)->toBe('errore')
        ->and($errore->rimedio)->toContain('Apri il 2024/2025')
        ->and(collect($letto['esiti'])->every(fn ($e) => $e->confermabile()))->toBeFalse();
});

it('un anno che si accavalla all\'esercizio in corso si rifiuta nella verifica e al commit (il caso del 2026 dentro il 2025/2026)', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $anno = AnnoImportato_t4a($c, t4aAnnoDelFile('2026', '2026-01-01', '2026-12-31'));

    expect($anno->rilievi()[0]->codice)->toBe('esercizi.sovrapposto_in_corso')
        ->and($anno->rilievi()[0]->messaggio)->toContain('dal 01/01/2026 al 31/12/2026')->toContain('dal 01/11/2025 al 31/10/2026');

    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2026', '2026-01-01', '2026-12-31')), t4aDecisioni());
    expect($esiti['esercizi']->riuscito())->toBeFalse()
        ->and($esiti['esercizi']->rilievi[0]->codice)->toBe('esercizi.sovrapposto_in_corso')
        ->and(Esercizio::where('condominio_id', $c->id)->count())->toBe(1)->and(Saldo::count())->toBe(0);
});

function AnnoImportato_t4a(Condominio $c, CanonicalEsercizio $e): \App\Services\Import\AnnoImportato
{
    return \App\Services\Import\AnnoImportato::per($c, $e);
}

it('un anno che si accavalla a un terminato resta un avviso', function () {
    $c = t4aFixtureCon([['Esercizio 2023/2024', '2023-11-01', '2024-10-31', Esercizio::TERMINATO], ['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2024/2025', '2024-06-01', '2025-05-31')), t4aDecisioni());

    $codici = collect($esiti['esercizi']->avvisi)->pluck('codice');
    expect($esiti['esercizi']->riuscito())->toBeTrue()->and($codici)->toContain('esercizi.sovrapposto')->toContain('esercizi.nasce_terminato')
        ->and(Esercizio::where('condominio_id', $c->id)->where('nome', '2024/2025')->value('stato'))->toBe(Esercizio::TERMINATO);
});

/** I blocchi «saldi che non entrano» della verifica, per un file e un condominio che c'è già. */
function t4aBlocchi(?CanonicalEsercizio $anno = null): \Illuminate\Support\Collection
{
    $ctx = t4aImportazione($anno);
    $canonici = [LivelloCondominio::CHIAVE => $ctx->canonico(LivelloCondominio::CHIAVE), LivelloEsercizi::CHIAVE => $ctx->canonico(LivelloEsercizi::CHIAVE),
        LivelloSaldi::CHIAVE => $ctx->canonico(LivelloSaldi::CHIAVE), LivelloUnita::CHIAVE => $ctx->canonico(LivelloUnita::CHIAVE),
        LivelloSoggetti::CHIAVE => $ctx->canonico(LivelloSoggetti::CHIAVE)];

    return collect(app(\App\Services\Import\ImportVerificaService::class)->saldiCheNonEntrano($canonici))->keyBy('codice');
}

it('senza un esercizio in corso l\'anno passato nasce terminato, mai in corso, e i saldi non entrano (strada B)', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::TERMINATO]]);

    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2024/2025', '2024-11-01', '2025-10-31')), t4aDecisioni());

    $anno = Esercizio::where('condominio_id', $c->id)->where('nome', '2024/2025')->first();
    expect($esiti['esercizi']->riuscito())->toBeTrue()
        ->and($anno->stato)->toBe(Esercizio::TERMINATO)
        ->and(Esercizio::where('condominio_id', $c->id)->where('stato', Esercizio::IN_CORSO)->count())->toBe(0)
        ->and($esiti['saldi']->riuscito())->toBeFalse()
        ->and(Saldo::count())->toBe(0);
    // Il 10/02/2026 va ancora nel 2025/2026.
    expect(Esercizio::where('condominio_id', $c->id)->whereDate('data_inizio', '<=', '2026-02-10')->whereDate('data_fine', '>=', '2026-02-10')->value('nome'))->toBe('Esercizio 2025/2026');
});

it('senza in corso la verifica dà un «da decidere» con «Importa senza i saldi», e il rimedio manda al wizard senza far ricaricare il file', function () {
    t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::TERMINATO]]);

    $blocco = t4aBlocchi(t4aAnnoDelFile('2024/2025', '2024-11-01', '2025-10-31'))['saldi.senza_esercizio_in_corso'];

    expect($blocco['rilievo']->messaggio)->toContain('nasce terminato')->toContain('«Esercizio 2025/2026»')
        ->and($blocco['rilievo']->rimedio)->toContain('importa tutto il resto senza i saldi')->toContain('dalla loro pagina')
        ->and($blocco['rilievo']->rimedio)->not->toContain('ricarica il file')->not->toContain('Nuovo esercizio')
        ->and($blocco['strada'])->not->toContain('ricarica il file');
});

it('un condominio senza nessun esercizio dà ancora il primo in corso, anche dall\'importazione', function () {
    $c = Condominio::create(['nome' => 'Fixture', 'codice_fiscale' => '00000000001', 'indirizzo' => 'Via Prova 1']);

    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2024/2025', '2024-11-01', '2025-10-31')), t4aDecisioni());

    expect(Esercizio::where('condominio_id', $c->id)->where('nome', '2024/2025')->value('stato'))->toBe(Esercizio::IN_CORSO)
        ->and($esiti['saldi']->riuscito())->toBeTrue();
});

it('N2, in mezzo: fra l\'anno del file e l\'in corso c\'è un esercizio, i saldi non entrano e la verifica lo dice con il suo nome', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::TERMINATO], ['Esercizio 2026/2027', '2026-11-01', '2027-10-31', Esercizio::IN_CORSO]]);

    $blocco = t4aBlocchi(t4aAnnoDelFile('2024/2025', '2024-11-01', '2025-10-31'))['saldi.senza_esercizio_in_corso'];
    expect($blocco['rilievo']->messaggio)->toContain('«Esercizio 2025/2026»')->toContain('già nel suo saldo d\'apertura')
        ->and($blocco['rilievo']->rimedio)->toContain('senza i saldi');

    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2024/2025', '2024-11-01', '2025-10-31')), t4aDecisioni());
    expect($esiti['esercizi']->riuscito())->toBeTrue()->and($esiti['saldi']->riuscito())->toBeFalse()->and(Saldo::count())->toBe(0);
});

it('N2, già saldi: l\'anno del file c\'è con i suoi saldi, e i saldi del file non vanno nell\'in corso a contarsi due volte', function () {
    $c = t4aFixtureCon([['Esercizio 2024/2025', '2024-11-01', '2025-10-31', Esercizio::TERMINATO], ['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $anno = Esercizio::where('condominio_id', $c->id)->where('nome', 'Esercizio 2024/2025')->first();
    $gestione = $c->gestioni()->first();
    $immobile = Immobile::create(['condominio_id' => $c->id, 'nome' => 'Int. 1', 'descrizione' => 'Int. 1', 'tipologia_immobile_id' => \App\Models\TipologiaImmobile::first()->id]);
    Saldo::create(['esercizio_id' => $anno->id, 'condominio_id' => $c->id, 'gestione_id' => $gestione->id, 'immobile_id' => $immobile->id, 'saldo_iniziale' => 1000, 'origine' => 'manuale']);

    $blocco = t4aBlocchi(t4aAnnoDelFile('Esercizio 2024/2025', '2024-11-01', '2025-10-31'))['saldi.senza_esercizio_in_corso'];
    expect($blocco['rilievo']->messaggio)->toContain('ha già i suoi saldi');

    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('Esercizio 2024/2025', '2024-11-01', '2025-10-31')), t4aDecisioni() + ['esercizi:Esercizio 2024/2025' => 'salta']);
    expect(Saldo::where('esercizio_id', Esercizio::where('stato', Esercizio::IN_CORSO)->value('id'))->count())->toBe(0);
});

it('N2, un buco: l\'in corso non comincia il giorno dopo la fine dell\'anno del file, i saldi non entrano', function () {
    t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);

    $blocchi = t4aBlocchi(t4aAnnoDelFile('2023/2024', '2023-11-01', '2024-10-31'));

    expect($blocchi)->toHaveKey('saldi.senza_esercizio_in_corso')
        ->and($blocchi['saldi.senza_esercizio_in_corso']['rilievo']->messaggio)->toContain('31/10/2024')->toContain('01/11/2025');
});

it('N2, il caso contiguo resta com\'è: l\'in corso comincia il giorno dopo e l\'anno non ha saldi suoi', function () {
    t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);

    expect(t4aBlocchi(t4aAnnoDelFile('2024/2025', '2024-11-01', '2025-10-31')))->not->toHaveKey('saldi.senza_esercizio_in_corso');
});

it('il caso di Gialli: € 500,00 nel 2025/2026 terminato e 2024/2025 importato con € 1.202,84, i saldi non entrano e Gialli resta a € 500,00', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::TERMINATO], ['Esercizio 2026/2027', '2026-11-01', '2027-10-31', Esercizio::IN_CORSO]]);
    $ospite = Esercizio::where('nome', 'Esercizio 2025/2026')->first();
    $inCorso = Esercizio::where('stato', Esercizio::IN_CORSO)->first();
    // Il 2025/2026 ha i suoi saldi d'apertura (Gialli a € 500,00): quelli del 2025/2026 importati, portati nel suo esercizio.
    (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('Esercizio 2025/2026', '2025-11-01', '2026-10-31')), t4aDecisioni() + ['esercizi:Esercizio 2025/2026' => 'salta']);
    Saldo::query()->update(['esercizio_id' => $ospite->id, 'esercizio_origine_id' => null]);
    Saldo::whereHas('anagrafica', fn ($q) => $q->where('nome', 'GIALLI FRANCESCA'))->update(['saldo_iniziale' => 50000]);
    $prima = Saldo::count();

    $decisioni = t4aDecisioni();
    foreach (\App\Models\Anagrafica::pluck('codice_fiscale')->filter() as $cf) {
        $decisioni['soggetti:'.$cf] = 'salta';
    }
    foreach (\App\Models\Anagrafica::whereNull('codice_fiscale')->pluck('nome') as $nome) {
        $decisioni['soggetti:nome:'.mb_strtolower($nome)] = 'salta';
    }
    (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2024/2025', '2024-11-01', '2025-10-31')), $decisioni);

    expect($prima)->toBeGreaterThan(0)->and(Saldo::count())->toBe($prima)
        ->and(Saldo::where('esercizio_id', $inCorso->id)->count())->toBe(0)
        ->and((int) Saldo::whereHas('anagrafica', fn ($q) => $q->where('nome', 'GIALLI FRANCESCA'))->first()->saldo_iniziale)->toBe(50000);
});

it('la verifica dice prima che i saldi non entreranno quando l\'anno è bloccato e non c\'è un esercizio in corso', function () {
    t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::APPROVATO]]);
    $ctx = t4aImportazione();
    $canonici = [LivelloCondominio::CHIAVE => $ctx->canonico(LivelloCondominio::CHIAVE), LivelloEsercizi::CHIAVE => $ctx->canonico(LivelloEsercizi::CHIAVE),
        LivelloSaldi::CHIAVE => $ctx->canonico(LivelloSaldi::CHIAVE), LivelloUnita::CHIAVE => $ctx->canonico(LivelloUnita::CHIAVE),
        LivelloSoggetti::CHIAVE => $ctx->canonico(LivelloSoggetti::CHIAVE)];

    $blocchi = collect(app(\App\Services\Import\ImportVerificaService::class)->saldiCheNonEntrano($canonici))->keyBy('codice');
    expect($blocchi)->toHaveKey('saldi.senza_esercizio_in_corso')
        ->and($blocchi['saldi.senza_esercizio_in_corso']['rilievo']->messaggio)->toContain('nasce bloccato e il condominio non ha un esercizio in corso')
        ->and($blocchi['saldi.senza_esercizio_in_corso']['rilievo']->rimedio)->not->toContain('ricarica il file')->toContain('dalla loro pagina');
});

it('con due ordinarie nell\'in corso i saldi vanno sulla prima attiva, quella che sceglierebbe il clic', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $inCorso = Esercizio::where('condominio_id', $c->id)->first();
    // La più vecchia non è attiva; la nuova sì, ed è agganciata anche lei.
    $vecchia = $c->gestioni()->first();
    $vecchia->update(['attiva' => false, 'nome' => 'Ordinaria vecchia']);
    $nuova = $c->gestioni()->create(['nome' => 'Ordinaria nuova', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31']);
    $nuova->esercizi()->attach($inCorso->id);

    (new ImportRunner)->esegui(t4aImportazione(), t4aDecisioni());

    expect(Saldo::count())->toBeGreaterThan(0)
        ->and(Saldo::where('gestione_id', $nuova->id)->count())->toBe(Saldo::count());
});

it('un saldo che trova il posto occupato nell\'in corso non si salta in silenzio: un avviso dice le due cifre', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    (new ImportRunner)->esegui(t4aImportazione(), t4aDecisioni());
    $gialli = Saldo::whereHas('anagrafica', fn ($q) => $q->where('nome', 'GIALLI FRANCESCA'))->first();
    $gialli->update(['saldo_iniziale' => 50000]);
    // Un secondo saldo diverso, a credito: si scrive con la parola, mai con il meno.
    $altro = Saldo::where('id', '!=', $gialli->id)->first();
    $altro->update(['saldo_iniziale' => -5000]);
    $prima = Saldo::count();

    $decisioni = t4aDecisioni() + ['esercizi:2024/2025' => 'salta'];
    foreach (\App\Models\Anagrafica::pluck('codice_fiscale')->filter() as $cf) {
        $decisioni['soggetti:'.$cf] = 'salta';
    }
    foreach (\App\Models\Anagrafica::whereNull('codice_fiscale')->pluck('nome') as $nome) {
        $decisioni['soggetti:nome:'.mb_strtolower($nome)] = 'salta';
    }
    $esiti = (new ImportRunner)->esegui(t4aImportazione(), $decisioni);

    $avviso = collect($esiti['saldi']->avvisi)->first(fn ($a) => $a->codice === 'saldi.posto_occupato_nell_in_corso');
    expect(Saldo::count())->toBe($prima)->and($avviso)->not->toBeNull()
        ->and($avviso->messaggio)->toContain('€ 500,00 già nell\'esercizio in corso')->toContain('€ 1.202,84 nel file')
        ->toContain('2 posizioni')->toContain('€ 50,00 di credito già nell\'esercizio in corso')->not->toContain('€ -')
        ->and($avviso->messaggio)->toContain('stessa cifra');
});

it('lo straordinario di un anno passato porta i saldi nell\'in corso, e la gestione si aggancia anche lì', function () {
    $c = t4aFixtureCon([['Esercizio 2024/2025', '2024-11-01', '2025-10-31', Esercizio::TERMINATO], ['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $inCorso = Esercizio::where('condominio_id', $c->id)->where('stato', Esercizio::IN_CORSO)->first();
    $terminato = Esercizio::where('condominio_id', $c->id)->where('stato', Esercizio::TERMINATO)->first();
    app(CondominioService::class)->createDefaultGestione($c, $terminato);

    $ctx = new ImportContext(ImportBatch::create(['sorgente' => 'danea']));
    $ctx->conCanonico(LivelloEsercizi::CHIAVE, new CanonicalEsercizio('Straordinario', CarbonImmutable::parse('2024-11-01'), CarbonImmutable::parse('2025-10-31'), 'straordinario'));
    $ctx->risolvi(LivelloCondominio::CHIAVE, $c);

    $esito = (new LivelloEsercizi)->commit($ctx);

    $straordinaria = $c->gestioni()->where('tipo', 'straordinaria')->first();
    expect($esito->riuscito())->toBeTrue()
        ->and($ctx->risolto(LivelloEsercizi::SALDI_IN)->id)->toBe($inCorso->id)
        ->and($ctx->risolto(LivelloEsercizi::GESTIONE_SALDI)->id)->toBe($straordinaria->id)
        ->and($straordinaria->esercizi()->whereKey($inCorso->id)->exists())->toBeTrue();
});

it('N1: un esercizio che nasce non in corso prende la copia ferma del preventivo di oggi; l\'in corso può cambiare, la copia resta; un anno appena nato si elimina ancora', function () {
    $c = t4aFixtureCon([['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::IN_CORSO]]);
    $inCorso = Esercizio::where('condominio_id', $c->id)->first();
    $piano = \App\Models\Gestionale\PianoConto::create(['gestione_id' => $c->gestioni()->first()->id, 'condominio_id' => $c->id, 'nome' => 'Piano dei conti']);
    $mastro = \App\Services\Gestionale\CreazioneDellaVoce::contoContabile((int) $c->id, 'standard', 'spesa');
    $voce = Conto::create(['piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro, 'parent_id' => null, 'is_capitolo' => false, 'nome' => 'Pulizie', 'tipo' => 'spesa', 'importo' => 123000]);

    $nato = app(\App\Services\Gestionale\Esercizi\CreazioneDellEsercizio::class)->crea($c, ['nome' => 'Esercizio 2025', 'descrizione' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31'], annoPassato: true);
    $e2025 = $nato->esercizio;

    expect($e2025->stato)->toBe(Esercizio::TERMINATO)
        ->and(ImportoDellaVoce::nellEsercizio($voce->id, $e2025))->toBe(123000)
        ->and(ImportoDellaVoce::nellEsercizio($voce->id, $inCorso))->toBe(123000);

    // Il 2026 passa a € 1.300,00: il 2025 resta € 1.230,00.
    $voce->forceFill(['importo' => 130000])->save();
    expect(ImportoDellaVoce::nellEsercizio($voce->id, $e2025))->toBe(123000)->and(ImportoDellaVoce::nellEsercizio($voce->id, $inCorso))->toBe(130000);

    // Una voce nata dopo la copia nel 2025 vale € 0,00 (e non quello del 2026).
    $nuova = Conto::create(['piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro, 'parent_id' => null, 'is_capitolo' => false, 'nome' => 'Giardino', 'tipo' => 'spesa', 'importo' => 40000]);
    expect(ImportoDellaVoce::nellEsercizio($nuova->id, $e2025))->toBe(0);

    // La frase dice una cosa vera: fermo dal giorno di nascita, copiato. Il giorno è quello dell'amministratore, non dell'UTC: fra mezzanotte e l'una sono due.
    expect(ImportoDellaVoce::fraseDelTerminato($e2025))->toContain('fermo dal '.$e2025->created_at->copy()->setTimezone((string) config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y'))->toContain('copiato dal preventivo dell\'«Esercizio 2026» di quel giorno')
        ->not->toContain('fermato all\'apertura');

    // Un anno appena creato, senza registrazioni, si elimina ancora: la copia della nascita non lo trattiene.
    $metodo = new ReflectionMethod(\App\Http\Controllers\Gestionale\Esercizi\EsercizioController::class, 'datiCheTrattengonoLEsercizio');
    $metodo->setAccessible(true);
    $trattenuto = fn (Esercizio $e) => collect($metodo->invoke(app(\App\Http\Controllers\Gestionale\Esercizi\EsercizioController::class), $e))->filter(fn ($f) => str_contains($f, 'preventivo fermato'));
    expect($trattenuto($e2025))->toBeEmpty();

    // La rata integrativa di una fattura tardiva scrive nella copia, non su conti.importo; la frase resta vera e la copia non trattiene l'anno (lo tiene la fattura).
    $this->travel(2)->seconds();
    expect(ImportoDellaVoce::scriviNellaFotografia($e2025->id, $voce->id, 125000))->toBeTrue()
        ->and((int) $voce->fresh()->importo)->toBe(130000)
        ->and(ImportoDellaVoce::fraseDelTerminato($e2025->fresh()))->toContain('fermo dal ')->not->toContain('fermato all\'apertura')
        ->and($trattenuto($e2025))->toBeEmpty();
    // Lo storno la riporta a € 1.230,00: stessa frase.
    ImportoDellaVoce::scriviNellaFotografia($e2025->id, $voce->id, 123000);
    expect(ImportoDellaVoce::fraseDelTerminato($e2025->fresh()))->toContain('fermo dal ');

    // Una straordinaria agganciata dopo scrive una riga da € 40.000,00 nel 2025 vuoto: non gli impedisce di essere eliminato.
    $this->travel(3)->seconds();
    $straord = Conto::create(['piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro, 'parent_id' => null, 'is_capitolo' => false, 'nome' => 'Rifacimento', 'tipo' => 'spesa', 'importo' => 4000000]);
    DB::table('fotografie_del_preventivo')->updateOrInsert(['esercizio_id' => $e2025->id, 'conto_id' => $straord->id], ['importo' => 4000000, 'created_at' => now(), 'updated_at' => now()]);
    expect($trattenuto($e2025))->toBeEmpty();
});

it('N1: la data della frase è nel fuso di Roma, e senza un in corso dice da dove viene la copia', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-02-10 23:30:00');
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::TERMINATO]]);
    $g = $c->gestioni()->first() ?? app(CondominioService::class)->createDefaultGestione($c, Esercizio::where('condominio_id', $c->id)->first());
    $piano = \App\Models\Gestionale\PianoConto::create(['gestione_id' => $g->id, 'condominio_id' => $c->id, 'nome' => 'Piano dei conti']);
    $mastro = \App\Services\Gestionale\CreazioneDellaVoce::contoContabile((int) $c->id, 'standard', 'spesa');
    Conto::create(['piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro, 'parent_id' => null, 'is_capitolo' => false, 'nome' => 'Pulizie', 'tipo' => 'spesa', 'importo' => 123000]);

    $nato = app(\App\Services\Gestionale\Esercizi\CreazioneDellEsercizio::class)->crea($c, ['nome' => '2024/2025', 'descrizione' => '2024/2025', 'data_inizio' => '2024-11-01', 'data_fine' => '2025-10-31'], annoPassato: true)->esercizio;
    $frase = ImportoDellaVoce::fraseDelTerminato($nato->fresh());

    expect($frase)->toContain('fermo dal 11/02/2026')->toContain('copiato dal preventivo dell\'«Esercizio 2025/2026» di quel giorno');
    \Illuminate\Support\Carbon::setTestNow();
});

it('N1: la fotografia del clic dell\'apertura trattiene ancora l\'esercizio, e la sua frase resta «fermato all\'apertura»', function () {
    $c = t4aFixtureCon([['Esercizio 2025', '2025-01-01', '2025-12-31', Esercizio::TERMINATO], ['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::IN_CORSO]]);
    $uscente = Esercizio::where('condominio_id', $c->id)->where('nome', 'Esercizio 2025')->first();
    $nuovo = Esercizio::where('condominio_id', $c->id)->where('nome', 'Esercizio 2026')->first();
    $g = $c->gestioni()->first();
    $g->esercizi()->syncWithoutDetaching([$uscente->id => ['attiva' => true]]);
    $piano = \App\Models\Gestionale\PianoConto::create(['gestione_id' => $g->id, 'condominio_id' => $c->id, 'nome' => 'Piano dei conti']);
    $mastro = \App\Services\Gestionale\CreazioneDellaVoce::contoContabile((int) $c->id, 'standard', 'spesa');
    $voce = Conto::create(['piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro, 'parent_id' => null, 'is_capitolo' => false, 'nome' => 'Pulizie', 'tipo' => 'spesa', 'importo' => 123000]);
    $this->travel(5)->seconds();

    ImportoDellaVoce::fotografa($uscente, $nuovo);

    expect(ImportoDellaVoce::eUnaCopiaDellaNascita($uscente))->toBeFalse()
        ->and(ImportoDellaVoce::fraseDelTerminato($uscente))->toContain('fermato all\'apertura');
});

it('il verdetto dell\'annullamento rifiutato dice quanti saldi restano e in quale esercizio', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $ctx = t4aImportazione();
    (new ImportRunner)->esegui($ctx, t4aDecisioni());

    $verdetto = (new AnnullamentoImportazione)->verdetto($ctx->batch->fresh());

    expect($verdetto->possibile)->toBeFalse()
        ->and($verdetto->aiuto)->toContain('I saldi di questa importazione restano dove sono')->toContain('nell\'esercizio «Esercizio 2025/2026»');
});

it('A1: un file che comincia dentro l\'in corso non si sente dire «deve finire prima»: si correggono le date, o si apre prima l\'esercizio dopo', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $anno = AnnoImportato_t4a($c, t4aAnnoDelFile('2026/2027', '2026-10-31', '2027-10-30'));
    $errore = $anno->rilievi()[0];

    expect($errore->codice)->toBe('esercizi.sovrapposto_in_corso')
        ->and($errore->rimedio)->toContain('Correggi le date del file')->toContain('apri prima')->not->toContain('deve finire prima');

    $esiti = (new ImportRunner)->esegui(t4aImportazione(t4aAnnoDelFile('2026/2027', '2026-10-31', '2027-10-30')), t4aDecisioni());
    expect($esiti['esercizi']->rilievi[0]->rimedio)->toContain('Correggi le date del file')->not->toContain('deve finire prima');

    // Un file che comincia prima dell'in corso e lo tocca: il rimedio di prima.
    $prima = AnnoImportato_t4a($c, t4aAnnoDelFile('2025/2026 vecchio', '2025-01-01', '2025-11-01'));
    expect($prima->rilievi()[0]->rimedio)->toContain('deve finire prima del 01/11/2025');
});

it('N1 dall\'importazione: il 2024/2025 importato legge la copia ferma del preventivo dell\'in corso, che può poi cambiare', function () {
    $c = t4aFixtureCon([['Esercizio 2025/2026', '2025-11-01', '2026-10-31', Esercizio::IN_CORSO]]);
    $piano = \App\Models\Gestionale\PianoConto::create(['gestione_id' => $c->gestioni()->first()->id, 'condominio_id' => $c->id, 'nome' => 'Piano dei conti']);
    $mastro = \App\Services\Gestionale\CreazioneDellaVoce::contoContabile((int) $c->id, 'standard', 'spesa');
    $voce = Conto::create(['piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro, 'parent_id' => null, 'is_capitolo' => false, 'nome' => 'Pulizie', 'tipo' => 'spesa', 'importo' => 123000]);

    (new ImportRunner)->esegui(t4aImportazione(), t4aDecisioni());
    $anno = Esercizio::where('condominio_id', $c->id)->where('nome', '2024/2025')->first();

    $voce->forceFill(['importo' => 130000])->save();
    expect($anno->stato)->toBe(Esercizio::TERMINATO)
        ->and(ImportoDellaVoce::eUnaCopiaDellaNascita($anno))->toBeTrue()
        ->and(ImportoDellaVoce::nellEsercizio($voce->id, $anno))->toBe(123000)
        ->and(ImportoDellaVoce::nellEsercizio($voce->id, Esercizio::where('stato', Esercizio::IN_CORSO)->first()))->toBe(130000);
});
