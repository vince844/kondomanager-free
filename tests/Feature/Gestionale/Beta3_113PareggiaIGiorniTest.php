<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 7 (Coda 1008; decisioni 1231 (1) e 1352 (3)): pareggiare i giorni di una vendita con l'atto in un anno già approvato.
 *
 * Il caso, rifatto a mano prima di leggere il programma: Paola Galli (galli) vende l'Interno 3 a Luca Neri (neri) con l'atto del 15/06/2025; il 2025 è
 * approvato, il 2026 in corso, oggi il 15/03/2026. Nei conti il passaggio vale dal 01/01/2026 e il 2025 resta a Galli (art. 63, co. 5, disp. att. c.c.).
 * Le spese approvate del 2025 dell'Interno 3 nell'ordinaria, nel rendiconto approvato, sono € 1.374,00 (le rate € 1.339,00 più il conguaglio € 35,00); nella
 * straordinaria € 500,00, che non entra. Dal 15/06 al 31/12 compresi: 16 (giugno) + 31 + 31 + 30 + 31 + 30 + 31 = 200 giorni su 365.
 * 137400 × 200 / 365 = 75287,67, cioè 75288 centesimi (€ 752,88). Con «Pareggia i giorni» i saldi del 2026 dell'ordinaria hanno Galli a −75288 (credito) e Neri a
 * +75288 (debito), con il 2025 come esercizio d'origine; di partenza («Restano a Paola Galli») non si scrive niente. Il rendiconto 2025 non cambia.
 * Un atto in un esercizio non chiuso non ha il riquadro: lì il passaggio divide già i giorni con il conguaglio di sempre.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use App\Services\Subentro\GiorniDellAnnoChiuso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Galli sull'Interno 3, Rossi sull'Interno 1; il 2025 approvato con il suo rendiconto, il 2026 in corso; oggi il 15/03/2026. */
function b3pgScenario($test, string $stato2025 = 'approvato'): Beta51Scenario
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 600, '3' => 400])->titolare('1', 'rossi')->titolare('3', 'galli')->gestione('Ordinaria')->gestione('Lavori', 'straordinaria');
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => $stato2025]);
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    $lavori = (int) $s->gestioni['Lavori']['g']->id;
    $riga = fn (string $chi, string $unita, int $gestione, int $a) => ['gestione_id' => $gestione, 'anagrafica_id' => $s->persona($chi)->id, 'immobile_id' => $s->unita[$unita]->id,
        'nome' => ucfirst($chi), 'unita' => 'Int. ' . $unita, 'a' => $a, 'personali' => 0, 'b' => ['quote' => $a, 'totale' => $a], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null];
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => [
            'gestioni' => [['gestione_id' => $ordinaria, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria'], ['gestione_id' => $lavori, 'nome' => 'Lavori', 'tipo' => 'straordinaria']],
            'righe' => [$riga('galli', '3', $ordinaria, 137400), $riga('galli', '3', $lavori, 50000), $riga('rossi', '1', $ordinaria, 205000)],
        ]], 'calcolato_il' => '2026-03-01 10:00:00', 'data_delibera' => '2026-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);

    return $s;
}

function b3pgAnteprima($test, Beta51Scenario $s, string $il = '2025-06-15', array $in = []): array
{
    return $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]),
        array_merge($s->modulo('vendita', '3', 'galli', 'neri', $il), $in))->assertOk()->json();
}

function b3pgRegistra($test, Beta51Scenario $s, array $in = [], string $il = '2025-06-15'): Subentro
{
    $dati = $s->modulo('vendita', '3', 'galli', 'neri', $il) + $in;
    $a = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]), $dati)->assertOk()->json();
    if ($a['cancello']['richiesto'] ?? false) {
        $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto: la vendita registrata nella prova'];
    }
    if (($a['ordinaria']['impronta'] ?? null) !== null) {
        $dati += ['ordinaria_impronta' => $a['ordinaria']['impronta']];
    }
    $r = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['3']]), $dati);
    expect($r->status())->toBeLessThan(400, mb_substr((string) $r->getContent(), 0, 1500));

    return Subentro::where('immobile_id', $s->unita['3']->id)->whereNull('subentro_padre_id')->latest('id')->firstOrFail();
}

it('1008 — l\'atto del 15/06/2025 con il 2025 approvato: il riquadro dice le spese approvate dell\'ordinaria (€ 1.374,00), 200 giorni su 365 e € 752,88, con le frasi della bozza', function () {
    $s = b3pgScenario($this);

    $r = b3pgAnteprima($this, $s);
    $g = $r['rate']['giorni_dell_anno_chiuso'];

    expect($r['riferimento']['entrante_dal'])->toBe('2026-01-01')
        ->and($r['riferimento']['stato_atto'])->toBe('approvato')
        ->and($g['scelta'])->toBe(GiorniDellAnnoChiuso::RESTANO)
        ->and($g['titolo'])->toBe('Il 2025 dell\'ordinaria resta a Galli')
        ->and($g['spese'])->toBe(137400)->and($g['importo'])->toBe(75288)
        ->and($g['frase'])->toBe('Le spese approvate del 2025 dell\'Interno 3 sono € 1.374,00, tutte di Galli. Il rendiconto 2025 non cambia; se il rogito dice che Neri paga i suoi giorni, il conto si pareggia nel 2026.')
        ->and($g['etichetta_restano'])->toBe('Restano a Galli')
        ->and($g['frase_restano'])->toBe('Chi vende resta obbligato fino alla copia dell\'atto (art. 63 disp. att. c.c.).')
        ->and($g['etichetta_pareggia'])->toBe('Pareggia i giorni del 2025 nel 2026')
        ->and($g['frase_pareggia'])->toBe('Dal 15/06 al 31/12 sono 200 giorni su 365: € 752,88 di Neri.')
        ->and($g['titolo_saldi'])->toBe('Nei saldi del 2026, con l\'origine «vendita del 15/06/2025»')
        ->and($g['righe'][0])->toMatchArray(['nome' => 'Galli', 'importo' => -75288, 'segno' => 'credito', 'importo_formattato' => '€ 752,88'])
        ->and($g['righe'][1])->toMatchArray(['nome' => 'Neri', 'importo' => 75288, 'segno' => 'debito'])
        ->and($g['frase_solo_ordinaria'])->toBe('Solo l\'ordinaria: le straordinarie seguono la delibera. Si chiedono con la prossima rata o si vedono nel conguaglio del 2026.')
        ->and($g['frase_cosa_cambia'])->toBe('Il 2025 dell\'ordinaria resta a Galli: le spese approvate del 2025 dell\'Interno 3 sono € 1.374,00, e il rendiconto non cambia.')
        ->and($r['rate']['giorni_dell_anno_chiuso_coppie'])->toHaveCount(1)
        ->and($r['rate']['giorni_dell_anno_chiuso_coppie'][0]['importo'])->toBe(75288);

    $p = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];
    expect($p['scelta'])->toBe('pareggia')
        ->and($p['frase_cosa_cambia'])->toBe('Nei saldi del 2026 dell\'ordinaria: credito € 752,88 a Galli, debito € 752,88 a Neri, con l\'origine «vendita del 15/06/2025». '
            . 'Sono 200 giorni su 365 delle spese approvate del 2025 dell\'Interno 3 (€ 1.374,00). Il rendiconto 2025 non cambia.');
});

it('1008 — di partenza («Restano a chi vende») niente coppia, il 2025 resta a Galli e la scelta sta nel registro', function () {
    $s = b3pgScenario($this);
    $versione = RendicontoVersione::where('esercizio_id', Esercizio::where('nome', 'Esercizio 2025')->value('id'))->firstOrFail()->cifre;

    $p = b3pgRegistra($this, $s);

    expect($p->decorrenza->toDateString())->toBe('2026-01-01')->and($p->data_atto?->toDateString())->toBe('2025-06-15')
        ->and(Saldo::where('subentro_id', $p->id)->count())->toBe(0)
        ->and($p->registro['giorni_dell_anno_chiuso']['scelta'])->toBe('restano')
        ->and($p->registro['giorni_dell_anno_chiuso']['importo'])->toBe(75288)
        ->and(Esercizio::where('nome', 'Esercizio 2025')->value('stato'))->toBe('approvato')
        ->and(RendicontoVersione::where('esercizio_id', Esercizio::where('nome', 'Esercizio 2025')->value('id'))->firstOrFail()->cifre)->toEqual($versione);
});

it('1008 — «Pareggia i giorni»: Galli −75288 e Neri +75288 nei saldi del 2026 dell\'ordinaria con il 2025 come origine, le straordinarie fuori, il 2025 non cambia', function () {
    $s = b3pgScenario($this);
    $e25 = Esercizio::where('nome', 'Esercizio 2025')->firstOrFail();
    $versione = RendicontoVersione::where('esercizio_id', $e25->id)->firstOrFail()->cifre;

    $p = b3pgRegistra($this, $s, ['giorni_dell_anno_chiuso' => 'pareggia', 'giorni_dell_anno_chiuso_nota' => 'Il rogito divide le spese dell\'anno']);

    $righe = Saldo::where('subentro_id', $p->id)->get();
    expect($righe)->toHaveCount(2)
        ->and($righe->sum('saldo_iniziale'))->toBe(0)
        ->and((int) $righe->firstWhere('anagrafica_id', $s->persona('galli')->id)->saldo_iniziale)->toBe(-75288)
        ->and((int) $righe->firstWhere('anagrafica_id', $s->persona('neri')->id)->saldo_iniziale)->toBe(75288)
        ->and($righe->pluck('esercizio_id')->unique()->all())->toBe([$s->e->id])
        ->and($righe->pluck('esercizio_origine_id')->unique()->all())->toBe([$e25->id])
        ->and($righe->pluck('gestione_id')->unique()->all())->toBe([$s->gestioni['Ordinaria']['g']->id])
        ->and($righe->pluck('immobile_id')->unique()->all())->toBe([$s->unita['3']->id])
        ->and($righe->first()->descrizione)->toContain('vendita del 15/06/2025')
        ->and($p->fresh()->registro['giorni_dell_anno_chiuso']['saldi'])->toHaveCount(2)
        ->and($p->fresh()->registro['giorni_dell_anno_chiuso']['nota'])->toBe('Il rogito divide le spese dell\'anno')
        ->and($e25->fresh()->stato)->toBe('approvato')
        ->and(RendicontoVersione::where('esercizio_id', $e25->id)->firstOrFail()->cifre)->toEqual($versione);
    // La nota sta nel perché della riga del registro delle modifiche.
    $perche = DB::table('registro_modifiche')->where('oggetto_id', $p->id)->orderByDesc('id')->value('perche');
    expect((string) $perche)->toContain('Il rogito divide le spese dell\'anno');
});

it('1008 — annullare il passaggio toglie anche la coppia dei giorni', function () {
    $s = b3pgScenario($this);
    $p = b3pgRegistra($this, $s, ['giorni_dell_anno_chiuso' => 'pareggia']);
    expect(Saldo::where('subentro_id', $p->id)->count())->toBe(2);

    $s->annulla('3')->assertRedirect()->assertSessionHasNoErrors();

    expect(Saldo::where('condominio_id', $s->c->id)->count())->toBe(0);
});

it('1008 — le due righe dei giorni sono fra le righe delle scelte del passaggio (`saldiDelleScelte`), che «Annulla il conguaglio» e lo storico tengono fuori dal conguaglio', function () {
    $s = b3pgScenario($this);
    $p = b3pgRegistra($this, $s, ['giorni_dell_anno_chiuso' => 'pareggia']);

    expect($p->saldiDelleScelte())->toHaveCount(2)
        ->and($p->fresh()->saldiDelleScelte())->toEqual(Saldo::where('subentro_id', $p->id)->pluck('id')->map(fn ($i) => (int) $i)->all());
});

it('1008 — un atto in un esercizio non chiuso (il 10/02/2026 con il 2026 in corso) non ha il riquadro: i giorni li divide già il conguaglio di sempre', function () {
    $s = b3pgScenario($this);

    $r = b3pgAnteprima($this, $s, '2026-02-10');

    expect($r['rate']['giorni_dell_anno_chiuso'])->toBeNull()->and($r['riferimento']['data_atto'])->toBeNull();
});

it('1008 — senza il rendiconto approvato del 2025 (nessuna versione) non c\'è la base e il riquadro non compare', function () {
    $s = b3pgScenario($this);
    RendicontoVersione::query()->delete();

    expect(b3pgAnteprima($this, $s)['rate']['giorni_dell_anno_chiuso'])->toBeNull();
});

it('1008 — il 2025 e il 2026 chiusi con il passaggio nel 2027: una coppia per anno, il 2025 dai suoi giorni e il 2026 intero, origine ciascuno nel proprio anno', function () {
    $s = b3pgScenario($this);
    // Il 2026 diventa approvato con le sue spese (Galli € 1.200,00 sull'Interno 3), e il 2027 è l'in corso.
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'approvato']);
    $e27 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $e27->id, 'gestione_id' => $ordinaria, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => ['gestioni' => [['gestione_id' => $ordinaria, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria']],
            'righe' => [['gestione_id' => $ordinaria, 'anagrafica_id' => $s->persona('galli')->id, 'immobile_id' => $s->unita['3']->id, 'nome' => 'Galli', 'unita' => 'Int. 3', 'a' => 120000,
                'personali' => 0, 'b' => ['totale' => 120000], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null]]]],
        'calcolato_il' => '2027-03-01 10:00:00', 'data_delibera' => '2027-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);
    $this->travelTo('2027-03-20 10:00:00');

    $g = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];

    // 2025: € 752,88; 2026 intero: € 1.200,00; in tutto € 1.952,88.
    expect(array_column($g['esercizi'], 'importo'))->toBe([75288, 120000])
        ->and($g['importo'])->toBe(195288)
        ->and($g['titolo'])->toBe('Il 2025 e il 2026 dell\'ordinaria restano a Galli')
        ->and($g['etichetta_pareggia'])->toBe('Pareggia i giorni del 2025 e del 2026 nel 2027')
        // Con più anni i verbi sono al plurale (dicevano «I rendiconti 2025 e 2026 non cambia» e «Il 2025 e il 2026 dell'ordinaria resta a Galli»).
        ->and($g['frase'])->toContain('. I rendiconti 2025 e 2026 non cambiano; se il rogito')
        ->and($g['frase_cosa_cambia'])->toEndWith(' I rendiconti 2025 e 2026 non cambiano.');
    expect(b3pgAnteprima($this, $s, '2025-06-15')['rate']['giorni_dell_anno_chiuso']['frase_cosa_cambia'])
        ->toStartWith('Il 2025 e il 2026 dell\'ordinaria restano a Galli: le spese approvate del 2025 e del 2026')->toEndWith(', e i rendiconti non cambiano.');

    $p = b3pgRegistra($this, $s, ['giorni_dell_anno_chiuso' => 'pareggia']);
    $righe = Saldo::where('subentro_id', $p->id)->get();
    expect($righe)->toHaveCount(4)->and($righe->sum('saldo_iniziale'))->toBe(0)
        ->and($righe->pluck('esercizio_id')->unique()->all())->toBe([$e27->id])
        ->and($righe->where('anagrafica_id', $s->persona('neri')->id)->pluck('saldo_iniziale', 'esercizio_origine_id')->map(fn ($v) => (int) $v)->all())
        ->toBe([Esercizio::where('nome', 'Esercizio 2025')->value('id') => 75288, $s->e->id => 120000]);
});

it('1008 — il modulo non manda la scelta fuori dalla vendita: la successione la rifiuta', function () {
    $s = b3pgScenario($this);
    $s->persona('anna');

    $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]),
        $s->modulo('successione', '3', 'galli', null, '2026-02-10', ['eredi' => ['anna' => 100], 'riferimento' => 'anna']) + ['giorni_dell_anno_chiuso' => 'pareggia'])
        ->assertStatus(422)->assertJsonValidationErrors('giorni_dell_anno_chiuso');
});

// ---- L'estensione del 12/12/2026 (decisione 1352 (3) ampliata): le spese una per una, «a giorni» o «alla data» -----------------------------------------------------

/**
 * Il 2025 con le spese vere (scritture sulle voci), come nel condominio di prova: Interno 3 al 30 % di «Proprietà generale» (700/300 con l'Interno 1) e al 40 %
 * di «Scale» (600/400). Pulizie 4 × € 327,50 (31/03, 30/06, 30/09, 15/12), Luce 5 × € 230,00 (10/02, 10/04, 10/06, 10/08, 10/10), Assicurazione € 900,00 (15/01),
 * Ascensorino € 620,00 (20/05), Cancello € 450,00 (20/09, Scale). Quote dell'Interno 3: Pulizie 4 × 9825, Luce 5 × 6900, Assicurazione 27000, Ascensorino 18600,
 * Cancello 18000: in tutto 137400. Il resto è come il caso sopra: atto del 15/06/2025, 200 giorni su 365.
 *
 * Le cifre rifatte a mano. Tutto a giorni: 137400 × 200 / 365 = 75287,67 → 75288. Con Ascensorino e Cancello «alla data»: Ascensorino è del 20/05, prima dell'atto,
 * e resta a Galli (0); Cancello è del 20/09, dopo l'atto, va tutta a Neri (18000); le altre a giorni: (39300 + 34500 + 27000) = 100800 × 200 / 365 = 55232,88;
 * 55232,88 + 18000 = 73232,88 → 73233 (€ 732,33). Le righe a giorni, con i resti più grandi: Assicurazione 27000 × 200/365 = 14794,52 → 14794; Luce 6900 × 200/365 =
 * 3780,82 → 3781 (cinque righe); Pulizie 9825 × 200/365 = 5383,56 → 5383 + 1 alle prime due: 5384, 5384, 5383, 5383. Somma a giorni 55233, con Cancello 73233.
 */
function b3pgConLeSpese($test): Beta51Scenario
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 700, '3' => 300])->tabella('Scale', ['1' => 600, '3' => 400])->titolare('1', 'rossi')->titolare('3', 'galli')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'approvato']);
    $g = $s->gestioni['Ordinaria']['g'];
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $e25->id, 'gestione_id' => $g->id, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['Pulizie' => 'Proprietà', 'Luce' => 'Proprietà', 'Assicurazione' => 'Proprietà', 'Ascensorino' => 'Proprietà', 'Cancello' => 'Scale'] as $voce => $tabella) {
        $s->voce('Ordinaria', $voce, 100000, [$tabella => 100]);
    }
    $contabile = (int) DB::table('conti_contabili')->where('condominio_id', $s->c->id)->value('id');
    $spese = [
        ['Pulizie', '2025-03-31', 32750], ['Pulizie', '2025-06-30', 32750], ['Pulizie', '2025-09-30', 32750], ['Pulizie', '2025-12-15', 32750],
        ['Luce', '2025-02-10', 23000], ['Luce', '2025-04-10', 23000], ['Luce', '2025-06-10', 23000], ['Luce', '2025-08-10', 23000], ['Luce', '2025-10-10', 23000],
        ['Assicurazione', '2025-01-15', 90000], ['Ascensorino', '2025-05-20', 62000], ['Cancello', '2025-09-20', 45000],
    ];
    foreach ($spese as $n => [$voce, $data, $importo]) {
        $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'gestione_id' => $g->id, 'numero_protocollo' => 'PRO-' . $n,
            'data_registrazione' => $data, 'data_competenza' => $data, 'causale' => "Ft. {$voce} {$data}", 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $contabile, 'voce_spesa_id' => $s->voci[$voce]['conto']->id, 'tipo_riga' => 'dare', 'importo' => $importo,
            'created_at' => now(), 'updated_at' => now()]);
    }
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => ['gestioni' => [['gestione_id' => $g->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria']],
            'righe' => [['gestione_id' => $g->id, 'anagrafica_id' => $s->persona('galli')->id, 'immobile_id' => $s->unita['3']->id, 'nome' => 'Galli', 'unita' => 'Int. 3', 'a' => 137400,
                'personali' => 0, 'b' => ['totale' => 137400], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null]]]],
        'calcolato_il' => '2026-03-01 10:00:00', 'data_delibera' => '2026-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);

    return $s;
}

it('1008 spese — tutto a giorni: € 752,88; le 12 spese con la quota dell\'unità e le cifre di chi compra che sommano il totale', function () {
    $s = b3pgConLeSpese($this);

    $g = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];

    expect($g['importo'])->toBe(75288)->and($g['spese'])->toBe(137400)->and($g['frase_pareggia'])->toBe('Dal 15/06 al 31/12 sono 200 giorni su 365: € 752,88 di Neri.')
        ->and($g['spese_titolo'])->toBe('Le spese del 2025 dell\'Interno 3 (12)')
        ->and($g['righe_spese'])->toHaveCount(12)->and($g['alla_data'])->toBe([]);
    $per = collect($g['righe_spese'])->groupBy('voce');
    expect($per['Pulizie']->pluck('quota')->all())->toBe([9825, 9825, 9825, 9825])
        ->and($per['Pulizie']->pluck('di_chi_compra')->all())->toBe([5384, 5384, 5383, 5383])
        ->and($per['Luce']->pluck('di_chi_compra')->all())->toBe([3781, 3781, 3781, 3781, 3781])
        ->and($per['Assicurazione']->pluck('di_chi_compra')->all())->toBe([14794])
        ->and($per['Ascensorino']->pluck('quota')->all())->toBe([18600])->and($per['Cancello']->pluck('quota')->all())->toBe([18000])
        ->and(collect($g['righe_spese'])->sum('di_chi_compra'))->toBe(75288);
});

it('1008 spese — Ascensorino e Cancello «alla data»: € 732,33, Ascensorino resta a Galli (prima dell\'atto) e Cancello va a Neri (dopo)', function () {
    $s = b3pgConLeSpese($this);
    $base = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso']['righe_spese'];
    $alla = collect($base)->whereIn('voce', ['Ascensorino', 'Cancello'])->pluck('id')->all();

    $g = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia', 'giorni_alla_data' => $alla])['rate']['giorni_dell_anno_chiuso'];

    expect($g['importo'])->toBe(73233)->and($g['importo_formattato'])->toBe('€ 732,33')
        ->and($g['frase_pareggia'])->toBe('€ 732,33 di Neri: a giorni, e 2 spese alla loro data.')
        ->and($g['alla_data'])->toEqualCanonicalizing($alla)
        ->and(collect($g['righe_spese'])->sum('di_chi_compra'))->toBe(73233)
        ->and(collect($g['righe_spese'])->firstWhere('voce', 'Ascensorino'))->toMatchArray(['modo' => 'alla_data', 'di_chi_compra' => 0, 'dove' => 'prima dell\'atto: di Galli'])
        ->and(collect($g['righe_spese'])->firstWhere('voce', 'Cancello'))->toMatchArray(['modo' => 'alla_data', 'di_chi_compra' => 18000, 'dove' => 'dopo l\'atto: di Neri']);

    $p = b3pgRegistra($this, $s, ['giorni_dell_anno_chiuso' => 'pareggia', 'giorni_alla_data' => $alla]);
    $righe = Saldo::where('subentro_id', $p->id)->get();
    expect((int) $righe->firstWhere('anagrafica_id', $s->persona('neri')->id)->saldo_iniziale)->toBe(73233)
        ->and((int) $righe->firstWhere('anagrafica_id', $s->persona('galli')->id)->saldo_iniziale)->toBe(-73233)
        ->and($p->fresh()->registro['giorni_dell_anno_chiuso']['alla_data'])->toEqualCanonicalizing($alla);
});

it('1008 spese — una fattura con il periodo di competenza si divide sui giorni di quel periodo dopo l\'atto', function () {
    $s = b3pgConLeSpese($this);
    // L'Assicurazione (€ 900,00, quota 27000) copre dal 01/04/2025 al 31/03/2026, 365 giorni: dopo il 15/06/2025 restano dal 15/06/2025 al 31/03/2026 = 290 giorni.
    // 27000 × 290 / 365 = 21452,05 (al posto di 14794,52 a giorni dell'anno): il totale diventa 75287,67 − 14794,52 + 21452,05 = 81945,20 → 81945.
    $scrittura = (int) DB::table('scritture_contabili')->where('causale', 'like', 'Ft. Assicurazione%')->value('id');
    $fattura = DB::table('fatture_passive')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => Esercizio::where('nome', 'Esercizio 2025')->value('id'),
        'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'fornitore_id' => DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Assicuratore Prova', 'created_at' => now(), 'updated_at' => now()]),
        'tipo_documento' => 'fattura', 'numero_documento' => 'A-1', 'data_documento' => '2025-01-15', 'data_scadenza' => '2025-02-15', 'competenza_dal' => '2025-04-01', 'competenza_al' => '2026-03-31',
        'importo_imponibile' => 90000, 'importo_iva' => 0, 'totale_documento' => 90000, 'netto_a_pagare' => 90000, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $fattura, 'scrittura_contabile_id' => $scrittura, 'importo_allocato' => 90000, 'tipo' => 'competenza', 'created_at' => now(), 'updated_at' => now()]);

    $g = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];

    expect($g['importo'])->toBe(81945)
        ->and(collect($g['righe_spese'])->firstWhere('voce', 'Assicurazione')['di_chi_compra'])->toBe(21452);
});

it('1008 spese — una spesa «alla data» che non è dell\'anno, dell\'ordinaria e dell\'unità si rifiuta con 422', function () {
    $s = b3pgConLeSpese($this);

    $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]),
        $s->modulo('vendita', '3', 'galli', 'neri', '2025-06-15') + ['giorni_dell_anno_chiuso' => 'pareggia', 'giorni_alla_data' => [999999999]])
        ->assertStatus(422)->assertJsonValidationErrors('giorni_alla_data');
});

// ---- Correzioni dello scettico, 12/12/2026: la pertinenza e il ripiego detto ------------------------------------------------------------------------------------

/**
 * Interno 3 con il box B (pertinenza), entrambi di Galli; «Proprietà» 600 / 300 / 100 su mille: l'Interno 3 paga il 30 %, il box il 10 %. Due voci, Luce
 * (due fatture da € 230,00: 10/06 e 10/10) e Assicurazione (€ 900,00 del 15/01). Quote dell'Interno 3: Luce 6900 × 2, Assicurazione 27000, in tutto 40800; del
 * box: Luce 2300 × 2, Assicurazione 9000, in tutto 13600. Atto del 15/06/2025, 200 giorni su 365.
 *
 * Rifatto a mano. Interno 3: 40800 × 200 / 365 = 22356,16 → 22356; box: 13600 × 200 / 365 = 7452,05 → 7452; insieme 29808 (€ 298,08). Ogni spesa compare una
 * volta sola, con le quote delle due unità sommate: Luce 6900 + 2300 = 9200 (due righe), Assicurazione 27000 + 9000 = 36000: tre righe, non sei. Le cifre di chi
 * compra, con i resti più grandi dentro ogni unità: Interno 3 Luce 3781 + 3781, Assicurazione 14794; box Luce 1260 + 1260, Assicurazione 4932; sommate: Luce 5041 ×
 * 2, Assicurazione 19726 (5041 + 5041 + 19726 = 29808). Con la Luce del 10/06 «alla data» (prima dell'atto, resta a Galli): Interno 3 3780,82 + 14794,52 =
 * 18575,34 → 18575; box 1260,27 + 4931,51 = 6191,78 → 6192; in tutto 24767.
 */
function b3pgConLaPertinenza($test): Beta51Scenario
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->pertinenza('B', '3')->tabella('Proprietà', ['1' => 600, '3' => 300, 'B' => 100])->titolare('1', 'rossi')->titolare('3', 'galli')->titolare('B', 'galli')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'approvato']);
    $g = $s->gestioni['Ordinaria']['g'];
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $e25->id, 'gestione_id' => $g->id, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['Luce', 'Assicurazione'] as $voce) {
        $s->voce('Ordinaria', $voce, 100000, ['Proprietà' => 100]);
    }
    $contabile = (int) DB::table('conti_contabili')->where('condominio_id', $s->c->id)->value('id');
    foreach ([['Luce', '2025-06-10', 23000], ['Luce', '2025-10-10', 23000], ['Assicurazione', '2025-01-15', 90000]] as $n => [$voce, $data, $importo]) {
        $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'gestione_id' => $g->id, 'numero_protocollo' => 'PRP-' . $n,
            'data_registrazione' => $data, 'data_competenza' => $data, 'causale' => "Ft. {$voce} {$data}", 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $contabile, 'voce_spesa_id' => $s->voci[$voce]['conto']->id, 'tipo_riga' => 'dare', 'importo' => $importo,
            'created_at' => now(), 'updated_at' => now()]);
    }
    $riga = fn (string $u, int $a) => ['gestione_id' => $g->id, 'anagrafica_id' => $s->persona('galli')->id, 'immobile_id' => $s->unita[$u]->id, 'nome' => 'Galli', 'unita' => 'Int. ' . $u, 'a' => $a,
        'personali' => 0, 'b' => ['totale' => $a], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null];
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => ['gestioni' => [['gestione_id' => $g->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria']], 'righe' => [$riga('3', 40800), $riga('B', 13600)]]],
        'calcolato_il' => '2026-03-01 10:00:00', 'data_delibera' => '2026-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);

    return $s;
}

it('1008 pertinenze — la vendita dell\'Interno 3 con il box: ogni spesa una riga sola (3, non 6), quote sommate, id unici, € 298,08', function () {
    $s = b3pgConLaPertinenza($this);

    $g = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia', 'pertinenze' => [$s->unita['B']->id]])['rate']['giorni_dell_anno_chiuso'];

    $ids = array_column($g['righe_spese'], 'id');
    expect($g['importo'])->toBe(29808)->and($g['righe_spese'])->toHaveCount(3)->and(array_unique($ids))->toHaveCount(3)
        ->and($g['spese_titolo'])->toBe('Le spese del 2025 delle unità «Interno 3» e «Box B» (3)')
        ->and(collect($g['righe_spese'])->where('voce', 'Luce')->pluck('quota')->all())->toBe([9200, 9200])
        ->and(collect($g['righe_spese'])->where('voce', 'Luce')->pluck('di_chi_compra')->all())->toBe([5041, 5041])
        ->and(collect($g['righe_spese'])->firstWhere('voce', 'Assicurazione'))->toMatchArray(['quota' => 36000, 'di_chi_compra' => 19726])
        ->and(collect($g['righe_spese'])->sum('di_chi_compra'))->toBe(29808)->and($g['spese_totale'])->toBe(54400)->and($g['spese_ripiego'])->toBeNull();

    // Una spesa «alla data» vale per tutte e due le unità: la Luce del 10/06 è prima dell'atto e resta a Galli.
    $luce = collect($g['righe_spese'])->firstWhere('data', '2025-06-10');
    $g2 = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia', 'pertinenze' => [$s->unita['B']->id], 'giorni_alla_data' => [$luce['id']]])['rate']['giorni_dell_anno_chiuso'];
    expect($g2['importo'])->toBe(24767)->and(collect($g2['righe_spese'])->firstWhere('id', $luce['id']))->toMatchArray(['modo' => 'alla_data', 'di_chi_compra' => 0, 'dove' => 'prima dell\'atto: di Galli']);
});

it('1008 ripiego — senza le registrazioni delle spese la cifra è a giorni sul totale e il riquadro lo dice', function () {
    $s = b3pgScenario($this);

    $g = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];

    expect($g['importo'])->toBe(75288)->and($g['righe_spese'])->toBe([])
        ->and($g['spese_ripiego'])->toBe('Le spese una per una non si possono mostrare: mancano le registrazioni delle spese del 2025. La cifra è divisa a giorni sul totale.');
});

it('1008 ripiego — le quote che non tornano con il rendiconto approvato, e una voce con più note di credito che spese, lo dicono', function () {
    $s = b3pgConLeSpese($this);
    $ok = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];
    expect($ok['spese_ripiego'])->toBeNull();

    // Le quote non tornano: la riga `a` approvata è di € 1,00 in più.
    $v = RendicontoVersione::where('condominio_id', $s->c->id)->firstOrFail();
    $cifre = $v->cifre;
    $cifre['conguaglio']['righe'][0]['a'] = 137500;
    $v->update(['cifre' => $cifre]);
    $g = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];
    expect($g['righe_spese'])->toBe([])->and($g['spese_ripiego'])->toBe('Le spese una per una non si possono mostrare: non tornano con il rendiconto approvato del 2025. La cifra è divisa a giorni sul totale.');

    // Una voce con più note di credito che spese: l'unica riga del Cancello diventa a credito.
    $cifre['conguaglio']['righe'][0]['a'] = 137400;
    $v->update(['cifre' => $cifre]);
    DB::table('righe_scritture')->where('voce_spesa_id', $s->voci['Cancello']['conto']->id)->update(['tipo_riga' => 'avere']);
    $g = b3pgAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];
    expect($g['righe_spese'])->toBe([])->and($g['spese_ripiego'])->toBe('Le spese una per una non si possono mostrare: una voce del 2025 ha più note di credito che spese. La cifra è divisa a giorni sul totale.');
});

it('l\'anno approvato che sta in due anni: «L\'«Esercizio 2024/2025» dell\'ordinaria resta a Paola Galli» (Coda 1243)', function () {
    $s = b3pgScenario($this);
    Esercizio::where('nome', 'Esercizio 2025')->update(['nome' => 'Esercizio 2024/2025', 'data_inizio' => '2024-07-01', 'data_fine' => '2025-12-31']);
    $g = b3pgAnteprima($this, $s)['rate']['giorni_dell_anno_chiuso'];

    expect($g['titolo'])->toStartWith('L\'«Esercizio 2024/2025» dell\'ordinaria resta a ')
        ->and(json_encode($g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toContain('l rendiconto dell\'«Esercizio 2024/2025»')->not->toMatch('/\b(il|nel|del|rendiconto) «Esercizio/iu');
});
