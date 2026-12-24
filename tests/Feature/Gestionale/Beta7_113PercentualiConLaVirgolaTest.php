<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le percentuali e il coefficiente di una voce scritti con la virgola, dalle finestre «Nuova voce», «Modifica voce» e «Associa tabella».
 *
 * «33,33» in «Nuova voce» era un errore del programma (la somma con la virgola), e in «Associa tabella» le percentuali con i decimali erano rifiutate, mentre
 * «Nuova voce» le accettava. Ora la virgola vale come il punto in tutte e tre, e la somma si guarda a due decimali: 33,33 + 33,33 + 33,34 è 100.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta53SpesaNegativaScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

/** Le tabelle della voce: tabella => [coefficiente, soggetto => percentuale]. */
function b7pcvTabelle(int $conto): array
{
    return DB::table('conto_tabella_millesimale')->where('conto_id', $conto)->orderBy('id')->get()->mapWithKeys(fn ($l) => [(int) $l->tabella_id => [(float) $l->coefficiente,
        DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $l->id)->orderBy('soggetto')->pluck('percentuale', 'soggetto')->map(fn ($p) => (float) $p)->all()]])->all();
}

const B7PCV_TERZI = ['percentuale_proprietario' => '33,33', 'percentuale_inquilino' => '33,33', 'percentuale_usufruttuario' => '33,34'];
const B7PCV_SALVATI = ['inquilino' => 33.33, 'proprietario' => 33.33, 'usufruttuario' => 33.34];

it('«Nuova voce» e «Modifica voce» prendono le percentuali con la virgola', function () {
    $s = b53snBase($this);
    $voce = b52tVoce($this, $s, 'Citofono', 'spesa', '90,00', $s['tabella'], null, B7PCV_TERZI);
    expect(b7pcvTabelle((int) $voce->id))->toBe([(int) $s['tabella']->id => [100.0, B7PCV_SALVATI]]);

    $this->actingAs($this->user)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s['c'], $s['e'], $s['pc'], $voce]), [
        'nome' => 'Citofono', 'codice' => '', 'tipo' => 'spesa', 'importo' => '90,00', 'descrizione' => '', 'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s['tabella']->id,
        'percentuale_proprietario' => '62,50', 'percentuale_inquilino' => '37,5', 'percentuale_usufruttuario' => '0', 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();
    expect(b7pcvTabelle((int) $voce->id))->toBe([(int) $s['tabella']->id => [100.0, ['inquilino' => 37.5, 'proprietario' => 62.5]]]);
});

it('una percentuale che non è un numero, o una somma che non fa 100, è rifiutata sulla sua casella e la voce non nasce', function (array $percentuali, string $campo) {
    $s = b53snBase($this);
    $quante = DB::table('conti')->count();

    $this->actingAs($this->user)->from('/piano-dei-conti')->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s['c'], $s['e'], $s['pc']]), $percentuali + [
        'nome' => 'Citofono', 'codice' => '', 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '90,00', 'tabella_millesimale_id' => $s['tabella']->id,
        'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertRedirect('/piano-dei-conti')->assertSessionHasErrors([$campo]);

    expect(DB::table('conti')->count())->toBe($quante);
})->with([
    'due virgole' => [['percentuale_proprietario' => '100', 'percentuale_inquilino' => '3,3,3', 'percentuale_usufruttuario' => '0'], 'percentuale_inquilino'],
    'una parola' => [['percentuale_proprietario' => 'tutto', 'percentuale_inquilino' => '0', 'percentuale_usufruttuario' => '0'], 'percentuale_proprietario'],
    'tre decimali' => [['percentuale_proprietario' => '33,34', 'percentuale_inquilino' => '33,333', 'percentuale_usufruttuario' => '33,327'], 'percentuale_inquilino'],
    '99,99' => [['percentuale_proprietario' => '33,33', 'percentuale_inquilino' => '33,33', 'percentuale_usufruttuario' => '33,33'], 'percentuale_proprietario'],
]);

it('«Associa tabella» divide una voce in 33,33, 33,33 e 33,34, e la modifica salva i decimali', function () {
    $s = b53snBase($this);
    $terza = DB::table('tabelle')->insertGetId(['condominio_id' => $s['c']->id, 'nome' => 'Scala B', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    $conto = (int) $s['generali']->id;
    DB::table('conto_tabella_millesimale')->where('conto_id', $conto)->update(['coefficiente' => 33.33]);
    $parametri = [$s['c'], $s['e'], $s['pc'], $s['generali']];
    $associa = function (int $tabella, string $coefficiente) use ($parametri) {
        session()->forget('message');
        $this->actingAs($this->user)->from('/piano-dei-conti')->post(route('admin.gestionale.esercizi.piani-conti.conti.associa-tabella', $parametri),
            ['tabella_millesimale_id' => $tabella, 'coefficiente' => $coefficiente] + B7PCV_TERZI)->assertSessionHasNoErrors();

        return b53snFlash()['type'] ?? null;
    };

    expect($associa((int) $s['box']->id, '33,33'))->toBe('success')
        ->and($associa($terza, '33,35'))->toBe('error')
        ->and($associa($terza, '33,34'))->toBe('success')
        ->and(b7pcvTabelle($conto))->toMatchArray([(int) $s['box']->id => [33.33, B7PCV_SALVATI], $terza => [33.34, B7PCV_SALVATI]]);

    $this->actingAs($this->user)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.aggiorna-tabella', [...$parametri, $terza]),
        ['coefficiente' => '12,5', 'percentuale_proprietario' => '87,5', 'percentuale_inquilino' => '12,5', 'percentuale_usufruttuario' => '0'])->assertSessionHasNoErrors();
    expect(b7pcvTabelle($conto)[$terza])->toBe([12.5, ['inquilino' => 12.5, 'proprietario' => 87.5]]);
});

/** 70,1 + 19,8 + 10,1 in virgola mobile è 99,99999999999999. */
const B7PCV_STORTE = ['percentuale_proprietario' => '70,1', 'percentuale_inquilino' => '19,8', 'percentuale_usufruttuario' => '10,1'];

it('le percentuali che fanno 100 sulla carta e non in virgola mobile passano da tutte le finestre', function () {
    expect(70.1 + 19.8 + 10.1)->not->toBe(100.0);
    $s = b53snBase($this);
    $attese = ['inquilino' => 19.8, 'proprietario' => 70.1, 'usufruttuario' => 10.1];
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s['c'], $s['e'], $s['pc']]), B7PCV_STORTE + ['nome' => 'Citofono', 'codice' => '', 'tipo_spesa' => 'standard',
        'tipo' => 'spesa', 'importo' => '90,00', 'tabella_millesimale_id' => $s['tabella']->id, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false])->assertSessionHasNoErrors();
    expect(session('message'))->toMatchArray(['type' => 'success']);
    $voce = \App\Models\Gestionale\Conto::where('nome', 'Citofono')->sole();
    expect(b7pcvTabelle((int) $voce->id))->toBe([(int) $s['tabella']->id => [100.0, $attese]]);
    $corpo = ['nome' => 'Citofono', 'codice' => '', 'tipo' => 'spesa', 'importo' => '90,00', 'descrizione' => '', 'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s['tabella']->id,
        'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false];
    session()->forget('message');
    $this->actingAs($this->user)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s['c'], $s['e'], $s['pc'], $voce]),
        ['nome' => 'Citofono nuovo'] + B7PCV_STORTE + $corpo)->assertSessionHasNoErrors();
    expect(session('message')['type'] ?? null)->toBe('success')->and(DB::table('conti')->where('id', $voce->id)->value('nome'))->toBe('Citofono nuovo')
        ->and(b7pcvTabelle((int) $voce->id))->toBe([(int) $s['tabella']->id => [100.0, $attese]]);
});
