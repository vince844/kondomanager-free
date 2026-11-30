<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'eccedenza del già versato si conta una volta sola fra i piani della voce, come il già versato tolto.
 *
 * Lo scenario: «Spese generali» € 1.200,00 sulla tabella Proprietà; l'Interno A (500 millesimi) e l'Interno C di Bice (500). Ugo ha versato € 300,00
 * sulla voce per l'Interno A, poi ha venduto a Dino il 30/11/2025: nel 2026 non è più fra i destinatari, e i suoi € 300,00 sono un'eccedenza a suo
 * nome, da restituire. Due piani sulla voce: l'«Acconto» chiede € 600,00, il «Saldo» gli altri € 600,00.
 *
 * Le cifre a mano, dalla regola (il già versato si toglie, o si restituisce, una volta sola fra i piani della voce):
 * - l'Acconto chiede metà della voce (€ 600,00 su € 1.200,00): metà del versato di Ugo, € 150,00, è eccedenza;
 * - il Saldo chiede il resto della voce: il resto del versato di Ugo, € 300,00 − € 150,00 = € 150,00;
 * - insieme € 300,00, quanto Ugo ha versato (prima della correzione il Saldo diceva € 300,00, e i due compiti € 450,00).
 *
 * Il caso della persona che ha versato più della sua quota: Ugo resta proprietario dell'Interno A e ha versato € 400,00 su una voce da € 400,00, a
 * 500 millesimi (€ 200,00 a testa sulla voce intera). L'Acconto chiede € 200,00, metà della voce: la quota di Ugo è € 100,00; del suo versato conta
 * metà, € 200,00: ne toglie € 100,00 (fino alla sua quota) e dà € 100,00 di eccedenza. Il Saldo chiede gli altri € 200,00: del versato restano
 * € 400,00 − € 100,00 tolti − € 100,00 dati = € 200,00; ne toglie € 100,00 e ne dà € 100,00. Insieme € 200,00 tolti ed € 200,00 di eccedenza,
 * € 400,00, quanto ha versato (prima il Saldo partiva da € 300,00 e dava € 200,00: € 300,00 di eccedenza su € 400,00 versati).
 *
 * I piani generati prima di questa versione non hanno righe in `eccedenze_gia_versato`: la migrazione le scrive dai compiti dell'Inbox
 * `eccedenza_gia_versato_rilevata` (`meta.context.eccedenze`), così il piano nuovo non conta l'eccedenza una seconda volta.
 *
 * Che cosa non copre: MySQL (la suite gira su SQLite); il compito dell'Inbox di un piano ricalcolato (resta quello aperto, come prima), e quindi un
 * piano di prima ricalcolato con la versione di prima dopo che le cifre sono cambiate: la migrazione ha solo quelle del compito.
 */

use App\Enums\EventoTipo;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Tabella;
use App\Services\CondominioService;
use App\Services\Gestionale\InboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 4, 15)->setTime(10, 0));
    $this->user = be52Utente();
    b52tSqliteJson();
});

/** Il condominio con la voce, Ugo e Bice; con `$venduto` Ugo ha venduto l'Interno A a Dino il 30/11/2025. */
function t4k1Scenario($test, string $voce, int $versato, bool $venduto): array
{
    static $seq = 900;
    $seq++;
    $c = Condominio::factory()->create();
    app(CondominioService::class)->ensureDefaultConti($c);
    $banca = ContoContabile::where('condominio_id', $c->id)->where('ruolo', 'cassa')->first()
        ?? ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 1000000]);
    $tabella = Tabella::create(['condominio_id' => $c->id, 'nome' => 'Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $e = Esercizio::create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    $g = app(CondominioService::class)->createDefaultGestione($c, $e);

    $s = ['c' => $c, 'tabella' => $tabella, 'e' => $e, 'g' => $g, 'seq' => $seq, 'persone' => [], 'unita' => []];
    be52Unita($s, 'A', 'ugo', $tabella, 500.0);
    be52Unita($s, 'C', 'bice', $tabella, 500.0);
    $s['pc'] = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'Piano dei conti']);
    $s['spesa'] = be52Voce($test, $s, $s['pc'], 'Spese generali', 'spesa', $voce);

    $test->actingAs($test->user)->from('/gia-versato')->put(route('admin.gestionale.contributi.update', [$c, $s['spesa']]), [
        'natura' => 'fondo_vincolato', 'vale_per' => $e->id,
        'righe' => [
            ['immobile_id' => $s['unita']['A']->id, 'anagrafica_id' => $s['persone']['ugo']->id, 'gia_versato' => $versato],
            ['immobile_id' => $s['unita']['C']->id, 'anagrafica_id' => $s['persone']['bice']->id, 'gia_versato' => 0],
        ],
        'descrizione' => 'Accantonamento di prima', 'liquidita_stato' => ContributoVersato::LIQUIDITA_GIA_IN_APERTURA, 'cassa_id' => null,
    ])->assertSessionHasNoErrors();

    if ($venduto) {
        // La vendita prima dell'esercizio: Ugo esce dall'Interno A il 30/11/2025, Dino entra il giorno dopo.
        DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']['A']->id)->where('anagrafica_id', $s['persone']['ugo']->id)->update(['data_fine' => '2025-11-30']);
        $s['persone']['dino'] = tap(Anagrafica::forceCreate(['nome' => 'Dino', 'email' => "t4k1-dino{$seq}@test.it", 'indirizzo' => 'Via Roma 1',
            'codice_fiscale' => 'DINOXX' . str_pad((string) $seq, 10, '0', STR_PAD_LEFT)]), fn ($a) => $a->condomini()->syncWithoutDetaching([$c->id]));
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['persone']['dino']->id, 'immobile_id' => $s['unita']['A']->id, 'tipologia' => 'proprietario',
            'quota' => 100, 'attivo' => true, 'data_inizio' => '2025-12-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $s;
}

/** Il piano sulla voce con la cifra data, dalla rotta di creazione. */
function t4k1Crea($test, array $s, string $nome, string $importo): PianoRate
{
    $test->actingAs($test->user)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'ordinario', 'gestione_id' => $s['g']->id, 'nome' => $nome, 'metodo_distribuzione' => 'tutte_rate', 'numero_rate' => 2,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-05-05', 'genera_subito' => 1,
        'capitoli_config' => [['id' => $s['spesa']->id, 'importo' => $importo]],
        // Ugo è fuori dal periodo (ha venduto): il pannello dei destinatari lo dice, e l'amministratore ne prende atto.
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Ugo ha venduto a Dino, letto il pannello',
    ])->assertSessionHasNoErrors();
    expect(session('message')['type'] ?? null)->not->toBe('error', (string) (session('message')['message'] ?? ''));

    return PianoRate::where('condominio_id', $s['c']->id)->where('nome', $nome)->firstOrFail();
}

/** L'eccedenza che il compito dell'Inbox del piano dice da restituire, in centesimi. */
function t4k1Eccedenza(PianoRate $piano): int
{
    $evento = Evento::where('meta->type', EventoTipo::ECCEDENZA_GIA_VERSATO_RILEVATA->value)->where('meta->context->piano_rate_id', $piano->id)->first();

    return (int) ($evento?->meta['context']['totale_cents'] ?? 0);
}

/** Il già versato che il piano ha tolto dalle quote, in centesimi. */
function t4k1Tolto(PianoRate $piano): int
{
    return (int) abs(DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->where('tipo', 'netting')->sum('importo'));
}

it('chi ha venduto prima dell\'esercizio: l\'Acconto e il Saldo danno € 150,00 di eccedenza ciascuno, € 300,00 insieme, quanto ha versato', function () {
    $s = t4k1Scenario($this, '1.200,00', 30000, venduto: true);

    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '600,00');
    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '600,00');

    expect(t4k1Eccedenza($acconto))->toBe(15000)
        ->and(t4k1Eccedenza($saldo))->toBe(15000)
        ->and(t4k1Tolto($acconto) + t4k1Tolto($saldo))->toBe(0);
});

it('chi ha versato più della sua quota: tolto € 200,00 ed eccedenza € 200,00 fra i due piani, quanto ha versato', function () {
    $s = t4k1Scenario($this, '400,00', 40000, venduto: false);

    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '200,00');
    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '200,00');

    expect(t4k1Tolto($acconto))->toBe(10000)
        ->and(t4k1Eccedenza($acconto))->toBe(10000)
        ->and(t4k1Tolto($saldo))->toBe(10000)
        ->and(t4k1Eccedenza($saldo))->toBe(10000);
});

it('il Saldo ricalcolato dà la stessa eccedenza: l\'eccedenza dell\'Acconto conta, la sua no (il piano ricalcolato si esclude da sé)', function () {
    $s = t4k1Scenario($this, '1.200,00', 30000, venduto: true);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '600,00');
    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '600,00');

    $presaDAtto = ['accetta_destinatari' => 1, 'nota_destinatari' => 'Ugo ha venduto a Dino, letto il pannello'];
    $this->actingAs($this->user)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $saldo]), $presaDAtto)->assertRedirect();
    $this->actingAs($this->user)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $acconto]), $presaDAtto)->assertRedirect();

    expect(DB::table('eccedenze_gia_versato')->where('piano_rate_id', $acconto->id)->sum('importo'))->toEqual(15000)
        ->and(DB::table('eccedenze_gia_versato')->where('piano_rate_id', $saldo->id)->sum('importo'))->toEqual(15000);
});

/** La migrazione della tabella delle eccedenze, quella che gira all'aggiornamento. */
function t4k2_migrazione(): object
{
    return require database_path('migrations/2026_11_29_120000_create_eccedenze_gia_versato_table.php');
}

/** Le righe delle eccedenze scritte per il piano: `[conto, unità, persona, importo]`. */
function t4k2_righe(int $pianoId): array
{
    return DB::table('eccedenze_gia_versato')->where('piano_rate_id', $pianoId)->orderBy('id')->get(['conto_id', 'immobile_id', 'anagrafica_id', 'importo'])
        ->map(fn ($r) => [(int) $r->conto_id, (int) $r->immobile_id, $r->anagrafica_id === null ? null : (int) $r->anagrafica_id, (int) $r->importo])->all();
}

/** Un compito dell'Inbox delle eccedenze con il contesto dato, come lo scrive la generazione. */
function t4k2_compito(array $contesto): void
{
    InboxService::createTask(tipo: EventoTipo::ECCEDENZA_GIA_VERSATO_RILEVATA, title: 'Eccedenza già-versato', description: 'Prova',
        scadenza: now(), createdByUserId: null, context: $contesto);
}

it('un piano generato prima di questa versione: la migrazione scrive la sua eccedenza dal compito dell\'Inbox, e il Saldo nuovo non la conta due volte', function () {
    $s = t4k1Scenario($this, '1.200,00', 30000, venduto: true);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '600,00');

    // L'aggiornamento: l'Acconto c'è, con il suo compito; la tabella no, e la migrazione la crea. Eseguita due volte non raddoppia.
    Schema::drop('eccedenze_gia_versato');
    t4k2_migrazione()->up();
    t4k2_migrazione()->up();
    expect(t4k2_righe($acconto->id))->toBe([[(int) $s['spesa']->id, (int) $s['unita']['A']->id, (int) $s['persone']['ugo']->id, 15000]]);

    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '600,00');

    expect(t4k1Eccedenza($saldo))->toBe(15000)
        ->and(t4k2_righe($saldo->id))->toBe([[(int) $s['spesa']->id, (int) $s['unita']['A']->id, (int) $s['persone']['ugo']->id, 15000]]);
});

it('il piano di prima di chi ha versato più della sua quota: dopo la migrazione il Saldo toglie € 100,00 e ne dà € 100,00', function () {
    $s = t4k1Scenario($this, '400,00', 40000, venduto: false);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '200,00');
    DB::table('eccedenze_gia_versato')->delete();

    t4k2_migrazione()->up();
    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '200,00');

    expect(t4k1Tolto($saldo))->toBe(10000)
        ->and(t4k1Eccedenza($saldo))->toBe(10000);
});

it('la migrazione salta i compiti di prima o incompleti e i piani che non ci sono, tiene le righe già scritte e di due compiti prende l\'ultimo', function () {
    $s = t4k1Scenario($this, '1.200,00', 30000, venduto: true);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '600,00');
    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '600,00');
    [$voce, $unita, $ugo] = [(int) $s['spesa']->id, (int) $s['unita']['A']->id, (int) $s['persone']['ugo']->id];
    $riga = fn (array $altro = []) => $altro + ['conto_id' => $voce, 'immobile_id' => $unita, 'anagrafica_id' => $ugo, 'versato' => 15000, 'dovuto' => 0, 'eccedenza' => 15000];

    // Il Saldo ha già la sua riga (scritta dalla generazione): un compito con un'altra cifra non la tocca e non ne aggiunge.
    t4k2_compito(['piano_rate_id' => $saldo->id, 'eccedenze' => [$riga(['eccedenza' => 99900])]]);
    // L'Acconto di prima: un compito più recente (quello di prima chiuso e il piano ricalcolato) vale al posto del primo, non in aggiunta.
    DB::table('eccedenze_gia_versato')->where('piano_rate_id', $acconto->id)->delete();
    t4k2_compito(['piano_rate_id' => $acconto->id, 'eccedenze' => [
        $riga(['eccedenza' => 12000]),
        // La parte dell'unità, come la scrive il motore: senza la chiave della persona.
        ['conto_id' => $voce, 'immobile_id' => $unita, 'versato' => 500, 'dovuto' => 0, 'eccedenza' => 500],
        // Voci che non si possono scrivere: incomplete, a zero, o di una voce, un'unità o una persona che non c'è più.
        ['conto_id' => $voce, 'eccedenza' => 100],
        $riga(['eccedenza' => 0]),
        $riga(['conto_id' => 999999]),
        $riga(['immobile_id' => 999999]),
        $riga(['anagrafica_id' => 999999]),
        'riga di un altro formato',
    ]]);
    // Compiti senza contesto, senza elenco, senza il piano, o di un piano che non c'è più.
    t4k2_compito([]);
    t4k2_compito(['piano_rate_id' => $acconto->id + 1000, 'eccedenze' => [$riga()]]);
    t4k2_compito(['piano_rate_nome' => 'Senza id', 'eccedenze' => [$riga()]]);
    t4k2_compito(['piano_rate_id' => $acconto->id + 1001, 'totale_cents' => 15000]);

    t4k2_migrazione()->up();
    t4k2_migrazione()->up();

    expect(t4k2_righe($acconto->id))->toBe([[$voce, $unita, $ugo, 12000], [$voce, $unita, null, 500]])
        ->and(t4k2_righe($saldo->id))->toBe([[$voce, $unita, $ugo, 15000]])
        ->and(DB::table('eccedenze_gia_versato')->count())->toBe(3);
});

it('un piano di prima senza le righe del riparto sulla voce non si riempie: il Saldo non lo conta nel lordo, e non deve toglierne l\'eccedenza', function () {
    $s = t4k1Scenario($this, '1.200,00', 30000, venduto: true);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '600,00');
    // Un piano generato prima che il programma scrivesse il dettaglio del riparto.
    DB::table('righe_riparto')->where('piano_rate_id', $acconto->id)->delete();
    DB::table('eccedenze_gia_versato')->delete();

    t4k2_migrazione()->up();
    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '600,00');

    // Il Saldo misura la sua quota su tutta la voce (metà): metà del versato di Ugo, e i due insieme € 300,00. Con la riga dell'Acconto ne darebbe € 75,00.
    expect(t4k2_righe($acconto->id))->toBe([])
        ->and(t4k1Eccedenza($saldo))->toBe(15000);
});

/** Toglie il compito dell'Inbox del piano, come fa il programma quando il piano torna in bozza, e le righe che la versione di prima non scriveva. */
function t4k3_senzaCompito(PianoRate $piano): array
{
    $righe = t4k2_righe($piano->id);
    DB::table('eccedenze_gia_versato')->where('piano_rate_id', $piano->id)->delete();
    Evento::where('meta->context->piano_rate_id', $piano->id)->where('meta->type', EventoTipo::ECCEDENZA_GIA_VERSATO_RILEVATA->value)->delete();

    return $righe;
}

it('un piano di prima senza più il compito dell\'Inbox: la migrazione rifà il conto dalle righe del piano, e il Saldo nuovo non la conta due volte', function () {
    $s = t4k1Scenario($this, '1.200,00', 30000, venduto: true);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '600,00');
    $prima = t4k3_senzaCompito($acconto);
    expect($prima)->toBe([[(int) $s['spesa']->id, (int) $s['unita']['A']->id, (int) $s['persone']['ugo']->id, 15000]]);

    Schema::drop('eccedenze_gia_versato');
    t4k2_migrazione()->up();
    t4k2_migrazione()->up();
    expect(t4k2_righe($acconto->id))->toBe($prima);

    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '600,00');
    expect(t4k1Eccedenza($saldo))->toBe(15000);
});

it('un piano di prima senza compito, di chi ha versato più della sua quota: tolto e dato indietro tornano al centesimo', function () {
    $s = t4k1Scenario($this, '400,00', 40000, venduto: false);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '200,00');
    $prima = t4k3_senzaCompito($acconto);

    t4k2_migrazione()->up();
    expect(t4k2_righe($acconto->id))->toBe($prima);

    $saldo = t4k1Crea($this, $s, 'Saldo 2026', '200,00');
    expect(t4k1Tolto($saldo))->toBe(10000)->and(t4k1Eccedenza($saldo))->toBe(10000);
});

it('senza compito la migrazione non inventa: se il già versato o la voce sono stati toccati dopo il piano non scrive niente', function () {
    foreach (['contributi_versati', 'conti'] as $tabellaToccata) {
        $s = t4k1Scenario($this, '1.200,00', 30000, venduto: true);
        $acconto = t4k1Crea($this, $s, 'Acconto 2026', '600,00');
        t4k3_senzaCompito($acconto);
        $dopo = now()->addDay();
        DB::table($tabellaToccata)->where($tabellaToccata === 'conti' ? 'id' : 'target_id', $s['spesa']->id)->update(['updated_at' => $dopo]);

        t4k2_migrazione()->up();

        expect(t4k2_righe($acconto->id))->toBe([], $tabellaToccata);
    }
});

it('senza compito e senza eccedenza la migrazione non scrive niente', function () {
    $s = t4k1Scenario($this, '1.200,00', 10000, venduto: false);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '600,00');
    expect(t4k2_righe($acconto->id))->toBe([]);

    t4k2_migrazione()->up();

    expect(t4k2_righe($acconto->id))->toBe([]);
});


it('senza compito, il già versato dell\'unità (senza persona) si rifà allo stesso modo', function () {
    $s = t4k1Scenario($this, '400,00', 40000, venduto: false);
    DB::table('contributi_versati')->where('target_id', $s['spesa']->id)->update(['anagrafica_id' => null]);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '200,00');
    $prima = t4k3_senzaCompito($acconto);
    expect($prima)->not->toBe([])->and($prima[0][2])->toBeNull();

    t4k2_migrazione()->up();

    expect(t4k2_righe($acconto->id))->toBe($prima);
});

it('senza compito, se il tolto scritto nel piano non torna con il conto rifatto la migrazione non scrive niente', function () {
    $s = t4k1Scenario($this, '400,00', 40000, venduto: false);
    $acconto = t4k1Crea($this, $s, 'Acconto 2026', '200,00');
    t4k3_senzaCompito($acconto);
    expect(DB::table('righe_riparto')->where('piano_rate_id', $acconto->id)->where('tipo', 'netting')->increment('importo', 1))->toBeGreaterThan(0);

    t4k2_migrazione()->up();

    expect(t4k2_righe($acconto->id))->toBe([]);
});

// Coda 858: il compito dell'eccedenza è il promemoria dei soldi da restituire: rimettere il piano in bozza non lo toglie, e il ricalcolo lo aggiorna.

/** I compiti dell'eccedenza del piano, aperti o chiusi. */
function t858_compiti(PianoRate $piano): \Illuminate\Support\Collection
{
    return Evento::where('meta->type', EventoTipo::ECCEDENZA_GIA_VERSATO_RILEVATA->value)->where('meta->context->piano_rate_id', $piano->id)->get();
}

/** Lo stato del piano dalla rotta, come i due pulsanti della pagina. */
function t858_stato($test, array $s, PianoRate $piano, bool $approvato): void
{
    $test->actingAs($test->user)->put(route('admin.gestionale.piani-rate.update-stato', [$s['c'], $s['e'], $piano]),
        ['approvato' => $approvato, 'data_delibera_assemblea' => '2026-01-02'])->assertSessionHasNoErrors();
}

/** Il già versato di Ugo sulla voce, cambiato dalla sua rotta. */
function t858_giaVersato($test, array $s, int $versato, int $diBice = 0): void
{
    $test->actingAs($test->user)->from('/gia-versato')->put(route('admin.gestionale.contributi.update', [$s['c'], $s['spesa']]), [
        'natura' => 'fondo_vincolato', 'vale_per' => $s['e']->id,
        'righe' => [
            ['immobile_id' => $s['unita']['A']->id, 'anagrafica_id' => $s['persone']['ugo']->id, 'gia_versato' => $versato],
            ['immobile_id' => $s['unita']['C']->id, 'anagrafica_id' => $s['persone']['bice']->id, 'gia_versato' => $diBice],
        ],
        'descrizione' => 'Accantonamento di prima', 'liquidita_stato' => ContributoVersato::LIQUIDITA_GIA_IN_APERTURA, 'cassa_id' => null,
    ])->assertSessionHasNoErrors();
}

function t858_ricalcola($test, array $s, PianoRate $piano): void
{
    $test->actingAs($test->user)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]),
        ['accetta_destinatari' => 1, 'nota_destinatari' => 'Ugo ha venduto a Dino, letto il pannello'])->assertRedirect();
}

function t858_approvato($test): array
{
    $s = t4k1Scenario($test, '1.200,00', 30000, venduto: true);
    $acconto = t4k1Crea($test, $s, 'Acconto 2026', '600,00');
    t858_stato($test, $s, $acconto, true);

    return [$s, $acconto];
}

it('858: il piano rimesso in bozza tiene il compito dell\'eccedenza, con la stessa cifra', function () {
    [$s, $acconto] = t858_approvato($this);
    $prima = t858_compiti($acconto)->sole();

    t858_stato($this, $s, $acconto, false);

    $dopo = t858_compiti($acconto)->sole();
    expect($dopo->id)->toBe($prima->id)
        ->and((int) $dopo->meta['context']['totale_cents'])->toBe(15000)
        ->and($dopo->meta['requires_action'])->toBeTrue()
        // Il resto dello scadenziario del piano se ne va, come prima.
        ->and(Evento::where('meta->context->piano_rate_id', $acconto->id)->where('id', '!=', $dopo->id)->count())->toBe(0);
});

it('858: ricalcolato con un\'eccedenza diversa il compito resta uno e dice la cifra nuova', function () {
    [$s, $acconto] = t858_approvato($this);
    $prima = t858_compiti($acconto)->sole();
    t858_stato($this, $s, $acconto, false);

    t858_giaVersato($this, $s, 18000);
    t858_ricalcola($this, $s, $acconto);

    $compito = t858_compiti($acconto)->sole();
    expect($compito->id)->toBe($prima->id)
        ->and((int) $compito->meta['context']['totale_cents'])->toBe(9000)
        ->and(array_sum(array_column($compito->meta['context']['eccedenze'], 'eccedenza')))->toBe(9000)
        ->and($compito->description)->toContain('€ 90,00')
        ->and($compito->description)->not->toContain('€ 150,00')
        ->and($compito->is_completed)->toBeFalse();
});

it('858: ricalcolato senza più eccedenza il compito si chiude, non si cancella', function () {
    [$s, $acconto] = t858_approvato($this);
    $prima = t858_compiti($acconto)->sole();
    t858_stato($this, $s, $acconto, false);

    t858_giaVersato($this, $s, 0);
    t858_ricalcola($this, $s, $acconto);

    $compito = t858_compiti($acconto)->sole();
    expect($compito->id)->toBe($prima->id)
        ->and($compito->is_completed)->toBeTrue()
        ->and($compito->meta['requires_action'])->toBeFalse();
});

// Decisione 867: il promemoria chiuso a mano resta chiuso se al ricalcolo le persone e le cifre sono le stesse; se cambiano, ne nasce uno nuovo.

/** Il piano approvato rimesso in bozza, con il promemoria dell'eccedenza chiuso a mano. */
function t867_chiusoAMano($test): array
{
    [$s, $acconto] = t858_approvato($test);
    t858_stato($test, $s, $acconto, false);
    t867_chiudi($acconto);

    return [$s, $acconto];
}

/** Chiude a mano il promemoria aperto del piano, come la risposta «Fatto»: solo `is_completed`. */
function t867_chiudi(PianoRate $piano): Evento
{
    $aperto = t858_compiti($piano)->reject(fn (Evento $e) => (bool) $e->is_completed)->sole();
    $aperto->update(['is_completed' => true, 'completed_at' => now()]);

    return $aperto;
}

/** [chiuso, totale in centesimi] di ogni promemoria del piano, dal più vecchio. */
function t867_stato(PianoRate $piano): array
{
    return t858_compiti($piano)->sortBy('id')->map(fn (Evento $e) => [(bool) $e->is_completed, (int) $e->meta['context']['totale_cents']])->values()->all();
}

it('867: chiuso a mano e ricalcolato con le stesse persone e le stesse cifre, resta chiuso e non ne nasce un altro', function () {
    [$s, $acconto] = t867_chiusoAMano($this);

    t858_ricalcola($this, $s, $acconto);

    expect(t867_stato($acconto))->toBe([[true, 15000]]);
});

it('867: chiuso a mano con € 150,00, l\'eccedenza sale a € 300,00: al ricalcolo nasce un promemoria nuovo, e quello chiuso resta com\'era', function () {
    [$s, $acconto] = t867_chiusoAMano($this);

    t858_giaVersato($this, $s, 60000);
    t858_ricalcola($this, $s, $acconto);

    expect(t867_stato($acconto))->toBe([[true, 15000], [false, 30000]])
        ->and(t858_compiti($acconto)->firstWhere('is_completed', false)->description)->toContain('€ 300,00');
});

it('867: chiuso a mano, stessa cifra ma di un\'altra persona: al ricalcolo nasce un promemoria nuovo', function () {
    [$s, $acconto] = t867_chiusoAMano($this);

    // Ugo non ha più versato niente; Bice ha versato € 900,00: il piano ne conta € 450,00, la sua quota è € 300,00, l'eccedenza € 150,00 è sua.
    t858_giaVersato($this, $s, 0, 90000);
    t858_ricalcola($this, $s, $acconto);

    expect(t867_stato($acconto))->toBe([[true, 15000], [false, 15000]])
        ->and((int) t858_compiti($acconto)->firstWhere('is_completed', false)->meta['context']['eccedenze'][0]['anagrafica_id'])->toBe($s['persone']['bice']->id);
});

it('867: il confronto è con l\'ultimo promemoria chiuso, e un ricalcolo uguale non ne aggiunge', function () {
    [$s, $acconto] = t867_chiusoAMano($this);
    t858_giaVersato($this, $s, 18000);
    t858_ricalcola($this, $s, $acconto);
    expect(t867_stato($acconto))->toBe([[true, 15000], [false, 9000]]);

    t867_chiudi($acconto);
    t858_ricalcola($this, $s, $acconto);
    expect(t867_stato($acconto))->toBe([[true, 15000], [true, 9000]]);

    // Tornata a € 150,00: diversa dall'ultimo chiuso (€ 90,00), anche se uguale al primo.
    t858_giaVersato($this, $s, 30000);
    t858_ricalcola($this, $s, $acconto);
    expect(t867_stato($acconto))->toBe([[true, 15000], [true, 9000], [false, 15000]]);
});

it('858: eliminato il piano, il compito dell\'eccedenza se ne va con lui', function () {
    [$s, $acconto] = t858_approvato($this);
    t858_stato($this, $s, $acconto, false);
    expect(t858_compiti($acconto))->toHaveCount(1);

    $this->actingAs($this->user)->delete(route('admin.gestionale.esercizi.piani-rate.destroy', [$s['c'], $s['e'], $acconto]))->assertRedirect();

    expect(PianoRate::find($acconto->id))->toBeNull()
        ->and(t858_compiti($acconto))->toHaveCount(0);
});
