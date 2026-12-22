<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 480 (decisione 190.1) — il defunto che è anche erede di un altro defunto sulla stessa unità: la fermata del cancello del defunto.
 *
 * La voce di un defunto (`DefuntoNelPiano`) elenca la parte di ogni erede da `eredi()` della successione. Se un erede è a sua volta defunto sulla stessa
 * unità (ha una sua successione con l'arretrato agli eredi), la sua parte da erede resta nel piano a nome suo e ai suoi eredi non passa: nessuna frase lo
 * diceva, e dopo le righe legate le voci chiudevano con «Non serve registrare altro». La fermata è una voce che dice il caso, la parte da erede che il
 * programma non passa agli eredi del secondo defunto e che la divisione la decide l'amministratore: la stessa natura dello stato «la divisione la decide
 * l'amministratore», senza cifre per erede e senza la strada del Wallet, e non si chiude con le righe.
 *
 * Coda 481 (1.12.0-beta.15): la regola completa. Quando l'erede defunto ha la sua successione sulla stessa unità, con pesi che si leggono, la sua parte da erede
 * passa ai suoi eredi per le loro quote, e le voci tornano quelle di sempre, con le cifre e la strada del Wallet. Le prove qui sotto che lo dicono sono quelle che
 * fino alla beta.14 fissavano la fermata; la fermata resta dove la sostituzione non si fa (più successioni dell'erede con pesi diversi, la divisione del defunto
 * che non si fa, la successione dell'erede su un'altra unità). Le prove della regola completa dalle rotte sono in `DefuntoEredeDellAltroRegolaCompletaTest.php`.
 *
 * Fonte delle cifre, la regola a mano. Spesa «Spese generali» € 3.650,00 (365000) sull'unità A da 1000 millesimi, 1000 centesimi al giorno per il 100 %, così
 * ogni cifra per persona è esatta e senza resti; 365 giorni nel 2026 (59 fino al 1/3, 61 fino al 1/5, 61 fino al 1/7, 184 dopo).
 * - AD1: Ugo e Ada al 50 %. Ugo muore il 1/3/2026 con eredi Ada 25 e Anna 25. Ada muore il 1/5/2026 con eredi Anna 45 e Bruno 30 (la sua quota, 75).
 *   Ugo 0,5 × 59 × 1000 = 29500, le parti Ada 14750 e Anna 14750. Ada 0,5 × 120 × 1000 + 0,25 × 61 × 1000 = 60000 + 15250 = 75250, le parti Anna 45150
 *   e Bruno 30100. Dopo i decessi Anna 0,25 × 61 × 1000 + 0,7 × 245 × 1000 = 15250 + 171500 = 186750, Bruno 0,3 × 245 × 1000 = 73500. Somma 365000.
 *   Con la regola completa la parte di Ada da erede di Ugo (14750) passa ad Anna (8850) e a Bruno (5900): con le righe, Ada 0, Anna 255500 e Bruno 109500.
 * - La catena: Ugo e Ada al 50 %. Ugo muore il 1/3 (eredi Ada 25 e Bruno 25), Ada il 1/5 (eredi Bruno 50 e Anna 25, la sua quota 75), Bruno il 1/7 (eredi
 *   Carla 50 e Anna 25, la sua quota 75). Ugo 29500 (le parti Ada 14750 e Bruno 14750). Ada 60000 + 0,25 × 61 × 1000 = 75250 (le parti Bruno 50167 e Anna
 *   25083: 75250 × 50 / 75 = 50166,67). Bruno 0,25 × 122 × 1000 + 0,5 × 61 × 1000 = 30500 + 30500 = 61000 (le parti Carla 40667 e Anna 20333). Anna 0,25 × 61 × 1000
 *   + 0,5 × 184 × 1000 = 15250 + 92000 = 107250, Carla 0,5 × 184 × 1000 = 92000. Somma 29500 + 75250 + 61000 + 107250 + 92000 = 365000.
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Exceptions\Gestionale\DestinatariCambiatiException;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\Subentro;
use App\Services\CondominioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    // Giugno 2027: il 2026 è chiuso, il 2027 è l'esercizio aperto, dove la porta del Wallet scrive.
    $this->travelTo(now()->setDate(2027, 6, 15)->setTime(10, 0));
});

/** Il cappello di ogni voce: chi è morto, con la cifra che il piano calcola ancora per lui. */
function g3fApertura(string $defunto, string $quando, string $cifra): string
{
    return "La successione di {$defunto} (decesso del {$quando}) ha passato l'arretrato agli eredi, ma questo piano calcola ancora per {$defunto} {$cifra} su Interno A: la competenza è anteriore al decesso e le rate nascono ora, fuori dall'arretrato.";
}

/** La chiusura delle voci della fermata: la divisione è dell'amministratore, e le righe del Wallet non chiudono la voce. */
const G3F_CHIUSURA = ' La divisione fra gli eredi la decide l\'amministratore: il programma non ne propone le parti né i saldi da scrivere in «Saldi iniziali», e nessun saldo scritto lì chiude questa voce, che torna a ogni generazione.';

/**
 * Unità A (o A e B), «Spese generali» sulla gestione ordinaria del 2026 e del 2027 (aperto il 2027), il piano del 2026 non generato, le successioni dalla rotta.
 *
 * @param array<string, int> $unita millesimi per unità
 * @param list<array{0: string, 1: string, 2: float}> $titolari [unità, persona, quota]
 * @param list<array{0: string, 1: string, 2: string, 3: array<string, float>, 4: string, 5?: string}> $morti [unità, defunto, data, eredi, riferimento, arretrato]
 * @param int $entrata un'entrata («Affitto antenna») accanto alla spesa, in centesimi: con più della spesa ogni cifra è un credito
 * @return array{0: Beta51Scenario, 1: array<string, Subentro>}
 */
function g3fScenario($test, array $unita, array $titolari, array $morti, int $spesa = 365000, bool $applicaSaldi = true, int $entrata = 0): array
{
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', $unita);
    $es = [2026 => $s->e];
    $gestioni = [];
    foreach ([2026, 2027] as $anno) {
        $es[$anno] ??= Esercizio::create(['condominio_id' => $s->c->id, 'nome' => "Esercizio {$anno}", 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31", 'stato' => 'aperto']);
        $gestioni[] = app(CondominioService::class)->createDefaultGestione($s->c, $es[$anno])->id;
    }
    expect(array_unique($gestioni))->toHaveCount(1);
    $g = \App\Models\Gestione::findOrFail($gestioni[0]);
    $s->gestioni['Ordinaria'] = ['g' => $g, 'tipo' => 'ordinaria', 'pc' => PianoConto::create(['condominio_id' => $s->c->id, 'gestione_id' => $g->id, 'nome' => 'Piano dei conti'])];
    $s->voce('Ordinaria', 'Spese generali', $spesa, ['Proprietà' => 100]);
    if ($entrata > 0) {
        $conto = Conto::create(['piano_conto_id' => $s->gestioni['Ordinaria']['pc']->id, 'nome' => 'Affitto antenna', 'tipo' => 'entrata', 'natura_spesa' => 'ordinaria', 'importo' => $entrata]);
        $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $conto->id, 'tabella_id' => $s->tabelle['Proprietà']->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }
    foreach ($titolari as [$u, $chi, $quota]) {
        $s->titolare($u, $chi, 'proprietario', $quota);
    }
    // 1.13.0-beta.2: il 2026 resta aperto accanto al 2027, come nei dati di prima della beta.2. Bloccato, il suo piano non si genera più dalla
    // pagina (1117, riga P02) e un atto del 2026 cambierebbe la titolarità dal 01/01/2027 (1113): il caso della prova non ci sarebbe.
    $s->e = $es[2026];
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', primaScadenza: '2026-01-05', applicaSaldi: $applicaSaldi);
    $sub = [];
    foreach ($morti as $m) {
        [$u, $d, $il, $eredi, $rif] = $m;
        $sub[$d] = $s->passaggio('successione', $u, $d, null, $il, ['eredi' => $eredi, 'arretrato' => $m[5] ?? 'eredi', 'riferimento' => $rif]);
    }

    return [$s, $sub];
}

/** Il caso della Coda 480: Ugo e Ada al 50 %, Ugo morto il 1/3 con eredi Ada e Anna al 25 %, Ada morta il 1/5 con eredi Anna 45 % e Bruno 30 %. */
function g3fAd1($test, bool $applicaSaldi = true): array
{
    return g3fScenario($test, ['A' => 1000], [['A', 'ugo', 50], ['A', 'ada', 50]],
        [['A', 'ugo', '2026-03-01', ['ada' => 25, 'anna' => 25], 'ada'], ['A', 'ada', '2026-05-01', ['anna' => 45, 'bruno' => 30], 'anna']], applicaSaldi: $applicaSaldi);
}

/** Due defunti sulla stessa unità, nessuno dei due erede dell'altro: Ugo e Ada al 50 %, eredi Anna e Bruno al 25 % di ognuno. */
function g3fDueSenzaLegame($test): array
{
    return g3fScenario($test, ['A' => 1000], [['A', 'ugo', 50], ['A', 'ada', 50]],
        [['A', 'ugo', '2026-03-01', ['anna' => 25, 'bruno' => 25], 'anna'], ['A', 'ada', '2026-05-01', ['anna' => 25, 'bruno' => 25], 'anna']]);
}

/** La catena: Ugo muore il 1/3 (eredi Ada e Bruno), Ada il 1/5 (eredi Bruno e Anna), Bruno il 1/7 (eredi Carla e Anna). */
function g3fCatena($test): array
{
    return g3fScenario($test, ['A' => 1000], [['A', 'ugo', 50], ['A', 'ada', 50]], [
        ['A', 'ugo', '2026-03-01', ['ada' => 25, 'bruno' => 25], 'ada'],
        ['A', 'ada', '2026-05-01', ['bruno' => 50, 'anna' => 25], 'bruno'],
        ['A', 'bruno', '2026-07-01', ['carla' => 50, 'anna' => 25], 'carla'],
    ]);
}

/** Una riga dalla porta del Wallet, nell'esercizio aperto: legata alla successione se `$passaggio` c'è. */
function g3fWallet($test, Beta51Scenario $s, string $chi, int $cents, ?Subentro $passaggio = null): void
{
    $test->actingAs($s->admin)->from('/saldi')->post(route('admin.gestionale.saldi.store', [$s->c]), [
        'anagrafica_id' => $s->persona($chi)->id, 'immobile_id' => $s->unita['A']->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'saldo_iniziale' => $cents,
    ] + ($passaggio !== null ? ['passaggio_id' => $passaggio->id] : []))->assertSessionHasNoErrors();
}

/** La generazione dalla pagina del piano, con o senza la presa d'atto del cancello. */
function g3fGenera($test, Beta51Scenario $s, bool $accetta = false): TestResponse
{
    return $test->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s->c, $s->e, $s->piano('Preventivo 2026')]),
        $accetta ? ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto: il cancello del defunto che è anche erede nella prova'] : []);
}

/** Le voci dei defunti del cancello, per nome del defunto. @return array<string, array<string, mixed>> */
function g3fVoci(TestResponse $r): array
{
    return collect($r->getSession()->get('destinatari_warning') ?? [])->where('motivo', 'defunto_nel_piano')->keyBy(fn ($v) => $v['defunto']['nome'])->all();
}

/** Le cifre per erede di una voce, per nome (null dove il programma non le dà). @return array<string, int|null> */
function g3fParti(array $voce): array
{
    return array_column($voce['eredi'], 'cifra', 'nome');
}

/** Le sei righe che le voci di prima chiedevano per Ugo e per Ada (la strada del Wallet com'era), registrate dalla porta. */
function g3fLeSeiRighe($test, Beta51Scenario $s, array $sub): void
{
    g3fWallet($test, $s, 'ugo', -29500, $sub['ugo']);
    g3fWallet($test, $s, 'ada', 14750, $sub['ugo']);
    g3fWallet($test, $s, 'anna', 14750, $sub['ugo']);
    g3fWallet($test, $s, 'ada', -75250, $sub['ada']);
    g3fWallet($test, $s, 'anna', 45150, $sub['ada']);
    g3fWallet($test, $s, 'bruno', 30100, $sub['ada']);
}

const G3F_VOCE_DI_ADA = ' Ada è anche erede di Ugo su quest\'unità (decesso del 1 marzo 2026): la sua parte da erede, € 147,50, passa ai suoi eredi con la voce di Ugo.';
const G3F_VOCE_DI_UGO = ' Ada, erede di Ugo, ha a sua volta una successione su quest\'unità (decesso del 1 maggio 2026) con l\'arretrato passato agli eredi: la sua parte da erede, € 147,50, passa ai suoi eredi per le loro quote, Anna € 88,50 e Bruno € 59,00.';
/** Le parti delle voci di Ugo e di Ada con la regola completa (Coda 481). */
const G3F_PARTI_UGO = ' Ne rispondono gli eredi, ciascuno per la sua quota (art. 754 c.c.): Anna € 236,00 e Bruno € 59,00.';
const G3F_PARTI_ADA = ' Ne rispondono gli eredi, ciascuno per la sua quota (art. 754 c.c.): Anna € 451,50 e Bruno € 301,00.';
const G3F_V1_UGO = ' Per passare la parte agli eredi registra in «Saldi iniziali» i saldi legati alla successione del 1 marzo 2026, sulla stessa gestione: € 295,00 a credito di Ugo, € 236,00 a debito di Anna e € 59,00 a debito di Bruno; il piano li assorbe alla prossima generazione.';
const G3F_V1_ADA = ' Per passare la parte agli eredi registra in «Saldi iniziali» i saldi legati alla successione del 1 maggio 2026, sulla stessa gestione: € 752,50 a credito di Ada, € 451,50 a debito di Anna e € 301,00 a debito di Bruno; il piano li assorbe alla prossima generazione.';

it('Coda 481 (prima la fermata della Coda 480) — Ugo e Ada coniugi, Ugo morto il 1/3 con eredi Ada e Anna e Ada morta il 1/5: la voce di Ada è quella di sempre, con le sue parti, e dice che la sua parte da erede di Ugo passa ai suoi eredi con la voce di Ugo', function () {
    [$s] = g3fAd1($this);

    $voci = g3fVoci(g3fGenera($this, $s));

    expect(array_keys($voci))->toBe(['Ugo', 'Ada']);
    expect($voci['Ada']['frase'])->toBe(g3fApertura('Ada', '1 maggio 2026', '€ 752,50') . G3F_PARTI_ADA . G3F_VOCE_DI_ADA . G3F_V1_ADA)
        ->and($voci['Ada']['cifra'])->toBe(75250)
        ->and($voci['Ada']['parti_da_decidere'])->toBeFalse()
        ->and(g3fParti($voci['Ada']))->toBe(['Anna' => 45150, 'Bruno' => 30100])
        ->and($voci['Ada']['due_serie'])->toBe([])
        ->and($voci['Ada']['immobile_id'])->toBe($s->unita['A']->id)
        ->and($voci['Ada']['defunto']['id'])->toBe($s->persona('ada')->id);
    expect($voci['Ada']['frase'])->not->toContain('la decide l\'amministratore');
});

it('Coda 481 — la voce di Ugo nomina al posto di Ada i suoi eredi, con la parte di Ada divisa per le loro quote, e non chiede la riga a nome di Ada', function () {
    [$s] = g3fAd1($this);

    $voci = g3fVoci(g3fGenera($this, $s));

    expect($voci['Ugo']['frase'])->toBe(g3fApertura('Ugo', '1 marzo 2026', '€ 295,00') . G3F_PARTI_UGO . G3F_VOCE_DI_UGO . G3F_V1_UGO)
        ->and($voci['Ugo']['cifra'])->toBe(29500)
        ->and($voci['Ugo']['parti_da_decidere'])->toBeFalse()
        ->and(g3fParti($voci['Ugo']))->toBe(['Anna' => 23600, 'Bruno' => 5900]);
    expect($voci['Ugo']['frase'])->not->toContain('a debito di Ada')->not->toContain('la decide l\'amministratore');
});

it('Coda 481 — con le sei righe che le voci della fermata chiedevano (la parte da erede legata ad Ada) la voce di Ugo chiede la riga di Bruno, la correzione di quella di Anna e di togliere quella di Ada; la voce di Ada si chiude', function () {
    [$s, $sub] = g3fAd1($this);

    g3fLeSeiRighe($this, $s, $sub);
    $dopo = g3fVoci(g3fGenera($this, $s));

    expect(array_keys($dopo))->toBe(['Ugo', 'Ada'])
        ->and($dopo['Ugo']['frase'])->toBe(g3fApertura('Ugo', '1 marzo 2026', '€ 295,00') . G3F_PARTI_UGO . G3F_VOCE_DI_UGO
            . ' Per passare la parte agli eredi registra in «Saldi iniziali» il saldo legato alla successione del 1 marzo 2026 che manca, sulla stessa gestione: € 59,00 a debito di Bruno; il piano lo assorbe alla prossima generazione.'
            . ' Per Anna il saldo legato alla successione è di € 147,50 a debito invece di € 236,00 a debito: correggilo in «Saldi iniziali». Quello di Ugo c\'è già.'
            . ' Ada ha già un saldo legato alla successione del 1 marzo 2026 su quest\'unità (€ 147,50 a debito): la sua parte da erede passa ai suoi eredi, e quel saldo si toglie in «Saldi iniziali».')
        ->and($dopo['Ada']['frase'])->toEndWith('Non serve registrare altro.');
});

it('Coda 481 — la voce dice, non sposta denaro: senza righe, con la presa d\'atto, le somme del piano sono quelle dei giorni (Ugo 29500, Ada 75250, Anna 186750, Bruno 73500, in tutto € 3.650,00)', function () {
    [$s] = g3fAd1($this);

    g3fGenera($this, $s, true)->assertSessionHasNoErrors();

    expect($s->somme('Preventivo 2026', ['ugo', 'ada', 'anna', 'bruno']))->toBe(['ugo' => 29500, 'ada' => 75250, 'anna' => 186750, 'bruno' => 73500]);
});

it('Coda 481 — con le sei righe di prima e la presa d\'atto le somme sono quelle delle righe (€ 147,50 ancora a nome di Ada, che la voce chiede di togliere)', function () {
    [$s, $sub] = g3fAd1($this);
    g3fLeSeiRighe($this, $s, $sub);

    g3fGenera($this, $s, true)->assertSessionHasNoErrors();

    // Ada 75250 + 14750 − 75250 = 14750; Anna 186750 + 14750 + 45150 = 246650; Bruno 73500 + 30100 = 103600; Ugo 29500 − 29500 = 0.
    expect($s->somme('Preventivo 2026', ['ugo', 'ada', 'anna', 'bruno']))->toBe(['ugo' => 0, 'ada' => 14750, 'anna' => 246650, 'bruno' => 103600]);
});

it('Coda 481 — il piano che non applica i saldi: le stesse parti, con la strada del piano creato di nuovo', function () {
    [$s] = g3fAd1($this, applicaSaldi: false);

    $voci = g3fVoci(g3fGenera($this, $s));

    expect(g3fParti($voci['Ugo']))->toBe(['Anna' => 23600, 'Bruno' => 5900])->and(g3fParti($voci['Ada']))->toBe(['Anna' => 45150, 'Bruno' => 30100])
        ->and($voci['Ugo']['frase'])->toStartWith(g3fApertura('Ugo', '1 marzo 2026', '€ 295,00') . G3F_PARTI_UGO . G3F_VOCE_DI_UGO . ' Questo piano non applica i saldi:')
        ->and($voci['Ada']['frase'])->toStartWith(g3fApertura('Ada', '1 maggio 2026', '€ 752,50') . G3F_PARTI_ADA . G3F_VOCE_DI_ADA . ' Questo piano non applica i saldi:')
        ->and($voci['Ada']['piano_applica_saldi'])->toBeFalse();
});

it('Coda 481 — alla creazione del piano, quando il cancello annulla la richiesta, le parti sono le stesse', function () {
    [$s] = g3fAd1($this);
    $voci = [];
    try {
        app(GeneratePianoRateAction::class)->execute($s->piani['Preventivo 2026']['p'], forzaApplicazioneSaldi: false, accettaDestinatari: false, esercizio: $s->e, allaCreazione: true);
    } catch (DestinatariCambiatiException $ex) {
        $voci = collect($ex->getCambiamenti())->where('motivo', 'defunto_nel_piano')->keyBy(fn ($v) => $v['defunto']['nome'])->all();
    }

    expect(array_keys($voci))->toBe(['Ugo', 'Ada'])
        ->and(g3fParti($voci['Ugo']))->toBe(['Anna' => 23600, 'Bruno' => 5900])->and(g3fParti($voci['Ada']))->toBe(['Anna' => 45150, 'Bruno' => 30100])
        ->and($voci['Ugo']['frase'])->toStartWith(g3fApertura('Ugo', '1 marzo 2026', '€ 295,00') . G3F_PARTI_UGO . G3F_VOCE_DI_UGO)
        ->and($voci['Ada']['frase'])->toStartWith(g3fApertura('Ada', '1 maggio 2026', '€ 752,50') . G3F_PARTI_ADA . G3F_VOCE_DI_ADA);
});

it('Coda 480, controprova — due defunti sulla stessa unità che non sono uno erede dell\'altro (eredi Anna e Bruno di tutti e due): le voci chiedono le righe e, registrate, dicono «Non serve registrare altro», come prima', function () {
    [$s, $sub] = g3fDueSenzaLegame($this);

    $voci = g3fVoci(g3fGenera($this, $s));

    // Ugo 0,5 × 59 × 1000 = 29500, le parti 14750 e 14750; Ada 0,5 × 120 × 1000 = 60000, le parti 30000 e 30000.
    expect($voci['Ugo']['cifra'])->toBe(29500)->and(g3fParti($voci['Ugo']))->toBe(['Anna' => 14750, 'Bruno' => 14750])
        ->and($voci['Ada']['cifra'])->toBe(60000)->and(g3fParti($voci['Ada']))->toBe(['Anna' => 30000, 'Bruno' => 30000])
        ->and($voci['Ugo']['parti_da_decidere'])->toBeFalse()->and($voci['Ada']['parti_da_decidere'])->toBeFalse();
    foreach ($voci as $voce) {
        expect($voce['frase'])->not->toContain('è anche erede')->not->toContain('a sua volta')->toContain('registra in «Saldi iniziali»');
    }
    g3fWallet($this, $s, 'ugo', -29500, $sub['ugo']);
    g3fWallet($this, $s, 'anna', 14750, $sub['ugo']);
    g3fWallet($this, $s, 'bruno', 14750, $sub['ugo']);
    g3fWallet($this, $s, 'ada', -60000, $sub['ada']);
    g3fWallet($this, $s, 'anna', 30000, $sub['ada']);
    g3fWallet($this, $s, 'bruno', 30000, $sub['ada']);

    $frasi = array_map(fn ($v) => $v['frase'], g3fVoci(g3fGenera($this, $s)));
    expect($frasi['Ugo'])->toEndWith('Non serve registrare altro.')->and($frasi['Ada'])->toEndWith('Non serve registrare altro.');
    g3fGenera($this, $s, true)->assertSessionHasNoErrors();
    // A mano, per Anna (e per Bruno, uguale): la parte di Ugo 14750, la parte di Ada 30000, fra i due decessi 0,25 × 61 × 1000 = 15250 e dopo 0,5 × 245 × 1000 = 122500:
    // 182500, il 50 % di 365000; Ugo e Ada 0.
    expect($s->somme('Preventivo 2026', ['ugo', 'ada', 'anna', 'bruno']))->toBe(['ugo' => 0, 'ada' => 0, 'anna' => 182500, 'bruno' => 182500]);
});

it('Coda 481 — con un credito (un\'entrata che supera la spesa) la parte da erede di Ada passa ai suoi eredi «a credito», e le righe hanno il verso rovesciato', function () {
    // Con l'entrata di € 7.300,00 accanto alla spesa il netto è −365000 l'anno, −1000 al giorno per il 100 %: Ugo −29500 (la parte di Ada −14750), Ada
    // 0,5 × 120 × (−1000) + 0,25 × 61 × (−1000) = −60000 − 15250 = −75250.
    [$s] = g3fScenario($this, ['A' => 1000], [['A', 'ugo', 50], ['A', 'ada', 50]],
        [['A', 'ugo', '2026-03-01', ['ada' => 25, 'anna' => 25], 'ada'], ['A', 'ada', '2026-05-01', ['anna' => 45, 'bruno' => 30], 'anna']], entrata: 730000);

    $voci = g3fVoci(g3fGenera($this, $s));

    expect($voci['Ugo']['cifra'])->toBe(-29500)->and($voci['Ada']['cifra'])->toBe(-75250)
        ->and(g3fParti($voci['Ugo']))->toBe(['Anna' => -23600, 'Bruno' => -5900])
        ->and($voci['Ugo']['frase'])->toContain(' Ada, erede di Ugo, ha a sua volta una successione su quest\'unità (decesso del 1 maggio 2026) con l\'arretrato passato agli eredi: la sua parte da erede, € 147,50 a credito, passa ai suoi eredi per le loro quote, Anna € 88,50 a credito e Bruno € 59,00 a credito.')
        ->toContain('€ 295,00 a debito di Ugo, € 236,00 a credito di Anna e € 59,00 a credito di Bruno')
        ->and($voci['Ada']['frase'])->toContain(' Ada è anche erede di Ugo su quest\'unità (decesso del 1 marzo 2026): la sua parte da erede, € 147,50 a credito, passa ai suoi eredi con la voce di Ugo.');
});

it('Coda 481 — Ada erede di Ugo ed Eva: le voci di Ugo e di Eva passano la parte di Ada ai suoi eredi (€ 118,00 e € 135,00), la voce di Ada lo dice per tutte e due', function () {
    // Ugo 40 %, Eva 30 %, Ada 30 %. Ugo muore il 1/3 (59 giorni, eredi Ada 20 e Anna 20), Eva il 1/4 (90 giorni, eredi Ada 15 e Anna 15), Ada il 1/5 (120 giorni, la sua quota 65,
    // eredi Bruno 50 e Anna 15). Ugo 0,4 × 59 × 1000 = 23600, la parte di Ada 11800 (Bruno 11800 × 50 / 65 = 9076,92 → 9077, Anna 2723); Eva 0,3 × 90 × 1000 = 27000, la parte
    // di Ada 13500 (Bruno 10384,62 → 10385, Anna 3115); Ada 0,3 × 120 × 1000 + 0,2 × 61 × 1000 + 0,15 × 30 × 1000 = 52700 (Bruno 40538,46 → 40538, Anna 12161,54 → 12162).
    [$s] = g3fScenario($this, ['A' => 1000], [['A', 'ugo', 40], ['A', 'eva', 30], ['A', 'ada', 30]],
        [['A', 'ugo', '2026-03-01', ['ada' => 20, 'anna' => 20], 'ada'], ['A', 'eva', '2026-04-01', ['ada' => 15, 'anna' => 15], 'ada'], ['A', 'ada', '2026-05-01', ['bruno' => 50, 'anna' => 15], 'bruno']]);

    $voci = g3fVoci(g3fGenera($this, $s));

    expect(array_keys($voci))->toBe(['Ugo', 'Eva', 'Ada'])
        ->and([$voci['Ugo']['cifra'], $voci['Eva']['cifra'], $voci['Ada']['cifra']])->toBe([23600, 27000, 52700])
        ->and(g3fParti($voci['Ugo']))->toBe(['Anna' => 14523, 'Bruno' => 9077])
        ->and(g3fParti($voci['Eva']))->toBe(['Anna' => 16615, 'Bruno' => 10385])
        ->and(g3fParti($voci['Ada']))->toBe(['Bruno' => 40538, 'Anna' => 12162])
        ->and($voci['Ugo']['frase'])->toContain('la sua parte da erede, € 118,00, passa ai suoi eredi per le loro quote, Bruno € 90,77 e Anna € 27,23.')
        ->and($voci['Eva']['frase'])->toContain('la sua parte da erede, € 135,00, passa ai suoi eredi per le loro quote, Bruno € 103,85 e Anna € 31,15.')
        ->and($voci['Ada']['frase'])->toContain(' Ada è anche erede di Ugo su quest\'unità (decesso del 1 marzo 2026): la sua parte da erede, € 118,00, passa ai suoi eredi con la voce di Ugo.'
            . ' Ada è anche erede di Eva su quest\'unità (decesso del 1 aprile 2026): la sua parte da erede, € 135,00, passa ai suoi eredi con la voce di Eva.');
});

it('Coda 481 — la catena Ugo, Ada, Bruno (ognuno erede del precedente e defunto): ogni voce divide fra i vivi, Anna e Carla, in profondità; i centesimi tornano', function () {
    [$s] = g3fCatena($this);

    $voci = g3fVoci(g3fGenera($this, $s));

    // Ugo 29500: Ada 14750 (Bruno 9833,33 → 9833, Anna 4917) e Bruno 14750; Bruno 24583 (Carla 16388,67 → 16389, Anna 8194). Ada 75250: Bruno 50166,67 → 50167, Anna
    // 25083; Bruno 50167 (Carla 33444,67 → 33445, Anna 16722). Bruno 61000: Carla 40666,67 → 40667, Anna 20333.
    expect(array_keys($voci))->toBe(['Ugo', 'Ada', 'Bruno'])
        ->and([$voci['Ugo']['cifra'], $voci['Ada']['cifra'], $voci['Bruno']['cifra']])->toBe([29500, 75250, 61000])
        ->and(g3fParti($voci['Ugo']))->toBe(['Anna' => 13111, 'Carla' => 16389])
        ->and(g3fParti($voci['Ada']))->toBe(['Anna' => 41805, 'Carla' => 33445])
        ->and(g3fParti($voci['Bruno']))->toBe(['Carla' => 40667, 'Anna' => 20333])
        ->and($voci['Ugo']['frase'])->toContain('Bruno, erede di Ugo, ha a sua volta una successione su quest\'unità (decesso del 1 luglio 2026) con l\'arretrato passato agli eredi: la sua parte da erede, € 245,83, passa ai suoi eredi per le loro quote, Carla € 163,89 e Anna € 81,94.')
        ->and($voci['Ada']['frase'])->toContain('Bruno, erede di Ada, ha a sua volta una successione su quest\'unità (decesso del 1 luglio 2026) con l\'arretrato passato agli eredi: la sua parte da erede, € 501,67, passa ai suoi eredi per le loro quote, Carla € 334,45 e Anna € 167,22.');
    // Senza righe e con la presa d'atto le somme sono quelle dei giorni.
    g3fGenera($this, $s, true)->assertSessionHasNoErrors();
    expect($s->somme('Preventivo 2026', ['ugo', 'ada', 'bruno', 'anna', 'carla']))->toBe(['ugo' => 29500, 'ada' => 75250, 'bruno' => 61000, 'anna' => 107250, 'carla' => 92000]);
});


it('Coda 480, il piano congela le cifre di sempre: dopo la presa d\'atto `titolarita_alla` ha le due voci con la cifra del motore (Ugo 29500, Ada 75250)', function () {
    [$s] = g3fAd1($this);

    g3fGenera($this, $s, true)->assertSessionHasNoErrors();

    expect($s->titolaritaAlla('Preventivo 2026')['defunti'])->toBe([
        ['anagrafica_id' => $s->persona('ugo')->id, 'immobile_id' => $s->unita['A']->id, 'cifra' => 29500],
        ['anagrafica_id' => $s->persona('ada')->id, 'immobile_id' => $s->unita['A']->id, 'cifra' => 75250],
    ]);
});

it('Coda 480, controprova — Ada, erede di Ugo, lascia l\'arretrato a nome suo: la parte di Ada resta a nome suo per scelta, nessuna fermata, la voce di Ugo chiede la riga a nome di Ada come prima', function () {
    [$s] = g3fScenario($this, ['A' => 1000], [['A', 'ugo', 50], ['A', 'ada', 50]],
        [['A', 'ugo', '2026-03-01', ['ada' => 25, 'anna' => 25], 'ada'], ['A', 'ada', '2026-05-01', ['anna' => 45, 'bruno' => 30], 'anna', 'defunto']]);

    $voci = g3fVoci(g3fGenera($this, $s));

    expect(array_keys($voci))->toBe(['Ugo'])
        ->and($voci['Ugo']['parti_da_decidere'])->toBeFalse()
        ->and(g3fParti($voci['Ugo']))->toBe(['Ada' => 14750, 'Anna' => 14750]);
    expect($voci['Ugo']['frase'])->toContain('€ 147,50 a debito di Ada')->not->toContain('a sua volta');
});

/** La voce di Ada su A quando la sua riga lì è ancora aperta dopo il decesso: la cifra fino al decesso, e la strada per i giorni dopo (rilievo 3 dello scettico della tappa 2). */
const G3F_ADA_SU_A_DOPO_IL_DECESSO = 'Il piano calcola ancora per Ada € 376,25 su Interno A, per i giorni in cui ne era titolare. Il decesso è del 1 maggio 2026 e la '
    . 'successione è registrata su Interno B: quella successione non li passa ai suoi eredi. Decidi tu come dividerli; i saldi scritti in «Saldi iniziali» non chiudono questa voce.'
    . ' La riga di Ada su Interno A è ancora aperta dopo il decesso: il piano calcola a suo nome anche € 918,75 per i giorni dopo, che non sono suoi. Registra la '
    . 'successione anche su Interno A, poi genera di nuovo il piano.';

it('Coda 480 e Coda 484 — la successione di Ada è su un\'altra unità (la B): la voce di Ugo la nomina e la divisione la decide l\'amministratore, e i giorni di Ada su A hanno una voce loro', function () {
    // Coda 484 (1.12.0-beta.14): fino alla beta.13 questa era la controprova della 480 e fissava il limite che la 484 toglie (lo SF6 dello scettico della fermata
    // della 1.12.0-beta.1): la successione dell'erede si cercava sulla sola unità della voce, così la voce di Ugo chiedeva «€ 73,75 a debito di Ada», una defunta,
    // e i giorni di Ada su A non avevano nessuna voce. Ora la successione di Ada si cerca in tutto il condominio (`DefuntoNelPiano::successioniDegliEredi`), e chi
    // ha una cifra su un'unità dove non ha una successione ha una voce sua (`DefuntoNelPiano::voceAltrove`). Le prove della 484 sono in
    // `Beta14EredeCheVendeEMuoreTest.php`, con la vendita.
    // A e B da 500 millesimi: 182500 a unità. Ugo e Ada al 50 % di A, Ada al 100 % di B. Ugo muore il 1/3 su A (0,5 × 59 × 500 = 14750, la parte di Ada 7375), Ada il
    // 1/5 con la successione solo su B (120 × 500 = 60000, le parti Anna 30000 e Bruno 30000). La riga di Ada su A resta aperta: il motore le dà su A
    // 0,5 × 59 × 500 + 0,75 × 306 × 500 = 14750 + 114750 = 129500, e nessuna successione lo passa ai suoi eredi. Ma solo i giorni fino al decesso sono suoi
    // (rilievo 3 dello scettico della tappa 2): 14750 + 0,75 × 61 × 500 = 14750 + 22875 = 37625; i 245 giorni dopo, 0,75 × 245 × 500 = 91875, sono già dei suoi
    // eredi, e la voce dice la strada: la successione di Ada anche su A.
    [$s] = g3fScenario($this, ['A' => 500, 'B' => 500], [['A', 'ugo', 50], ['A', 'ada', 50], ['B', 'ada', 100]],
        [['A', 'ugo', '2026-03-01', ['ada' => 25, 'anna' => 25], 'ada'], ['B', 'ada', '2026-05-01', ['anna' => 50, 'bruno' => 50], 'anna']]);

    // Ada ha due voci, una per unità: le voci si leggono per defunto e unità.
    $voci = collect(g3fGenera($this, $s)->getSession()->get('destinatari_warning') ?? [])->where('motivo', 'defunto_nel_piano')
        ->keyBy(fn ($v) => $v['defunto']['nome'] . ' · ' . $v['immobile_nome'])->all();

    expect(array_keys($voci))->toBe(['Ugo · Interno A', 'Ada · Interno A', 'Ada · Interno B'])
        ->and($voci['Ugo · Interno A']['cifra'])->toBe(14750)->and(g3fParti($voci['Ugo · Interno A']))->toBe(['Ada' => null, 'Anna' => null])
        ->and($voci['Ugo · Interno A']['parti_da_decidere'])->toBeTrue()
        ->and($voci['Ugo · Interno A']['frase'])->toBe(g3fApertura('Ugo', '1 marzo 2026', '€ 147,50')
            . ' Ada, erede di Ugo, ha a sua volta una successione su Interno B (decesso del 1 maggio 2026) con l\'arretrato passato agli eredi: la sua parte da erede, € 73,75, il programma non la passa ai suoi eredi, Anna e Bruno (per le loro quote: Anna € 36,88 e Bruno € 36,87).' . G3F_CHIUSURA)
        ->and($voci['Ada · Interno A']['cifra'])->toBe(37625)->and(g3fParti($voci['Ada · Interno A']))->toBe(['Anna' => null, 'Bruno' => null])
        ->and($voci['Ada · Interno A']['parti_da_decidere'])->toBeTrue()
        ->and($voci['Ada · Interno A']['frase'])->toBe(G3F_ADA_SU_A_DOPO_IL_DECESSO
            . ' Ada è anche erede di Ugo su quest\'unità (decesso del 1 marzo 2026): la sua parte da erede, € 73,75, il programma non la passa ai suoi eredi, Anna e Bruno.')
        ->and($voci['Ada · Interno B']['cifra'])->toBe(60000)->and(g3fParti($voci['Ada · Interno B']))->toBe(['Anna' => 30000, 'Bruno' => 30000])
        ->and($voci['Ada · Interno B']['parti_da_decidere'])->toBeFalse();
    expect($voci['Ada · Interno B']['frase'])->not->toContain('è anche erede')->not->toContain('a sua volta');
    foreach (['Ugo · Interno A', 'Ada · Interno A'] as $chiave) {
        expect($voci[$chiave]['frase'])->not->toContain('a debito di Ada')->not->toContain('registra in «Saldi iniziali»')->not->toContain('Non serve registrare altro');
    }
});

it('Coda 484 — la strada che la voce di Ada su A dice: registrata la successione di Ada anche su A, il piano le calcola su A la cifra fino al decesso (€ 376,25), e i giorni dopo vanno ai suoi eredi', function () {
    // Lo scenario della prova qui sopra. La voce dice «registra la successione anche su Interno A, poi genera di nuovo il piano»: registrata dalla rotta (eredi Anna e
    // Bruno, la quota di Ada su A, 75), la generazione dà ad Ada su A 14750 + 0,75 × 61 × 500 = 37625, la cifra che la voce diceva da dividere; la voce di Ada su
    // A è quella della successione sulla stessa unità, senza «ancora aperta», e i 91875 dei giorni dopo il decesso sono degli eredi.
    [$s, $sub] = g3fScenario($this, ['A' => 500, 'B' => 500], [['A', 'ugo', 50], ['A', 'ada', 50], ['B', 'ada', 100]],
        [['A', 'ugo', '2026-03-01', ['ada' => 25, 'anna' => 25], 'ada'], ['B', 'ada', '2026-05-01', ['anna' => 50, 'bruno' => 50], 'anna']]);
    $chiave = fn ($v) => $v['defunto']['nome'] . ' · ' . $v['immobile_nome'];
    $prima = collect(g3fGenera($this, $s)->getSession()->get('destinatari_warning') ?? [])->where('motivo', 'defunto_nel_piano')->keyBy($chiave)->all();
    expect($prima['Ada · Interno A']['cifra'])->toBe(37625)->and($prima['Ada · Interno A']['frase'])->toStartWith(G3F_ADA_SU_A_DOPO_IL_DECESSO);

    $s->passaggio('successione', 'A', 'ada', null, '2026-05-01', ['eredi' => ['anna' => 45, 'bruno' => 30], 'arretrato' => 'eredi', 'riferimento' => 'anna']);
    $dopo = collect(g3fGenera($this, $s)->getSession()->get('destinatari_warning') ?? [])->where('motivo', 'defunto_nel_piano')->keyBy($chiave)->all();

    expect(array_keys($dopo))->toBe(['Ugo · Interno A', 'Ada · Interno A', 'Ada · Interno B'])
        ->and($dopo['Ada · Interno A']['cifra'])->toBe(37625)
        ->and($dopo['Ada · Interno A']['frase'])->toStartWith('La successione di Ada (decesso del 1 maggio 2026) ha passato l\'arretrato agli eredi, ma questo piano calcola ancora per Ada € 376,25 su Interno A')
        ->not->toContain('ancora aperta');
});

it('Coda 481 — Ada non ha una voce sua (nessuna cifra del motore: il piano straordinario è della delibera del 1/2, prima delle due successioni): la voce di Ugo passa la sua parte (€ 600,00) a Bruno e a Carla', function () {
    // Ugo è l'unico proprietario di A; la delibera dei lavori è del 1/2/2026, quando Ugo è titolare: € 1.200,00 a lui, nulla a Ada (che è erede dall'1/3 e muore l'1/5).
    // Ada eredita metà della quota di Ugo (50 su 100): la sua parte è 120000 × 50 / 100 = 60000, a Bruno 60000 × 30 / 50 = 36000 e a Carla 24000.
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 1000])->gestione('Straordinaria', 'straordinaria')->voce('Straordinaria', 'Lavori', 120000, ['Proprietà' => 100])
        ->titolare('A', 'ugo', 'proprietario', 100)->pianoStraordinario('Lavori', 'Straordinaria', ['Lavori' => 120000], '2026-02-01');
    $s->passaggio('successione', 'A', 'ugo', null, '2026-03-01', ['eredi' => ['ada' => 50, 'anna' => 50], 'arretrato' => 'eredi', 'riferimento' => 'ada']);
    $s->passaggio('successione', 'A', 'ada', null, '2026-05-01', ['eredi' => ['bruno' => 30, 'carla' => 20], 'arretrato' => 'eredi', 'riferimento' => 'bruno']);

    $voci = g3fVoci($s->ricalcola('Lavori', false));

    expect(array_keys($voci))->toBe(['Ugo'])
        ->and($voci['Ugo']['cifra'])->toBe(120000)
        ->and($voci['Ugo']['parti_da_decidere'])->toBeFalse()
        ->and(g3fParti($voci['Ugo']))->toBe(['Anna' => 60000, 'Bruno' => 36000, 'Carla' => 24000])
        ->and($voci['Ugo']['frase'])->toContain(' Ada, erede di Ugo, ha a sua volta una successione su quest\'unità (decesso del 1 maggio 2026) con l\'arretrato passato agli eredi: la sua parte da erede, € 600,00, passa ai suoi eredi per le loro quote, Bruno € 360,00 e Carla € 240,00.');
});

/**
 * Ugo è proprietario al 50 %, Ada al 25 % e nuda proprietaria al 25 % di A, con Elsa usufruttuaria del 25 %. Ugo muore il 1/3/2026 con la proprietà a Ada (30) e Anna (20);
 * Ada muore il 1/5/2026, con due successioni: la proprietà a Bruno (55) e la nuda proprietà a Carla (25).
 * Ugo 0,5 × 59 × 1000 = 29500, la parte di Ada 29500 × 30 / 50 = 17700. Ada 0,25 × 120 × 1000 + 0,3 × 61 × 1000 + 0,25 × 120 × 1000 (la nuda paga le spese con l'usufrutto,
 * come nella cifra di un defunto con la nuda proprietà) = 30000 + 18300 + 30000 = 78300.
 */
it('Coda 480 — Ada ha due successioni sull\'unità (la proprietà e la nuda proprietà): la voce di Ugo dice «più successioni» e la sua parte (€ 177,00), quella di Ada le sue due successioni e la parte da erede', function () {
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 1000])->gestione('Ordinaria 2026')
        ->voce('Ordinaria 2026', 'Spese generali', 365000, ['Proprietà' => 100])->pianoOrdinario('Preventivo 2026', 'Ordinaria 2026')
        ->titolare('A', 'ugo', 'proprietario', 50)->titolare('A', 'ada', 'proprietario', 25)->titolare('A', 'ada', 'nuda_proprietario', 25)->titolare('A', 'elsa', 'usufruttuario', 25);
    $s->passaggio('successione', 'A', 'ugo', null, '2026-03-01', ['eredi' => ['ada' => 30, 'anna' => 20], 'arretrato' => 'eredi', 'riferimento' => 'ada', 'ruolo' => 'proprietario']);
    $s->passaggio('successione', 'A', 'ada', null, '2026-05-01', ['eredi' => ['bruno' => 55], 'arretrato' => 'eredi', 'riferimento' => 'bruno', 'ruolo' => 'proprietario']);
    $s->passaggio('successione', 'A', 'ada', null, '2026-05-01', ['eredi' => ['carla' => 25], 'arretrato' => 'eredi', 'riferimento' => 'carla', 'ruolo' => 'nuda_proprietario']);

    $voci = g3fVoci($s->ricalcola('Preventivo 2026', false));

    expect(array_keys($voci))->toBe(['Ugo', 'Ada'])
        ->and([$voci['Ugo']['cifra'], $voci['Ada']['cifra']])->toBe([29500, 78300])
        ->and($voci['Ugo']['parti_da_decidere'])->toBeTrue()->and($voci['Ada']['parti_da_decidere'])->toBeTrue();
    expect($voci['Ugo']['frase'])->toStartWith(g3fApertura('Ugo', '1 marzo 2026', '€ 295,00') . ' Ada, erede di Ugo, ha a sua volta più successioni su quest\'unità (decesso del 1 maggio 2026) con l\'arretrato passato agli eredi: la sua parte da erede, € 177,00, il programma non la passa ai suoi eredi, ')
        ->toEndWith(G3F_CHIUSURA)->toContain('Carla')->toContain('Bruno');
    expect($voci['Ada']['frase'])->toStartWith('Le successioni di Ada (decesso del 1 maggio 2026) hanno passato l\'arretrato agli eredi, ma questo piano calcola ancora per Ada € 783,00 su Interno A: la competenza è anteriore al decesso e le rate nascono ora, fuori dall\'arretrato. Ada ha su quest\'unità più di una successione (')
        ->toContain('la proprietà, con l\'erede Bruno')->toContain('la nuda proprietà, con l\'erede Carla')
        ->toContain('). Ada è anche erede di Ugo su quest\'unità (decesso del 1 marzo 2026): la sua parte da erede, € 177,00, il programma non la passa ai suoi eredi, ')
        ->toEndWith(G3F_CHIUSURA);
});

it('Coda 480, controprova — Ugo con due successioni, e Ada erede soltanto di quella dove l\'arretrato resta a nome di Ugo: Ada non riceve niente da passare ai suoi eredi, nessuna fermata', function () {
    // Ugo 0,5 × 59 × 1000 = 29500 per la proprietà e 29500 per la nuda: 59000. Ada, nuda proprietaria dall'1/3 (0,5 × 61 × 1000 = 30500), muore l'1/5 con erede Carla.
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 1000])->gestione('Ordinaria 2026')
        ->voce('Ordinaria 2026', 'Spese generali', 365000, ['Proprietà' => 100])->pianoOrdinario('Preventivo 2026', 'Ordinaria 2026')
        ->titolare('A', 'ugo', 'proprietario', 50)->titolare('A', 'ugo', 'nuda_proprietario', 50)->titolare('A', 'elsa', 'usufruttuario', 50);
    $s->passaggio('successione', 'A', 'ugo', null, '2026-03-01', ['eredi' => ['anna' => 30, 'bruno' => 20], 'arretrato' => 'eredi', 'riferimento' => 'anna', 'ruolo' => 'proprietario']);
    $s->passaggio('successione', 'A', 'ugo', null, '2026-03-01', ['eredi' => ['ada' => 50], 'arretrato' => 'defunto', 'riferimento' => 'ada', 'ruolo' => 'nuda_proprietario']);
    $s->passaggio('successione', 'A', 'ada', null, '2026-05-01', ['eredi' => ['carla' => 50], 'arretrato' => 'eredi', 'riferimento' => 'carla', 'ruolo' => 'nuda_proprietario']);

    $voci = g3fVoci($s->ricalcola('Preventivo 2026', false));

    expect(array_keys($voci))->toBe(['Ugo', 'Ada'])
        ->and([$voci['Ugo']['cifra'], $voci['Ada']['cifra']])->toBe([59000, 30500])
        ->and($voci['Ada']['parti_da_decidere'])->toBeFalse()->and(g3fParti($voci['Ada']))->toBe(['Carla' => 30500]);
    expect($voci['Ugo']['frase'])->toContain('(l\'arretrato resta a suo nome)')->not->toContain('a sua volta')->not->toContain('è anche erede');
    expect($voci['Ada']['frase'])->not->toContain('è anche erede')->toContain('registra in «Saldi iniziali»');
});

it('Coda 480 — la pagina del passaggio rifiuta un defunto fra i suoi stessi eredi: il caso del defunto erede di sé stesso non arriva al cancello', function () {
    [$s] = g3fScenario($this, ['A' => 1000], [['A', 'ugo', 50], ['A', 'ada', 50]], []);

    expect(fn () => $s->passaggio('successione', 'A', 'ugo', null, '2026-03-01', ['eredi' => ['ugo' => 25, 'anna' => 25], 'arretrato' => 'eredi', 'riferimento' => 'anna']))
        ->toThrow(\RuntimeException::class, 'Ugo non può essere fra i suoi eredi');
});

it('Coda 480, controprova — Ada è erede di Ugo (l\'arretrato passa) e di Eva solo per la nuda proprietà (l\'arretrato resta a nome di Eva): la fermata nomina Ugo e non Eva', function () {
    // Righe che sommano 100: Ugo proprietario 50, Eva proprietaria 25 e nuda proprietaria 25, Elsa usufruttuaria 25. Muoiono Ugo (eredi Ada 50) ed Eva (la proprietà ad Anna, la nuda
    // ad Ada con l'arretrato a nome di Eva) l'1/3; Ada l'1/5, con la proprietà a Bruno (50) e la nuda a Carla (25).
    // Ugo 0,5 × 59 × 1000 = 29500, Eva (0,25 + 0,25) × 59 × 1000 = 29500, Ada (0,5 + 0,25) × 61 × 1000 = 45750; la parte di Ada come erede di Ugo è tutta la cifra di Ugo (50 su 50): 29500.
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 1000])->gestione('Ordinaria 2026')
        ->voce('Ordinaria 2026', 'Spese generali', 365000, ['Proprietà' => 100])->pianoOrdinario('Preventivo 2026', 'Ordinaria 2026')
        ->titolare('A', 'ugo', 'proprietario', 50)->titolare('A', 'eva', 'proprietario', 25)->titolare('A', 'eva', 'nuda_proprietario', 25)->titolare('A', 'elsa', 'usufruttuario', 25);
    $s->passaggio('successione', 'A', 'ugo', null, '2026-03-01', ['eredi' => ['ada' => 50], 'arretrato' => 'eredi', 'riferimento' => 'ada', 'ruolo' => 'proprietario']);
    $s->passaggio('successione', 'A', 'eva', null, '2026-03-01', ['eredi' => ['anna' => 25], 'arretrato' => 'eredi', 'riferimento' => 'anna', 'ruolo' => 'proprietario']);
    $s->passaggio('successione', 'A', 'eva', null, '2026-03-01', ['eredi' => ['ada' => 25], 'arretrato' => 'defunto', 'riferimento' => 'ada', 'ruolo' => 'nuda_proprietario']);
    $s->passaggio('successione', 'A', 'ada', null, '2026-05-01', ['eredi' => ['bruno' => 50], 'arretrato' => 'eredi', 'riferimento' => 'bruno', 'ruolo' => 'proprietario']);
    $s->passaggio('successione', 'A', 'ada', null, '2026-05-01', ['eredi' => ['carla' => 25], 'arretrato' => 'eredi', 'riferimento' => 'carla', 'ruolo' => 'nuda_proprietario']);

    $voci = g3fVoci($s->ricalcola('Preventivo 2026', false));

    expect(array_keys($voci))->toBe(['Ugo', 'Eva', 'Ada'])
        ->and([$voci['Ugo']['cifra'], $voci['Eva']['cifra'], $voci['Ada']['cifra']])->toBe([29500, 29500, 45750]);
    expect($voci['Ugo']['frase'])->toContain(' Ada, erede di Ugo, ha a sua volta più successioni su quest\'unità (decesso del 1 maggio 2026) con l\'arretrato passato agli eredi: la sua parte da erede, € 295,00, il programma non la passa ai suoi eredi, ')
        ->and($voci['Eva']['frase'])->toContain('(l\'arretrato resta a suo nome)')->not->toContain('a sua volta')->not->toContain('è anche erede')
        ->and($voci['Ada']['frase'])->toContain(' Ada è anche erede di Ugo su quest\'unità (decesso del 1 marzo 2026): la sua parte da erede, € 295,00, il programma non la passa ai suoi eredi, ')
        ->not->toContain('erede di Eva');
});

it('Coda 480, controprova — un terzo defunto (Pia) sulla stessa unità, senza legame con gli altri due: la sua voce resta quella di sempre e, con le righe registrate, dice «Non serve registrare altro»; le voci di Ugo e di Ada (Coda 481: con le loro parti) chiedono ancora le loro righe', function () {
    // Ugo 30 %, Ada 30 %, Pia 40 %. Ugo muore l'1/3 (eredi Ada 15 e Anna 15), Ada l'1/5 (la sua quota 45, eredi Anna 30 e Bruno 15), Pia l'1/5 (eredi Anna 25 e Bruno 15).
    // Ugo 0,3 × 59 × 1000 = 17700; Ada 0,3 × 120 × 1000 + 0,15 × 61 × 1000 = 36000 + 9150 = 45150; Pia 0,4 × 120 × 1000 = 48000, le parti Anna 48000 × 25 / 40 = 30000 e Bruno 18000.
    [$s, $sub] = g3fScenario($this, ['A' => 1000], [['A', 'ugo', 30], ['A', 'ada', 30], ['A', 'pia', 40]],
        [['A', 'ugo', '2026-03-01', ['ada' => 15, 'anna' => 15], 'ada'], ['A', 'ada', '2026-05-01', ['anna' => 30, 'bruno' => 15], 'anna'], ['A', 'pia', '2026-05-01', ['anna' => 25, 'bruno' => 15], 'anna']]);

    $voci = g3fVoci(g3fGenera($this, $s));

    expect(array_keys($voci))->toBe(['Ugo', 'Ada', 'Pia'])
        ->and([$voci['Ugo']['cifra'], $voci['Ada']['cifra'], $voci['Pia']['cifra']])->toBe([17700, 45150, 48000])
        ->and($voci['Ugo']['parti_da_decidere'])->toBeFalse()->and($voci['Ada']['parti_da_decidere'])->toBeFalse()
        ->and(g3fParti($voci['Ugo']))->toBe(['Anna' => 14750, 'Bruno' => 2950])
        ->and($voci['Pia']['parti_da_decidere'])->toBeFalse()->and(g3fParti($voci['Pia']))->toBe(['Anna' => 30000, 'Bruno' => 18000]);
    // Le righe che la voce di Pia chiede: il credito di Pia e le parti di Anna e di Bruno, legate alla sua successione.
    g3fWallet($this, $s, 'pia', -48000, $sub['pia']);
    g3fWallet($this, $s, 'anna', 30000, $sub['pia']);
    g3fWallet($this, $s, 'bruno', 18000, $sub['pia']);

    $voci = g3fVoci(g3fGenera($this, $s));

    expect($voci['Pia']['frase'])->toEndWith('Non serve registrare altro.');
    expect($voci['Ugo']['frase'])->not->toContain('Non serve registrare altro')->and($voci['Ada']['frase'])->not->toContain('Non serve registrare altro');
    g3fGenera($this, $s, true)->assertSessionHasNoErrors();
    // Pia 48000 − 48000 = 0, Anna 48000 × 25 / 40 più il resto delle sue quote: la somma di tutti è la spesa.
    expect(array_sum($s->somme('Preventivo 2026', ['ugo', 'ada', 'pia', 'anna', 'bruno'])))->toBe(365000);
});

it('Coda 480 — Ugo con due successioni, la nuda proprietà con l\'arretrato a nome suo: la divisione di Ugo non si fa, e la voce nomina Ada (erede della proprietà, defunta) con la sua parte senza la cifra', function () {
    // Ugo 0,5 × 59 × 1000 = 29500 per la proprietà e 29500 per la nuda: 59000. Ada, erede della proprietà (30 su 50) dall'1/3, muore l'1/5 con erede Bruno: 0,3 × 61 × 1000 = 18300.
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 1000])->gestione('Ordinaria 2026')
        ->voce('Ordinaria 2026', 'Spese generali', 365000, ['Proprietà' => 100])->pianoOrdinario('Preventivo 2026', 'Ordinaria 2026')
        ->titolare('A', 'ugo', 'proprietario', 50)->titolare('A', 'ugo', 'nuda_proprietario', 50)->titolare('A', 'elsa', 'usufruttuario', 50);
    $s->passaggio('successione', 'A', 'ugo', null, '2026-03-01', ['eredi' => ['ada' => 30, 'anna' => 20], 'arretrato' => 'eredi', 'riferimento' => 'ada', 'ruolo' => 'proprietario']);
    $s->passaggio('successione', 'A', 'ugo', null, '2026-03-01', ['eredi' => ['carla' => 50], 'arretrato' => 'defunto', 'riferimento' => 'carla', 'ruolo' => 'nuda_proprietario']);
    $s->passaggio('successione', 'A', 'ada', null, '2026-05-01', ['eredi' => ['bruno' => 30], 'arretrato' => 'eredi', 'riferimento' => 'bruno', 'ruolo' => 'proprietario']);

    $voci = g3fVoci($s->ricalcola('Preventivo 2026', false));

    expect(array_keys($voci))->toBe(['Ugo', 'Ada'])
        ->and([$voci['Ugo']['cifra'], $voci['Ada']['cifra']])->toBe([59000, 18300])
        ->and($voci['Ugo']['parti_da_decidere'])->toBeTrue()->and($voci['Ada']['parti_da_decidere'])->toBeTrue();
    expect($voci['Ugo']['frase'])->toContain(' Ugo ha su quest\'unità più di una successione (la proprietà, con gli eredi Ada e Anna; la nuda proprietà, con l\'erede Carla (l\'arretrato resta a suo nome)).')
        ->toContain(' Ada, erede di Ugo, ha a sua volta una successione su quest\'unità (decesso del 1 maggio 2026) con l\'arretrato passato agli eredi: la sua parte da erede il programma non la passa ai suoi eredi, Bruno.')
        ->toEndWith(G3F_CHIUSURA)->not->toContain('€ 177');
    expect($voci['Ada']['frase'])->toContain(' Ada è anche erede di Ugo su quest\'unità (decesso del 1 marzo 2026): la sua parte da erede il programma non la passa ai suoi eredi, Bruno.');
});

it('Fase 1-bis — Ada morta il 01/12/2025 con la successione solo su B: la voce su A, con tutti i giorni dopo il decesso, non chiede di dividere € 0,00 e dice solo la strada', function () {
    $this->travelTo(now()->setDate(2027, 6, 15)->setTime(10, 0));
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 500, 'B' => 500]);
    $es = [2026 => $s->e];
    $gestioni = [];
    foreach ([2026, 2027] as $anno) {
        $es[$anno] ??= Esercizio::create(['condominio_id' => $s->c->id, 'nome' => "Esercizio {$anno}", 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31", 'stato' => 'aperto']);
        $gestioni[] = app(CondominioService::class)->createDefaultGestione($s->c, $es[$anno])->id;
    }
    $g = \App\Models\Gestione::findOrFail($gestioni[0]);
    $s->gestioni['Ordinaria'] = ['g' => $g, 'tipo' => 'ordinaria', 'pc' => PianoConto::create(['condominio_id' => $s->c->id, 'gestione_id' => $g->id, 'nome' => 'Piano dei conti'])];
    // 365000 × 500 / 1000 = 182500 su A, tutti i giorni del 2026 sono dopo il decesso del 01/12/2025.
    $s->voce('Ordinaria', 'Spese generali', 365000, ['Proprietà' => 100]);
    $s->titolare('A', 'ada', 'proprietario', 100);
    $s->titolare('B', 'ada', 'proprietario', 100);
    // 1.13.0-beta.2: il 2026 resta aperto accanto al 2027, come nei dati di prima della beta.2. Bloccato, il suo piano non si genera più dalla
    // pagina (1117, riga P02) e un atto del 2026 cambierebbe la titolarità dal 01/01/2027 (1113): il caso della prova non ci sarebbe.
    $s->e = $es[2026];
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', primaScadenza: '2026-01-05', applicaSaldi: true);
    $s->passaggio('successione', 'B', 'ada', null, '2025-12-01', ['eredi' => ['anna' => 50, 'bruno' => 50], 'arretrato' => 'eredi', 'riferimento' => 'anna']);

    $r = $s->ricalcola('Preventivo 2026', false);
    $voce = collect($r->getSession()->get('destinatari_warning') ?? [])->where('motivo', 'defunto_nel_piano')->first(fn ($v) => $v['defunto']['nome'] === 'Ada' && $v['immobile_nome'] === 'Interno A');

    expect($voce)->not->toBeNull();
    expect($voce['frase'])->toStartWith('La riga di Ada su Interno A è ancora aperta dopo il decesso del 1 dicembre 2025')
        ->toContain('€ 1.825,00')->toContain('Registra la successione anche su Interno A')
        ->not->toContain('Decidi tu come dividerli')->not->toContain('€ 0,00');
    expect($voce['parti_da_decidere'])->toBeFalse();
});
