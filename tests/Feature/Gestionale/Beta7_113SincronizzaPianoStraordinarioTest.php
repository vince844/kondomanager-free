<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Sincronizza» non mette le voci del preventivo in un piano straordinario.
 *
 * Il piano straordinario chiede le fatture collegate e non legge le voci: con «Sincronizza» una voce di € 300,00 ci entrava («inclusi 1 nuovi capitoli di
 * spesa»), risultava coperta, e nessuna rata la chiedeva. Ora la pagina offre solo «Ricalcola», una richiesta diretta è rifiutata, e il ricalcolo toglie le
 * voci che una versione precedente ci aveva messo. Finché ci sono, non contano per nessuno: la voce è libera per gli altri piani in ogni pagina
 * (`PianoRate::chiedeLeVoci`).
 *
 * Lo scenario: una fattura straordinaria di € 1.000,00 su «Scale» (Ugo e Bice a metà) nel piano «Facciata 2026», in bozza, e «Giardino», € 300,00 di
 * preventivo che nessun piano chiede.
 */

use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta53SpesaNegativaScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

/** Lo scenario con il piano straordinario in bozza, le quote generate dalla sua pagina. */
function b7sinScenario($test): array
{
    $s = b53snBase($test);
    $s['scale'] = b52tVoce($test, $s, 'Scale', 'spesa', '500,00', $s['tabella']);
    $s['giardino'] = b52tVoce($test, $s, 'Giardino', 'spesa', '300,00', $s['tabella']);
    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Ditta Facciata', 'soggetto_ritenuta' => false, 'modalita_pagamento_default' => 'bonifico',
        'created_at' => now(), 'updated_at' => now()]);
    $fattura = DB::table('fatture_passive')->insertGetId([
        'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'fornitore_id' => $fornitore, 'tipo_documento' => 'fattura', 'numero_documento' => 'F-1',
        'data_documento' => '2026-03-10', 'data_scadenza' => '2026-04-10', 'importo_imponibile' => 100000, 'importo_iva' => 0, 'netto_a_pagare' => 100000,
        'totale_documento' => 100000, 'stato_approvazione' => 'approvata', 'stato_pagamento' => 'aperta', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('righe_fattura')->insert(['fattura_passiva_id' => $fattura, 'conto_id' => $s['scale']->id, 'descrizione' => 'Lavori', 'importo_imponibile' => 100000, 'aliquota_iva' => 0,
        'importo_iva' => 0, 'is_sopravvenienza' => true, 'created_at' => now(), 'updated_at' => now()]);
    $s['f'] = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Facciata 2026', 'stato' => 'bozza',
        'tipo' => 'straordinario', 'numero_rate' => 1, 'giorno_scadenza' => 10, 'data_prima_scadenza' => '2026-03-10', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false,
        'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova', 'data_delibera_assemblea' => '2026-02-01']);
    $s['f']->fatture()->attach($fattura, ['importo_collegato' => 100000]);
    b7sinRicalcola($test, $s);

    return $s;
}

/** «Ricalcola» dalla pagina del piano, con le voci scelte in «Sincronizza»; dà il messaggio. */
function b7sinRicalcola($test, array $s, array $voci = []): ?string
{
    session()->forget(['message', 'errors']);
    $test->actingAs($test->user)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $s['f']]), [
        'accetta_scoperti' => true, 'nota_scoperti' => 'Piano di prova', 'accetta_destinatari' => true, 'nota_destinatari' => 'Piano di prova', 'orphan_ids' => $voci,
    ])->assertSessionHasNoErrors();

    return b53snFlash()['message'] ?? null;
}

/** «Giardino» rimasta fra i capitoli di «Facciata 2026»: il dato che scriveva «Sincronizza» fino alla 1.13.0-beta.6. */
function b7sinRimasta($test): array
{
    $s = b7sinScenario($test);
    $s['f']->capitoli()->attach($s['giardino']->id, ['importo' => 30000, 'note' => 'Snapshot sincronizzazione orfani']);

    return $s;
}

/** Le voci scelte in «Dalle voci», ognuna per intero. */
function b7sinScelte(...$voci): array
{
    return ['capitoli_ids' => array_map(fn ($v) => $v->id, $voci), 'capitoli_config' => array_map(fn ($v) => ['id' => $v->id, 'importo' => '', 'note' => ''], $voci)];
}

/** Quanto chiedono le rate del piano straordinario, per persona. */
function b7sinQuote(array $s): array
{
    return DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('anagrafiche', 'anagrafiche.id', '=', 'rate_quote.anagrafica_id')
        ->where('rate.piano_rate_id', $s['f']->id)->orderBy('anagrafiche.nome')->selectRaw('anagrafiche.nome, sum(rate_quote.importo) as tot')->groupBy('anagrafiche.nome')
        ->pluck('tot', 'nome')->map(fn ($t) => (int) $t)->all();
}

function b7sinVoci(array $s): array
{
    return DB::table('piano_rate_capitoli')->where('piano_rate_id', $s['f']->id)->pluck('conto_id')->map(fn ($id) => (int) $id)->all();
}

it('la pagina del piano straordinario non offre voci da sincronizzare, anche con il preventivo scoperto', function () {
    $s = b7sinScenario($this);

    // La voce è davvero scoperta: il piano nuovo la offre.
    expect(b53snSelettore($this, $s)->pluck('nome')->contains(fn ($n) => str_contains((string) $n, 'Giardino')))->toBeTrue()
        ->and(b53snPaginaPiano($this, $s, $s['f'])['copertura'])->toBe(['scoperto_count' => 0, 'orfani' => []]);
});

it('una voce mandata lo stesso è rifiutata con la strada, e il piano resta com\'era', function () {
    $s = b7sinScenario($this);
    $prima = DB::table('rate')->where('piano_rate_id', $s['f']->id)->pluck('id')->all();

    expect(b7sinRicalcola($this, $s, [$s['giardino']->id]))->toBe('Un piano straordinario chiede le fatture collegate, non le voci del preventivo: per metterle a rate crea un '
            .'piano «Dalle voci del preventivo». Questo piano non è cambiato.')
        ->and(b53snFlash()['type'])->toBe('error')
        ->and(b7sinVoci($s))->toBe([])
        ->and(b7sinQuote($s))->toBe(['Bice' => 50000, 'Ugo' => 50000])
        ->and(DB::table('rate')->where('piano_rate_id', $s['f']->id)->pluck('id')->all())->toBe($prima);
});

it('la voce che una versione precedente aveva messo nel piano straordinario esce col ricalcolo, e torna da mettere a rate', function () {
    $s = b7sinScenario($this);
    $s['f']->capitoli()->attach($s['giardino']->id, ['importo' => 30000, 'note' => 'Snapshot sincronizzazione orfani']);
    // Le rate non la chiedono: non risulta coperta nemmeno prima del ricalcolo.
    expect(b53snCopertura($s, 'Giardino')['pianificato'])->toBe(0);

    expect(b7sinRicalcola($this, $s))->toBe('Piano rate ricalcolato con successo! La voce «Giardino» non è più nel piano: le sue rate non la chiedevano. Se nessun altro piano la '
            .'chiede, mettila a rate con un piano «Dalle voci del preventivo».')
        ->and(b7sinVoci($s))->toBe([])
        ->and(b53snCopertura($s, 'Giardino')['pianificato'])->toBe(0)
        ->and(b7sinQuote($s))->toBe(['Bice' => 50000, 'Ugo' => 50000]);
});

it('in un piano ordinario «Sincronizza» aggiunge la voce come prima, e le rate la chiedono', function () {
    $s = b7sinScenario($this);
    $piano = b52tPiano($this, $s, ['capitoli_ids' => [$s['generali']->id], 'capitoli_config' => [['id' => $s['generali']->id, 'importo' => '', 'note' => '']]], 'Ordinario 2026');
    expect(collect(b53snPaginaPiano($this, $s, $piano)['copertura']['orfani'])->pluck('id')->contains($s['giardino']->id))->toBeTrue();

    $ordinario = ['f' => $piano] + $s;
    expect(b7sinRicalcola($this, $ordinario, [$s['giardino']->id]))->toBe('Sincronizzazione completata: inclusi 1 nuovi capitoli di spesa.')
        ->and(b7sinVoci($ordinario))->toContain((int) $s['giardino']->id)
        ->and(b7sinQuote($ordinario))->toBe(['Bice' => 75000, 'Ugo' => 75000]);
});

it('con le rate del piano straordinario già emesse la voce rimasta dentro si mette a rate lo stesso, con un piano «Dalle voci»', function () {
    $s = b7sinScenario($this);
    $s['f']->capitoli()->attach($s['giardino']->id, ['importo' => 30000, 'note' => 'Snapshot sincronizzazione orfani']);
    DB::table('piani_rate')->where('id', $s['f']->id)->update(['stato' => 'approvato']);
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['f']]), [
        'rate_ids' => DB::table('rate')->where('piano_rate_id', $s['f']->id)->pluck('id')->all(), 'data_emissione' => now()->toDateString(), 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
    expect(DB::table('rate')->where('piano_rate_id', $s['f']->id)->pluck('stato')->unique()->all())->toBe(['emessa']);

    $giardino = b53snSelettore($this, $s)->first(fn ($v) => str_contains((string) $v['nome'], 'Giardino'));
    expect([$giardino['disabled'], $giardino['note'], (float) $giardino['residuo']])->toBe([false, 'Disp: € 300,00', 300.0]);

    // Il piano nuovo la chiede una volta, e da lì risulta coperta; «Scale», della fattura, resta coperta dal piano straordinario.
    $piano = b52tPiano($this, $s, ['capitoli_ids' => [$s['giardino']->id], 'capitoli_config' => [['id' => $s['giardino']->id, 'importo' => '', 'note' => '']]], 'Giardino a rate');
    expect(b7sinQuote(['f' => $piano] + $s))->toBe(['Bice' => 15000, 'Ugo' => 15000])
        ->and(b53snCopertura($s, 'Giardino')['pianificato'])->toBe(30000)
        ->and(b53snCopertura($s, 'Scale')['pianificato'])->toBe(100000);
});

it('con il piano straordinario in bozza il piano dei conti non cambia gestione: le voci delle sue fatture si metterebbero a rate due volte', function () {
    $s = b7sinScenario($this);
    $libera = $s['g']->replicate();
    $libera->nome = 'Scala B';
    $libera->save();
    DB::table('esercizio_gestione')->insert(['esercizio_id' => $s['e']->id, 'gestione_id' => $libera->id, 'attiva' => true]);
    $sposta = function () use ($s, $libera): ?string {
        session()->forget(['errors', 'message']);
        $this->actingAs($this->user)->put(route('admin.gestionale.esercizi.piani-conti.update', [$s['c'], $s['e'], $s['pc']]), ['nome' => 'Piano', 'descrizione' => 'x', 'gestione_id' => $libera->id]);

        return session('errors')?->first('gestione_id');
    };

    expect($sposta())->toBe('La gestione non si cambia finché delle voci di questo piano dei conti sono nel piano rate «Facciata 2026»: elimina prima il piano rate dalla sua pagina, '
            .'poi cambia la gestione e rifallo su quella nuova.')
        ->and((int) $s['pc']->fresh()->gestione_id)->toBe((int) $s['g']->id);

    // Senza il piano rate si sposta.
    $s['f']->delete();
    expect($sposta())->toBeNull()->and((int) $s['pc']->fresh()->gestione_id)->toBe((int) $libera->id);
});

it('«Ricalcola» di un piano ordinario prende anche la voce rimasta in un piano straordinario, che la pagina gli offre', function () {
    $s = b7sinRimasta($this);
    $luce = b52tVoce($this, $s, 'Luce', 'spesa', '100,00', $s['tabella']);
    $piano = b52tPiano($this, $s, b7sinScelte($s['generali']), 'Ordinario 2026');
    $offerte = collect(b53snPaginaPiano($this, $s, $piano)['copertura']['orfani'])->pluck('id')->map(fn ($id) => (int) $id)->all();
    expect($offerte)->toContain((int) $s['giardino']->id, (int) $luce->id);

    // € 1.200,00 di «Spese generali», € 300,00 di «Giardino» e € 100,00 di «Luce», a metà. Prima «inclusi 1», e «Giardino» restava fuori senza una parola.
    $ordinario = ['f' => $piano] + $s;
    expect(b7sinRicalcola($this, $ordinario, [$s['giardino']->id, $luce->id]))->toBe('Sincronizzazione completata: inclusi 2 nuovi capitoli di spesa.')
        ->and(b7sinQuote($ordinario))->toBe(['Bice' => 80000, 'Ugo' => 80000])
        ->and(collect(b53snPaginaPiano($this, $s, $piano->fresh())['copertura']['orfani'])->pluck('id')->map(fn ($id) => (int) $id)->all())->not->toContain((int) $s['giardino']->id);
});

it('un piano creato senza scegliere le voci prende quella rimasta in un piano straordinario, che il selettore dice libera', function () {
    $s = b7sinRimasta($this);
    // «Scale» senza preventivo: resta solo della fattura.
    DB::table('conti')->where('id', $s['scale']->id)->update(['importo' => 0]);
    b52tPiano($this, $s, b7sinScelte($s['generali'], $s['antenna']), 'Ordinario 2026');
    expect(b53snSelettore($this, $s)->first(fn ($v) => str_contains((string) $v['nome'], 'Giardino'))['disabled'])->toBeFalse();

    // È la sola voce libera: prima la creazione si rifiutava dicendo che tutte le voci erano già in altri piani.
    $piano = b52tPiano($this, $s, [], 'Il resto 2026');
    expect(b7sinQuote(['f' => $piano] + $s))->toBe(['Bice' => 15000, 'Ugo' => 15000])
        ->and(b7sinVoci(['f' => $piano] + $s))->toContain((int) $s['giardino']->id);
});

it('nel piano dei conti la voce rimasta in un piano straordinario non risulta impegnata, e dopo lo è una volta sola', function () {
    $s = b7sinRimasta($this);
    $dettaglio = fn () => array_map(fn (array $d) => [$d[0], $d[2]], b53snDettaglio(b53snRiga($this, $s, 'Giardino')));
    expect($dettaglio())->toBe([])
        ->and(\App\Services\Gestionale\SpesaDaMettereARate::fuoriDaiPianiDellaVoce($s['giardino']->fresh(), (int) $s['g']->id, (int) $s['e']->id))->toBe(30000);

    b52tPiano($this, $s, b7sinScelte($s['giardino']), 'Giardino a rate');
    expect($dettaglio())->toBe([['Giardino a rate', 30000]])
        ->and(\App\Services\Gestionale\SpesaDaMettereARate::fuoriDaiPianiDellaVoce($s['giardino']->fresh(), (int) $s['g']->id, (int) $s['e']->id))->toBe(0);
});

it('con il piano rate di un esercizio terminato il rifiuto dice perché, e non una strada che non si può fare', function (string $stato) {
    $s = b7sinScenario($this);
    DB::table('piani_rate')->where('id', $s['f']->id)->update(['stato' => $stato]);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    $dopo = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $libera = $s['g']->replicate();
    $libera->nome = 'Scala B';
    $libera->save();
    foreach ([$s['g']->id, $libera->id] as $g) {
        DB::table('esercizio_gestione')->insert(['esercizio_id' => $dopo->id, 'gestione_id' => $g, 'attiva' => true]);
    }
    session()->forget(['errors', 'message']);
    $this->actingAs($this->user)->put(route('admin.gestionale.esercizi.piani-conti.update', [$s['c'], $dopo, $s['pc']]), ['nome' => 'Piano', 'descrizione' => 'x', 'gestione_id' => $libera->id]);

    expect(session('errors')?->first('gestione_id'))->toBe('La gestione non si cambia finché delle voci di questo piano dei conti sono nel piano rate «Facciata 2026», che è dell\'esercizio '
            .'«'.$s['e']->nome.'», terminato: si incassa e si emette, ma non si cambia. Il piano dei conti resta sulla sua gestione.')
        ->and((int) $s['pc']->fresh()->gestione_id)->toBe((int) $s['g']->id);
})->with(['bozza', 'approvato']);
