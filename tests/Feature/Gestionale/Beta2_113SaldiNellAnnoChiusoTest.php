<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B1: i saldi con l'esercizio terminato, approvato o bloccato.
 *
 * - S02 (decisione 1105): il saldo di Rossi da € 320,00 a € 230,00. Nel terminato si corregge finché nessun piano l'ha preso; preso da un piano, dal
 *   piano; in approvato e bloccato non cambia (modifica ed eliminazione).
 * - S04 (colonna b; scettico della tappa 1, B9; laboratorio, K87): la vendita del 01/11/2026 registrata il 10/02/2027 con il 2026 terminato scrive la coppia
 *   nell'in corso, con il 2026 come origine dichiarata (le due colonne insieme, come l'importatore).
 * - I punti senza evento dei saldi: «Dichiara l'origine» e la pendenza del fornitore, rifiutati nel bloccato con la frase.
 * - G26: la rettifica dei fondi va nell'esercizio della data di oggi.
 */

use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Saldo;
use App\Enums\TipoMovimentoContabile;
use App\Services\Gestionale\RiallineaFondiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Rossi sull'Interno 4 con Pulizie € 1.200,00 e il suo saldo di € 320,00 nel 2026; il 2026 nello stato dato e il 2027 in corso (con `aperto` solo il 2026). */
function b2scScenario($test, string $stato2026, bool $conIlPiano = false): array
{
    $test->travelTo('2026-12-30 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $saldo = $s->saldo('rossi', '4', 'Ordinaria', 32000);
    if ($conIlPiano) {
        $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', 4, '2026-01-05', capitoli: true)->genera('Preventivo 2026');
    }
    $e2027 = $stato2026 === 'aperto' ? null : apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);
    $test->travelTo('2027-02-10 10:00:00');

    return [$s, $e2027, $saldo];
}

function b2scCorreggi($test, Beta51Scenario $s, Saldo $saldo, int $cents)
{
    return $test->actingAs($s->admin)->from('/saldi')->put(route('admin.gestionale.saldi.update', [$s->c, $saldo]),
        ['saldo_iniziale' => $cents, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id]);
}

it('S02 — nel 2026 terminato il saldo di Rossi che nessun piano ha preso si corregge da € 320,00 a € 230,00; nell\'in corso come prima', function (string $stato) {
    [$s, , $saldo] = b2scScenario($this, $stato);

    b2scCorreggi($this, $s, $saldo, 23000)->assertSessionHasNoErrors();
    expect((int) $saldo->fresh()->saldo_iniziale)->toBe(23000);
})->with(['aperto', 'terminato']);

it('S02 — nel 2026 terminato il saldo preso dal piano «Preventivo 2026» si corregge dal piano', function () {
    [$s, , $saldo] = b2scScenario($this, 'terminato', conIlPiano: true);
    expect($saldo->fresh()->piano_rate_id)->not->toBeNull();

    b2scCorreggi($this, $s, $saldo, 23000)->assertSessionHasErrors(['saldo' => 'Il saldo è dell\'esercizio «Esercizio 2026», terminato, e il piano rate '
        . '«Preventivo 2026» l\'ha già preso: si corregge dal piano, non da qui.']);
    expect((int) $saldo->fresh()->saldo_iniziale)->toBe(32000);
});

it('S02 — nel 2026 bloccato o approvato il saldo non si corregge e non si elimina', function (string $stato) {
    [$s, , $saldo] = b2scScenario($this, $stato);
    $frase = fn (string $verbo) => 'Il saldo è nell\'esercizio «Esercizio 2026», ' . $stato . ', che non cambia più: non si ' . $verbo
        . '. Una differenza si registra in «Saldi iniziali», nell\'esercizio in corso.';

    b2scCorreggi($this, $s, $saldo, 23000)->assertSessionHasErrors(['saldo' => $frase('modifica')]);
    $this->actingAs($s->admin)->from('/saldi')->delete(route('admin.gestionale.saldi.destroy', [$s->c, $saldo]))->assertSessionHasErrors(['saldo' => $frase('elimina')]);
    expect((int) $saldo->fresh()->saldo_iniziale)->toBe(32000);
})->with(['bloccato', 'approvato']);

it('S04 — la vendita del 01/11/2026 registrata con il 2026 terminato scrive la coppia nel 2027 con l\'origine 2026; con il 2026 in corso resta nel 2026', function (string $stato) {
    $this->travelTo('2026-12-30 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100])->pianoOrdinario('Preventivo 2026', 'Ordinaria', 4, '2026-01-05', capitoli: true)->genera('Preventivo 2026');
    $s->emetti('Preventivo 2026', '2026-12-30');
    $e2027 = $stato === 'aperto' ? null : apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato);
    $this->travelTo($stato === 'aperto' ? '2026-12-30 11:00:00' : '2027-02-10 10:00:00');

    $passaggio = $s->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-11-01');

    $coppia = DB::table('saldi')->where('subentro_id', $passaggio->id)->orderBy('saldo_iniziale')
        ->get(['anagrafica_id', 'saldo_iniziale', 'esercizio_id', 'esercizio_origine_id', 'origine_dichiarata'])->map(fn ($r) => (array) $r)->all();
    expect($coppia)->toHaveCount(2)
        ->and(array_column($coppia, 'anagrafica_id'))->toBe([(int) $s->persona('rossi')->id, (int) $s->persona('bianchi')->id])
        ->and((int) $coppia[0]['saldo_iniziale'] + (int) $coppia[1]['saldo_iniziale'])->toBe(0);
    foreach ($coppia as $riga) {
        expect([(int) $riga['esercizio_id'], $riga['esercizio_origine_id'] === null ? null : (int) $riga['esercizio_origine_id'], $riga['origine_dichiarata']])
            ->toBe($stato === 'aperto' ? [(int) $s->e->id, null, null] : [(int) $e2027->id, (int) $s->e->id, 'esercizio']);
    }
})->with(['aperto', 'terminato']);

it('«Dichiara l\'origine» sui saldi del 2026 bloccato si rifiuta con la frase; nel terminato si dichiara', function (string $stato) {
    [$s, , $saldo] = b2scScenario($this, $stato);

    $r = $this->actingAs($s->admin)->from('/saldi')->post(route('admin.gestionale.saldi.origine', [$s->c]), ['saldi' => [$saldo->id], 'origine' => 'prima_del_primo']);

    if ($stato === 'bloccato') {
        $r->assertSessionHasErrors(['saldi' => 'L\'origine non si dichiara sui saldi dell\'esercizio «Esercizio 2026», bloccato, che non cambia più: togli quei saldi dalla scelta.']);
        expect($saldo->fresh()->origine_dichiarata)->toBeNull();
    } else {
        $r->assertSessionHasNoErrors();
        expect($saldo->fresh()->origine_dichiarata)->toBe('prima_del_primo');
    }
})->with(['terminato', 'bloccato']);

it('la pendenza di un fornitore nel 2026 bloccato non si elimina; nel terminato sì', function (string $stato) {
    [$s] = b2scScenario($this, $stato);
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Modifica anagrafiche', 'guard_name' => 'web']);
    $s->admin->givePermissionTo('Modifica anagrafiche');
    $fornitore = \App\Models\Fornitore::find(DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Pulizie Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]));
    $pendenza = Saldo::find(DB::table('saldi')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'fornitore_id' => $fornitore->id, 'saldo_iniziale' => -45000,
        'is_applicato' => true, 'created_at' => now(), 'updated_at' => now()]));

    $this->actingAs($s->admin)->from('/fornitore')->delete(route('admin.fornitori.situazione-debitoria.destroy', [$fornitore, $pendenza]));

    if ($stato === 'bloccato') {
        expect(session('message'))->toBe(['type' => 'error', 'message' => 'La pendenza è nell\'esercizio «Esercizio 2026», bloccato, che non cambia più: non si elimina.'])
            ->and(Saldo::whereKey($pendenza->id)->exists())->toBeTrue();
    } else {
        expect(session('message')['type'] ?? null)->toBe('success')->and(Saldo::whereKey($pendenza->id)->exists())->toBeFalse();
    }
})->with(['terminato', 'bloccato']);

it('G26 — la rettifica dei fondi del 10/02/2027 va nel 2027 in corso; chiesta nel 2026 terminato si rifiuta con la frase', function () {
    [$s, $e2027] = b2scScenario($this, 'terminato');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $conto = ContoContabile::create(['condominio_id' => $s->c->id, 'codice' => '1010.B2SC', 'nome' => 'Fondo di riserva', 'tipo' => 'attivo', 'categoria' => 'liquidita', 'ruolo' => 'fondo_riserva']);
    Cassa::create(['condominio_id' => $s->c->id, 'nome' => 'Fondo di riserva', 'tipo' => 'fondo', 'conto_contabile_id' => $conto->id, 'saldo_iniziale' => 100000, 'attiva' => true,
        'sottotipo_fondo' => 'generico']);
    $sopravvenienze = (int) ContoContabile::where('condominio_id', $s->c->id)->where('ruolo', 'sopravvenienze_passive')->value('id');
    $storica = ScritturaContabile::create(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id,
        'data_registrazione' => '2026-06-10', 'data_competenza' => '2026-06-10', 'causale' => 'Prova del fondo', 'tipo_movimento' => TipoMovimentoContabile::FATTURA_ACQUISTO,
        'stato' => 'registrata']);
    $storica->righe()->create(['conto_contabile_id' => $conto->id, 'tipo_riga' => 'dare', 'importo' => 30000, 'note' => 'prova']);
    $storica->righe()->create(['conto_contabile_id' => $sopravvenienze, 'tipo_riga' => 'avere', 'importo' => 30000, 'note' => 'prova']);
    $prima = ScritturaContabile::count();

    expect(fn () => app(RiallineaFondiService::class)->esegui($s->c, (int) $s->e->id))->toThrow(ValidationException::class,
        'La rettifica dei fondi ha la data di oggi e va nell\'esercizio «Esercizio 2027», in corso, non in «Esercizio 2026», terminato.');
    expect(ScritturaContabile::count())->toBe($prima)
        ->and(app(RiallineaFondiService::class)->esegui($s->c)['rettificate'])->toBe(1);
    $rettifica = ScritturaContabile::where('scrittura_padre_id', $storica->id)->where('tipo_movimento', 'rettifica')->firstOrFail();
    expect([(int) $rettifica->esercizio_id, $rettifica->data_registrazione->format('Y-m-d')])->toBe([(int) $e2027->id, '2027-02-10']);
});
