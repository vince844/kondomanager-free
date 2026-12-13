<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 964 (decisioni 1138 e 1140 estese): il campo importo della voce è spento anche nel piano dei conti di un esercizio approvato o bloccato,
 * con una frase sua, e non solo nel terminato. Prima la pagina li lasciava accesi e il rifiuto arrivava al salvataggio.
 *
 * Il caso: Pulizie € 1.230,00 nel 2026, € 1.300,00 nel 2027 in corso. Dalla pagina del 2026 approvato (o bloccato) la prop `importoFermo` porta la frase;
 * un importo diverso si rifiuta con la stessa frase e quello del 2027 non cambia; una voce nuova a € 400,00 si rifiuta, a € 0,00 nasce.
 */

use App\Models\Esercizio;
use App\Services\Gestionale\ImportoDellaVoce;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

/** Pulizie a € 1.230,00 nel 2026; poi il 2026 terminato, il 2027 in corso e la fotografia del 2026 (il clic dell'apertura). */
function b3ifScenario($test): array
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $test->travelTo('2026-12-10 10:00:00');
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $test->travel(1)->seconds();
    expect(ImportoDellaVoce::fotografa($s->e->fresh(), $e2027))->toBe(1);
    $test->travelTo('2027-01-20 10:00:00');

    return [$s, $e2027];
}

function b3ifVoce(Beta51Scenario $s): int
{
    return (int) $s->voci['Pulizie']['conto']->id;
}

/** «Salva» della voce Pulizie dalla pagina dell'esercizio dato, con l'importo e il nome, come li manda il modale. */
function b3ifSalva($test, Beta51Scenario $s, Esercizio $esercizio, string $importo, string $nome = 'Pulizie')
{
    return $test->actingAs($s->admin)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s->c, $esercizio, $s->gestioni['Ordinaria']['pc'], $s->voci['Pulizie']['conto']]), [
        'nome' => $nome, 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => $importo, 'descrizione' => '',
        'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
        'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false, 'confermaConversioneCapitolo' => false,
    ]);
}

function b3ifFrase(string $stato): string
{
    return 'Il preventivo dell\'«Esercizio 2026», ' . $stato . ', non cambia più. L\'importo di oggi si cambia dalla pagina dell\'esercizio in corso.';
}

function b3ifPagina($test, Beta51Scenario $s, Esercizio $esercizio): array
{
    return $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-conti.show', [$s->c, $esercizio, $s->gestioni['Ordinaria']['pc']]))
        ->assertOk()->viewData('page')['props'];
}

it('964 — la pagina del 2026 approvato o bloccato porta la frase; quella del 2027 in corso no', function (string $stato) {
    [$s, $e2027] = b3ifScenario($this);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => $stato]);

    expect(b3ifPagina($this, $s, $s->e->fresh())['importoFermo'])->toBe(b3ifFrase($stato))
        ->and(b3ifPagina($this, $s, $e2027)['importoFermo'])->toBeNull();
})->with(['approvato', 'bloccato']);

it('964 — dal 2026 approvato o bloccato un importo diverso si rifiuta con la frase e il 2027 non cambia; il nome si salva con l\'importo che il modale mostra', function (string $stato) {
    [$s, $e2027] = b3ifScenario($this);
    b3ifSalva($this, $s, $e2027, '1.300,00')->assertSessionHasNoErrors();
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => $stato]);

    b3ifSalva($this, $s, $s->e->fresh(), '1.250,00')->assertSessionHasErrors(['importo' => b3ifFrase($stato)]);
    expect((int) DB::table('conti')->where('id', b3ifVoce($s))->value('importo'))->toBe(130000);

    b3ifSalva($this, $s, $s->e->fresh(), '1.230,00', 'Pulizie scale')->assertSessionHasNoErrors();
    expect((int) DB::table('conti')->where('id', b3ifVoce($s))->value('importo'))->toBe(130000);
})->with(['approvato', 'bloccato']);

it('964 — dal 2026 approvato o bloccato una voce nuova con € 400,00 si rifiuta con la frase', function (string $stato) {
    [$s, $e2027] = b3ifScenario($this);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => $stato]);

    $this->actingAs($s->admin)->from('/piano-dei-conti')->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s->c, $s->e->fresh(), $s->gestioni['Ordinaria']['pc']]), [
        'nome' => 'Giardino', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '400,00', 'descrizione' => '',
        'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
        'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasErrors(['importo' => b3ifFrase($stato)]);
    expect(DB::table('conti')->where('nome', 'Giardino')->exists())->toBeFalse();
})->with(['approvato', 'bloccato']);
