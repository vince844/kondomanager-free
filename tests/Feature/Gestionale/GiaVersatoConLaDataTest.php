<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il giorno del versamento nel «già versato»: un versamento senza persona con il giorno va a chi era titolare quel giorno; senza il giorno resta
 * dell'unità e si divide per i giorni di ciascuno.
 *
 * Il caso a mano: «Pulizie» € 700,00 tutta al proprietario; l'esercizio 2024 ha 366 giorni, Ugo fino al 01/07 (183) ed Elsa dal 02/07 (183): € 350,00 a
 * testa. € 200,00 senza persona:
 * - senza giorno: dell'unità, per giorni, € 100,00 a testa: Ugo € 250,00, Elsa € 250,00;
 * - del 10/03/2024 (era di Ugo): Ugo € 350,00 − € 200,00 = € 150,00, Elsa € 350,00;
 * - del 10/09/2024 (era di Elsa): Ugo € 350,00, Elsa € 350,00 − € 200,00 = € 150,00.
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\PianoConto;
use App\Services\CalcoloQuoteService;
use App\Services\Gestionale\ConsuntivoPerPersona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PassaggiScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    b51aAccesso($this);
});

function t5v_scenario(): array
{
    $s = fclScenario([['Ugo', 'proprietario', 100]], ['anno' => 2024, 'importo' => 70000, 'ripartizione' => ['proprietario' => 100], 'inquilini' => []]);
    b51aPersone($s, ['Elsa']);
    $s['conto'] = Conto::where('piano_conto_id', PianoConto::where('gestione_id', $s['g']->id)->value('id'))->firstOrFail();
    $s['conto']->update(['nome' => 'Pulizie']);

    return $s;
}

/** La vendita da Ugo a Elsa dal 02/07/2024, dalle rotte vere. */
function t5v_vendi($test, array $s)
{
    return fds50Registra($test, $s, fds50ModuloVendita($s, 'Ugo', 'Elsa', '2024-07-02'))['subentro'];
}

/** Il salvataggio dalla pagina del già versato: le righe [persona (o null), centesimi, giorno (o null)] dell'Interno 1. */
function t5v_salva($test, array $s, array $righe)
{
    return $test->actingAs($test->user)->putJson(route('admin.gestionale.contributi.update', [$s['c'], $s['conto']]), [
        'natura' => 'avanzo', 'vale_per' => 'tutti', 'liquidita_stato' => 'gia_in_apertura',
        'righe' => array_map(fn (array $r) => ['immobile_id' => $s['unita']->id, 'anagrafica_id' => $r[0], 'gia_versato' => $r[1], 'data_versamento' => $r[2] ?? null], $righe),
    ]);
}

/** Il già versato che il piano ha tolto: [descrizione][nome] => centesimi. */
function t5v_tolto(array $s): array
{
    $nomi = fclNomi($s);
    $out = [];
    foreach (DB::table('righe_riparto')->where('piano_rate_id', $s['piano']->id)->where('tipo', 'netting')->get(['anagrafica_id', 'importo', 'riga_descrizione']) as $r) {
        $out[$r->riga_descrizione][$nomi[(int) $r->anagrafica_id]] = ($out[$r->riga_descrizione][$nomi[(int) $r->anagrafica_id]] ?? 0) - (int) $r->importo;
    }
    foreach ($out as &$perNome) {
        ksort($perNome);
    }

    return $out;
}

it('il versamento senza persona del 10/03/2024 va a Ugo, che era titolare quel giorno: Ugo € 150,00, Elsa € 350,00', function () {
    $s = t5v_scenario();
    t5v_vendi($this, $s);
    t5v_salva($this, $s, [[null, 20000, '2024-03-10']])->assertRedirect()->assertSessionHasNoErrors();
    expect((string) DB::table('contributi_versati')->value('data_versamento'))->toStartWith('2024-03-10');

    fclGenera($s);

    expect(fclNetti($s))->toBe(['Elsa' => 35000, 'Ugo' => 15000])
        ->and(t5v_tolto($s))->toBe([CalcoloQuoteService::NETTING_DELLA_PERSONA => ['Ugo' => 20000]]);
});

it('il versamento senza persona del 10/09/2024 va a Elsa: Ugo € 350,00, Elsa € 150,00', function () {
    $s = t5v_scenario();
    t5v_vendi($this, $s);
    t5v_salva($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect()->assertSessionHasNoErrors();

    fclGenera($s);

    expect(fclNetti($s))->toBe(['Elsa' => 15000, 'Ugo' => 35000])
        ->and(t5v_tolto($s))->toBe([CalcoloQuoteService::NETTING_DELLA_PERSONA => ['Elsa' => 20000]]);
});

it('controprova: senza il giorno resta dell\'unità e si divide per giorni, € 250,00 a testa, come prima', function () {
    $s = t5v_scenario();
    t5v_vendi($this, $s);
    t5v_salva($this, $s, [[null, 20000]])->assertRedirect()->assertSessionHasNoErrors();

    fclGenera($s);

    expect(fclNetti($s))->toBe(['Elsa' => 25000, 'Ugo' => 25000])
        ->and(t5v_tolto($s))->toBe([CalcoloQuoteService::NETTING_DELL_UNITA => ['Elsa' => 10000, 'Ugo' => 10000]]);
});

it('con Ugo ed Elsa comproprietari al 50 % il 10/09/2024 il versamento si divide per quote: € 100,00 a testa', function () {
    $s = t5v_scenario();
    DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']->id)->update(['quota' => 50]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['persone']['Elsa']->id, 'immobile_id' => $s['unita']->id, 'tipologia' => 'proprietario', 'quota' => 50,
        'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    t5v_salva($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect()->assertSessionHasNoErrors();

    fclGenera($s);

    expect(fclNetti($s))->toBe(['Elsa' => 25000, 'Ugo' => 25000])
        ->and(t5v_tolto($s))->toBe([CalcoloQuoteService::NETTING_DELLA_PERSONA => ['Elsa' => 10000, 'Ugo' => 10000]]);
});

it('il piano generato prima della vendita, con il versamento del 10/09/2024: il conguaglio dà lo sconto a Elsa, e il piano generato dopo dà le stesse cifre', function () {
    // Alla generazione la vendita non c'era: il 10/09 l'unità era ancora di Ugo, e la riga del già versato è sua. La vendita dal 02/07 la sposta a Elsa.
    $s = t5v_scenario();
    t5v_salva($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect()->assertSessionHasNoErrors();
    fclGenera($s);
    expect(fclNetti($s))->toBe(['Ugo' => 50000]);
    fclEmetti($this, $s, '2024-12-31');

    // A Elsa la sua parte, € 350,00 − € 200,00; Ugo resta a € 350,00.
    $anteprima = fclAnteprima($this, $s, fds50ModuloVendita($s, 'Ugo', 'Elsa', '2024-07-02'));
    expect(fclCoppie($anteprima))->toBe([[(int) $s['unita']->id, 'Elsa', 15000]]);
    t5v_vendi($this, $s);
    expect(fclNetti($s))->toBe(['Elsa' => 15000, 'Ugo' => 35000]);

    // Lo stesso caso con la vendita registrata prima di generare il piano.
    $d = t5v_scenario();
    t5v_vendi($this, $d);
    t5v_salva($this, $d, [[null, 20000, '2024-09-10']])->assertRedirect()->assertSessionHasNoErrors();
    fclGenera($d);
    expect(fclNetti($d))->toBe(['Elsa' => 15000, 'Ugo' => 35000]);
});

it('nel conguaglio il versamento del 10/03/2024, prima della vendita, resta di Ugo: a Elsa la sua parte intera', function () {
    $s = t5v_scenario();
    t5v_salva($this, $s, [[null, 20000, '2024-03-10']])->assertRedirect()->assertSessionHasNoErrors();
    fclGenera($s);
    fclEmetti($this, $s, '2024-12-31');

    $anteprima = fclAnteprima($this, $s, fds50ModuloVendita($s, 'Ugo', 'Elsa', '2024-07-02'));
    expect(fclCoppie($anteprima))->toBe([[(int) $s['unita']->id, 'Elsa', 35000]]);
});

it('il giorno senza titolare (il buco fra Ugo ed Elsa scritti a mano) lascia il versamento all\'unità, per giorni, come senza giorno', function () {
    $buco = function () {
        $s = t5v_scenario();
        DB::table('anagrafica_immobile')->where('anagrafica_id', $s['persone']['Ugo']->id)->update(['data_fine' => '2024-06-30']);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['persone']['Elsa']->id, 'immobile_id' => $s['unita']->id, 'tipologia' => 'proprietario', 'quota' => 100,
            'attivo' => true, 'data_inizio' => '2024-07-15', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);

        return $s;
    };
    $genera = fn (array $s) => app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($s['piano']->fresh(), forzaApplicazioneSaldi: true, accettaScoperti: true,
        notaScoperti: 'Prova', accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e']);

    $conGiorno = $buco();
    t5v_salva($this, $conGiorno, [[null, 20000, '2024-07-05']])->assertRedirect()->assertSessionHasNoErrors();
    $genera($conGiorno);
    $senza = $buco();
    t5v_salva($this, $senza, [[null, 20000]])->assertRedirect()->assertSessionHasNoErrors();
    $genera($senza);

    expect(array_keys(t5v_tolto($conGiorno)))->toBe([CalcoloQuoteService::NETTING_DELL_UNITA])
        ->and(fclNetti($conGiorno))->toBe(fclNetti($senza));
    expect(ContributoVersato::chiNelGiorno((int) $conGiorno['unita']->id, '2024-07-05'))->toBe([]);
});

it('il consuntivo per persona legge il versamento con il giorno a nome di chi era titolare: i € 150,00 non usati sono di Ugo, non dell\'unità', function () {
    // € 500,00 del 10/03/2024: Ugo ne usa € 350,00 (la sua parte), € 150,00 restano suoi.
    $s = t5v_scenario();
    t5v_vendi($this, $s);
    t5v_salva($this, $s, [[null, 50000, '2024-03-10']])->assertRedirect()->assertSessionHasNoErrors();
    fclGenera($s);

    $c = app(ConsuntivoPerPersona::class)->perEsercizio($s['e']->fresh());
    $di = fn (string $chi) => $c['persone'][$s['g']->id][$s['persone'][$chi]->id][$s['unita']->id]['gia_versato_non_usato'] ?? null;

    expect($di('Ugo'))->toBe(['questo_esercizio' => 0, 'tutti_gli_esercizi' => 15000])
        ->and((int) (($di('Elsa')['tutti_gli_esercizi'] ?? 0) + ($di('Elsa')['questo_esercizio'] ?? 0)))->toBe(0)
        ->and($c['gestioni'][$s['g']->id]['gia_versato_non_usato_senza_titolare'] ?? [])->toBe([]);
});

it('cambiare solo il giorno scrive una riga nel registro delle modifiche', function () {
    $s = t5v_scenario();
    t5v_salva($this, $s, [[null, 20000]])->assertRedirect();
    $prima = DB::table('registro_modifiche')->count();

    t5v_salva($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('registro_modifiche')->count())->toBe($prima + 1)
        ->and(json_decode((string) DB::table('registro_modifiche')->latest('id')->value('campi'), true)[0])
        ->toMatchArray(['etichetta' => 'Int. 1', 'prima' => '€ 200,00', 'dopo' => '€ 200,00 del 10/09/2024']);

    // Lo stesso giorno di nuovo: niente da scrivere.
    t5v_salva($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect();
    expect(DB::table('registro_modifiche')->count())->toBe($prima + 1);
});

it('il giorno dopo oggi, o prima che l\'unità avesse un titolare, si rifiuta con la frase', function () {
    $s = t5v_scenario();

    t5v_salva($this, $s, [[null, 20000, now()->addDays(2)->toDateString()]])->assertUnprocessable()
        ->assertJsonValidationErrors(['righe.0.data_versamento' => 'non può essere dopo oggi']);
    // Ugo è proprietario dal 2019 (lo scenario): il 1990 l'unità non aveva ancora un titolare.
    $primo = DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']->id)->min('data_inizio');
    t5v_salva($this, $s, [[null, 20000, '1990-05-01']])->assertUnprocessable()
        ->assertJsonValidationErrors(['righe.0.data_versamento' => 'prima del primo titolare']);

    expect($primo)->not->toBeNull()->and(ContributoVersato::count())->toBe(0);
});

it('la pagina manda il giorno della riga e i titolari giorno per giorno, per la frase sotto la riga', function () {
    $s = t5v_scenario();
    t5v_vendi($this, $s);
    t5v_salva($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect();

    $props = $this->actingAs($this->user)->get(route('admin.gestionale.contributi.edit', [$s['c'], $s['conto']]))->assertOk()->viewData('page')['props'];

    expect($props['righe'][0]['data_versamento'])->toBe('2024-09-10');
    $tratti = collect(((array) $props['titolari_nel_tempo'])[$s['unita']->id]);
    $del = fn (string $giorno) => $tratti->first(fn ($t) => $t['dal'] <= $giorno && ($t['al'] === null || $t['al'] >= $giorno));
    expect(collect($del('2024-09-10')['persone'])->pluck('nome')->all())->toBe(['Elsa'])
        ->and(collect($del('2024-03-10')['persone'])->pluck('nome')->all())->toBe(['Ugo']);
});
