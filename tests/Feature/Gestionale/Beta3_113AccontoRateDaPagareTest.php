<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 5, le rate che impediscono l'acconto (decisione 1311):
 * solo quelle che il versamento può ancora pagare. Con l'ordinaria che continua, le quote del 2026 già pagate o portate nei saldi non contano, e l'acconto
 * del caso della 1311 nasce; una rata emessa e non pagata resta una rata.
 */

use App\Services\Gestionale\AccontiDellePersone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il caso: stagione 2026 di quattro rate a Rossi e Bianchi, oggi 20/04/2027, la gestione ordinaria senza piani. */
function acxCaso($test, array $rateEmesse = [1, 2, 3, 4]): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'rate' => 4, 'prima_scadenza' => '2026-02-15', 'preventivo' => 240000]);
    $test->travelTo('2026-11-20 10:00:00');
    if ($rateEmesse !== []) {
        lcdEmetti($test, $s, $rateEmesse, '2026-11-20');
    }
    $test->travelTo('2027-04-20 10:00:00');

    return $s;
}

/** Il versamento dalla rotta della pagina, come lo manda «Registra l'acconto»: senza righe, con la gestione. */
function acxVersa($test, array $s, string $chi, string $importo, ?int $gestioneId = null, array $in = [])
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), $in + [
        'acconto' => true, 'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-04-20', 'importo_totale' => $importo,
        'descrizione' => 'Bonifico', 'gestione_id' => $gestioneId ?? $s['ordinaria']->id, 'dettaglio_pagamenti' => [],
    ]);
}

/** Il netto del conto degli anticipi di una persona, AVERE meno DARE. */
function accNetto2101(array $s, string $chi): int
{
    return app(AccontiDellePersone::class)->nettoDi((int) $s['c']->id, $s['persone'][$chi]->id, (int) $s['g']->id);
}

it('il caso della 1311 con l\'ordinaria che continua: Bianchi ha € 300,00 nei saldi del 2027, nessun piano 2027, e il versamento di € 200,00 è un acconto', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    expect(array_sum(chiSaldi($s, 'bianchi')))->toBe(30000)->and(DB::table('piani_rate')->where('gestione_id', $s['g']->id)->count())->toBe(1);

    $this->travelTo('2027-04-20 10:00:00');
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-04-20', 'importo_totale' => '200.00',
        'descrizione' => 'Bonifico', 'gestione_id' => $s['g']->id, 'dettaglio_pagamenti' => [],
    ])->assertSessionHasNoErrors();
    expect(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id, $s['g']->id))->toBe(20000);

    // E il modulo «Nuovo incasso» non mette la gestione fra quelle «con rate» di Bianchi: l'acconto si offre.
    $per = $this->actingAs($this->user)->get(route('admin.gestionale.movimenti-rate.create', [$s['c']]))->viewData('page')['props']['per_acconto'];
    expect(((array) $per['gestioni_con_rate'])[$s['persone']['bianchi']->id] ?? [])->not->toContain($s['g']->id);
});

it('una rata emessa e non pagata resta una rata: l\'acconto si rifiuta, anche quando le altre quote sono pagate', function () {
    $s = acxCaso($this);
    // Tutte le quote di Bianchi pagate tranne quella dell'ultima rata.
    $ultima = lcdQuota($s, 'bianchi', 4);
    DB::table('rate_quote')->where('anagrafica_id', $s['persone']['bianchi']->id)->where('id', '!=', $ultima)->update(['importo_pagato' => DB::raw('importo'), 'stato' => 'pagata']);

    acxVersa($this, $s, 'bianchi', '200.00', $s['g']->id)->assertSessionHasErrors('acconto');
    expect(app(AccontiDellePersone::class)->gestioniConRate((int) $s['c']->id, [$s['persone']['bianchi']->id], '2027-04-20')[$s['persone']['bianchi']->id])->toContain($s['g']->id);
});

it('con tutte le quote del 2026 pagate e nessun piano del 2027 l\'acconto nasce', function () {
    $s = acxCaso($this);
    DB::table('rate_quote')->where('anagrafica_id', $s['persone']['bianchi']->id)->update(['importo_pagato' => DB::raw('importo'), 'stato' => 'pagata']);

    acxVersa($this, $s, 'bianchi', '200.00', $s['g']->id)->assertSessionHasNoErrors();
    expect(accNetto2101($s, 'bianchi'))->toBe(20000);
});

it('un piano dell\'esercizio in corso conta anche con le rate pagate: il versamento di quell\'anno non è un acconto', function () {
    $s = acxCaso($this);
    DB::table('rate_quote')->where('anagrafica_id', $s['persone']['bianchi']->id)->update(['importo_pagato' => DB::raw('importo'), 'stato' => 'pagata']);
    // Il giorno del versamento è dentro l'esercizio del piano: la quota conta, pagata o no. Dopo la fine di quell'esercizio non conta più.
    $acconti = app(AccontiDellePersone::class);
    $b = $s['persone']['bianchi']->id;
    expect($acconti->gestioniConRate((int) $s['c']->id, [$b], '2026-11-25')[$b])->toContain($s['g']->id)
        ->and($acconti->gestioniConRate((int) $s['c']->id, [$b], '2027-04-20')[$b])->not->toContain($s['g']->id);
});
