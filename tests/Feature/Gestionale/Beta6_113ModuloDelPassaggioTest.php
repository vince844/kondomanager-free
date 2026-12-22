<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1248 — il modulo «Registra passaggio», quello che il server dice:
 * - con una pertinenza spuntata le rate emesse, le frasi del conguaglio e le voci dicono di quale unità sono;
 * - le due parti di una voce divisa fra «Proprietario» e «Inquilino», senza inquilino tutte e due di chi vende, non hanno lo stesso nome;
 * - un atto con una data che deve ancora arrivare, e una copia autentica ricevuta prima dell'atto, si dicono in «Da sapere» e non fermano;
 * - «I proprietari restano…» non chiama proprietario chi ha la nuda proprietà;
 * - la persona nuova creata dal modulo: la forma del codice fiscale, e i messaggi senza i nomi dei campi.
 *
 * Che cosa NON copre: la pagina (`PassaggioNewMessaggi.test.ts`, `AnteprimaPassaggioUnita.test.ts`).
 */

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo('2026-12-22 10:00:00'));

/** Marco con l'Interno 1 e, se serve, il Box B: € 1.200,00 di pulizie divise a metà fra «Proprietario» e «Inquilino», senza inquilini; tutto emesso. */
function b6mp_condominio($test, bool $conIlBox = true): Beta51Scenario
{
    $s = Beta51Scenario::nuovo($test);
    if ($conIlBox) {
        $s->pertinenza('B', '1');
    }
    $s->tabella('Proprietà', $conIlBox ? ['1' => 600, 'B' => 100, '2' => 300] : ['1' => 700, '2' => 300]);
    foreach ($conIlBox ? ['1', 'B'] : ['1'] as $u) {
        $s->titolare($u, 'marco');
    }

    $s->titolare('2', 'altro')->gestione('Ordinaria 2026')->voce('Ordinaria 2026', 'Pulizie', 120000, ['Proprietà' => 100], ['proprietario' => 50, 'inquilino' => 50])
        ->pianoOrdinario('Rate 2026', 'Ordinaria 2026', 2)->genera('Rate 2026');
    $s->emetti('Rate 2026', '2026-12-31')->assertSessionHasNoErrors();

    return $s;
}

function b6mp_anteprima($test, Beta51Scenario $s, string $tipo, ?string $esce, ?string $entra, string $il, array $opzioni = [], array $piu = [])
{
    $s->persona($entra ?? 'sofia');

    return $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['1']]), $piu + $s->modulo($tipo, '1', $esce, $entra, $il, $opzioni));
}

it('con il box spuntato le rate emesse dicono di quale unità sono, e le frasi del conguaglio anche', function () {
    $s = b6mp_condominio($this);
    $rate = b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', '2026-07-01', ['pertinenze' => ['B']])->assertOk()->json('rate');

    expect(collect($rate['emesse'])->map(fn ($r) => $r['rata'] . ' ' . $r['unita'])->sort()->values()->all())->toBe(['1 Box B', '1 Interno 1', '2 Box B', '2 Interno 1']);
    $sulla = collect($rate['conguaglio']['frasi'])->filter(fn ($f) => str_starts_with($f, 'Sulla gestione Ordinaria 2026'));
    expect($sulla)->toHaveCount(2)
        ->and($sulla->filter(fn ($f) => str_starts_with($f, 'Sulla gestione Ordinaria 2026, unità «Interno 1»')))->toHaveCount(1)
        ->and($sulla->filter(fn ($f) => str_starts_with($f, 'Sulla gestione Ordinaria 2026, unità «Box B»')))->toHaveCount(1);
});

it('se le rate emesse sono tutte del box, la riga e la frase lo dicono: il modulo è quello dell\'Interno 1', function () {
    $s = Beta51Scenario::nuovo($this)->pertinenza('B', '1');
    $s->tabella('Proprietà', ['1' => 0, 'B' => 100, '2' => 300]);
    foreach (['1', 'B'] as $u) {
        $s->titolare($u, 'marco');
    }
    $s->titolare('2', 'altro')->gestione('Ordinaria 2026')->voce('Ordinaria 2026', 'Pulizie', 120000, ['Proprietà' => 100], ['proprietario' => 100])
        ->pianoOrdinario('Rate 2026', 'Ordinaria 2026', 2)->genera('Rate 2026');
    $s->emetti('Rate 2026', '2026-12-31')->assertSessionHasNoErrors();
    $rate = b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', '2026-07-01', ['pertinenze' => ['B']])->assertOk()->json('rate');

    expect(collect($rate['emesse'])->pluck('unita')->unique()->values()->all())->toBe(['Box B'])
        ->and(implode(' ', $rate['conguaglio']['frasi']))->toContain('Sulla gestione Ordinaria 2026, unità «Box B»');
});

it('controprova: con una sola unità né le rate né le frasi la nominano', function () {
    $s = b6mp_condominio($this, false);
    $rate = b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', '2026-07-01')->assertOk()->json('rate');

    expect(collect($rate['emesse'])->pluck('unita')->unique()->all())->toBe([null])
        ->and(implode(' ', $rate['conguaglio']['frasi']))->toContain('Sulla gestione Ordinaria 2026:')->not->toContain('unità «');
});

it('le due metà di una voce divisa fra «Proprietario» e «Inquilino», senza inquilino, hanno due nomi', function () {
    $s = b6mp_condominio($this, false);
    $frasi = implode("\n", b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', '2026-07-01')->assertOk()->json('rate.conguaglio.frasi'));

    expect($frasi)->toContain('Pulizie (parte sul «Proprietario»)')->toContain('Pulizie (parte sull\'«Inquilino»)')->not->toContain('Pulizie (per la piena proprietà)');
});

it('un atto con una data che deve ancora arrivare si registra, e «Da sapere» lo dice', function () {
    $s = b6mp_condominio($this, false);
    $avvisi = b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', '2026-12-30')->assertOk()->json('cancello.avvisi');
    expect($avvisi)->toContain('La data dell\'atto, 30 dicembre 2026, deve ancora arrivare: fino al giorno prima restano i titolari di oggi.');

    // Oggi non è nel futuro, e l'inizio di una locazione si registra di solito prima che cominci.
    foreach ([['vendita', 'marco', '2026-12-22'], ['inizio_locazione', null, '2026-12-30']] as [$tipo, $esce, $il]) {
        expect(implode(' ', b6mp_anteprima($this, $s, $tipo, $esce, 'sofia', $il)->assertOk()->json('cancello.avvisi')))->not->toContain('deve ancora arrivare');
    }
});

it('chi vende con un atto futuro ha l\'unità fino al giorno prima: il pannello lo dice alla casella «Togli … dal condominio»; con un atto di oggi o passato no', function () {
    $s = b6mp_condominio($this, conIlBox: false);
    $esce = fn (string $il) => b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', $il)->assertOk()->json('esce_dal_condominio.0');

    expect($esce('2026-12-30'))->toBe(['id' => $s->persona('marco')->id, 'nome' => 'Marco', 'resta' => [], 'fino_al' => 'al 29 dicembre 2026'])
        ->and($esce('2026-12-23')['fino_al'])->toBe('al 22 dicembre 2026')
        ->and($esce('2027-01-09')['fino_al'])->toBe('all\'8 gennaio 2027')
        ->and($esce('2026-12-22'))->not->toHaveKey('fino_al')
        ->and($esce('2026-07-01'))->not->toHaveKey('fino_al');
});

it('la frase in alto del pannello ha l\'articolo giusto davanti all\'8 e all\'11', function () {
    $s = b6mp_condominio($this, false);
    $frase = fn (string $il) => b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', $il)->assertOk()->json('riferimento.frase');

    expect($frase('2026-07-09'))->toBe('Marco risulterà titolare fino all\'8 luglio 2026 compreso. Sofia dal 9 luglio 2026.')
        ->and($frase('2026-07-08'))->toBe('Marco risulterà titolare fino al 7 luglio 2026 compreso. Sofia dall\'8 luglio 2026.')
        ->and($frase('2026-07-01'))->toBe('Marco risulterà titolare fino al 30 giugno 2026 compreso. Sofia dal 1 luglio 2026.');
});

it('una copia autentica ricevuta prima dell\'atto si dice in «Da sapere»; lo stesso giorno o dopo no', function () {
    $s = b6mp_condominio($this, false);
    $avvisi = fn (string $copia) => implode(' ', b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', '2026-06-30', [], ['copia_autentica' => true, 'copia_autentica_il' => $copia])->assertOk()->json('cancello.avvisi'));

    expect($avvisi('2026-06-01'))->toContain('La copia autentica risulta ricevuta il 1 giugno 2026, prima dell\'atto del 30 giugno 2026: se è un errore, correggi una delle due date.')
        ->and($avvisi('2026-06-30'))->not->toContain('La copia autentica risulta')
        ->and($avvisi('2026-07-15'))->not->toContain('La copia autentica risulta');
});

it('l\'atto datato in un anno approvato si confronta con la sua data, non con il giorno in cui vale nei conti', function () {
    $s = b6mp_condominio($this, false);
    \App\Models\Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'approvato']);
    $r = b6mp_anteprima($this, $s, 'vendita', 'marco', 'sofia', '2025-10-01', [], ['copia_autentica' => true, 'copia_autentica_il' => '2025-10-20'])->assertOk();

    expect($r->json('riferimento.data_atto'))->toBe('2025-10-01')->and(implode(' ', $r->json('cancello.avvisi')))->not->toContain('La copia autentica risulta');
});

it('all\'inizio di una locazione chi ha la nuda proprietà non è chiamato proprietario, e l\'usufruttuario si legge', function () {
    $s = b6mp_condominio($this, false);
    \Illuminate\Support\Facades\DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['1']->id)->update(['quota' => 50]);
    $s->titolare('1', 'elsa', 'nuda_proprietario', 50)->titolare('1', 'ugo', 'usufruttuario', 50);

    expect(b6mp_anteprima($this, $s, 'inizio_locazione', null, 'sofia', '2026-12-01')->assertOk()->json('riferimento.frase'))
        ->toStartWith('I titolari restano Marco (piena proprietà), Elsa (nuda proprietà) e Ugo (usufrutto).');

    \Illuminate\Support\Facades\DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['1']->id)->where('tipologia', 'proprietario')->delete();
    expect(b6mp_anteprima($this, $s, 'inizio_locazione', null, 'sofia', '2026-12-01')->assertOk()->json('riferimento.frase'))
        ->toStartWith('I titolari restano Elsa (nuda proprietà) e Ugo (usufrutto).');
});

it('la persona nuova: un codice fiscale che non ha la forma giusta si rifiuta, quello giusto entra in maiuscolo', function () {
    $s = b6mp_condominio($this, false);
    $crea = fn (array $dati) => $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anagrafica', [$s->c, $s->unita['1']]), $dati + ['nome' => 'Sofia Marini', 'indirizzo' => 'Via Roma 1']);

    foreach (['ABC123', '1234567890', 'MRNSFO80A41H501'] as $storto) {
        $crea(['codice_fiscale' => $storto])->assertStatus(422)
            ->assertJsonPath('errors.codice_fiscale.0', 'Il codice fiscale ha 16 lettere e cifre, o 11 cifre se è di una società. Se non ce l\'hai, lascialo vuoto.');
    }
    $crea(['codice_fiscale' => ' mrnsfo80a41h501x '])->assertSuccessful();
    expect(\App\Models\Anagrafica::where('nome', 'Sofia Marini')->sole()->codice_fiscale)->toBe('MRNSFO80A41H501X');

    $crea(['codice_fiscale' => 'mrnsfo80a41h501x'])->assertStatus(422)->assertJsonPath('errors.codice_fiscale.0', 'Esiste già un\'anagrafica registrata con questo codice fiscale');
    $crea(['nome' => 'Studio Verdi', 'codice_fiscale' => '01234567890'])->assertSuccessful();
    $crea(['nome' => 'Senza codice', 'codice_fiscale' => null])->assertSuccessful();
});

it('i messaggi della persona nuova dicono «nome e cognome» e «indirizzo», senza il nome della tabella', function () {
    $s = b6mp_condominio($this, false);
    $errori = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anagrafica', [$s->c, $s->unita['1']]), ['nome' => '', 'indirizzo' => ''])->assertStatus(422)->json('errors');

    expect($errori['nome'][0])->toBe('Scrivi il nome e il cognome, o la ragione sociale.')->and($errori['indirizzo'][0])->toBe('Scrivi l\'indirizzo: serve per le convocazioni e le lettere.');
});

it('un allegato troppo grande per il server: la frase regge l\'articolo del campo', function () {
    app()->setLocale('it');
    expect(__('validation.uploaded', ['attribute' => 'l\'allegato']))->not->toContain('di l\'allegato')->toStartWith('Caricamento non riuscito per l\'allegato: il file supera');
});
