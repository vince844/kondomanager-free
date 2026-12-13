<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 984 (B2, e le righe 8, 10 e 11 della sezione 4): la funzione per la finestra dei millesimi, che dà le spese di un esercizio nelle stagioni
 * che continuano, e funziona dentro `MillesimiDellEsercizio::comeSe`; le date di una stagione con spese o rate emesse (A7); i tratti di competenza (M5); il piano
 * di una stagione nell'elenco dei piani del nuovo periodo (M11).
 */

use App\Models\Esercizio;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\Esercizi\PianiDelNuovoPeriodo;
use App\Services\Gestionale\MillesimiDellEsercizio;
use App\Services\Riparto\DateDellaStagione;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = \App\Models\User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

it('B2 — le spese del 2026 nella stagione che continua: € 900,00 a testa; dentro comeSe con Rossi a 600.00 e Bianchi a 400.00, Rossi € 1.080,00 e Bianchi € 720,00', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    // La fotografia del 2026 com'era (500 e 500), poi il cambio dei millesimi a 600 e 400.
    MillesimiDellEsercizio::scatta($s['e26'], MillesimiDellEsercizio::AGGIORNAMENTO);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['A']->id)->update(['valore' => 600.0]);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 400.0]);
    $this->travelTo('2027-01-10 10:00:00');
    $g = $s['g']->id;
    $a = (new ConsuntivoPerPersona())->speseNelleStagioniCheContinuano($s['e26']->fresh());
    $dentro = MillesimiDellEsercizio::comeSe($s['e26'], [$s['tabella']->id], [], $g, fn () => (new ConsuntivoPerPersona())->speseNelleStagioniCheContinuano($s['e26']->fresh()));
    $dopo = (new ConsuntivoPerPersona())->speseNelleStagioniCheContinuano($s['e26']->fresh());

    // Fuori da comeSe il 2026 legge la sua fotografia (500 e 500, € 900,00 a testa); dentro, i millesimi di oggi come se «Anche per il 2026» li avesse scritti
    // (600 e 400: € 1.080,00 e € 720,00); dopo, la memoria è tornata com'era e non è stato scritto niente.
    expect($a[$g][$s['persone']['rossi']->id][$s['immobili']['A']->id])->toBe(90000)->and($a[$g][$s['persone']['bianchi']->id][$s['immobili']['B']->id])->toBe(90000)
        ->and($dentro[$g][$s['persone']['rossi']->id][$s['immobili']['A']->id])->toBe(108000)
        ->and($dentro[$g][$s['persone']['bianchi']->id][$s['immobili']['B']->id])->toBe(72000)
        ->and($dopo)->toBe($a);
});

it('B2 — un esercizio in cui la stagione è finita, o una gestione annuale, non ha niente', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    expect((new ConsuntivoPerPersona())->speseNelleStagioniCheContinuano($s['e27']->fresh()))->toBe([]);
});

it('A7 — le date di una stagione con una spesa o una rata emessa: si rifiuta di lasciarle fuori, con la strada; allungare si può', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    $g = $s['g']->fresh();

    expect(DateDellaStagione::rifiuto($g, '2026-10-15', '2027-04-15'))->toBeNull()
        ->and(DateDellaStagione::rifiuto($g, '2026-10-01', '2027-05-31'))->toBeNull()
        ->and(DateDellaStagione::rifiuto($g, '2026-10-15', '2026-12-01'))->toContain('crea la gestione della nuova stagione')->toContain('spese')
        ->and(DateDellaStagione::rifiuto($g, '2027-01-01', '2027-04-15'))->toContain('spese');
});

it('A7 — la fattura arrivata dopo la fine era già fuori: non ferma chi allunga la stagione di quindici giorni', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 20000, '2027-05-20');

    // € 200,00 del 20/05/2027, con la stagione fino al 15/04: fuori adesso e fuori con la fine al 30/04.
    expect(DateDellaStagione::rifiuto($s['g']->fresh(), '2026-10-15', '2027-04-30'))->toBeNull()
        ->and(DateDellaStagione::rifiuto($s['g']->fresh(), '2026-12-20', '2027-04-30'))->toContain('spese');
});

/** Le date della gestione dalla sua pagina di modifica, nell'esercizio indicato. */
function bsfCambiaLeDate($test, array $s, Esercizio $e, string $dal, string $al)
{
    return $test->actingAs($test->user)->put(route('admin.gestionale.esercizi.gestioni.update', [$s['c'], $e, $s['g']]),
        ['nome' => 'Riscaldamento', 'descrizione' => 'Riscaldamento', 'note' => '', 'data_inizio' => $dal, 'data_fine' => $al, 'tipo' => 'ordinaria']);
}

it('il 2026 approvato dice «in corso»: allungare oltre un anno o chiudere la stagione nel 2026 si rifiuta, e il 2027 resta a € 0,00', function (string $al) {
    $s = bstCaso($this, ['rate' => 3]);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    $this->travelTo('2027-01-10 10:00:00');

    // Con il 2026 ancora da approvare si può: il suo conguaglio si rifà.
    expect(DateDellaStagione::rifiuto($s['g']->fresh(), '2026-10-15', $al))->toBeNull();
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'approvato']);

    bsfCambiaLeDate($this, $s, $s['e27'], '2026-10-15', $al);
    expect(session('message')['type'])->toBe('error')->and(session('message')['message'])->toContain('dice che la stagione è in corso')->toContain('31/12/2026')
        ->and(substr((string) DB::table('gestioni')->where('id', $s['g']->id)->value('data_fine'), 0, 10))->toBe('2027-04-15');

    // Prima: il 2027 diventava annuale e chiedeva € 2.100,00 a testa a chi aveva già versato tutto.
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    $this->travelTo('2027-12-20 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    expect(bstRiga($letto, $s, 'rossi')['conguaglio'])->toBe(0)->and(bstRiga($letto, $s, 'bianchi')['conguaglio'])->toBe(0);
})->with(['oltre un anno' => '2027-12-31', 'tutta nel 2026' => '2026-12-31']);

it('il 2026 approvato e la fine spostata dal 15/04 al 31/05/2027: resta in corso nel 2026 e si può', function () {
    $s = bstCaso($this);
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'approvato']);
    bsfCambiaLeDate($this, $s, $s['e27'], '2026-10-15', '2027-05-31');

    expect(session('message')['type'])->toBe('success')
        ->and(substr((string) DB::table('gestioni')->where('id', $s['g']->id)->value('data_fine'), 0, 10))->toBe('2027-05-31')
        ->and((bool) DB::table('gestioni')->where('id', $s['g']->id)->value('stagione_per_anno'))->toBeFalse();
});

it('il 2026 approvato senza le date, con − € 2.100,00 a testa: le date scritte dopo non cancellano il conto, il 2027 chiede + € 2.100,00', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    DB::table('gestioni')->where('id', $s['g']->id)->update(['data_inizio' => null, 'data_fine' => null]);
    $this->travelTo('2027-01-10 10:00:00');
    expect(bstRiga((new ConsuntivoPerPersona())->perEsercizio($s['e26']->fresh()), $s, 'rossi')['conguaglio'])->toBe(-210000);
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'approvato']);

    bsfCambiaLeDate($this, $s, $s['e27'], '2026-10-15', '2027-04-15');
    expect(session('message')['message'])->toContain('resta conguagliata anno per anno')
        ->and((bool) DB::table('gestioni')->where('id', $s['g']->id)->value('stagione_per_anno'))->toBeTrue();
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    // − 2.100,00 nel 2026 e + 2.100,00 nel 2027: la stagione torna a zero. Letta intera, il 2027 diceva € 0,00 e i € 4.200,00 dati a credito restavano dati.
    expect(bstRiga($letto, $s, 'rossi')['conguaglio'])->toBe(210000)->and(bstRiga($letto, $s, 'bianchi')['conguaglio'])->toBe(210000);
});

it('con il 2026 ancora da approvare le stesse date fanno una stagione, conguagliata una volta nel 2027', function () {
    $s = bstCaso($this);
    DB::table('gestioni')->where('id', $s['g']->id)->update(['data_inizio' => null, 'data_fine' => null]);
    bsfCambiaLeDate($this, $s, $s['e27'], '2026-10-15', '2027-04-15');

    expect((bool) DB::table('gestioni')->where('id', $s['g']->id)->value('stagione_per_anno'))->toBeFalse()
        ->and(session('message')['message'])->not->toContain('anno per anno')
        ->and(\App\Services\Riparto\StagioneDelPiano::stato($s['g']->fresh(), $s['e27'])['stato'])->toBe('finita');
});

it('A7 — una gestione che non è una stagione si modifica come prima', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');

    expect(DateDellaStagione::rifiuto($s['ordinaria']->fresh(), '2026-03-01', '2026-06-30'))->toBeNull();
});

it('M11 — il piano di una stagione in corso resta nell\'elenco dei piani del nuovo periodo, con il suo motivo scritto', function () {
    $s = bstCaso($this);
    $candidati = (new PianiDelNuovoPeriodo(app(\App\Services\Gestionale\Esercizi\RegistrazioniDelNuovoPeriodo::class)))
        ->candidati($s['c'], $s['e26']->fresh(), $s['e27']->fresh());
    $piano = collect($candidati)->firstWhere('id', $s['piano']->id);

    expect($piano)->not->toBeNull()->and($piano['prima'])->toBe(PianiDelNuovoPeriodo::STAGIONE_IN_CORSO)
        ->and((new PianiDelNuovoPeriodo(app(\App\Services\Gestionale\Esercizi\RegistrazioniDelNuovoPeriodo::class)))
            ->fraseDelMotivo(PianiDelNuovoPeriodo::STAGIONE_IN_CORSO, $piano, $s['e26'], $s['e27'], []))->toContain('stagione');
});

it('A7 — dalla pagina: accorciare una stagione che ha una spesa è rifiutato con la strada e non scrive; allungarla passa', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    $url = route('admin.gestionale.esercizi.gestioni.update', [$s['c'], $s['e26'], $s['g']]);
    $corpo = ['nome' => $s['g']->nome, 'descrizione' => 'Riscaldamento', 'tipo' => 'ordinaria', 'data_inizio' => '2026-10-15', 'data_fine' => '2026-12-01'];

    $r = $this->actingAs($this->user)->put($url, $corpo);
    expect($r->getSession()->get('error') ?? json_encode($r->getSession()->all()))->toContain('crea la gestione della nuova stagione')
        ->and($s['g']->fresh()->data_fine->toDateString())->toBe('2027-04-15');

    $this->actingAs($this->user)->put($url, ['data_fine' => '2027-05-15'] + $corpo);
    expect($s['g']->fresh()->data_fine->toDateString())->toBe('2027-05-15');
});

it('M5 — il modulo del piano accetta un tratto di competenza fino alla fine della stagione (15/04/2027) dal piano del 2026, e non oltre', function () {
    $s = bstCaso($this);
    $corpo = fn (string $al) => ['tipo' => 'ordinario', 'gestione_id' => $s['g']->id, 'nome' => 'Con il tratto', 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 6,
        'giorno_scadenza' => 5, 'genera_subito' => false,
        'competenze_capitoli' => [['conto_id' => $s['voce']->id, 'tratti' => [['dal' => '2026-10-15', 'al' => $al]]]]];
    $errori = fn ($r) => $r->status() === 422 ? array_keys($r->json('errors')) : [];
    $url = route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e26']]);

    $dentro = $this->actingAs($this->user)->postJson($url, $corpo('2027-04-15'));
    $oltre = $this->actingAs($this->user)->postJson($url, $corpo('2027-04-16'));

    expect(collect($errori($dentro))->filter(fn ($k) => str_starts_with($k, 'competenze_capitoli'))->all())->toBe([])
        ->and($errori($oltre))->toContain('competenze_capitoli.0');
});
