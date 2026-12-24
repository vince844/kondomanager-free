<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'incasso cercato per unità paga le quote del pagante su quell'unità, e non quelle delle sue altre unità sulla stessa rata.
 *
 * Marco ha l'interno 1 e il box; Anna è l'inquilina dell'interno 1. Sulla rata 1 l'interno 1 porta € 300,00 di Marco e € 16,10 di Anna, il box € 180,00 di
 * Marco. Cercando «Interno 1» la riga dice € 316,10, e con Marco come pagante l'incasso riusciva: € 16,10 finivano sul box di Marco, e Anna restava debitrice.
 *
 * Ora il server sa con quale unità si è cercato (`unita_cercata_id`): la riga oltre ciò che Marco deve lì si ferma, con la frase che dice di registrare un
 * incasso per persona. Cercando per persona la riga somma le sue unità, e il versamento le paga tutte, come prima.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/LetturaDebitiProva.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
    $this->travelTo('2026-03-10 10:00:00');
});

/** La rata 1 emessa: interno 1 (Marco € 300,00, Anna € 16,10), box (Marco € 180,00), interno 3 (Anna € 120,00). */
function b7ipuScenario($test): array
{
    $s = lcdScenario(['1' => ['marco', 500], 'box' => ['marco', 300], '3' => ['anna', 200]], 1, 'tutte_rate', [], 60000, '2026-03-05');
    $quota = (array) DB::table('rate_quote')->where('rata_id', lcdRata($s, 1))->where('immobile_id', $s['immobili']['1']->id)->first();
    unset($quota['id']);
    DB::table('rate_quote')->insert(['anagrafica_id' => $s['persone']['anna']->id, 'importo' => 1610, 'regole_calcolo' => null] + $quota);
    lcdEmetti($test, $s, [1], '2026-03-01');

    return $s;
}

/** Quanto è pagato di ogni quota della rata 1, in centesimi: «marco 1» => 30000. */
function b7ipuPagato(array $s): array
{
    $pagato = [];
    foreach ($s['persone'] as $chi => $persona) {
        foreach ($s['immobili'] as $unita => $immobile) {
            $q = DB::table('rate_quote')->where('rata_id', lcdRata($s, 1))->where('anagrafica_id', $persona->id)->where('immobile_id', $immobile->id)->first();
            if ($q !== null) {
                $pagato["{$chi} {$unita}"] = (int) $q->importo_pagato;
            }
        }
    }
    ksort($pagato);

    return $pagato;
}

/** La riga della rata 1 come la mostra la pagina, cercando per unità o per persona. */
function b7ipuRiga($test, array $s, array $cerca): array
{
    return $test->actingAs($test->user)->getJson(route('admin.gestionale.situazione-debitoria', [$s['c'], ...$cerca]))->assertOk()->json('rate.0');
}

/** «Nuovo incasso» con una riga sola, come la manda il modulo: la cifra in euro, e l'unità se la ricerca era per unità. */
function b7ipuIncassa($test, array $s, string $chi, array $riga, string $euro, ?string $unita)
{
    session()->forget('errors');

    return $test->actingAs($test->user)->from('/nuovo-incasso')->post(route('admin.gestionale.movimenti-rate.store', $s['c']), [
        'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-03-10', 'importo_totale' => $euro, 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'gestione_id' => null, 'dettaglio_pagamenti' => [['rata_id' => $riga['id'], 'importo' => $euro]],
        'unita_cercata_id' => $unita === null ? null : $s['immobili'][$unita]->id,
    ]);
}

it('la riga intera dell\'interno 1 a nome di Marco si ferma: € 16,10 sono di Anna, e non vanno sul box di Marco', function () {
    $s = b7ipuScenario($this);
    $riga = b7ipuRiga($this, $s, ['immobile_id' => $s['immobili']['1']->id]);
    expect($riga['residuo'])->toBe(316.1);

    b7ipuIncassa($this, $s, 'marco', $riga, '316.10', '1')
        ->assertRedirect('/nuovo-incasso')
        ->assertSessionHasErrors(['importo_totale' => 'Marco deve ancora € 300,00 sulla rata n. 1 per l\'unità Int. 1 e hai inserito € 316,10. I € 16,10 in più sono di Anna, '
            .'che ha una quota su questa rata: registra € 300,00 a nome di Marco e € 16,10 a nome di Anna, con «Versato da» Marco se il versamento è suo.']);

    expect(b7ipuPagato($s))->toBe(['anna 1' => 0, 'anna 3' => 0, 'marco 1' => 0, 'marco box' => 0])
        ->and(DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count())->toBe(0);
});

it('un incasso per persona, come dice la frase, chiude l\'interno 1 e lascia aperti il box e l\'interno 3', function () {
    $s = b7ipuScenario($this);
    $cerca = ['immobile_id' => $s['immobili']['1']->id];

    b7ipuIncassa($this, $s, 'marco', b7ipuRiga($this, $s, $cerca), '300.00', '1')->assertSessionHasNoErrors();
    b7ipuIncassa($this, $s, 'anna', b7ipuRiga($this, $s, $cerca), '16.10', '1')->assertSessionHasNoErrors();

    expect(b7ipuPagato($s))->toBe(['anna 1' => 1610, 'anna 3' => 0, 'marco 1' => 30000, 'marco box' => 0]);
});

it('cercando il box si paga il box, anche se sulla stessa rata Marco deve di più per l\'interno 1', function () {
    $s = b7ipuScenario($this);

    b7ipuIncassa($this, $s, 'marco', b7ipuRiga($this, $s, ['immobile_id' => $s['immobili']['box']->id]), '180.00', 'box')->assertSessionHasNoErrors();

    expect(b7ipuPagato($s))->toBe(['anna 1' => 0, 'anna 3' => 0, 'marco 1' => 0, 'marco box' => 18000]);
});

it('cercando per persona la riga di Marco è di tutte le sue unità, e il versamento le paga tutte', function () {
    $s = b7ipuScenario($this);
    $riga = b7ipuRiga($this, $s, ['anagrafica_id' => $s['persone']['marco']->id]);
    expect((float) $riga['residuo'])->toBe(480.0);

    b7ipuIncassa($this, $s, 'marco', $riga, '480.00', null)->assertSessionHasNoErrors();

    expect(b7ipuPagato($s))->toBe(['anna 1' => 0, 'anna 3' => 0, 'marco 1' => 30000, 'marco box' => 18000]);
});

it('sull\'interno 3, che è di Anna, Marco non ha niente da pagare: la frase nomina solo Anna, e il box resta com\'era', function () {
    $s = b7ipuScenario($this);

    b7ipuIncassa($this, $s, 'marco', b7ipuRiga($this, $s, ['immobile_id' => $s['immobili']['3']->id]), '120.00', '3')->assertSessionHasErrors('pagante_id');

    expect(session('errors')->first('pagante_id'))->toContain('quel debito è intestato a Anna. Cercando per unità immobiliare')
        ->and(b7ipuPagato($s))->toBe(['anna 1' => 0, 'anna 3' => 0, 'marco 1' => 0, 'marco box' => 0]);
});

it('il credito usato cercando l\'interno 1 paga l\'interno 1, e quello del box resta al box', function () {
    $s = b7ipuScenario($this);
    // Una rata 0 con due crediti di Marco: € 50,00 sul box e € 20,00 sull'interno 1.
    $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $s['piano']->id, 'numero_rata' => 0, 'data_scadenza' => '2026-01-05', 'descrizione' => 'Rata 0', 'importo_totale' => -7000,
        'stato' => 'emessa', 'created_at' => now(), 'updated_at' => now()]);
    $credito = fn (string $unita, int $cents) => DB::table('rate_quote')->insertGetId(['rata_id' => $rata, 'anagrafica_id' => $s['persone']['marco']->id,
        'immobile_id' => $s['immobili'][$unita]->id, 'importo' => $cents, 'importo_pagato' => 0, 'stato' => 'credito', 'data_scadenza' => '2026-01-05', 'created_at' => now(), 'updated_at' => now()]);
    $delBox = $credito('box', -5000);
    $dellInterno = $credito('1', -2000);
    $riga = collect($this->actingAs($this->user)->getJson(route('admin.gestionale.situazione-debitoria', [$s['c'], 'immobile_id' => $s['immobili']['1']->id]))->json('rate'))
        ->firstWhere('rata_padre_id', lcdRata($s, 1));

    $this->actingAs($this->user)->from('/nuovo-incasso')->post(route('admin.gestionale.movimenti-rate.store', $s['c']), [
        'pagante_id' => $s['persone']['marco']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-03-10', 'importo_totale' => '280.00', 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => $riga['id'], 'importo' => '300.00'], ['rata_id' => $dellInterno, 'importo' => '-20.00']],
        'unita_cercata_id' => $s['immobili']['1']->id,
    ])->assertSessionHasNoErrors();

    expect(b7ipuPagato($s))->toBe(['anna 1' => 0, 'anna 3' => 0, 'marco 1' => 30000, 'marco box' => 0])
        ->and((int) DB::table('rate_quote')->where('id', $dellInterno)->value('importo_pagato'))->toBe(-2000)
        ->and((int) DB::table('rate_quote')->where('id', $delBox)->value('importo_pagato'))->toBe(0);
});

it('l\'unità di un altro condominio si rifiuta', function () {
    $s = b7ipuScenario($this);
    $altro = lcdScenario(['9' => ['piero', 1000]], 1, 'tutte_rate', [], 60000, '2026-03-05');
    $riga = b7ipuRiga($this, $s, ['immobile_id' => $s['immobili']['1']->id]);

    $s['immobili']['9'] = $altro['immobili']['9'];
    b7ipuIncassa($this, $s, 'marco', $riga, '300.00', '9')->assertSessionHasErrors('unita_cercata_id');
});

it('il credito usato cercando il box paga il box, anche se l\'interno 1 viene prima ed è da pagare', function () {
    $s = b7ipuScenario($this);
    $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $s['piano']->id, 'numero_rata' => 0, 'data_scadenza' => '2026-01-05', 'descrizione' => 'Rata 0', 'importo_totale' => -5000,
        'stato' => 'emessa', 'created_at' => now(), 'updated_at' => now()]);
    $delBox = DB::table('rate_quote')->insertGetId(['rata_id' => $rata, 'anagrafica_id' => $s['persone']['marco']->id, 'immobile_id' => $s['immobili']['box']->id, 'importo' => -5000,
        'importo_pagato' => 0, 'stato' => 'credito', 'data_scadenza' => '2026-01-05', 'created_at' => now(), 'updated_at' => now()]);
    $riga = collect($this->actingAs($this->user)->getJson(route('admin.gestionale.situazione-debitoria', [$s['c'], 'immobile_id' => $s['immobili']['box']->id]))->json('rate'))
        ->firstWhere('rata_padre_id', lcdRata($s, 1));
    $this->actingAs($this->user)->from('/nuovo-incasso')->post(route('admin.gestionale.movimenti-rate.store', $s['c']), [
        'pagante_id' => $s['persone']['marco']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-03-10', 'importo_totale' => '130.00', 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => $riga['id'], 'importo' => '180.00'], ['rata_id' => $delBox, 'importo' => '-50.00']],
        'unita_cercata_id' => $s['immobili']['box']->id,
    ])->assertSessionHasNoErrors();
    expect(b7ipuPagato($s))->toBe(['anna 1' => 0, 'anna 3' => 0, 'marco 1' => 0, 'marco box' => 18000]);
});

it('la parte in più di un incasso cercato per il box resta sul box', function () {
    $s = b7ipuScenario($this);
    $riga = b7ipuRiga($this, $s, ['immobile_id' => $s['immobili']['box']->id]);
    $this->actingAs($this->user)->from('/nuovo-incasso')->post(route('admin.gestionale.movimenti-rate.store', $s['c']), [
        'pagante_id' => $s['persone']['marco']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-03-10', 'importo_totale' => '200.00', 'descrizione' => 'Bonifico',
        'eccedenza' => '20.00', 'dettaglio_pagamenti' => [['rata_id' => $riga['id'], 'importo' => '180.00']], 'unita_cercata_id' => $s['immobili']['box']->id,
    ])->assertSessionHasNoErrors();
    expect(b7ipuPagato($s))->toBe(['anna 1' => 0, 'anna 3' => 0, 'marco 1' => 0, 'marco box' => 20000]);
});
