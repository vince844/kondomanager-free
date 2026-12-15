<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Models\ImportBatch;
use App\Models\Saldo;
use App\Services\CondominioService;
use App\Services\Import\Canonical\CanonicalEsercizio;
use App\Services\Import\Canonical\CanonicalSaldiApertura;
use App\Services\Import\Canonical\CanonicalSaldo;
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
use Carbon\CarbonImmutable;
use Database\Seeders\TipologieImmobiliSeeder;

beforeEach(fn () => test()->seed(TipologieImmobiliSeeder::class));

/**
 * **Due esercizi straordinari importati da Danea: ognuno nella sua gestione** (1.13.0-beta.3, Coda 1040, decisione 1324).
 *
 * La prova della notte dell'11/12/2026, con i file finti delle prove di importazione: l'ordinario porta 5 saldi per € 1.261,86, la facciata altri 5
 * in una gestione straordinaria sua, e il tetto, con cifre doppie (€ 2.523,72), finiva nella **stessa** gestione della facciata. I suoi 5 saldi non
 * si scrivevano, perché il posto di ogni persona era già occupato da quello della facciata, e l'importazione diceva «riuscita»: il livello dei saldi
 * «era già a posto». Si perdevano anche il nome («TETTO 2026» diventava «Gestione straordinaria») e le date, che restavano quelle della facciata.
 *
 * Le due cause: `CondominioService::gestioneDaAgganciare()` prendeva la prima straordinaria del condominio, e `LivelloSaldi` saltava il posto già
 * occupato senza dirlo quando l'anno importato è quello che riceve i saldi. La regola di adesso:
 *
 * - una gestione per ogni straordinario, riconosciuta dal periodo: stesse date vuol dire lo stesso straordinario, cioè lo stesso file ricaricato;
 * - il nome della gestione è quello scritto nel file;
 * - un saldo saltato con una cifra diversa si dice sempre, con le due cifre.
 *
 * I file sono quelli delle altre prove di importazione (`tests/Fixtures/import/danea`); per lo straordinario si cambia la testata (nome, date e tipo)
 * e si moltiplicano le cifre, con il totale del riparto che torna.
 */
function b3sFile(?array $straordinario = null, int $per = 1): ImportContext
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

    $righe = array_map(fn (CanonicalSaldo $r) => new CanonicalSaldo($r->immobileRef, $r->soggettoNome, $r->importoCents * $per, $r->daTitolareCessato,
        $r->rigaSorgente, $r->daNomeDiviso, $r->causale, $r->esercizioOrigine), $saldi['saldi']);

    return (new ImportContext(ImportBatch::create(['sorgente' => 'danea'])))
        ->conCanonico(LivelloCondominio::CHIAVE, $banner['condominio'])
        ->conCanonico(LivelloEsercizi::CHIAVE, $straordinario === null ? $banner['esercizio'] : new CanonicalEsercizio(
            etichetta: $straordinario[0],
            dataInizio: CarbonImmutable::parse($straordinario[1]),
            dataFine: CarbonImmutable::parse($straordinario[2]),
            tipo: 'straordinario',
        ))
        ->conCanonico(LivelloSoggetti::CHIAVE, $letto['soggetti'])
        ->conCanonico(LivelloUnita::CHIAVE, [...$millesimi['immobili'], ...$letto['immobili']])
        ->conCanonico(LivelloTitolarita::CHIAVE, $letto['titolarita'])
        ->conCanonico(LivelloTabelle::CHIAVE, $millesimi['tabelle'])
        ->conCanonico(LivelloSaldi::CHIAVE, new CanonicalSaldiApertura(
            righe: $righe,
            // Senza i saldi accorpati il totale è la somma delle righe: con le cifre moltiplicate quello stampato non tornerebbe più.
            totaleRiferimentoCents: $per === 1 ? $saldi['totale_riferimento_cents'] : array_sum(array_map(fn (CanonicalSaldo $r) => $r->importoCents, $righe)),
            arrotondamentiCents: $per === 1 ? $saldi['arrotondamenti_cents'] : 0,
        ));
}

/**
 * Un'importazione intera, come la conferma: le domande sulle cose che esistono già (il condominio, le persone, le unità) hanno la risposta
 * «salta», che usa quelle in archivio.
 *
 * @return array{0: ImportContext, 1: array<string, \App\Services\Import\EsitoCommit>}
 */
function b3sImporta(?array $straordinario = null, int $per = 1): array
{
    $decisioni = [];
    for ($giro = 0; $giro < 6; $giro++) {
        $ctx = b3sFile($straordinario, $per)->conDecisioni($decisioni);
        $esiti = (new ImportRunner)->esegui($ctx);
        $nuove = [];
        foreach ($esiti as $esito) {
            foreach ($esito->rilievi as $r) {
                if ($r->chiaveDecisione ?? null) {
                    $nuove[$r->chiaveDecisione] = 'salta';
                }
            }
        }
        if (array_diff_key($nuove, $decisioni) === []) {
            break;
        }
        $decisioni += $nuove;
    }

    return [$ctx, $esiti];
}

/** I saldi per gestione: nome → [quanti, totale in centesimi]. */
function b3sSaldiPerGestione(): array
{
    return Saldo::query()->join('gestioni', 'gestioni.id', '=', 'saldi.gestione_id')
        ->selectRaw('gestioni.nome as nome, count(*) as n, sum(saldi.saldo_iniziale) as t')->groupBy('gestioni.nome')->orderBy('gestioni.nome')->get()
        ->mapWithKeys(fn ($r) => [$r->nome => [(int) $r->n, (int) $r->t]])->all();
}

function b3sAvviso(array $esiti, string $livello, string $codice): ?\App\Services\Import\Rilievo
{
    return collect($esiti[$livello]->avvisi ?? [])->first(fn ($a) => $a->codice === $codice);
}

const B3S_FACCIATA = ['FACCIATA 2026', '2024-12-01', '2025-03-31'];
const B3S_TETTO = ['TETTO 2026', '2025-05-01', '2025-09-30'];

it('due straordinari: ognuno nella sua gestione, con il suo nome, le sue date e i suoi saldi', function () {
    b3sImporta();
    b3sImporta(B3S_FACCIATA);
    [$ctx, $esiti] = b3sImporta(B3S_TETTO, 2);

    // Il tetto ha la sua gestione, con il nome e le date del file: prima finiva in quella della facciata.
    $tetto = $ctx->risolto(LivelloEsercizi::GESTIONE);
    expect($tetto->nome)->toBe('TETTO 2026')
        ->and($tetto->tipo)->toBe('straordinaria')
        ->and($tetto->data_inizio->toDateString())->toBe('2025-05-01')
        ->and($tetto->data_fine->toDateString())->toBe('2025-09-30');

    $c = Condominio::firstOrFail();
    expect($c->gestioni()->orderBy('id')->pluck('nome')->all())->toBe(['Gestione ordinaria', 'FACCIATA 2026', 'TETTO 2026'])
        // Un esercizio solo: gli straordinari sono gestioni dentro l'ordinario.
        ->and(Esercizio::where('condominio_id', $c->id)->count())->toBe(1)
        ->and($tetto->esercizi()->pluck('esercizi.id')->all())->toBe([$ctx->risolto(LivelloEsercizi::CHIAVE)->id]);

    // I saldi del tetto ci sono, € 2.523,72: prima 5 saltati e l'importazione «riuscita».
    expect($esiti['saldi']->toArray())->toMatchArray(['creati' => 5, 'saltati' => 0, 'riuscito' => true, 'gia_a_posto' => false])
        ->and(b3sSaldiPerGestione())->toBe([
            'FACCIATA 2026' => [5, 126186],
            'Gestione ordinaria' => [5, 126186],
            'TETTO 2026' => [5, 252372],
        ]);

});

it('la gestione nuova lo dice, con il nome e le date del file', function () {
    // Il livello da solo: l'importazione intera gira più volte per raccogliere le risposte, e all'ultimo giro la gestione c'è già.
    b3sImporta();
    $c = Condominio::firstOrFail();
    $ctx = new ImportContext(ImportBatch::create(['sorgente' => 'danea']));
    $ctx->conCanonico(LivelloEsercizi::CHIAVE, new CanonicalEsercizio('TETTO 2026', CarbonImmutable::parse(B3S_TETTO[1]), CarbonImmutable::parse(B3S_TETTO[2]),
        'straordinario'));
    $ctx->risolvi(LivelloCondominio::CHIAVE, $c);

    $esito = (new LivelloEsercizi)->commit($ctx);

    expect($esito->riuscito())->toBeTrue()
        ->and($esito->avvisi[0]->messaggio)->toBe('Il file è dell\'esercizio straordinario «TETTO 2026»: l\'ho messo in una gestione straordinaria nuova '
            .'con lo stesso nome, dal 01/05/2025 al 30/09/2025, dentro l\'esercizio 2024/2025.')
        // Nasce come dalla pagina «Nuova gestione»: agganciata all'esercizio con il suo periodo dentro l'esercizio.
        ->and($ctx->risolto(LivelloEsercizi::GESTIONE)->esercizi()->first()->pivot->data_inizio)->not->toBeNull();
});

it('lo stesso file ricaricato: la stessa gestione, e i saldi non si scrivono due volte', function () {
    b3sImporta();
    b3sImporta(B3S_FACCIATA);
    [, $esiti] = b3sImporta(B3S_FACCIATA);

    expect(Gestione::where('tipo', 'straordinaria')->count())->toBe(1)
        ->and($esiti['saldi']->toArray())->toMatchArray(['creati' => 0, 'saltati' => 5, 'riuscito' => true])
        ->and(b3sSaldiPerGestione()['FACCIATA 2026'])->toBe([5, 126186])
        // Le cifre sono le stesse: non c'è niente da confrontare, e nessun avviso.
        ->and(b3sAvviso($esiti, 'saldi', 'saldi.posto_gia_occupato'))->toBeNull()
        ->and(b3sAvviso($esiti, 'esercizi', 'esercizio.straordinario_in_gestione_dedicata')->messaggio)
        ->toBe('Il file è dell\'esercizio straordinario «FACCIATA 2026»: la sua gestione, con le stesse date, era già in archivio, e l\'ho messo lì, '
            .'dentro l\'esercizio 2024/2025.');
});

it('il saldo saltato con una cifra diversa si dice, con le due cifre, e quello in archivio resta', function () {
    b3sImporta();
    b3sImporta(B3S_FACCIATA);
    // Lo stesso straordinario, ricaricato dopo averlo corretto nel gestionale di prima: le cifre sono doppie.
    [, $esiti] = b3sImporta(B3S_FACCIATA, 2);

    expect($esiti['saldi']->toArray())->toMatchArray(['creati' => 0, 'saltati' => 5, 'riuscito' => true])
        ->and(b3sSaldiPerGestione()['FACCIATA 2026'])->toBe([5, 126186]);

    $avviso = b3sAvviso($esiti, 'saldi', 'saldi.posto_gia_occupato');
    expect($avviso)->not->toBeNull()
        ->and($avviso->messaggio)->toStartWith('5 posizioni hanno già un saldo con una cifra diversa nella gestione «FACCIATA 2026» dell\'esercizio 2024/2025, '
            .'e il saldo del file non è entrato: ')
        ->and($avviso->messaggio)->toContain(' già in archivio, ')
        ->and($avviso->messaggio)->toContain(' nel file')
        ->and($avviso->messaggio)->not->toContain('esercizio in corso')
        ->and($avviso->rimedio)->toContain('correggila dalla pagina dei saldi');

    // Le due cifre di una persona, una accanto all'altra: la prima riga del file.
    $prima = Saldo::query()->whereHas('gestione', fn ($q) => $q->where('nome', 'FACCIATA 2026'))->orderBy('id')->firstOrFail();
    expect($avviso->messaggio)->toContain(sprintf('%s già in archivio, %s nel file',
        App\Support\ImportoInParole::soldi((int) $prima->saldo_iniziale), App\Support\ImportoInParole::soldi(2 * (int) $prima->saldo_iniziale)));
});

it('anche l\'ordinario ricaricato con una cifra cambiata lo dice', function () {
    b3sImporta();
    [, $esiti] = b3sImporta(null, 2);

    expect($esiti['saldi']->toArray())->toMatchArray(['creati' => 0, 'saltati' => 5])
        ->and(b3sAvviso($esiti, 'saldi', 'saldi.posto_gia_occupato')?->messaggio)
        ->toStartWith('5 posizioni hanno già un saldo con una cifra diversa nella gestione «Gestione ordinaria» dell\'esercizio 2024/2025');
});

it('stesse date e nome diverso: è lo stesso straordinario, e lo dice con i due nomi', function () {
    b3sImporta();
    b3sImporta(B3S_FACCIATA);
    // Un tetto con le date della facciata: la regola lo riconosce dal periodo.
    [, $esiti] = b3sImporta(['TETTO 2026', B3S_FACCIATA[1], B3S_FACCIATA[2]], 2);

    expect(Gestione::where('tipo', 'straordinaria')->pluck('nome')->all())->toBe(['FACCIATA 2026']);

    $avviso = b3sAvviso($esiti, 'esercizi', 'esercizio.straordinario_in_gestione_dedicata');
    expect($avviso->messaggio)->toBe('Il file è dell\'esercizio straordinario «TETTO 2026», dal 01/12/2024 al 31/03/2025: in archivio c\'è già la gestione '
        .'straordinaria «FACCIATA 2026» con le stesse date, e l\'ho messo lì, dentro l\'esercizio 2024/2025.')
        ->and($avviso->rimedio)->toBe('Se «TETTO 2026» è un altro straordinario con le stesse date, crea una gestione straordinaria «TETTO 2026» dal 01/12/2024 '
            .'al 31/03/2025 e ricarica il file: con due gestioni dello stesso periodo uso quella che ha il nome del file.')
        // E i saldi che non sono entrati si dicono.
        ->and(b3sAvviso($esiti, 'saldi', 'saldi.posto_gia_occupato'))->not->toBeNull();

    // La strada del rimedio: la gestione con il nome del file, sulle stesse date, e il file ricaricato.
    $c = Condominio::firstOrFail();
    $es = Esercizio::where('condominio_id', $c->id)->firstOrFail();
    $tetto = App\Services\Gestionale\CreazioneDellaGestione::crea($c, $es, ['nome' => 'TETTO 2026', 'descrizione' => 'A mano', 'tipo' => 'straordinaria',
        'data_inizio' => B3S_FACCIATA[1], 'data_fine' => B3S_FACCIATA[2]]);

    [$ctx, $esiti] = b3sImporta(['TETTO 2026', B3S_FACCIATA[1], B3S_FACCIATA[2]], 2);

    expect($ctx->risolto(LivelloEsercizi::GESTIONE)->id)->toBe($tetto->id)
        ->and($esiti['saldi']->toArray())->toMatchArray(['creati' => 5, 'saltati' => 0])
        ->and(b3sSaldiPerGestione()['TETTO 2026'])->toBe([5, 252372])
        ->and(b3sSaldiPerGestione()['FACCIATA 2026'])->toBe([5, 126186]);
});

it('stesso nome e date diverse: si ferma e lo dice, senza toccare la gestione in archivio', function () {
    b3sImporta();
    $c = Condominio::firstOrFail();
    $es = Esercizio::where('condominio_id', $c->id)->firstOrFail();
    $esistente = App\Services\Gestionale\CreazioneDellaGestione::crea($c, $es, ['nome' => 'TETTO 2026', 'descrizione' => 'A mano', 'tipo' => 'straordinaria',
        'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31']);

    [, $esiti] = b3sImporta(B3S_TETTO);

    expect($esiti['esercizi']->riuscito())->toBeFalse();
    $errore = collect($esiti['esercizi']->rilievi)->firstWhere('codice', 'esercizi.gestione_nome_gia_usato');
    expect($errore->messaggio)->toBe('Esiste già una gestione «TETTO 2026» su questo condominio, ma copre un periodo diverso: dal 01/01/2025 al 31/12/2025, '
        .'mentre il file dice dal 01/05/2025 al 30/09/2025.')
        ->and(Gestione::where('tipo', 'straordinaria')->count())->toBe(1)
        ->and(Saldo::where('gestione_id', $esistente->id)->count())->toBe(0)
        ->and($esistente->fresh()->data_inizio->toDateString())->toBe('2025-01-01');
});

it('la gestione di prima della correzione, «Gestione straordinaria», si riconosce dalle date e non si raddoppia', function () {
    // Com'era fino alla beta.3: la facciata importata nella gestione predefinita, con il nome «Gestione straordinaria» e le date del file.
    b3sImporta();
    $c = Condominio::firstOrFail();
    $es = Esercizio::where('condominio_id', $c->id)->firstOrFail();
    $vecchia = app(CondominioService::class)->createDefaultGestione($c, $es, 'straordinaria', B3S_FACCIATA[1], B3S_FACCIATA[2]);

    [$ctx, $esiti] = b3sImporta(B3S_FACCIATA);

    expect($ctx->risolto(LivelloEsercizi::GESTIONE)->id)->toBe($vecchia->id)
        ->and(Gestione::where('tipo', 'straordinaria')->count())->toBe(1)
        ->and($esiti['saldi']->toArray())->toMatchArray(['creati' => 5])
        ->and(b3sAvviso($esiti, 'esercizi', 'esercizio.straordinario_in_gestione_dedicata')->messaggio)
        ->toContain('in archivio c\'è già la gestione straordinaria «Gestione straordinaria» con le stesse date');

    // Il tetto, dopo: una gestione sua, accanto a quella vecchia.
    [, $esiti] = b3sImporta(B3S_TETTO, 2);
    expect($esiti['saldi']->toArray())->toMatchArray(['creati' => 5, 'saltati' => 0])
        ->and(b3sSaldiPerGestione())->toMatchArray(['Gestione straordinaria' => [5, 126186], 'TETTO 2026' => [5, 252372]]);
});

it('una testata con le virgolette vuote dà alla gestione il nome delle date', function () {
    // Coda 1103: l'etichetta è quella che la testata vera dà con `""` (prima la prova passava due spazi, e la testata non la leggeva).
    $letta = (new BannerParser)->estrai(new \App\Services\Import\Foglio('Foglio1', [
        ['Consuntivo'], [], ['Condominio Prova - C. Fisc. 00321760282', null, 'Esercizio straordinario ""'], ['Via Roma 1', null, 'Periodo: 01/05/2025 - 30/09/2025'],
    ]))['esercizio'];
    expect($letta->tipo)->toBe('straordinario');

    b3sImporta();
    [$ctx] = b3sImporta([$letta->etichetta, B3S_TETTO[1], B3S_TETTO[2]]);

    expect($ctx->risolto(LivelloEsercizi::GESTIONE)->nome)->toBe('Straordinario dal 01/05/2025 al 30/09/2025');
});
