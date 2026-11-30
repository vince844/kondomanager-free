<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 422 — le righe sotto «Totale addebiti» e «Totale versato» dell'estratto conto non promettono ciò che non c'è. Le cifre non cambiano: un
 * pagamento con il credito (compensazione) sta da tutte e due le parti, un rimborso del credito sta fra gli addebiti, e le righe sotto le cifre lo
 * dicono, nella pagina e nel PDF. Le scritture stornate e le loro rettifiche restano fuori, come dai totali (decisione 75.5).
 *
 * Gli scenari passano dalle rotte delle loro pagine (`Beta59EstrattoScenari.php`).
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/Beta59EstrattoScenari.php';

uses(RefreshDatabase::class);

/** Le righe sotto i due totali e le tre cifre che le alimentano, come le riceve la pagina. */
function ec422Pagina(array $s, array $esercizi = []): array
{
    $r = $s['t']->actingAs($s['admin'])->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['mario']]
        + ($esercizi === [] ? [] : ['esercizi' => implode(',', $esercizi)])));
    $r->assertOk();
    $st = $r->viewData('page')['props']['stats'];
    $spazi = fn (?string $f) => $f === null ? null : preg_replace('/\s+/u', ' ', $f);

    return ['addebiti' => $st['totale_addebiti'], 'versato' => $st['totale_versamenti'], 'riga_addebiti' => $spazi($st['addebiti_frase'] ?? null),
        'riga_versato' => $spazi($st['versato_frase'] ?? null), 'compensazioni' => $st['compensazioni_cents'] ?? null,
        'compensazioni_addebiti' => $st['compensazioni_addebiti_cents'] ?? null, 'rimborsi' => $st['rimborsi_cents'] ?? null];
}

/** La rata 1 e la 2 emesse, € 300,00 incassati sulla 1 e il resto pagato con € 600,00 di credito riportato: l'esempio della Coda. */
function ec422Compensazione($test): array
{
    $s = b59eScenario($test, -60000, 'rata_zero');
    $test->travelTo('2026-01-05 10:00:00');
    b59eEmetti($s, [1], '2026-01-05');
    $test->travelTo('2026-03-10 09:00:00');
    b59eIncassa($s, 1, '2026-03-10', '300.00');
    $test->travelTo('2026-03-10 10:00:00');
    b59eEmetti($s, [2], '2026-03-10');
    $test->travelTo('2026-03-10 11:00:00');
    b59eCompensa($s, '2026-03-10', [1 => '200.00', 2 => '400.00', 0 => '-600.00']);
    $test->travelTo('2026-10-30 09:00:00');

    return $s;
}

it('con una compensazione le righe sotto i totali dicono quanta parte è credito usato, nella pagina e nel PDF', function () {
    $s = ec422Compensazione($this);

    expect(ec422Pagina($s))->toBe(['addebiti' => '€ 1.600,00', 'versato' => '€ 900,00',
        'riga_addebiti' => 'Rate emesse e addebiti, con € 600,00 di compensazioni', 'riga_versato' => 'Incassi e compensazioni (€ 600,00)',
        'compensazioni' => 60000, 'compensazioni_addebiti' => 60000, 'rimborsi' => 0]);

    $pdf = b59ePdf($s);
    expect($pdf['testo'])->toContain('Rate emesse e addebiti, con € 600,00 di compensazioni')->toContain('Incassi e compensazioni (€ 600,00)')
        ->not->toContain('Incassi registrati');
});

it('una compensazione stornata resta fuori dalle righe, come dai totali', function () {
    $s = ec422Compensazione($this);
    $incasso = (int) \Illuminate\Support\Facades\DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_credito')->value('scrittura_padre_id');
    $this->actingAs($s['admin'])->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $incasso]), stornoVersamentoTornato())->assertSessionHasNoErrors();

    expect(ec422Pagina($s))->toMatchArray(['riga_addebiti' => 'Rate emesse e addebiti', 'riga_versato' => 'Incassi registrati', 'compensazioni' => 0,
        'compensazioni_addebiti' => 0, 'rimborsi' => 0, 'versato' => '€ 300,00']);
});

it('il rimborso del credito sta fra gli addebiti, e la riga lo dice; il versato resta di soli incassi', function () {
    $s = b59eScenario($this, saldo: -60000, metodo: 'prima_rata');
    $this->actingAs($s['admin'])->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$s['c'], $s['mario']]), [
        'rata_quote_id' => b59eQuota($s, 1), 'cassa_id' => $s['cassa']->id, 'data_rimborso' => '2026-01-20', 'importo' => '100,00', 'nota' => 'Bonifico del 20 gennaio',
    ])->assertSessionHasNoErrors();
    b59eEmetti($s, [2], '2026-02-05');
    b59eIncassa($s, 2, '2026-02-10', '500.00');

    expect(ec422Pagina($s))->toMatchArray(['addebiti' => '€ 600,00', 'versato' => '€ 500,00', 'riga_addebiti' => 'Rate emesse e addebiti, con € 100,00 di rimborsi',
        'riga_versato' => 'Incassi registrati', 'compensazioni' => 0, 'rimborsi' => 10000]);
    expect(b59ePdf($s)['testo'])->toContain('Rate emesse e addebiti, con € 100,00 di rimborsi')->toContain('Incassi registrati');
});

it('senza compensazioni né rimborsi le righe sono quelle di sempre', function () {
    $s = b59eScenario($this);
    b59eEmetti($s, [1], '2026-01-05');
    b59eIncassa($s, 1, '2026-01-10', '500.00');

    expect(ec422Pagina($s))->toMatchArray(['riga_addebiti' => 'Rate emesse e addebiti', 'riga_versato' => 'Incassi registrati', 'compensazioni' => 0, 'rimborsi' => 0]);
    expect(b59ePdf($s)['testo'])->toContain('Rate emesse e addebiti')->toContain('Incassi registrati')->not->toContain('compensazioni');
});

it('con più esercizi le righe contano solo le righe degli esercizi mostrati', function () {
    $s = ec422Compensazione($this);
    $dopo = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);

    // Il solo 2027, senza movimenti: la compensazione del 2026 sta nel saldo iniziale, non in queste righe.
    expect(ec422Pagina($s, [$dopo->id]))->toMatchArray(['addebiti' => '€ 0,00', 'riga_addebiti' => 'Rate emesse e addebiti', 'riga_versato' => 'Incassi registrati',
        'compensazioni' => 0, 'compensazioni_addebiti' => 0]);
    expect(ec422Pagina($s, [$dopo->id, $s['e']->id]))->toMatchArray(['addebiti' => '€ 1.600,00', 'compensazioni' => 60000, 'compensazioni_addebiti' => 60000,
        'riga_versato' => 'Incassi e compensazioni (€ 600,00)']);
});

/** Una rettifica a favore di Mario sui crediti verso condomini: un avere che non viene da un incasso. */
function ec422Rettifica(array $s, int $cent): void
{
    $scrittura = \App\Models\Gestionale\ScritturaContabile::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'gestione_id' => $s['g']->id,
        'data_registrazione' => '2026-10-30', 'data_competenza' => '2026-10-20', 'causale' => 'Rettifica della posizione', 'tipo_movimento' => 'rettifica',
        'stato' => 'registrata']);
    $conto = fn (string $ruolo) => \App\Models\Gestionale\ContoContabile::where('condominio_id', $s['c']->id)->where('ruolo', $ruolo)->value('id');
    $scrittura->righe()->create(['conto_contabile_id' => $conto('crediti_condomini'), 'anagrafica_id' => $s['mario']->id, 'immobile_id' => $s['unita']->id,
        'tipo_riga' => 'avere', 'importo' => $cent]);
    $scrittura->righe()->create(['conto_contabile_id' => $conto('gestione_rate'), 'tipo_riga' => 'dare', 'importo' => $cent]);
}

it('un avere che non viene da un incasso non si chiama incasso: «Incassi e altre registrazioni», in pagina e nel PDF', function () {
    $s = b59eScenario($this);
    b59eEmetti($s, [1], '2026-01-05');
    b59eIncassa($s, 1, '2026-01-10', '300.00');
    ec422Rettifica($s, 10000);

    expect(ec422Pagina($s))->toMatchArray(['versato' => '€ 400,00', 'riga_versato' => 'Incassi e altre registrazioni', 'compensazioni' => 0]);
    expect(b59ePdf($s)['testo'])->toContain('Incassi e altre registrazioni')->not->toContain('Incassi registrati');
});

it('con una compensazione e un avere che non viene da un incasso la riga li dice tutti e tre', function () {
    $s = ec422Compensazione($this);
    ec422Rettifica($s, 10000);

    expect(ec422Pagina($s))->toMatchArray(['versato' => '€ 1.000,00', 'riga_versato' => 'Incassi, compensazioni (€ 600,00) e altre registrazioni',
        'compensazioni' => 60000]);
});
