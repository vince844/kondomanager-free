<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1246, decisione 1750: nell'estratto conto la riga «Dagli anni prima» segue il debito. Dopo una successione con «Arretrato agli eredi» la legge l'erede,
 * non più chi è morto; con più eredi ognuno legge la sua parte, con le quote delle rate. Con l'arretrato a nome del defunto resta a lui.
 *
 * Lo scenario: l'Interno 1 di Sarti (700 millesimi su 1.000) ha € 300,00 degli anni prima, a suo nome o dell'unità, nel piano del 2026 (€ 1.200,00 di spese).
 * Sarti muore il 01/07/2026. Le successioni passano dalla loro rotta, con la loro anteprima.
 *
 * Non copre: le parole della riga a video (`RigaRapidaAnniPrima.test.ts`).
 */

use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\Subentro;
use App\Services\Gestionale\RigaRapidaDellEstrattoConto;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/GestionaleTestHelpers.php';
require_once __DIR__ . '/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo('2026-07-15 10:00:00'));

/** Il condominio con Sarti all'Interno 1 e Verdi all'Interno 2. */
function b7dae_scenario(object $test, float $quotaDiSarti = 100): Beta51Scenario
{
    $s = Beta51Scenario::nuovo($test);
    $s->tabella('Proprietà', ['1' => 700, '2' => 300]);
    $s->titolare('1', 'sarti', 'proprietario', $quotaDiSarti)->titolare('2', 'verdi')->gestione('Ordinaria 2026')->voce('Ordinaria 2026', 'Pulizie', 120000, ['Proprietà' => 100]);

    return $s;
}

/** I saldi della riga di una persona, senza le chiavi che non cambiano mai: importo e, se ci sono, il saldo intero, da chi arriva e quanto è passato. */
function b7dae_legge(Beta51Scenario $s, string $chi): array
{
    return array_map(fn (array $r) => array_diff_key($r, ['etichetta' => 1, 'esercizio_origine_anno' => 1, 'unita' => 1]),
        app(RigaRapidaDellEstrattoConto::class)->per($s->e->fresh(), $s->e->fresh(), $s->persona($chi)->fresh())['saldi'] ?? []);
}

/** Il versamento di Sarti sulle prime `$quante` rate del piano, dalla rotta. */
function b7dae_paga(object $test, Beta51Scenario $s, int $quante): void
{
    foreach (RataQuote::where('anagrafica_id', $s->persona('sarti')->id)->orderBy('id')->take($quante)->get() as $q) {
        $euro = Beta51Scenario::euro((int) $q->importo);
        $test->actingAs($s->admin)->post(route('admin.gestionale.movimenti-rate.store', [$s->c]), [
            'pagante_id' => $q->anagrafica_id, 'cassa_id' => $s->cassa()->id, 'data_pagamento' => '2026-06-20', 'importo_totale' => $euro, 'descrizione' => 'Bonifico', 'eccedenza' => '0.00',
            'gestione_id' => $s->gestioni['Ordinaria 2026']['g']->id, 'dettaglio_pagamenti' => [['rata_id' => $q->id, 'importo' => $euro]],
        ])->assertSessionHasNoErrors();
    }
}

$intero = [['importo_cents' => 30000]];
$ereditato = [['importo_cents' => 30000, 'ereditato_da' => 'Sarti']];

it('un erede solo, il saldo già nelle rate: lo legge l\'erede e non più Sarti', function (?string $diChi, string $metodo) use ($intero, $ereditato) {
    $s = b7dae_scenario($this);
    $s->saldo($diChi, '1', 'Ordinaria 2026', 30000);
    $s->pianoOrdinario('P', 'Ordinaria 2026', 12, metodo: $metodo)->genera('P');
    $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    expect(b7dae_legge($s, 'sarti'))->toBe($intero);

    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['eredi' => ['dolci' => 100]]);
    expect(b7dae_legge($s, 'sarti'))->toBe([])->and(b7dae_legge($s, 'dolci'))->toBe($ereditato)->and(b7dae_legge($s, 'verdi'))->toBe([]);

    // Annullata la successione, il debito torna a Sarti e la riga con lui.
    $s->annulla('1')->assertSessionHasNoErrors();
    expect(b7dae_legge($s, 'sarti'))->toBe($intero)->and(b7dae_legge($s, 'dolci'))->toBe([]);
})->with(['a nome di Sarti' => ['sarti'], 'dell\'unità' => [null]])->with(['prima_rata', 'tutte_rate', 'rata_zero']);

it('due eredi a metà: ognuno legge € 150,00 di € 300,00', function (?string $diChi, bool $conIlPiano) {
    $s = b7dae_scenario($this);
    $s->saldo($diChi, '1', 'Ordinaria 2026', 30000);
    if ($conIlPiano) {
        $s->pianoOrdinario('P', 'Ordinaria 2026')->genera('P');
        $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    }
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['eredi' => ['dolci' => 50, 'neri' => 50], 'riferimento' => 'dolci']);

    $meta = [['importo_cents' => 15000, 'di_cents' => 30000, 'ereditato_da' => 'Sarti']];
    expect(b7dae_legge($s, 'dolci'))->toBe($meta)->and(b7dae_legge($s, 'neri'))->toBe($meta)->and(b7dae_legge($s, 'sarti'))->toBe([]);
})->with(['a nome di Sarti' => ['sarti'], 'dell\'unità' => [null]])->with(['già nelle rate' => [true], 'nessun piano l\'ha preso' => [false]]);

it('con l\'arretrato a nome del defunto resta nell\'estratto conto di Sarti', function (?string $diChi) use ($intero) {
    $s = b7dae_scenario($this);
    $s->saldo($diChi, '1', 'Ordinaria 2026', 30000);
    $s->pianoOrdinario('P', 'Ordinaria 2026')->genera('P');
    $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['eredi' => ['dolci' => 100], 'arretrato' => Subentro::ARRETRATO_AL_DEFUNTO]);

    expect(b7dae_legge($s, 'sarti'))->toBe($intero)->and(b7dae_legge($s, 'dolci'))->toBe([]);
})->with(['a nome di Sarti' => ['sarti'], 'dell\'unità' => [null]]);

it('ciò che Sarti ha versato resta a lui: tutto pagato, l\'erede non legge niente; pagate sei rate su dodici, ne legge la metà', function (?string $diChi, string $metodo, int $pagate, array $sarti, array $dolci) {
    $s = b7dae_scenario($this);
    $s->saldo($diChi, '1', 'Ordinaria 2026', 30000);
    $s->pianoOrdinario('P', 'Ordinaria 2026', 12, metodo: $metodo)->genera('P');
    $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    b7dae_paga($this, $s, $pagate);
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['eredi' => ['dolci' => 100]]);

    expect(b7dae_legge($s, 'sarti'))->toBe($sarti)->and(b7dae_legge($s, 'dolci'))->toBe($dolci);
})->with(['a nome di Sarti' => ['sarti'], 'dell\'unità' => [null]])->with([
    'tutto nella rata 1, pagata' => ['prima_rata', 1, [['importo_cents' => 30000]], []],
    'su dodici rate, sei pagate' => ['tutte_rate', 6, [['importo_cents' => 15000, 'di_cents' => 30000, 'agli_eredi_cents' => 15000]], [['importo_cents' => 15000, 'di_cents' => 30000, 'ereditato_da' => 'Sarti']]],
]);

it('se l\'erede muore a sua volta, la riga passa ai suoi eredi', function () use ($ereditato) {
    $s = b7dae_scenario($this);
    $s->saldo('sarti', '1', 'Ordinaria 2026', 30000);
    $s->pianoOrdinario('P', 'Ordinaria 2026')->genera('P');
    $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['eredi' => ['dolci' => 100]]);
    expect(b7dae_legge($s, 'dolci'))->toBe($ereditato);
    $s->passaggio('successione', '1', 'dolci', null, '2026-07-10', ['eredi' => ['neri' => 100]]);

    expect(b7dae_legge($s, 'sarti'))->toBe([])->and(b7dae_legge($s, 'dolci'))->toBe([])->and(b7dae_legge($s, 'neri'))->toBe([['importo_cents' => 30000, 'ereditato_da' => 'Dolci']]);
});

it('Sofia ha già il 40 %: del saldo dell\'unità legge l\'intero, come prima, e l\'altro erede la sua parte del 60 % di Sarti', function (bool $conIlPiano) use ($intero) {
    $s = b7dae_scenario($this, 60)->titolare('1', 'sofia', 'proprietario', 40);
    $s->saldo(null, '1', 'Ordinaria 2026', 30000);
    if ($conIlPiano) {
        $s->pianoOrdinario('P', 'Ordinaria 2026')->genera('P');
        $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    }
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['quota' => 60, 'eredi' => ['sofia' => 30, 'dolci' => 30], 'riferimento' => 'sofia']);

    expect(b7dae_legge($s, 'sofia'))->toBe($intero)
        ->and(b7dae_legge($s, 'dolci'))->toBe([['importo_cents' => 9000, 'di_cents' => 30000, 'ereditato_da' => 'Sarti']])
        ->and(b7dae_legge($s, 'sarti'))->toBe([]);
})->with(['già nelle rate' => [true], 'nessun piano l\'ha preso' => [false]]);

it('un credito degli anni prima segue la rata che ha ridotto', function () {
    $s = b7dae_scenario($this);
    $s->saldo('sarti', '1', 'Ordinaria 2026', -12000);
    $s->pianoOrdinario('P', 'Ordinaria 2026', 12, metodo: 'tutte_rate')->genera('P');
    $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    b7dae_paga($this, $s, 6);
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['eredi' => ['dolci' => 50, 'neri' => 50], 'riferimento' => 'dolci']);

    expect(b7dae_legge($s, 'sarti'))->toBe([['importo_cents' => -6000, 'di_cents' => -12000, 'agli_eredi_cents' => -6000]])
        ->and(b7dae_legge($s, 'dolci'))->toBe([['importo_cents' => -3000, 'di_cents' => -12000, 'ereditato_da' => 'Sarti']]);
});

it('un saldo scritto a nome di Sarti dopo la successione non è passato: resta suo', function () use ($intero) {
    $s = b7dae_scenario($this);
    $s->pianoOrdinario('P', 'Ordinaria 2026')->genera('P');
    $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['eredi' => ['dolci' => 100]]);
    $this->travelTo('2026-08-01 10:00:00');
    $s->saldo('sarti', '1', 'Ordinaria 2026', 30000);

    expect(b7dae_legge($s, 'sarti'))->toBe($intero)->and(b7dae_legge($s, 'dolci'))->toBe([]);
});

it('due saldi nella stessa rata, uno dell\'unità e uno di Sarti: del primo l\'erede legge il 60 % che era di Sarti, non l\'intero', function (bool $emesso, int $pagate) use ($ereditato) {
    $s = b7dae_scenario($this, 60)->titolare('1', 'sofia', 'proprietario', 40);
    $s->saldo(null, '1', 'Ordinaria 2026', 30000);
    $s->saldo('sarti', '1', 'Ordinaria 2026', 12000);
    $s->pianoOrdinario('P', 'Ordinaria 2026', 12, metodo: 'tutte_rate')->genera('P');
    if ($emesso) {
        $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    }
    b7dae_paga($this, $s, $pagate);
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['quota' => 60, 'eredi' => ['dolci' => 60]]);

    // Con sei rate su dodici pagate la metà resta nell'estratto conto di Sarti: € 90,00 dei suoi € 180,00, e € 60,00 dei suoi € 120,00.
    $parte = $pagate === 0 ? 1 : 2;
    $dolci = collect(b7dae_legge($s, 'dolci'))->sortByDesc('importo_cents')->values()->all();
    expect($dolci[0])->toBe(['importo_cents' => intdiv(18000, $parte), 'di_cents' => 30000, 'ereditato_da' => 'Sarti'])
        ->and($dolci[1]['importo_cents'])->toBe(intdiv(12000, $parte))
        ->and($dolci)->toHaveCount(2)
        ->and(b7dae_legge($s, 'sofia'))->toBe([['importo_cents' => 30000]])
        ->and((int) collect(b7dae_legge($s, 'sarti'))->sum('importo_cents'))->toBe($pagate === 0 ? 0 : 15000);
})->with(['emesso' => [true, 0], 'emesso, sei rate pagate' => [true, 6], 'generato e non emesso' => [false, 0]]);

it('l\'erede che sull\'unità aveva un\'altra riga, da inquilino o da proprietario di anni prima, legge la sua metà come l\'altro', function (string $tipologia, string $dal, string $al, bool $conIlPiano) {
    $s = b7dae_scenario($this);
    $s->titolare('1', 'dolci', $tipologia, 100, $dal);
    \Illuminate\Support\Facades\DB::table('anagrafica_immobile')->where('anagrafica_id', $s->persona('dolci')->id)->update(['data_fine' => $al]);
    $s->saldo(null, '1', 'Ordinaria 2026', 30000);
    if ($conIlPiano) {
        $s->pianoOrdinario('P', 'Ordinaria 2026')->genera('P');
        $s->emetti('P', '2026-06-30')->assertSessionHasNoErrors();
    }
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['eredi' => ['dolci' => 50, 'neri' => 50], 'riferimento' => 'dolci']);

    $meta = [['importo_cents' => 15000, 'di_cents' => 30000, 'ereditato_da' => 'Sarti']];
    expect(b7dae_legge($s, 'dolci'))->toBe($meta)->and(b7dae_legge($s, 'neri'))->toBe($meta)->and(b7dae_legge($s, 'sarti'))->toBe([]);
})->with(['inquilino fino al 30/06/2026' => ['inquilino', '2020-01-01', '2026-06-30'], 'proprietario dal 2010 al 2018' => ['proprietario', '2010-01-01', '2018-12-31']])
    ->with(['già nelle rate' => [true], 'nessun piano l\'ha preso' => [false]]);

it('due comproprietari muoiono e lasciano allo stesso erede: legge l\'intero, ereditato da tutti e due', function () {
    $s = b7dae_scenario($this, 60)->titolare('1', 'sofia', 'proprietario', 40);
    $s->saldo(null, '1', 'Ordinaria 2026', 30000);
    $s->passaggio('successione', '1', 'sarti', null, '2026-07-01', ['quota' => 60, 'eredi' => ['dolci' => 60]]);
    $s->passaggio('successione', '1', 'sofia', null, '2026-07-05', ['quota' => 40, 'eredi' => ['dolci' => 40]]);

    expect(b7dae_legge($s, 'dolci'))->toBe([['importo_cents' => 30000, 'ereditato_da' => 'Sarti e Sofia']])
        ->and(b7dae_legge($s, 'sarti'))->toBe([])->and(b7dae_legge($s, 'sofia'))->toBe([]);
});
