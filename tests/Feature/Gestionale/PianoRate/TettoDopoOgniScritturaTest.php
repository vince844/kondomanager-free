<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il tetto sulle voci vale dopo ogni scrittura che cambia che cosa chiede un piano o di quale esercizio è (`TettoSulleVoci::primoSforo`): la somma che i
 * piani attivi di un esercizio chiedono su una voce non supera il maggiore fra il suo preventivo e il suo speso. Le strade: la creazione
 * (`PianoRateController::store`), «Ricalcola» con le voci da aggiungere (`SyncOrphanChaptersAction`) e «Esercizio · Cambia»
 * (`PianoRateController::updateEsercizio`). «Sposta spesa» resta fuori: sposta quanto il piano finanzia, e quello che sposta non ferma le altre strade.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Services\CondominioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';
require_once __DIR__ . '/../Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function tdsPiano($t, array $r, string $nome, array $voci)
{
    session()->forget(['message', 'errors']);

    return $t->actingAs($r['s']->admin)->from('/piani-rate/nuovo')->post(route('admin.gestionale.esercizi.piani-rate.store', [$r['s']->c, $r['s']->e]), array_merge([
        'tipo' => 'ordinario', 'gestione_id' => $r['g']->id, 'nome' => $nome, 'metodo_distribuzione' => 'tutte_rate', 'numero_rate' => 2,
        'giorno_scadenza' => 30, 'data_prima_scadenza' => '2026-11-30', 'genera_subito' => 1, 'capitoli_ids' => [],
    ], $voci));
}

function tdsRicalcola($t, array $r, PianoRate $piano, array $orfani = [])
{
    session()->forget(['message', 'errors']);

    return $t->actingAs($r['s']->admin)->from('/p')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$r['s']->c, $r['s']->e, $piano]), array_merge(
        $orfani === [] ? [] : ['orphan_ids' => $orfani],
        ['accetta_scoperti' => true, 'nota_scoperti' => 'Piano di prova', 'accetta_destinatari' => true, 'nota_destinatari' => 'Piano di prova']));
}

function tdsChiesto(array $r): int
{
    return (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
        ->where('piani_rate.gestione_id', $r['g']->id)->sum('rate_quote.importo');
}

/** Il capitolo «Manutenzione» (Ascensore € 600,00, Caldaia € 400,00) e il Giardino € 200,00, su A di Ugo e B di Bice (600/400). */
function tdsCapitolo($t, int $importoDelCapitolo = 0, int $ascensore = 60000, int $caldaia = 40000): array
{
    $t->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 10:00:00'));
    $s = Beta51Scenario::nuovo($t)->tabella('Proprietà', ['A' => 600, 'B' => 400])->titolare('A', 'ugo')->titolare('B', 'bice')->gestione('Ordinaria 2026')
        ->voce('Ordinaria 2026', 'Manutenzione', $importoDelCapitolo, $importoDelCapitolo === 0 ? [] : ['Proprietà' => 100])
        ->voce('Ordinaria 2026', 'Ascensore', $ascensore, ['Proprietà' => 100])
        ->voce('Ordinaria 2026', 'Caldaia', $caldaia, ['Proprietà' => 100])
        ->voce('Ordinaria 2026', 'Giardino', 20000, ['Proprietà' => 100]);
    app(CondominioService::class)->ensureDefaultConti($s->c);
    $s->cassa();
    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Auto']);
    $capitolo = $s->voci['Manutenzione']['conto'];
    DB::table('conti')->whereIn('id', [$s->voci['Ascensore']['conto']->id, $s->voci['Caldaia']['conto']->id])->update(['parent_id' => $capitolo->id]);

    return ['s' => $s, 'g' => $s->gestioni['Ordinaria 2026']['g'], 'capitolo' => $capitolo,
        'ascensore' => $s->voci['Ascensore']['conto'], 'caldaia' => $s->voci['Caldaia']['conto'], 'giardino' => $s->voci['Giardino']['conto']];
}

/** Il «Preventivo 2026» (Spese generali € 1.200,00, antenna − € 240,00), la gestione anche nel 2027 e, se chiesto, il «Preventivo 2027» con le stesse voci. */
function tdsDueEsercizi($t, bool $conIlPreventivo2027 = true): array
{
    $t->user = b52tAdmin();
    b52tSqliteJson();
    $s = b52tScenario($t);
    $s['piano'] = b52tPiano($t, $s);
    $s['e27'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    app(CondominioService::class)->createDefaultGestione($s['c'], $s['e27']);
    if ($conIlPreventivo2027) {
        $t->actingAs($t->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e27']]), [
            'tipo' => 'ordinario', 'gestione_id' => $s['g']->id, 'nome' => 'Preventivo 2027', 'metodo_distribuzione' => 'prima_rata',
            'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-01-05', 'genera_subito' => true,
            'capitoli_ids' => [], 'capitoli_config' => [['id' => $s['spesa']->id, 'importo' => ''], ['id' => $s['entrata']->id, 'importo' => '']], 'competenze_capitoli' => [],
            'accetta_destinatari' => true, 'nota_destinatari' => 'Piano di prova',
        ])->assertSessionHasNoErrors();
        $s['p27'] = PianoRate::where('nome', 'Preventivo 2027')->sole();
    }

    return $s;
}

function tdsCambia($t, array $s, PianoRate $piano, Esercizio $verso)
{
    session()->forget(['message', 'errors']);

    return $t->actingAs($t->user)->from('/pagina-del-piano')->put(route('admin.gestionale.esercizi.piani-rate.update-esercizio', [$s['c'], $s['e'], $piano]),
        ['esercizio_id' => $verso->id]);
}

it('«Ricalcola» con il capitolo fra le voci da aggiungere non chiede di nuovo la sottovoce che un altro piano chiede per intero, e non scrive niente', function () {
    $r = tdsCapitolo($this);
    tdsPiano($this, $r, 'Solo ascensore', ['capitoli_config' => [['id' => $r['ascensore']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    tdsPiano($this, $r, 'Giardino', ['capitoli_config' => [['id' => $r['giardino']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    expect(tdsChiesto($r))->toBe(80000);
    $giardino = PianoRate::where('nome', 'Giardino')->sole();
    $quotePrima = b52tSommeQuote($giardino);

    tdsRicalcola($this, $r, $giardino, [$r['capitolo']->id])->assertRedirect();

    // A mano: l'Ascensore è chiesto € 600,00 da «Solo ascensore»; il capitolo da € 1.000,00 gliene passerebbe € 600,00 di nuovo.
    expect(session('message')['type'] ?? null)->toBe('error')
        ->and(session('message')['message'])->toBe('La voce «Ascensore» vale € 600,00 ed è già chiesta dal piano «Solo ascensore» (€ 600,00): restano € 0,00 da chiedere, e il capitolo '
            . '«Manutenzione», aggiunto con il ricalcolo, gliene passerebbe € 600,00. Il ricalcolo non ha cambiato il piano: per le altre sottovoci del capitolo crea un piano '
            . 'che le sceglie una per una, ognuna con al massimo quello che resta.')
        ->and(DB::table('piano_rate_capitoli')->where('piano_rate_id', $giardino->id)->pluck('conto_id')->map(fn ($id) => (int) $id)->all())->toBe([(int) $r['giardino']->id])
        ->and(b52tSommeQuote($giardino->fresh()))->toBe($quotePrima)
        ->and(tdsChiesto($r))->toBe(80000);
});

it('controprova: «Ricalcola» con il capitolo libero lo aggiunge, come prima', function () {
    $r = tdsCapitolo($this);
    tdsPiano($this, $r, 'Giardino', ['capitoli_config' => [['id' => $r['giardino']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    $giardino = PianoRate::where('nome', 'Giardino')->sole();

    tdsRicalcola($this, $r, $giardino, [$r['capitolo']->id])->assertRedirect();

    expect(session('message')['message'] ?? null)->toStartWith('Sincronizzazione completata: inclusi 1 nuovi capitoli di spesa.')
        ->and(tdsChiesto($r))->toBe(120000);
});

it('«Esercizio · Cambia» non porta nel 2027 un piano su voci che il «Preventivo 2027» chiede già per intero: la frase dice il piano e quanto resta', function () {
    $s = tdsDueEsercizi($this);
    $quote27 = b52tSommeQuote($s['p27']);

    tdsCambia($this, $s, $s['piano'], $s['e27'])->assertRedirect('/pagina-del-piano');

    expect((int) $s['piano']->fresh()->esercizio_id)->toBe((int) $s['e']->id)
        ->and(session('message')['type'] ?? null)->toBe('error')
        ->and(session('message')['message'])->toBe('Il piano «Preventivo 2026» non passa all\'esercizio «Esercizio 2027»: la voce «Spese generali» vale € 1.200,00 ed è già chiesta '
            . 'dal piano «Preventivo 2027» (€ 1.200,00), restano € 0,00 da chiedere e questo piano ne chiede € 1.200,00. Lascialo nel suo esercizio, o togli la voce da uno dei due piani prima di spostarlo.')
        ->and(b52tSommeQuote($s['p27']->fresh()))->toBe($quote27)
        // Il gesto non resta nel registro delle modifiche: la transazione l'ha tolto con lo spostamento.
        ->and(DB::table('registro_modifiche')->where('riepilogo', 'like', '%spostato dall\'esercizio%')->count())->toBe(0);
});

it('il menu di «Cambia» dice perché un esercizio non si può scegliere', function () {
    $s = tdsDueEsercizi($this);

    $riga = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s['c'], $s['e'], $s['piano']]))->assertOk()
        ->viewData('page')['props']['cambio_esercizio'];

    expect($riga['scelte'])->toBe([['id' => $s['e27']->id, 'nome' => 'Esercizio 2027',
        'perche' => 'la voce «Spese generali» vale € 1.200,00 ed è già chiesta dal piano «Preventivo 2027» (€ 1.200,00), restano € 0,00 da chiedere e questo piano ne chiede € 1.200,00.']]);
});

it('controprova: senza il «Preventivo 2027» il piano passa al 2027, e la frase dice che le scadenze restano quelle del piano', function () {
    $s = tdsDueEsercizi($this, false);

    tdsCambia($this, $s, $s['piano'], $s['e27'])->assertRedirect();

    expect((int) $s['piano']->fresh()->esercizio_id)->toBe((int) $s['e27']->id)
        ->and(session('message')['message'])->toBe('Il piano «Preventivo 2026» ora è dell\'esercizio «Esercizio 2027». Le rate sono state calcolate con l\'esercizio di prima: '
            . 'ricalcola il piano, così toglie il già versato di questo esercizio. Le scadenze delle rate restano quelle del piano: se servono altre date, rifallo.');
});

it('il capitolo con un importo suo: la sua parte non si chiede due volte', function () {
    // Manutenzione € 300,00 suoi sulla tabella, l'Ascensore e la Caldaia sotto a € 0: chiedere il capitolo vuol dire chiedere i suoi € 300,00.
    $r = tdsCapitolo($this, 30000, 0, 0);
    tdsPiano($this, $r, 'Primo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    $chiesto = tdsChiesto($r);

    tdsPiano($this, $r, 'Secondo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '']]]);

    expect(PianoRate::where('nome', 'Secondo')->exists())->toBeFalse()
        ->and(session('message')['message'] ?? null)->toStartWith('La voce «Manutenzione» vale € 300,00 ed è già chiesta dal piano «Primo» (€ 300,00): restano € 0,00 da chiedere.')
        ->and(tdsChiesto($r))->toBe($chiesto);
});

it('dopo «Sposta spesa» il ricalcolo con una voce in più e il cambio di esercizio non si fermano per lo spostamento', function () {
    // Pulizie € 1.230,00 tutta in «Acconto», Giardino € 200,00 in «Integrativo»; in «Integrativo» € 100,00 passano da Giardino a Pulizie.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 10:00:00'));
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 600, 'B' => 400])->titolare('A', 'ugo')->titolare('B', 'bice')->gestione('Ordinaria 2026')
        ->voce('Ordinaria 2026', 'Pulizie', 123000, ['Proprietà' => 100])
        ->voce('Ordinaria 2026', 'Giardino', 20000, ['Proprietà' => 100])
        ->voce('Ordinaria 2026', 'Antenna', 5000, ['Proprietà' => 100])
        ->voce('Ordinaria 2026', 'Citofono', 3000, ['Proprietà' => 100]);
    app(CondominioService::class)->ensureDefaultConti($s->c);
    $s->cassa();
    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Auto']);
    $r = ['s' => $s, 'g' => $s->gestioni['Ordinaria 2026']['g']];
    $pul = $s->voci['Pulizie']['conto'];
    $gia = $s->voci['Giardino']['conto'];
    tdsPiano($this, $r, 'Acconto', ['capitoli_config' => [['id' => $pul->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    tdsPiano($this, $r, 'Integrativo', ['capitoli_config' => [['id' => $gia->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    $acconto = PianoRate::where('nome', 'Acconto')->sole();
    $int = PianoRate::where('nome', 'Integrativo')->sole();
    $this->actingAs($s->admin)->from('/p')->post(route('admin.gestionale.piani-rate.move-budget', [$s->c, $int]),
        ['source_id' => $gia->id, 'destination_id' => $pul->id, 'amount' => '100.00', 'reason' => 'Le pulizie costano di più'])->assertSessionHasNoErrors();

    tdsRicalcola($this, $r, $int->fresh(), [$s->voci['Antenna']['conto']->id])->assertRedirect();
    expect(session('message')['message'] ?? null)->toStartWith('Sincronizzazione completata: inclusi 1 nuovi capitoli di spesa.');
    tdsRicalcola($this, $r, $acconto->fresh(), [$s->voci['Citofono']['conto']->id])->assertRedirect();
    expect(session('message')['message'] ?? null)->toStartWith('Sincronizzazione completata: inclusi 1 nuovi capitoli di spesa.')
        // A mano: Pulizie 1.230 + 100 spostati, Giardino 100, Antenna 50, Citofono 30.
        ->and(tdsChiesto($r))->toBe(151000);

    // Il cambio di esercizio: «Integrativo» passa al 2027, dove un «Acconto 2027» chiede Pulizie per intero; i € 100,00 spostati non lo fermano.
    $e27 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    DB::table('esercizio_gestione')->insert(['esercizio_id' => $e27->id, 'gestione_id' => $r['g']->id, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    session()->forget(['message', 'errors']);
    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $e27]), [
        'tipo' => 'ordinario', 'gestione_id' => $r['g']->id, 'nome' => 'Acconto 2027', 'metodo_distribuzione' => 'tutte_rate', 'numero_rate' => 2,
        'giorno_scadenza' => 30, 'data_prima_scadenza' => '2027-01-30', 'genera_subito' => 1, 'capitoli_ids' => [], 'capitoli_config' => [['id' => $pul->id, 'importo' => '']],
    ])->assertSessionHas('message.type', 'success');
    session()->forget(['message', 'errors']);
    $this->actingAs($s->admin)->from('/p')->put(route('admin.gestionale.esercizi.piani-rate.update-esercizio', [$s->c, $s->e, $int]), ['esercizio_id' => $e27->id])
        ->assertRedirect();

    expect(session('message')['type'] ?? null)->toBe('success')
        ->and((int) $int->fresh()->esercizio_id)->toBe((int) $e27->id);
});

it('«Sposta spesa» verso un capitolo diviso fra le sottovoci: quello spostato non ferma l\'Ascensore chiesto da un altro piano (restano € 300,00)', function () {
    // «A» chiede Manutenzione con € 500,00 (Ascensore € 300,00, Caldaia € 200,00) e il Giardino; € 100,00 passano dal Giardino al capitolo: Ascensore € 360,00,
    // di cui € 60,00 spostati. Quello spostato non ferma le altre strade: per «B» l'Ascensore ha € 600,00 − € 300,00 = € 300,00 da chiedere.
    $r = tdsCapitolo($this);
    tdsPiano($this, $r, 'A', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '500,00'], ['id' => $r['giardino']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    $a = PianoRate::where('nome', 'A')->sole();
    $this->actingAs($r['s']->admin)->from('/p')->post(route('admin.gestionale.piani-rate.move-budget', [$r['s']->c, $a]), [
        'source_id' => $r['giardino']->id, 'destination_id' => $r['capitolo']->id, 'amount' => '100.00', 'reason' => 'Prova'])->assertSessionHasNoErrors();

    tdsPiano($this, $r, 'B oltre', ['capitoli_config' => [['id' => $r['ascensore']->id, 'importo' => '300,01']]]);
    expect(PianoRate::where('nome', 'B oltre')->exists())->toBeFalse()
        ->and(session('message')['message'] ?? null)->toContain('restano € 300,00 da chiedere');

    tdsPiano($this, $r, 'B', ['capitoli_config' => [['id' => $r['ascensore']->id, 'importo' => '300,00']]])->assertSessionHas('message.type', 'success');
    expect(PianoRate::where('nome', 'B')->exists())->toBeTrue();
});

it('il capitolo con un importo suo chiesto con una cifra: il tetto è il capitolo intero (€ 1.300,00), e dopo il «Preventivo» il «Bis» con € 1.300,00 si ferma', function () {
    // Manutenzione € 300,00 suoi + Ascensore € 600,00 + Caldaia € 400,00: il capitolo vale € 1.300,00.
    $r = tdsCapitolo($this, 30000);
    tdsPiano($this, $r, 'Preventivo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    $chiesto = tdsChiesto($r);

    tdsPiano($this, $r, 'Bis', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '1.300,00']]]);

    expect(PianoRate::where('nome', 'Bis')->exists())->toBeFalse()
        ->and(session('message')['message'] ?? null)->toStartWith('Il capitolo «Manutenzione» vale € 1.300,00 ed è già chiesto dal piano «Preventivo» (€ 1.300,00): restano € 0,00 da chiedere')
        ->and(tdsChiesto($r))->toBe($chiesto);
});

it('il capitolo chiesto da un piano solo con € 1.300,00 passa, e poi l\'Ascensore chiesto da un altro piano si ferma', function () {
    // Come per le voci, un piano solo sul capitolo non si ferma: il tetto ferma la stessa spesa chiesta da più piani.
    $r = tdsCapitolo($this, 30000);
    tdsPiano($this, $r, 'Solo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '1.300,00']]])->assertSessionHas('message.type', 'success');
    tdsPiano($this, $r, 'Ascensore', ['capitoli_config' => [['id' => $r['ascensore']->id, 'importo' => '']]]);
    expect(PianoRate::where('nome', 'Ascensore')->exists())->toBeFalse()
        ->and(session('message')['message'] ?? null)->toContain('Il capitolo «Manutenzione» vale € 1.300,00 ed è già chiesto dal piano «Solo» (€ 1.300,00): restano € 0,00 da chiedere');
});

it('controprova: il capitolo con la cifra € 700,00 da solo passa; la sottovoce chiesta prima e il capitolo con la cifra dopo hanno il residuo del capitolo intero', function () {
    $r = tdsCapitolo($this, 30000);
    tdsPiano($this, $r, 'Bis', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '700,00']]])->assertSessionHas('message.type', 'success');

    $r2 = tdsCapitolo($this, 30000);
    tdsPiano($this, $r2, 'Ascensore', ['capitoli_config' => [['id' => $r2['ascensore']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    tdsPiano($this, $r2, 'Capitolo', ['capitoli_config' => [['id' => $r2['capitolo']->id, 'importo' => '700,01']]]);
    expect(PianoRate::where('nome', 'Capitolo')->exists())->toBeFalse()
        ->and(session('message')['message'] ?? null)->toContain('restano € 700,00 da chiedere');
    tdsPiano($this, $r2, 'Capitolo', ['capitoli_config' => [['id' => $r2['capitolo']->id, 'importo' => '700,00']]])->assertSessionHas('message.type', 'success');
});

it('i piani di prima che chiedono il capitolo più di quanto vale: la pagina del piano lo dice, con i piani, il loro stato e quanto chiedono', function () {
    $r = tdsCapitolo($this, 30000);
    tdsPiano($this, $r, 'Preventivo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    tdsPiano($this, $r, 'Bis', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '']]]);
    expect(PianoRate::where('nome', 'Bis')->exists())->toBeFalse();
    // Com'era prima del tetto sul capitolo intero: il «Bis» chiede il capitolo con la cifra € 1.300,00.
    tdsPiano($this, $r, 'Bis', ['capitoli_config' => [['id' => $r['giardino']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    $bis = PianoRate::where('nome', 'Bis')->sole();
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $bis->id)->update(['conto_id' => $r['capitolo']->id, 'importo' => 130000]);

    $riquadro = $this->actingAs($r['s']->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$r['s']->c, $r['s']->e, $bis]))->assertOk()
        ->viewData('page')['props']['capitoli_oltre_il_valore'];

    expect($riquadro)->toBe([[
        'capitolo' => 'Manutenzione', 'vale' => 130000, 'chiesto' => 260000,
        'piani' => [
            ['nome' => 'Bis', 'stato' => 'Bozza', 'chiede' => 130000, 'questo' => true],
            ['nome' => 'Preventivo', 'stato' => 'Bozza', 'chiede' => 130000, 'questo' => false],
        ],
    ]]);

    // Il piano che chiede il capitolo per quello che vale non ha il riquadro se nessun altro lo chiede.
    $r2 = tdsCapitolo($this, 30000);
    tdsPiano($this, $r2, 'Solo', ['capitoli_config' => [['id' => $r2['capitolo']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    $solo = PianoRate::where('nome', 'Solo')->where('gestione_id', $r2['g']->id)->sole();
    expect($this->actingAs($r2['s']->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$r2['s']->c, $r2['s']->e, $solo]))->assertOk()
        ->viewData('page')['props']['capitoli_oltre_il_valore'])->toBeNull();
});

/** Lo speso di una voce in un esercizio, come se ci fossero le fatture: `[esercizio_id => [conto_id => centesimi]]`, sommato a quello del giornale. */
function t4m2Speso($t, array $perEsercizio): void
{
    app()->instance(\App\Services\Gestionale\SpesaPerVoceService::class, new class($perEsercizio) extends \App\Services\Gestionale\SpesaPerVoceService
    {
        public function __construct(private array $piu) {}

        public function perEsercizio(Esercizio $esercizio, ?array $vociIds = null, ?int $escludiFatturaId = null): array
        {
            $mappa = parent::perEsercizio($esercizio, $vociIds, $escludiFatturaId);
            foreach ($this->piu[(int) $esercizio->id] ?? [] as $id => $cifra) {
                if ($vociIds === null || in_array($id, $vociIds)) {
                    $mappa[$id] = ($mappa[$id] ?? 0) + $cifra;
                }
            }

            return $mappa;
        }
    });
}

/** L'esercizio 2027 della stessa gestione dello scenario del capitolo. */
function t4m2Esercizio2027(array $r): Esercizio
{
    $e27 = Esercizio::factory()->create(['condominio_id' => $r['s']->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    DB::table('esercizio_gestione')->insert(['esercizio_id' => $e27->id, 'gestione_id' => $r['g']->id, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);

    return $e27;
}

it('un piano solo che chiede il capitolo con € 5.000,00 si ferma: il capitolo vale € 1.300,00', function () {
    // Manutenzione € 300,00 suoi + Ascensore € 600,00 + Caldaia € 400,00 = € 1.300,00, e nessun altro piano: il tetto è il capitolo intero anche da solo.
    $r = tdsCapitolo($this, 30000);

    tdsPiano($this, $r, 'Solo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '5.000,00']]]);

    expect(PianoRate::where('nome', 'Solo')->exists())->toBeFalse()
        ->and(session('message')['message'] ?? null)->toBe('Il capitolo «Manutenzione» vale € 1.300,00, e questo piano ne chiede € 5.000,00 fra il capitolo e le sue sottovoci. '
            . 'Chiedine al massimo € 1.300,00, o togli il capitolo da questo piano.')
        ->and(tdsChiesto($r))->toBe(0);
});

it('il piano solo sul capitolo con uno speso più alto: l\'Ascensore con € 4.300,00 di fatture porta il capitolo a € 5.000,00, e € 5.000,00 passano', function () {
    // A mano: € 300,00 + max(€ 600,00, € 4.300,00) + € 400,00 = € 5.000,00.
    $r = tdsCapitolo($this, 30000);
    t4m2Speso($this, [$r['s']->e->id => [$r['ascensore']->id => 430000]]);

    tdsPiano($this, $r, 'Oltre', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '5.000,01']]]);
    expect(PianoRate::where('nome', 'Oltre')->exists())->toBeFalse()
        ->and(session('message')['message'] ?? null)->toStartWith('Il capitolo «Manutenzione» vale € 5.000,00, e questo piano ne chiede € 5.000,01');

    tdsPiano($this, $r, 'Solo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '5.000,00']]])->assertSessionHas('message.type', 'success');
    expect(tdsChiesto($r))->toBe(500000);
});

it('un piano di prima che da solo chiede il capitolo più di quanto vale non si ferma al «Ricalcola» né al cambio di esercizio, e la pagina lo dice', function () {
    $r = tdsCapitolo($this, 30000);
    tdsPiano($this, $r, 'Solo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '1.300,00']]])->assertSessionHas('message.type', 'success');
    $solo = PianoRate::where('nome', 'Solo')->sole();
    // Com'era prima del tetto sul piano solo: € 5.000,00 sul capitolo (dato scritto a mano).
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $solo->id)->update(['importo' => 500000]);

    tdsRicalcola($this, $r, $solo->fresh(), [$r['giardino']->id])->assertRedirect();
    expect(session('message')['message'] ?? null)->toStartWith('Sincronizzazione completata: inclusi 1 nuovi capitoli di spesa.')
        // A mano: € 5.000,00 sul capitolo e il Giardino € 200,00.
        ->and(tdsChiesto($r))->toBe(520000);

    $riquadro = $this->actingAs($r['s']->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$r['s']->c, $r['s']->e, $solo]))->assertOk()
        ->viewData('page')['props']['capitoli_oltre_il_valore'];
    expect($riquadro)->toBe([[
        'capitolo' => 'Manutenzione', 'vale' => 130000, 'chiesto' => 500000,
        'piani' => [['nome' => 'Solo', 'stato' => 'Bozza', 'chiede' => 500000, 'questo' => true]],
    ]]);

    // Anche nel 2027 il capitolo vale € 1.300,00: il piano era già oltre, lo spostamento non cambia niente e passa.
    $e27 = t4m2Esercizio2027($r);
    session()->forget(['message', 'errors']);
    $this->actingAs($r['s']->admin)->from('/p')->put(route('admin.gestionale.esercizi.piani-rate.update-esercizio', [$r['s']->c, $r['s']->e, $solo]), ['esercizio_id' => $e27->id])
        ->assertRedirect();
    expect(session('message')['type'] ?? null)->toBe('success')
        ->and((int) $solo->fresh()->esercizio_id)->toBe((int) $e27->id);
});

it('il cambio di esercizio ferma il piano solo che nel suo esercizio sta nello speso e nell\'altro andrebbe oltre il capitolo', function () {
    // Nel 2026 l'Ascensore ha € 4.300,00 di fatture (il capitolo vale € 5.000,00); nel 2027 nessuna: il capitolo vale € 1.300,00.
    $r = tdsCapitolo($this, 30000);
    t4m2Speso($this, [$r['s']->e->id => [$r['ascensore']->id => 430000]]);
    tdsPiano($this, $r, 'Solo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '5.000,00']]])->assertSessionHas('message.type', 'success');
    $solo = PianoRate::where('nome', 'Solo')->sole();
    $e27 = t4m2Esercizio2027($r);

    $scelte = $this->actingAs($r['s']->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$r['s']->c, $r['s']->e, $solo]))->assertOk()
        ->viewData('page')['props']['cambio_esercizio']['scelte'];
    expect($scelte[0]['perche'])->toBe('il capitolo «Manutenzione» vale € 1.300,00 e questo piano ne chiede € 5.000,00.');

    session()->forget(['message', 'errors']);
    $this->actingAs($r['s']->admin)->from('/p')->put(route('admin.gestionale.esercizi.piani-rate.update-esercizio', [$r['s']->c, $r['s']->e, $solo]), ['esercizio_id' => $e27->id])
        ->assertRedirect('/p');
    expect((int) $solo->fresh()->esercizio_id)->toBe((int) $r['s']->e->id)
        ->and(session('message')['message'] ?? null)->toBe('Il piano «Solo» non passa all\'esercizio «Esercizio 2027»: il capitolo «Manutenzione» vale € 1.300,00 e questo piano ne chiede '
            . '€ 5.000,00. Lascialo nel suo esercizio: lì la spesa registrata copre quello che chiede.');
});

it('«Ricalcola» che aggiungerebbe un capitolo oltre quello che ne resta: la frase dice il capitolo intero e quanto resta', function () {
    // «Caldaia» chiede la Caldaia (€ 400,00). Il ricalcolo di «Giardino» aggiungerebbe Manutenzione con la copia di € 1.000,00 (le sottovoci): il capitolo vale
    // € 1.300,00 e ne restano € 900,00.
    $r = tdsCapitolo($this, 30000);
    tdsPiano($this, $r, 'Caldaia', ['capitoli_config' => [['id' => $r['caldaia']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    tdsPiano($this, $r, 'Giardino', ['capitoli_config' => [['id' => $r['giardino']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    $giardino = PianoRate::where('nome', 'Giardino')->sole();

    tdsRicalcola($this, $r, $giardino, [$r['capitolo']->id])->assertRedirect();

    expect(session('message')['type'] ?? null)->toBe('error')
        ->and(session('message')['message'])->toBe('Il capitolo «Manutenzione» vale € 1.300,00 ed è già chiesto dal piano «Caldaia» (€ 400,00): restano € 900,00 da chiedere, '
            . 'e il ricalcolo aggiungerebbe a questo piano € 1.000,00 fra il capitolo e le sue sottovoci. Il ricalcolo non ha cambiato il piano: oltre i € 900,00 che restano, '
            . 'i condòmini pagherebbero due volte la stessa spesa.')
        ->and(DB::table('piano_rate_capitoli')->where('piano_rate_id', $giardino->id)->pluck('conto_id')->map(fn ($id) => (int) $id)->all())->toBe([(int) $r['giardino']->id]);
});

it('il modulo del piano nuovo: il capitolo con un importo suo vale il capitolo intero, e «Disp» è quello che gli altri piani non chiedono', function () {
    // Manutenzione € 300,00 + Ascensore € 600,00 + Caldaia € 400,00 = € 1.300,00; con l'Ascensore chiesto da «Ascensore» ne restano € 700,00.
    $r = tdsCapitolo($this, 30000);
    $capitolo = fn () => collect($this->actingAs($r['s']->admin)->getJson(route('admin.gestionale.fetch-capitoli-gestione', [$r['s']->c]) . '?gestione_id=' . $r['g']->id
        . '&esercizio_id=' . $r['s']->e->id)->assertOk()->json())->firstWhere('id', $r['capitolo']->id);

    expect($capitolo())->toMatchArray(['importo_totale' => 1300, 'residuo' => 1300, 'disabled' => false, 'note' => 'Disp: € 1.300,00']);

    tdsPiano($this, $r, 'Ascensore', ['capitoli_config' => [['id' => $r['ascensore']->id, 'importo' => '']]])->assertSessionHas('message.type', 'success');
    expect($capitolo())->toMatchArray(['importo_totale' => 1300, 'residuo' => 700, 'disabled' => false, 'note' => 'Disp: € 700,00']);

    // Quello che il modulo propone passa il tetto; un centesimo in più no.
    tdsPiano($this, $r, 'Oltre', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '700,01']]]);
    expect(PianoRate::where('nome', 'Oltre')->exists())->toBeFalse();
    tdsPiano($this, $r, 'Capitolo', ['capitoli_config' => [['id' => $r['capitolo']->id, 'importo' => '700,00']]])->assertSessionHas('message.type', 'success');
    expect($capitolo())->toMatchArray(['residuo' => 0, 'disabled' => true, 'note' => 'Interamente finanziato/Esaurito']);
});
