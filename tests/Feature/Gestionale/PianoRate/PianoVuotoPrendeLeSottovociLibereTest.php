<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il piano creato senza scegliere le voci prende le voci che nessun altro piano dell'esercizio chiede, con la stessa discesa del motore: sotto un capitolo
 * con una sottovoce già presa, le sottovoci libere. Prima il capitolo restava fuori intero, e la Caldaia non la chiedeva nessuno.
 *
 * Lo scenario: Ugo e Bice a 500 millesimi; «Spese generali» € 1.200,00; il capitolo «Manutenzione» con «Ascensore» € 600,00 e «Caldaia» € 400,00. Il piano
 * «Solo ascensore» chiede l'Ascensore; il piano «Vuoto» è creato senza voci. Le cifre a mano: Spese generali € 1.200,00 + Caldaia € 400,00 = € 1.600,00,
 * € 800,00 a testa. La voce che un altro piano chiede solo in parte resta fuori, com'era (la pagina del piano la mostra fra le voci scoperte).
 */

use App\Models\Gestionale\PianoRate;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta52TotaliScenari.php';

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

function t4mRigheDelPiano(PianoRate $p): array
{
    return DB::table('piano_rate_capitoli')->join('conti', 'conti.id', '=', 'piano_rate_capitoli.conto_id')->where('piano_rate_id', $p->id)
        ->orderBy('conti.nome')->pluck('piano_rate_capitoli.importo', 'conti.nome')->map(fn ($v) => $v === null ? null : (int) $v)->all();
}

function t4mCreaVuoto($test, array $s, string $nome, array $voci = [], bool $genera = false): ?PianoRate
{
    session()->forget(['message', 'errors']);
    $test->actingAs($test->user)->from('/piani-rate/nuovo')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'ordinario', 'gestione_id' => $s['g']->id, 'nome' => $nome, 'metodo_distribuzione' => 'prima_rata',
        'numero_rate' => 2, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'genera_subito' => $genera,
        'capitoli_ids' => [], 'capitoli_config' => $voci, 'competenze_capitoli' => [], 'accetta_destinatari' => true, 'nota_destinatari' => 'Piano di prova',
    ])->assertRedirect();

    return PianoRate::where('condominio_id', $s['c']->id)->where('nome', $nome)->first();
}

function t4mCapitolo($test): array
{
    $s = b52tScenario($test, entrata: '0,00');
    $s['entrata']->delete();
    $s['padre'] = b52tVoce($test, $s, 'Manutenzione', 'spesa', '0,00', $s['tabella'], null, ['isCapitolo' => true, 'tabella_millesimale_id' => null,
        'percentuale_proprietario' => null, 'percentuale_inquilino' => null, 'percentuale_usufruttuario' => null]);
    $s['asc'] = b52tVoce($test, $s, 'Ascensore', 'spesa', '600,00', $s['tabella'], $s['padre']->id, ['isSottoConto' => true]);
    $s['cal'] = b52tVoce($test, $s, 'Caldaia', 'spesa', '400,00', $s['tabella'], $s['padre']->id, ['isSottoConto' => true]);

    return $s;
}

it('il piano vuoto prende le Spese generali e la Caldaia, che l\'altro piano non chiede: € 800,00 a Ugo e a Bice', function () {
    $s = t4mCapitolo($this);
    t4mCreaVuoto($this, $s, 'Solo ascensore', [['id' => $s['asc']->id, 'importo' => '600,00']]);
    $vuoto = t4mCreaVuoto($this, $s, 'Vuoto', [], true);

    expect($vuoto)->not->toBeNull()
        ->and(array_keys(t4mRigheDelPiano($vuoto)))->toBe(['Caldaia', 'Spese generali']);
    $chiesto = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $vuoto->id)
        ->groupBy('rate_quote.anagrafica_id')->selectRaw('rate_quote.anagrafica_id as a, SUM(rate_quote.importo) as t')->pluck('t', 'a')->map(fn ($v) => (int) $v)->all();
    expect($chiesto)->toBe([(int) $s['persone']['ugo']->id => 80000, (int) $s['persone']['bice']->id => 80000]);

    // La pagina del piano non ha più la Caldaia fra le voci scoperte.
    $copertura = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s['c'], $s['e'], $vuoto]))->assertOk()
        ->viewData('page')['props']['copertura'];
    expect(json_encode($copertura))->not->toContain('Caldaia');
});

it('con tutte le voci già prese da un altro piano il piano vuoto si rifiuta come prima', function () {
    $s = t4mCapitolo($this);
    t4mCreaVuoto($this, $s, 'Tutto', [['id' => $s['spesa']->id, 'importo' => ''], ['id' => $s['asc']->id, 'importo' => ''], ['id' => $s['cal']->id, 'importo' => '']]);

    expect(t4mCreaVuoto($this, $s, 'Vuoto'))->toBeNull()
        ->and(session('message')['message'] ?? '')->toContain('tutte le voci di questa gestione sono già nel piano «Tutto»');
});

it('la voce che un altro piano chiede solo in parte resta fuori, com\'era', function () {
    $s = b52tScenario($this, entrata: '0,00');
    $s['entrata']->delete();
    b52tVoce($this, $s, 'Pulizie', 'spesa', '300,00', $s['tabella']);
    t4mCreaVuoto($this, $s, 'Parte delle spese', [['id' => $s['spesa']->id, 'importo' => '500,00']]);
    $vuoto = t4mCreaVuoto($this, $s, 'Vuoto');

    expect(array_keys(t4mRigheDelPiano($vuoto)))->toBe(['Pulizie']);
});
