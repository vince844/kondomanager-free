<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Gestionale\Esercizi\RiprendiDalleSpese;

require_once __DIR__.'/Beta3_113NuovoAnnoScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/**
 * Coda 962 (decisione 1352): «Riprendi dalle spese del 2025». Il caso è `naCaso`: preventivo 2026 € 4.330,00, spese 2025 € 4.280,00 per voce
 * (Ascensorino 620, Cancello 450, Assicurazione 900, Luce 1.150, Pulizie 1.310), un piano di 12 rate con le prime tre emesse che chiede ogni voce con la sua cifra.
 * A mano, con +2%: Ascensorino 632,40, Cancello 459,00, Assicurazione 918,00, Luce 1.173,00 (sotto i 1.200,00 del piano), Pulizie 1.336,20.
 */
it('la finestra: spese dell\'anno prima, minimo e lucchetto per ogni voce, le tecniche e le entrate fuori', function () {
    $c = naCaso($this);
    $f = RiprendiDalleSpese::pagina($c['s']->c, $c['e26'], $c['pc']);

    expect($f['anno'])->toBe('2026')->and($f['anno_prima'])->toBe('2025')
        ->and(array_column($f['voci'], 'nome'))->toEqualCanonicalizing(['Ascensorino', 'Cancello', 'Assicurazione', 'Luce', 'Pulizie'])
        ->and(naRiga($f, 'Luce')['spese_prima'])->toBe(115000)
        ->and(naRiga($f, 'Luce')['preventivo_prima'])->toBe(120000)
        ->and(naRiga($f, 'Luce')['minimo'])->toBe(120000)
        ->and(naRiga($f, 'Luce')['lucchetto'])->toBeTrue()
        ->and($f['totale_attuale'])->toBe(433000);
});

it('+2%: la cifra di ogni voce è spese × 1,02 arrotondata al centesimo; la voce senza spese resta com\'è', function () {
    expect(RiprendiDalleSpese::proposta(62000, 200))->toBe(63240)
        ->and(RiprendiDalleSpese::proposta(131000, 200))->toBe(133620)
        ->and(RiprendiDalleSpese::proposta(115000, 200))->toBe(117300)
        // Mezzo centesimo in su: 1,01 × 0,50 = 0,505 → € 0,51.
        ->and(RiprendiDalleSpese::proposta(50, 100))->toBe(51);

    $c = naCaso($this, ['spese' => ['Pulizie' => 131000]]);
    $f = RiprendiDalleSpese::pagina($c['s']->c, $c['e26'], $c['pc']);

    // Le voci senza spese dell'anno prima restano com'erano: la proposta è la cifra di oggi.
    expect(naRiga($f, 'Luce')['spese_prima'])->toBe(0)->and(naRiga($f, 'Luce')['proposta'])->toBe(120000)
        ->and(naRiga($f, 'Pulizie')['proposta'])->toBe(131000);
});

it('il salvataggio sale dove deve, un gesto solo nel registro con il prima e il dopo e la nota; il piano e le sue quote non cambiano', function () {
    $c = naCaso($this);
    $s = $c['s'];
    $quote = DB::table('rate_quote')->orderBy('id')->pluck('importo', 'id')->all();
    $righe = DB::table('piano_rate_capitoli')->orderBy('id')->pluck('importo', 'id')->all();

    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.piani-conti.riprendi-dalle-spese', [$s->c, $c['e26'], $c['pc']]), [
        'importi' => [$c['voci']['Pulizie']->id => 133620, $c['voci']['Assicurazione']->id => 91800, $c['voci']['Ascensorino']->id => 63240, $c['voci']['Cancello']->id => 45900, $c['voci']['Luce']->id => 120000],
        'nota' => 'Aumento ISTAT',
    ])->assertSessionHasNoErrors();

    expect((int) $c['voci']['Pulizie']->fresh()->importo)->toBe(133620)
        ->and((int) $c['voci']['Luce']->fresh()->importo)->toBe(120000)
        ->and(DB::table('rate_quote')->orderBy('id')->pluck('importo', 'id')->all())->toBe($quote)
        ->and(DB::table('piano_rate_capitoli')->orderBy('id')->pluck('importo', 'id')->all())->toBe($righe);
    $registro = DB::table('registro_modifiche')->whereIn('azione', ['modificata'])->get();
    expect($registro)->toHaveCount(1)
        ->and($registro[0]->riepilogo)->toContain('€ 4.330,00')->toContain('€ 4.545,60')
        ->and($registro[0]->perche)->toBe('Aumento ISTAT')
        ->and(collect(json_decode($registro[0]->campi, true))->pluck('dopo', 'etichetta')->all())->toHaveKey('Pulizie');
});

it('il server rifiuta una cifra sotto quanto chiedono le rate, e non scrive nulla', function () {
    $c = naCaso($this);
    $s = $c['s'];

    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.piani-conti.riprendi-dalle-spese', [$s->c, $c['e26'], $c['pc']]), [
        'importi' => [$c['voci']['Pulizie']->id => 133620, $c['voci']['Luce']->id => 117300],
    ])->assertSessionHasErrors(['importi.' . $c['voci']['Luce']->id]);

    expect((int) $c['voci']['Pulizie']->fresh()->importo)->toBe(123000)->and((int) $c['voci']['Luce']->fresh()->importo)->toBe(120000);
});
