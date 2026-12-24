<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1234 (decisioni 1696 e 1705): la cassa segue il già versato dichiarato «ancora fermo».
 *
 * Il caso della rilettura: «Banca Etrusca» con € 3.210,45. Si dichiarano € 1.863,27 per errore di battitura e si corregge a € 1.683,27: la cassa restava a
 * € 5.073,72 invece di € 4.893,72; azzerando le righe e riscrivendole andava a € 6.756,99. E sulla voce «Lavori tetto», con € 2.000,00 per il 2026, i
 * € 500,00 dichiarati per il 2027 non entravano mai.
 */

use App\Enums\EventoTipo;
use App\Models\Evento;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ContributoVersato;
use App\Services\Gestionale\SaldoCassaService;
use App\Services\Gestionale\StatoPatrimonialeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Livia 412.35, Osvaldo 287.60 e Petra 300.05; la voce «Lavori tetto» sul 2026 e sul 2027; «Banca Etrusca» con € 3.210,45. */
function b6gcScenario($test): array
{
    $test->travelTo('2027-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 412.35, '2' => 287.60, '3' => 300.05])
        ->titolare('1', 'livia')->titolare('2', 'osvaldo')->titolare('3', 'petra')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Lavori tetto', 1000000, ['Proprietà' => 100]);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');

    return [$s, $s->voci['Lavori tetto']['conto'], $e2027, b6gcCassa($s, 'Banca Etrusca', 321045)];
}

function b6gcCassa(Beta51Scenario $s, string $nome, int $saldo): Cassa
{
    $conto = ContoContabile::create(['condominio_id' => $s->c->id, 'codice' => '10' . (900 + Cassa::count()), 'nome' => $nome, 'tipo' => 'attivo',
        'categoria' => 'liquidita', 'attivo' => true]);

    return Cassa::create(['condominio_id' => $s->c->id, 'nome' => $nome, 'tipo' => 'banca', 'conto_contabile_id' => $conto->id, 'saldo_iniziale' => $saldo, 'attiva' => true]);
}

/** Il già versato dalla pagina. `$importi` per unità, in centesimi. */
function b6gcSalva($test, Beta51Scenario $s, Conto $conto, int|string $valePer, array $importi, ?Cassa $cassa, array $altro = [])
{
    $righe = [];
    foreach ($importi as $unita => $cents) {
        $righe[] = ['immobile_id' => $s->unita[(string) $unita]->id, 'anagrafica_id' => null, 'gia_versato' => $cents];
    }

    return $test->actingAs($s->admin)->from('/gia-versato')->put(route('admin.gestionale.contributi.update', [$s->c, $conto]), $altro + [
        'natura' => 'avanzo', 'vale_per' => $valePer, 'righe' => $righe, 'liquidita_stato' => $cassa === null ? null : ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA, 'cassa_id' => $cassa?->id,
    ]);
}

function b6gcSaldo(Cassa $cassa): int
{
    return app(SaldoCassaService::class)->saldoDisponibile($cassa->fresh());
}

/** € 1.863,27 e € 1.683,27 sulle tre unità. */
const B6GC_SBAGLIATO = ['1' => 78000, '2' => 52327, '3' => 56000];
const B6GC_GIUSTO = ['1' => 60000, '2' => 52327, '3' => 56000];
const B6GC_ZERO = ['1' => 0, '2' => 0, '3' => 0];

it('correggere € 1.863,27 in € 1.683,27 fa scendere la cassa di € 180,00, con una scrittura inversa che quadra', function () {
    [$s, $conto, , $cassa] = b6gcScenario($this);
    $primaDellaVoce = app(StatoPatrimonialeService::class)->calcola($s->c)['sbilancio'];

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_SBAGLIATO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(507372);

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => str_contains($m['text'], '«Banca Etrusca» scende di € 180,00, a € 4.893,72'));
    expect(b6gcSaldo($cassa))->toBe(489372)
        // La cassa di prova nasce senza la scrittura di apertura: lo sbilancio resta quello, prima e dopo.
        ->and(app(StatoPatrimonialeService::class)->calcola($s->c)['sbilancio'])->toBe($primaDellaVoce);

    // La seconda scrittura toglie dalla cassa e dal «Fondo Passate Gestioni», e dice di quale voce è.
    $righe = DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'r.conto_contabile_id')
        ->where('sc.condominio_id', $s->c->id)->where('sc.tipo_movimento', 'accantonamento')->orderByDesc('sc.id')->limit(2)->get(['sc.causale', 'r.tipo_riga', 'r.importo', 'r.cassa_id', 'cc.ruolo']);
    expect($righe->pluck('causale')->unique()->all())->toBe(['Correzione del già versato — Lavori tetto'])
        ->and($righe->firstWhere('tipo_riga', 'avere')->cassa_id)->toBe($cassa->id)
        ->and($righe->firstWhere('tipo_riga', 'dare')->ruolo)->toBe('passate_gestioni')
        ->and($righe->pluck('importo')->map(fn ($i) => (int) $i)->all())->toBe([18000, 18000]);
});

it('la cassa che va sotto zero non ferma il salvataggio: l\'avviso dice a quanto va, e se c\'era già che ci resta', function () {
    [$s, $conto] = b6gcScenario($this);
    $lavori = b6gcCassa($s, 'Cassa lavori', 0);
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_SBAGLIATO, $lavori)->assertSessionHasNoErrors()->assertSessionHas('message', fn ($m) => $m['type'] === 'success');
    // Dei € 1.863,27 ne escono € 1.800,00: ne restano € 63,27.
    $lavori->update(['saldo_iniziale' => -180000]);
    $messaggio = fn () => ['type' => session('message')['type'], 'text' => str_replace("\u{00A0}", ' ', session('message')['text'])];

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $lavori)->assertSessionHasNoErrors();
    expect($messaggio()['type'])->toBe('warning')
        ->and($messaggio()['text'])->toContain('La cassa «Cassa lavori» scende di € 180,00 e va sotto zero: − € 116,73. Controlla le uscite già registrate.')
        ->and(b6gcSaldo($lavori))->toBe(-11673);

    b6gcSalva($this, $s, $conto, $s->e->id, ['1' => 50000] + B6GC_GIUSTO, $lavori)->assertSessionHasNoErrors();
    expect($messaggio())->type->toBe('warning')->text->toContain('scende di € 100,00 e resta sotto zero: − € 216,73.');

    // In su, anche se resta sotto zero, è la correzione che la rimette a posto: niente giallo.
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $lavori)->assertSessionHasNoErrors();
    expect($messaggio())->type->toBe('success')->text->toContain('La cassa «Cassa lavori» sale di € 100,00, a − € 116,73.');
});

it('azzerare tutte le righe toglie i soldi dalla cassa, e riscriverle li rimette una volta sola', function () {
    [$s, $conto, , $cassa] = b6gcScenario($this);

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors();
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_ZERO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045);

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(489372);
});

it('salvare di nuovo senza cambiare gli importi non muove la cassa e non scrive niente', function () {
    [$s, $conto, , $cassa] = b6gcScenario($this);

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa);
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa, ['descrizione' => 'Delibera del 12/05/2025'])->assertSessionHasNoErrors();

    expect(b6gcSaldo($cassa))->toBe(489372)
        ->and(DB::table('scritture_contabili')->where('tipo_movimento', 'accantonamento')->count())->toBe(1);
});

it('il già versato del secondo esercizio entra in cassa: € 2.000,00 per il 2026 e € 500,00 per il 2027', function () {
    [$s, $conto, $e2027, $cassa] = b6gcScenario($this);

    b6gcSalva($this, $s, $conto, $s->e->id, ['1' => 200000], $cassa)->assertSessionHasNoErrors();
    b6gcSalva($this, $s, $conto, $e2027->id, ['1' => 50000], $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045 + 250000);

    // Ognuno si corregge per sé.
    b6gcSalva($this, $s, $conto, $s->e->id, ['1' => 190000], $cassa)->assertSessionHasNoErrors();
    b6gcSalva($this, $s, $conto, $e2027->id, ['1' => 0], $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045 + 190000);
});

it('il secondo esercizio in un\'altra cassa: ogni cassa ha il suo', function () {
    [$s, $conto, $e2027, $cassa] = b6gcScenario($this);
    $altra = b6gcCassa($s, 'Libretto', 0);

    b6gcSalva($this, $s, $conto, $s->e->id, ['1' => 200000], $cassa);
    b6gcSalva($this, $s, $conto, $e2027->id, ['1' => 50000], $altra)->assertSessionHasNoErrors();
    b6gcSalva($this, $s, $conto, $e2027->id, ['1' => 45000], $altra)->assertSessionHasNoErrors();

    expect(b6gcSaldo($cassa))->toBe(521045)->and(b6gcSaldo($altra))->toBe(45000);
});

it('«già spesi come acconto» per il secondo esercizio: chiede la nota e apre il suo compito', function () {
    [$s, $conto, $e2027, $cassa] = b6gcScenario($this);
    b6gcSalva($this, $s, $conto, $s->e->id, ['1' => 200000], $cassa);
    $speso = ['liquidita_stato' => ContributoVersato::LIQUIDITA_GIA_SPESO_ACCONTO, 'cassa_id' => null];

    b6gcSalva($this, $s, $conto, $e2027->id, ['1' => 50000], null, $speso)->assertSessionHasErrors('nota_acconto');
    b6gcSalva($this, $s, $conto, $e2027->id, ['1' => 50000], null, $speso + ['nota_acconto' => 'Acconto al fornitore Rossi, bonifico del 12/01/2027.'])->assertSessionHasNoErrors();

    expect(Evento::where('tipo', EventoTipo::GIA_VERSATO_ACCONTO_DICHIARATO)->count())->toBe(1)->and(b6gcSaldo($cassa))->toBe(521045);
});

it('un salvataggio che non dice dove sono i soldi tiene la risposta di prima, e la cassa segue gli importi', function () {
    [$s, $conto, , $cassa] = b6gcScenario($this);
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_SBAGLIATO, $cassa);

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, null)->assertSessionHasNoErrors();

    expect(b6gcSaldo($cassa))->toBe(489372)
        ->and(ContributoVersato::where('target_id', $conto->id)->pluck('cassa_id')->unique()->all())->toBe([$cassa->id]);
});

it('una correzione con la data dopo la fine dell\'esercizio in corso si ferma con «apri il nuovo», e non cambia niente', function () {
    [$s, $conto, $e2027, $cassa] = b6gcScenario($this);
    b6gcSalva($this, $s, $conto, $e2027->id, B6GC_SBAGLIATO, $cassa);
    $this->travelTo('2028-01-12 10:00:00');

    b6gcSalva($this, $s, $conto, $e2027->id, B6GC_GIUSTO, $cassa)->assertSessionHasErrors();

    expect(b6gcSaldo($cassa))->toBe(507372)->and((int) ContributoVersato::where('target_id', $conto->id)->sum('importo_cents'))->toBe(186327);
});

/** Com'era prima della beta.6: l'accredito senza il legame con la voce, e le righe corrette dopo senza muovere la cassa. */
function b6gcDiPrima(Beta51Scenario $s, Conto $conto, Cassa $cassa, array $accrediti, array $righe, ?string $nomeDiAllora = null): void
{
    ContoContabile::firstOrCreate(['condominio_id' => $s->c->id, 'ruolo' => 'passate_gestioni'], ['codice' => '2301', 'nome' => 'Fondo Passate Gestioni', 'tipo' => 'passivo',
        'categoria' => 'fondi', 'attivo' => true]);
    foreach ($accrediti as $importo) {
        $id = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'data_registrazione' => '2026-03-01', 'data_competenza' => '2026-03-01',
            'numero_protocollo' => 'P' . (9000 + DB::table('scritture_contabili')->count()), 'causale' => 'Già versato — ' . ($nomeDiAllora ?? $conto->nome), 'tipo_movimento' => 'accantonamento',
            'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
        $passate = DB::table('conti_contabili')->where('condominio_id', $s->c->id)->where('ruolo', 'passate_gestioni')->value('id');
        DB::table('righe_scritture')->insert([
            ['scrittura_id' => $id, 'conto_contabile_id' => $cassa->conto_contabile_id, 'cassa_id' => $cassa->id, 'tipo_riga' => 'dare', 'importo' => $importo],
            ['scrittura_id' => $id, 'conto_contabile_id' => $passate, 'cassa_id' => null, 'tipo_riga' => 'avere', 'importo' => $importo],
        ]);
    }
    foreach (array_filter($righe) as $unita => $cents) {
        ContributoVersato::create(['condominio_id' => $s->c->id, 'target_type' => Conto::class, 'target_id' => $conto->id, 'immobile_id' => $s->unita[(string) $unita]->id,
            'importo_cents' => $cents, 'natura' => 'avanzo', 'origine' => 'migrazione', 'esercizio_id' => $s->e->id, 'liquidita_stato' => 'registrata_in_cassa', 'cassa_id' => $cassa->id]);
    }
}

it('una cassa già sbagliata prima della beta.6: la pagina lo dice, e «Salva» la rimette a posto una volta sola', function (array $accrediti, int $diPiu) {
    [$s, $conto, , $cassa] = b6gcScenario($this);
    b6gcDiPrima($s, $conto, $cassa, $accrediti, B6GC_GIUSTO);

    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $conto]))->assertInertia(fn (Assert $p) => $p
        ->where('in_cassa', [['cassa_id' => $cassa->id, 'nome' => 'Banca Etrusca', 'saldo_cents' => 321045 + array_sum($accrediti), 'accreditato' => array_sum($accrediti),
            'dichiarato' => 168327, 'altri' => 0]]));
    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.index', $s->c))->assertInertia(fn (Assert $p) => $p->where('voci.0.cassa_diversa', true));

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(489372)->and($diPiu)->toBe(array_sum($accrediti) - 168327);

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(489372);
    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.index', $s->c))->assertInertia(fn (Assert $p) => $p->where('voci.0.cassa_diversa', false));
})->with([
    'corretta da € 1.863,27 a € 1.683,27' => [[186327], 18000],
    'azzerata e riscritta: due accrediti' => [[186327, 168327], 186327],
    'mai accreditata (Coda 754)' => [[], -168327],
]);

it('la voce ha cambiato nome dopo l\'accredito di prima: niente avviso, e la correzione muove solo la differenza', function () {
    [$s, $conto, , $cassa] = b6gcScenario($this);
    b6gcDiPrima($s, $conto, $cassa, [186327], B6GC_SBAGLIATO, 'Tetto (vecchio nome)');

    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $conto]))->assertInertia(fn (Assert $p) => $p->where('in_cassa.0.accreditato', 186327));
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(489372);
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_SBAGLIATO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(507372);
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_ZERO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045);
});

it('due voci con lo stesso nome in due gestioni: l\'accredito di prima dell\'una non si conta per l\'altra', function () {
    [$s, $conto, , $cassa] = b6gcScenario($this);
    $s->gestione('Straordinaria', 'straordinaria');
    $s->voce('Straordinaria', 'Lavori tetto', 500000, ['Proprietà' => 100]);
    $altra = Conto::where('nome', 'Lavori tetto')->where('id', '!=', $conto->id)->sole();
    b6gcDiPrima($s, $conto, $cassa, [168327], B6GC_GIUSTO);

    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $altra]))->assertInertia(fn (Assert $p) => $p->where('in_cassa', []));
    b6gcSalva($this, $s, $altra, 'tutti', ['1' => 30000], $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045 + 168327 + 30000);
    b6gcSalva($this, $s, $altra, 'tutti', ['1' => 20000], $cassa)->assertSessionHasNoErrors();
    b6gcSalva($this, $s, $conto, $s->e->id, ['1' => 60000], $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045 + 60000 + 20000);
});

/** «Lavori tetto» accreditata prima della beta.6 con € 1.683,27 e poi rinominata «Lavori tetto 2026»; un'altra «Lavori tetto» nella straordinaria. */
function b6gcNomeRiusato($test, int $accredito = 168327): array
{
    [$s, $conto, $e2027, $cassa] = b6gcScenario($test);
    $s->gestione('Straordinaria', 'straordinaria');
    $s->voce('Straordinaria', 'Lavori tetto', 500000, ['Proprietà' => 100]);
    $altra = Conto::where('nome', 'Lavori tetto')->where('id', '!=', $conto->id)->sole();
    b6gcDiPrima($s, $conto, $cassa, [$accredito], B6GC_GIUSTO);
    $conto->update(['nome' => 'Lavori tetto 2026']);

    return [$s, $conto->fresh(), $altra, $cassa, $e2027];
}

it('la voce ha cambiato nome e un\'altra ha quello di allora: niente avviso, e salvare senza cambiare niente non muove la cassa', function (int $accredito) {
    [$s, $conto, $altra, $cassa] = b6gcNomeRiusato($this, $accredito);

    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $conto]))->assertInertia(fn (Assert $p) => $p
        ->where('in_cassa.0.accreditato', 168327)->where('in_cassa.0.dichiarato', 168327));
    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $altra]))->assertInertia(fn (Assert $p) => $p->where('in_cassa', []));
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045 + $accredito);
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_SBAGLIATO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045 + $accredito + 18000);
    \Illuminate\Support\Facades\Artisan::call('kondomanager:verifica-gia-versato-in-cassa');
    expect(\Illuminate\Support\Facades\Artisan::output())->toContain($accredito === 168327 ? 'Nessun già versato' : 'da guardare')->not->toMatch('/\d,\d\d in (più|meno)/u');
})->with(['entrato quanto dichiara' => [168327], 'corretta prima della beta.6: € 180,00 di troppo' => [186327]]);

it('il primo già versato della voce che ha oggi il nome di allora entra per intero, e le due voci restano separate', function () {
    [$s, $conto, $altra, $cassa] = b6gcNomeRiusato($this);

    b6gcSalva($this, $s, $altra, 'tutti', ['1' => 30000], $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(489372 + 30000);
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(489372 + 30000);
    b6gcSalva($this, $s, $altra, 'tutti', ['1' => 20000], $cassa)->assertSessionHasNoErrors();
    b6gcSalva($this, $s, $conto, $s->e->id, ['1' => 60000], $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(321045 + 60000 + 20000);
});

it('la voce ha cambiato nome e cassa: l\'accredito resta nella cassa di prima, e salvare senza cambiare niente non ne aggiunge un altro', function (bool $nomeRiusato) {
    [$s, $conto, , $cassa] = $nomeRiusato ? b6gcNomeRiusato($this) : b6gcScenario($this);
    if (! $nomeRiusato) {
        b6gcDiPrima($s, $conto, $cassa, [168327], B6GC_GIUSTO, 'Tetto (vecchio nome)');
    }
    // Prima della beta.6 cambiare cassa sulla pagina cambiava solo le righe.
    $libretto = b6gcCassa($s, 'Libretto', 0);
    ContributoVersato::query()->update(['cassa_id' => $libretto->id]);

    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $libretto)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa) + b6gcSaldo($libretto))->toBe(489372);
})->with(['il nome di allora non ce l\'ha più nessuno' => [false], 'ce l\'ha un\'altra voce' => [true]]);

it('due voci accreditate prima della beta.6, e una prende il nome dell\'altra: salvare senza cambiare niente non muove nessuna cassa', function (bool $stessaCassa, int $accredito) {
    [$s, $conto, , $banca] = b6gcScenario($this);
    $sua = $stessaCassa ? $banca : b6gcCassa($s, 'Libretto', 0);
    $s->gestione('Straordinaria', 'straordinaria');
    $s->voce('Straordinaria', 'Opere sul tetto', 500000, ['Proprietà' => 100]);
    $altra = $s->voci['Opere sul tetto']['conto'];
    b6gcDiPrima($s, $conto, $banca, [168327], B6GC_GIUSTO);
    b6gcDiPrima($s, $altra, $sua, [$accredito], ['1' => 90000]);
    if ($stessaCassa) {
        $conto->update(['nome' => 'Lavori tetto 2026']);
    }
    $altra->update(['nome' => 'Lavori tetto']);
    $prima = [b6gcSaldo($banca), b6gcSaldo($sua)];

    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $altra]))->assertInertia(fn (Assert $p) => $p
        ->where('in_cassa.0.accreditato', 90000)->where('in_cassa.0.dichiarato', 90000));
    b6gcSalva($this, $s, $altra->fresh(), $s->e->id, ['1' => 90000], $sua)->assertSessionHasNoErrors();
    b6gcSalva($this, $s, $conto->fresh(), $s->e->id, B6GC_GIUSTO, $banca)->assertSessionHasNoErrors();
    expect([b6gcSaldo($banca), b6gcSaldo($sua)])->toBe($prima);
    b6gcSalva($this, $s, $altra->fresh(), $s->e->id, ['1' => 95000], $sua)->assertSessionHasNoErrors();
    expect(b6gcSaldo($sua))->toBe($prima[1] + 5000);
})->with([
    'in due casse' => [false, 90000], 'nella stessa cassa' => [true, 90000],
    'in due casse, corretta prima della beta.6' => [false, 100000], 'nella stessa cassa, corretta prima della beta.6' => [true, 100000],
]);

it('una voce mai accreditata non toglie l\'avviso a quella corretta: ognuna ha la sua cifra', function () {
    [$s, $conto, , $cassa] = b6gcScenario($this);
    $s->voce('Ordinaria', 'Facciata', 500000, ['Proprietà' => 100]);
    b6gcDiPrima($s, $conto, $cassa, [186327], B6GC_GIUSTO);
    b6gcDiPrima($s, $facciata = $s->voci['Facciata']['conto'], $cassa, [], ['1' => 50000]);

    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $conto]))->assertInertia(fn (Assert $p) => $p->where('in_cassa.0.accreditato', 186327));
    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $facciata]))->assertInertia(fn (Assert $p) => $p->where('in_cassa.0.accreditato', 0));
    b6gcSalva($this, $s, $conto, $s->e->id, B6GC_GIUSTO, $cassa)->assertSessionHasNoErrors();
    b6gcSalva($this, $s, $facciata, $s->e->id, ['1' => 50000], $cassa)->assertSessionHasNoErrors();
    expect(b6gcSaldo($cassa))->toBe(489372 + 50000);
});

it('il comando di verifica trova la cassa con troppo e quella senza, in sola lettura, e dice che si sistema con «Salva»', function (array $accrediti, string $esito) {
    [$s, $conto, , $cassa] = b6gcScenario($this);
    b6gcDiPrima($s, $conto, $cassa, $accrediti, B6GC_GIUSTO);
    $prima = [ContributoVersato::count(), DB::table('scritture_contabili')->count()];

    expect(\Illuminate\Support\Facades\Artisan::call('kondomanager:verifica-gia-versato-in-cassa'))->toBe(0);
    expect(\Illuminate\Support\Facades\Artisan::output())->toContain('Lavori tetto')->toContain('Banca Etrusca')->toContain($esito)->toContain('«Salva»');
    expect([ContributoVersato::count(), DB::table('scritture_contabili')->count()])->toBe($prima);
})->with([
    '€ 180,00 di troppo' => [[186327], '180,00 in più'],
    'due accrediti' => [[186327, 168327], '1.863,27 in più'],
    'senza accredito' => [[], '1.683,27 in meno'],
]);
