<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 476 (decisione 1942): la copertura del bilancio della dashboard conta i piani rate dell'esercizio in corso, come il piano dei conti (decisione 1352).
 *
 * Il caso: Pulizie € 960,00 con il suo piano del 2026. L'8/1/2027 il 2027 si apre dalla sua pagina, e l'ordinaria continua. Prima della correzione la
 * dashboard diceva € 960,00 su € 960,00, 100 %, con nessuna rata che chiedeva il 2027; con il piano del 2027, € 1.920,00 su € 960,00, 200 %.
 *
 * Due gestioni contano ancora i piani di tutti gli anni: la straordinaria che continua (il preventivo è quello dei lavori, decisione 1147) e il riscaldamento
 * a cavallo di due esercizi (il piano della stagione sta nell'esercizio in cui comincia, Coda 987).
 *
 * Non copre: l'aspetto della scheda (prova a video).
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Gestionale/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    // Il clic scrive il riepilogo dell'apertura in PDF: sul disco finto, non in quello della cartella.
    \Illuminate\Support\Facades\Storage::fake('local');
});

/** Rossi 600 e Verdi 400, Pulizie € 960,00 nell'ordinaria, il piano del 2026 che la chiede per intero. */
function cbeCaso($test, ?callable $altro = null): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 96000, ['Proprietà' => 100]);
    if ($altro !== null) {
        $altro($s);
    }
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Rate 2026');

    return $s;
}

/** Il clic di «Apri il 2027», l'8/1/2027, con le altre gestioni spuntate; restituisce il 2027. */
function cbeApri($test, Beta51Scenario $s, array $gestioni = []): Esercizio
{
    $test->travelTo('2027-01-08 10:00:00');
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => $gestioni, 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
}

/** Il piano del 2027 su Pulizie, generato. */
function cbePiano2027(Beta51Scenario $s, Esercizio $e2027, int $importo = 96000): PianoRate
{
    $piano = PianoRate::create(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $e2027->id, 'nome' => 'Rate 2027', 'tipo' => 'ordinario',
        'stato' => 'approvato', 'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-02-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => false]);
    $piano->capitoli()->attach($s->voci['Pulizie']['conto']->id, ['importo' => $importo, 'note' => null]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e2027);

    return $piano->fresh();
}

/** Le tre prop della copertura, dalla pagina vera, come le legge il browser. */
function cbeDashboard($test, Beta51Scenario $s): array
{
    $p = $test->actingAs($s->admin)->get(route('admin.gestionale.index', $s->c))->assertOk()->viewData('page')['props'];

    return json_decode(json_encode(['esercizio' => $p['esercizio']['nome'] ?? null, 'copertura' => $p['copertura'], 'disallineati' => $p['pianiDisallineati']]), true);
}

it('il 2027 appena aperto: nessuna rata lo chiede, la copertura è a zero e Pulizie è scoperta per € 960,00; con il piano del 2027 è € 960,00 su € 960,00', function () {
    $s = cbeCaso($this);

    $nel2026 = cbeDashboard($this, $s);
    expect($nel2026['esercizio'])->toBe('Esercizio 2026')
        ->and(array_intersect_key($nel2026['copertura'], array_flip(['da_ripartire', 'pianificato', 'delta', 'scoperto_count'])))
        ->toEqual(['da_ripartire' => 96000, 'pianificato' => 96000, 'delta' => 0, 'scoperto_count' => 0]);

    $e2027 = cbeApri($this, $s);
    $appenaAperto = cbeDashboard($this, $s);
    expect($appenaAperto['esercizio'])->toBe('Esercizio 2027')
        ->and($appenaAperto['copertura']['da_ripartire'])->toBe(96000)
        ->and($appenaAperto['copertura']['pianificato'])->toBe(0)
        ->and((float) $appenaAperto['copertura']['percentuale'])->toBe(0.0)
        ->and($appenaAperto['copertura']['scoperto_count'])->toBe(1)
        ->and(array_column($appenaAperto['copertura']['orfani'], 'importo', 'nome'))->toBe(['Pulizie' => 96000])
        // «Senza piano rate», non «manca una parte»: il piano del 2026 non ne chiede una parte.
        ->and($appenaAperto['copertura']['orfani'][0]['in_parte'])->toBeFalse();

    cbePiano2027($s, $e2027);
    $conIlPiano = cbeDashboard($this, $s);
    expect($conIlPiano['copertura']['da_ripartire'])->toBe(96000)
        ->and($conIlPiano['copertura']['pianificato'])->toBe(96000)
        ->and((float) $conIlPiano['copertura']['percentuale'])->toBe(100.0)
        ->and($conIlPiano['copertura']['delta'])->toBe(0)
        ->and($conIlPiano['copertura']['orfani'])->toBe([])
        ->and($conIlPiano['disallineati'])->toBe([]);
});

it('il preventivo del 2027 salito a € 1.000,00: con il piano del 2027 da € 960,00 mancano € 40,00, e la voce è chiesta in parte', function () {
    $s = cbeCaso($this);
    $e2027 = cbeApri($this, $s);
    cbePiano2027($s, $e2027);
    DB::table('conti')->where('id', $s->voci['Pulizie']['conto']->id)->update(['importo' => 100000]);

    $c = cbeDashboard($this, $s)['copertura'];

    expect($c['da_ripartire'])->toBe(100000)->and($c['pianificato'])->toBe(96000)->and($c['delta'])->toBe(4000)
        ->and(array_column($c['orfani'], 'importo', 'nome'))->toBe(['Pulizie' => 4000])->and($c['orfani'][0]['in_parte'])->toBeTrue();
});

it('la straordinaria che continua: Ponteggi, a rate nel piano del 2026, resta coperta nella dashboard del 2027', function () {
    $s = cbeCaso($this, function (Beta51Scenario $s) {
        $s->gestione('Rifacimento facciata', 'straordinaria')->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100]);
        $s->pianoStraordinario('Facciata', 'Rifacimento facciata', ['Ponteggi' => 6000000], '2026-01-09', 6, '2026-10-05')->genera('Facciata');
        DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);
    });
    $e2027 = cbeApri($this, $s, [$s->gestioni['Rifacimento facciata']['g']->id]);
    cbePiano2027($s, $e2027);

    $c = cbeDashboard($this, $s)['copertura'];

    // € 960,00 del piano del 2027 e € 60.000,00 del piano della facciata.
    expect($c['da_ripartire'])->toBe(6096000)->and($c['pianificato'])->toBe(6096000)->and($c['orfani'])->toBe([]);
});

it('il riscaldamento a cavallo: Gasolio, nel piano della stagione cominciata nel 2026, resta coperto nella dashboard del 2027', function () {
    $s = cbeCaso($this, function (Beta51Scenario $s) {
        $s->gestione('Riscaldamento 2026/27')->voce('Riscaldamento 2026/27', 'Gasolio', 600000, ['Proprietà' => 100]);
        DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento 2026/27']['g']->id)->update(['data_inizio' => '2026-10-15', 'data_fine' => '2027-04-15']);
        $s->pianoOrdinario('Riscaldamento', 'Riscaldamento 2026/27', numeroRate: 6, primaScadenza: '2026-11-05', capitoli: true)->genera('Riscaldamento');
    });
    $riscaldamento = $s->gestioni['Riscaldamento 2026/27']['g'];
    $e2027 = cbeApri($this, $s, [$riscaldamento->id]);
    expect(DB::table('esercizio_gestione')->where('esercizio_id', $e2027->id)->where('gestione_id', $riscaldamento->id)->exists())->toBeTrue();
    cbePiano2027($s, $e2027);

    $c = cbeDashboard($this, $s)['copertura'];

    expect($c['da_ripartire'])->toBe(696000)->and($c['pianificato'])->toBe(696000)->and($c['orfani'])->toBe([]);
});

it('un piano del 2026 con le rate diverse da ciò che chiede si dice nel 2026, non nella dashboard del 2027', function () {
    $s = cbeCaso($this);
    // Il piano del 2026 chiede € 950,00 per Pulizie e le sue rate, già generate, € 960,00.
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Rate 2026')->id)->update(['importo' => 95000]);
    expect(array_column(cbeDashboard($this, $s)['disallineati'], 'nome'))->toBe(['Rate 2026']);

    $e2027 = cbeApri($this, $s);
    cbePiano2027($s, $e2027);

    expect(cbeDashboard($this, $s)['disallineati'])->toBe([]);
});

it('la nota sulle quote scoperte di un piano del 2026 non vale per il 2027; quella di un piano del 2027 sì', function () {
    $s = cbeCaso($this);
    DB::table('piani_rate')->where('id', $s->piano('Rate 2026')->id)->update(['nota_scoperti' => 'Interno 6 senza proprietario, accettato']);
    expect(cbeDashboard($this, $s)['copertura']['has_scoperti_documentati'])->toBeTrue();

    $piano2027 = cbePiano2027($s, cbeApri($this, $s));
    expect(cbeDashboard($this, $s)['copertura']['has_scoperti_documentati'])->toBeFalse();

    DB::table('piani_rate')->where('id', $piano2027->id)->update(['nota_scoperti' => 'Interno 7 senza proprietario, accettato']);
    expect(cbeDashboard($this, $s)['copertura']['has_scoperti_documentati'])->toBeTrue();
});
