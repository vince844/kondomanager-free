<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.4, Coda 1100: «Pareggia i giorni» quando chi vende era entrato a metà dell'anno dell'atto.
 *
 * Il caso, rifatto a mano prima di leggere il programma: Verdi è proprietaria dell'Interno 3 fino al 31/03/2025; Galli dal 01/04/2025, e vende a Neri
 * con l'atto del 01/10/2025. Il 2025 è approvato, il 2026 in corso, oggi il 15/03/2026. Nel rendiconto approvato del 2025 le spese dell'ordinaria
 * dell'Interno 3 di Galli sono € 1.000,00: sono le spese dei suoi giorni, dal 01/04 al 31/12, cioè 30 + 31 + 30 + 31 + 31 + 30 + 31 + 30 + 31 = 275.
 * Dopo l'atto, dal 01/10 al 31/12, i giorni sono 31 + 30 + 31 = 92. La parte di Neri è 100000 × 92 / 275 = 33454,5 centesimi, cioè € 334,55
 * (mezzo centesimo in su). Su 365 giorni verrebbe 100000 × 92 / 365 = 25205,48, € 252,05: troppo poco, perché i giorni di Verdi non sono nella riga
 * di Galli. Con chi vende titolare tutto l'anno la cifra non cambia (la prova della 1.13.0-beta.3, `Beta3_113PareggiaIGiorniTest`).
 * Cifre in centesimi; segno positivo = debito.
 */

use App\Models\Esercizio;
use Carbon\CarbonImmutable;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Verdi sull'Interno 3 fino al 31/03/2025, Galli dal 01/04/2025, Rossi sull'Interno 1; il 2025 approvato con il suo rendiconto, il 2026 in corso. */
function pmaScenario($test, string $galliDal = '2025-04-01', int $speseGalli = 100000, bool $conVerdi = true): Beta51Scenario
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 600, '3' => 400])->titolare('1', 'rossi')->titolare('3', 'galli', 'proprietario', 100, $galliDal)
        ->gestione('Ordinaria');
    // Prima di Galli, Verdi: la sua riga finisce il giorno prima.
    if ($conVerdi && $galliDal > '2019-01-01') {
        $s->titolare('3', 'verdi');
        DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['3']->id)->where('anagrafica_id', $s->persona('verdi')->id)
            ->update(['data_fine' => CarbonImmutable::parse($galliDal)->subDay()->toDateString()]);
    }
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'approvato']);
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    // `giorni`: i giorni che la riga copre, chiesti al rendiconto (`ConguaglioDelRendiconto::giorniDelleRighe`, quello che li scrive nella versione); null è
    // l'anno intero. Con Verdi chiusa il 31/03 Galli ha 275 giorni; senza chi c'era prima la riga di Galli vale da sempre (il censimento), e i giorni sono null.
    $giorniDi = fn (string $chi): ?int => app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->giorniDelleRighe($e25, [(int) $s->unita['3']->id])[$s->persona($chi)->id][$s->unita['3']->id]['giorni'] ?? null;
    $riga = fn (string $chi, string $unita, int $a, ?int $giorni = null) => ['gestione_id' => $ordinaria, 'anagrafica_id' => $s->persona($chi)->id, 'immobile_id' => $s->unita[$unita]->id,
        'nome' => ucfirst($chi), 'unita' => 'Int. ' . $unita, 'giorni' => $giorni, 'giorni_per_ruolo' => [], 'a' => $a, 'personali' => 0, 'b' => ['quote' => $a, 'totale' => $a], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null];
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => [
            'gestioni' => [['gestione_id' => $ordinaria, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria']],
            // Verdi, 90 giorni: € 1.327,27 l'anno dell'unità × 90 / 365 = € 327,27; Galli, 275 giorni: € 1.000,00.
            'righe' => [...($conVerdi && $galliDal > '2019-01-01' ? [$riga('verdi', '3', 32727, $giorniDi('verdi'))] : []), $riga('galli', '3', $speseGalli, $giorniDi('galli')), $riga('rossi', '1', 205000)],
        ]], 'calcolato_il' => '2026-03-01 10:00:00', 'data_delibera' => '2026-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);

    return $s;
}

function pmaAnteprima($test, Beta51Scenario $s, array $in = []): array
{
    return $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]),
        array_merge($s->modulo('vendita', '3', 'galli', 'neri', '2025-10-01'), $in))->assertOk()->json();
}

it('1100 — Galli entrata il 01/04/2025 vende il 01/10/2025: la parte di Neri è sui 275 giorni di Galli, € 334,55, non sui 365 dell\'anno', function () {
    $s = pmaScenario($this);

    $g = pmaAnteprima($this, $s)['rate']['giorni_dell_anno_chiuso'];

    expect($g['spese'])->toBe(100000)
        ->and($g['importo'])->toBe(33455)
        ->and($g['esercizi'][0])->toMatchArray(['giorni' => 92, 'totale_giorni' => 275, 'importo' => 33455])
        ->and($g['frase_pareggia'])->toBe('Dal 01/10 al 31/12 sono 92 dei 275 giorni di Galli: € 334,55 di Neri.');

    $p = pmaAnteprima($this, $s, ['giorni_dell_anno_chiuso' => 'pareggia'])['rate']['giorni_dell_anno_chiuso'];
    expect($p['frase_cosa_cambia'])->toBe('Nei saldi del 2026 dell\'ordinaria: credito € 334,55 a Galli, debito € 334,55 a Neri, con l\'origine «vendita del 01/10/2025». '
        . 'Sono 92 dei 275 giorni di Galli, sulle sue spese approvate del 2025 dell\'Interno 3 (€ 1.000,00). Il rendiconto 2025 non cambia.');
});

it('1100 — con «Pareggia» la coppia nei saldi del 2026 è di € 334,55: Galli a credito, Neri a debito, con il 2025 come origine', function () {
    $s = pmaScenario($this);
    $dati = $s->modulo('vendita', '3', 'galli', 'neri', '2025-10-01') + ['giorni_dell_anno_chiuso' => 'pareggia'];
    $a = pmaAnteprima($this, $s, ['giorni_dell_anno_chiuso' => 'pareggia']);
    if ($a['cancello']['richiesto'] ?? false) {
        $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto: la vendita registrata nella prova'];
    }
    if (($a['ordinaria']['impronta'] ?? null) !== null) {
        $dati += ['ordinaria_impronta' => $a['ordinaria']['impronta']];
    }
    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['3']]), $dati);
    expect($r->status())->toBeLessThan(400, mb_substr((string) $r->getContent(), 0, 1500));
    $p = Subentro::where('immobile_id', $s->unita['3']->id)->whereNull('subentro_padre_id')->latest('id')->firstOrFail();
    $e25 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2025')->value('id');

    $righe = Saldo::where('subentro_id', $p->id)->get();
    expect($righe)->toHaveCount(2)
        ->and((int) $righe->firstWhere('anagrafica_id', $s->persona('galli')->id)->saldo_iniziale)->toBe(-33455)
        ->and((int) $righe->firstWhere('anagrafica_id', $s->persona('neri')->id)->saldo_iniziale)->toBe(33455)
        ->and($righe->pluck('esercizio_origine_id')->unique()->map(fn ($id) => (int) $id)->all())->toBe([(int) $e25]);
});

it('1100 — con chi vende titolare da prima del 2025 la frazione resta sull\'anno intero: 92 giorni su 365', function () {
    $s = pmaScenario($this, '2019-01-01', 137400);

    $g = pmaAnteprima($this, $s)['rate']['giorni_dell_anno_chiuso'];

    // 137400 × 92 / 365 = 34632,33: € 346,32.
    expect($g['importo'])->toBe(34632)
        ->and($g['esercizi'][0])->toMatchArray(['giorni' => 92, 'totale_giorni' => 365])
        ->and($g['frase_pareggia'])->toBe('Dal 01/10 al 31/12 sono 92 giorni su 365: € 346,32 di Neri.');
});

it('1100 — Galli con la riga dal 01/04 ma contata dal consuntivo per tutto l\'anno (il censimento a metà anno, senza chi c\'era prima): resta l\'anno intero, € 252,05', function () {
    // Il consuntivo conta «da sempre» una riga senza un predecessore chiuso (`RisolutoreTitolari::periodoEffettivo`), e la riga approvata non porta
    // giorni: la spesa di Galli è quella dell'anno intero, e la frazione sta sui 365 giorni. 100000 × 92 / 365 = 25205,48: € 252,05.
    $s = pmaScenario($this, conVerdi: false);

    $g = pmaAnteprima($this, $s)['rate']['giorni_dell_anno_chiuso'];

    expect($g['importo'])->toBe(25205)
        ->and($g['esercizi'][0])->toMatchArray(['giorni' => 92, 'totale_giorni' => 365])
        ->and($g['frase_pareggia'])->toBe('Dal 01/10 al 31/12 sono 92 giorni su 365: € 252,05 di Neri.');
});

/** Come lo scenario delle spese della 1.13.0-beta.3 (`b3pgConLeSpese`), con Galli entrata il 01/04/2025 dopo Verdi: la quota di Galli la calcola il consuntivo. */
function pmaConLeSpese($test): array
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 700, '3' => 300])->titolare('1', 'rossi')->titolare('3', 'verdi')->titolare('3', 'galli', 'proprietario', 100, '2025-04-01')
        ->gestione('Ordinaria');
    DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['3']->id)->where('anagrafica_id', $s->persona('verdi')->id)->update(['data_fine' => '2025-03-31']);
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'approvato']);
    $g = $s->gestioni['Ordinaria']['g'];
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $e25->id, 'gestione_id' => $g->id, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['Pulizie', 'Luce', 'Assicurazione'] as $voce) {
        $s->voce('Ordinaria', $voce, 100000, ['Proprietà' => 100]);
    }
    $contabile = (int) DB::table('conti_contabili')->where('condominio_id', $s->c->id)->value('id');
    $spese = [['Pulizie', '2025-03-31', 32750], ['Pulizie', '2025-06-30', 32750], ['Pulizie', '2025-09-30', 32750], ['Pulizie', '2025-12-15', 32750],
        ['Luce', '2025-02-10', 23000], ['Luce', '2025-08-10', 23000], ['Assicurazione', '2025-01-15', 90000]];
    foreach ($spese as $n => [$voce, $data, $importo]) {
        $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'gestione_id' => $g->id, 'numero_protocollo' => 'PRO-' . $n,
            'data_registrazione' => $data, 'data_competenza' => $data, 'causale' => "Ft. {$voce} {$data}", 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $contabile, 'voce_spesa_id' => $s->voci[$voce]['conto']->id, 'tipo_riga' => 'dare', 'importo' => $importo,
            'created_at' => now(), 'updated_at' => now()]);
    }
    // La spesa di Galli e i suoi giorni come li scrive il rendiconto: la somma delle sue quote nel consuntivo, e i giorni dal rendiconto (275, dal 01/04 al 31/12).
    $voci = (array) (app(\App\Services\Gestionale\ConsuntivoPerPersona::class)->perEsercizio($e25)['persone'][$g->id][$s->persona('galli')->id][$s->unita['3']->id]['voci'] ?? []);
    $a = (int) array_sum($voci);
    $giorni = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->giorniDelleRighe($e25, [(int) $s->unita['3']->id])[$s->persona('galli')->id][$s->unita['3']->id]['giorni'] ?? null;
    expect($giorni)->toBe(275);
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => ['gestioni' => [['gestione_id' => $g->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria']],
            'righe' => [['gestione_id' => $g->id, 'anagrafica_id' => $s->persona('galli')->id, 'immobile_id' => $s->unita['3']->id, 'nome' => 'Galli', 'unita' => 'Int. 3', 'giorni' => $giorni,
                'giorni_per_ruolo' => [], 'a' => $a, 'personali' => 0, 'b' => ['totale' => $a], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null]]]],
        'calcolato_il' => '2026-03-01 10:00:00', 'data_delibera' => '2026-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);

    return [$s, $a];
}

it('1100 spese — spesa per spesa, con Galli entrata il 01/04: ogni sua quota si divide sui suoi 275 giorni, e il totale è quello della riga, a × 92 / 275', function () {
    [$s, $a] = pmaConLeSpese($this);
    // Le quote di Galli sono dei suoi giorni: il consuntivo le ha già tolte a Verdi. Gennaio–marzo non sono di Galli, e a 365 giorni la parte di Neri verrebbe bassa.
    expect($a)->toBeGreaterThan(0)->toBeLessThan((int) round((4 * 32750 + 2 * 23000 + 90000) * 300 / 1000));
    $atteso = (int) round($a * 92 / 275);

    $g = pmaAnteprima($this, $s)['rate']['giorni_dell_anno_chiuso'];

    // `spese` qui è la somma delle quote arrotondate spesa per spesa (come nella 1.13.0-beta.3), e può scostarsi di qualche centesimo da `a`; la parte di chi
    // compra si arrotonda una volta sola, sulla somma esatta.
    expect($g['righe_spese'])->toHaveCount(7)
        ->and(abs($g['spese'] - $a))->toBeLessThanOrEqual(7)
        ->and($g['importo'])->toBe($atteso)
        ->and(collect($g['righe_spese'])->sum('di_chi_compra'))->toBe($atteso)
        ->and($g['frase_pareggia'])->toBe(sprintf('Dal 01/10 al 31/12 sono 92 dei 275 giorni di Galli: %s di Neri.', \App\Helpers\MoneyHelper::format($atteso)))
        ->and($g['spese_frase'])->toStartWith('Di partenza ogni spesa si divide a giorni: dal 01/10 al 31/12 sono 92 dei 275 giorni di Galli');
});
