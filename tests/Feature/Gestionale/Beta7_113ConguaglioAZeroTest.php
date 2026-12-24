<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.7, Coda 1227, decisione 1751: un saldo scritto a mano nel nuovo anno, e il conguaglio approvato è € 0,00.
 *
 * Con un conguaglio diverso da zero «Approva il 2026» chiede se il saldo è già quello. Con il conguaglio a zero non chiedeva e non diceva niente: Ada restava
 * con € 98,03 da pagare. Ora il riepilogo prima del clic ha una riga, che non ferma e non cambia nessuna cifra.
 *
 * Il caso: Ada 412.50 e Bruno 587.50; preventivo € 1.200,00, rate pagate. La spesa è di € 1.200,00 giusti (conguagli a zero) o di € 1.437,65 (Ada € 98,03).
 */

use App\Models\Saldo;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';
require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

function b7czCaso($test, int $speso = 120000, bool $conIlRiscaldamento = false, bool $finita = false): PassaggiNelConguaglio
{
    $x = new PassaggiNelConguaglio($test);
    $x->il('2026-01-07');
    $s = $x->s = Beta51Scenario::nuovo($test);
    $x->e[2026] = $s->e;
    $s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->tabella('Proprietà', ['1' => 412.50, '2' => 587.50])->titolare('1', 'ada')->titolare('2', 'bruno')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Servizi', 120000, ['Proprietà' => 100]);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10', 2);
    $x->emette($p);
    $x->il('2026-06-12');
    $x->incassa('ada', $p);
    $x->incassa('bruno', $p);
    $x->fattura(2026, $speso, '2026-06-12');
    if ($conIlRiscaldamento) {
        // Una spesa di € 200,00 senza rate: di Ada sono € 82,50, tutti da conguagliare.
        $s->gestione('Riscaldamento')->voce('Riscaldamento', 'Gas', 20000, ['Proprietà' => 100]);
        $x->fattura(2026, 20000, '2026-06-12', 'Gas', 'Riscaldamento');
    }
    $x->il('2027-01-15');
    $x->apri(2027);
    if ($conIlRiscaldamento && ! $finita) {
        DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $x->anno(2027)->id, 'gestione_id' => $x->g('Riscaldamento'), 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    $x->il('2027-02-20');
    $x->ferma(2026);

    return $x;
}

function b7czScrivi($test, PassaggiNelConguaglio $x, ?string $chi, int $centesimi, ?int $gestione = null): Saldo
{
    $test->actingAs($x->s->admin)->post(route('admin.gestionale.saldi.store', [$x->s->c]), ['anagrafica_id' => $chi === null ? null : $x->id($chi), 'immobile_id' => $x->s->unita['1']->id,
        'gestione_id' => $gestione ?? $x->g(), 'saldo_iniziale' => $centesimi, 'descrizione' => 'Conguaglio 2026'])->assertSessionHasNoErrors();
    session()->flush();

    return Saldo::where('esercizio_id', $x->anno(2027)->id)->latest('id')->firstOrFail();
}

/** La conferma di «Approva il 2026» e le carte dei saldi. */
function b7czPagina($test, PassaggiNelConguaglio $x, array $scelte = []): array
{
    app()->forgetScopedInstances();
    $props = $test->actingAs($x->s->admin)->get(route('admin.gestionale.esercizi.approvazione', [$x->s->c, $x->anno(2026)]) . '?' . http_build_query(['scelte' => json_encode($scelte)]))
        ->assertOk()->viewData('page')['props'];

    return ['carte' => collect($props['decidere']['carte'])->where('chiave', 'saldo')->count(), 'si_puo' => $props['conferma']['si_puo'],
        'frasi' => array_map(fn (array $s) => str_replace("\u{00A0}", ' ', $s['frase']), $props['conferma']['senza_conguaglio'])];
}

const B7CZ_CODA = 'L\'approvazione non lo tocca: se era il conguaglio del 2026, scritto prima di approvare, va corretto in «Saldi iniziali»; se è un\'altra cosa resta così.';

it('il conguaglio di Ada è zero e nel 2027 c\'è un saldo scritto a mano: una riga lo dice, non ferma, e il clic non lo cambia', function (int $centesimi, string $detto, bool $nelleRate) {
    $x = b7czCaso($this);
    expect($x->daConguagliare(2026, 'ada'))->toBe(0);
    $saldo = b7czScrivi($this, $x, 'ada', $centesimi);
    if ($nelleRate) {
        $x->emette($x->piano(2027, 'Rate 2027', '2027-03-10', 2), [1]);
    }
    $prima = $x->deve('ada');

    expect(b7czPagina($this, $x))->toBe(['carte' => 0, 'si_puo' => true, 'frasi' => ['Ada, Int. 1, ha già nel 2027 un saldo scritto a mano di ' . $detto . ', e il suo conguaglio del 2026 è € 0,00. ' . B7CZ_CODA]]);
    $x->premeApprova(2026);
    expect($x->deve('ada'))->toBe($prima)->and((int) $saldo->fresh()->saldo_iniziale)->toBe($centesimi);
})->with(['a debito' => [9803, '€ 98,03'], 'a credito' => [-9803, '− € 98,03']])->with(['già nelle rate' => [true], 'nessun piano' => [false]]);

it('lo stesso per un saldo di tutta l\'unità', function () {
    $x = b7czCaso($this);
    b7czScrivi($this, $x, null, 9803);

    expect(b7czPagina($this, $x))->toBe(['carte' => 0, 'si_puo' => true, 'frasi' => ['L\'unità Int. 1 ha già nel 2027 un saldo scritto a mano di € 98,03, e il suo conguaglio del 2026 è € 0,00. ' . B7CZ_CODA]]);
});

it('con il conguaglio diverso da zero resta la domanda, e la riga non c\'è', function () {
    $x = b7czCaso($this, 143765);
    $saldo = b7czScrivi($this, $x, 'ada', 9803);

    expect(b7czPagina($this, $x))->toMatchArray(['carte' => 1, 'frasi' => []])
        ->and(b7czPagina($this, $x, ['saldi' => [$saldo->id => 'gia']]))->toBe(['carte' => 1, 'si_puo' => true, 'frasi' => []]);
});

it('un saldo di una gestione che il rendiconto del 2026 non ha non riguarda il conguaglio: nessuna riga', function () {
    $x = b7czCaso($this);
    $lavori = \App\Models\Gestione::factory()->create(['condominio_id' => $x->s->c->id, 'nome' => 'Lavori 2027', 'tipo' => 'straordinaria', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    DB::table('esercizio_gestione')->insert(['esercizio_id' => $x->anno(2027)->id, 'gestione_id' => $lavori->id, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    b7czScrivi($this, $x, 'ada', 9803, $lavori->id);

    expect(b7czPagina($this, $x)['frasi'])->toBe([]);
});

it('senza saldi scritti a mano nessuna riga', function () {
    $x = b7czCaso($this, 143765);
    expect(b7czPagina($this, $x))->toBe(['carte' => 0, 'si_puo' => true, 'frasi' => []]);
});

it('con due gestioni la riga dice in quale il conguaglio è zero: nel Riscaldamento Ada ha € 82,50', function () {
    $x = b7czCaso($this, conIlRiscaldamento: true);
    expect($x->daConguagliare(2026, 'ada'))->toBe(0)->and($x->daConguagliare(2026, 'ada', gestione: 'Riscaldamento'))->toBe(8250);
    b7czScrivi($this, $x, 'ada', 8250);

    expect(b7czPagina($this, $x))->toBe(['carte' => 0, 'si_puo' => true, 'frasi' => ['Ada, Int. 1, ha già nel 2027 un saldo scritto a mano di € 82,50 nella gestione Ordinaria, '
        . 'e il suo conguaglio del 2026 in quella gestione è € 0,00. ' . B7CZ_CODA]]);
});

it('una gestione finita: finché manca la scelta la riga non c\'è, sull\'ordinaria c\'è la domanda, su una gestione sua la riga', function () {
    $x = b7czCaso($this, conIlRiscaldamento: true, finita: true);
    b7czScrivi($this, $x, 'ada', 8250);
    $con = fn (string $dove) => b7czPagina($this, $x, ['gestioni' => [$x->g('Riscaldamento') => $dove]]);

    expect(b7czPagina($this, $x)['frasi'])->toBe([])
        ->and($con('ordinaria'))->toMatchArray(['carte' => 1, 'frasi' => []])
        ->and($con('sua'))->toMatchArray(['carte' => 0])
        ->and($con('sua')['frasi'])->toHaveCount(1);
});

it('con «Riporta il conguaglio» l\'esercizio è già approvato, e la riga non parla dell\'approvazione', function () {
    $x = b7czCaso($this);
    // Il verbale approva il rendiconto e non parla del riparto: si approva aspettandolo, e il saldo lo studio lo scrive dopo.
    \App\Models\Gestionale\RendicontoVersione::where('esercizio_id', $x->anno(2026)->id)->toBase()->update(['riparto_approvato' => null]);
    $x->premeApprova(2026, ['riparto' => 'aspetta']);
    b7czScrivi($this, $x, 'ada', 9803);

    expect(b7czPagina($this, $x)['frasi'])->toBe(['Ada, Int. 1, ha già nel 2027 un saldo scritto a mano di € 98,03, e il suo conguaglio del 2026 è € 0,00. '
        . 'Il riporto non lo tocca: se è già il conguaglio del 2026, va corretto in «Saldi iniziali»; se è un\'altra cosa resta così.']);
});
