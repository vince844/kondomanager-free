<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.7, Coda 1258: il già versato corretto dopo che un piano rate l'ha tolto dalle rate.
 *
 * Il caso: Sarti e Fusi a metà, preventivo e spesa € 1.200,00. Sarti ha € 200,00 già versati: le sue rate sono € 400,00, quelle di Fusi € 600,00. A rate emesse
 * lo studio corregge a € 150,00 e la cassa scende di € 50,00. Il conguaglio toglieva ancora € 200,00, e i € 50,00 non li chiedeva nessuno.
 */

use App\Models\Gestionale\ContributoVersato;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';
require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

function b7gvCaso($test): PassaggiNelConguaglio
{
    $x = new PassaggiNelConguaglio($test);
    $x->il('2026-01-07');
    $s = $x->s = Beta51Scenario::nuovo($test);
    $x->e[2026] = $s->e;
    $s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->tabella('Proprietà', ['1' => 500, '2' => 500])->titolare('1', 'sarti')->titolare('2', 'fusi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Servizi', 120000, ['Proprietà' => 100]);
    $x->laCassa = $s->cassa();

    return $x;
}

/** «Già versato» della voce, salvato dalla pagina: torna il messaggio. */
function b7gvVersa($test, PassaggiNelConguaglio $x, int $centesimi, ?string $chi = null, string $voce = 'Servizi', ?string $valePer = null): string
{
    $test->actingAs($x->s->admin)->from('/x')->put(route('admin.gestionale.contributi.update', [$x->s->c, $x->s->voci[$voce]['conto']]), ['natura' => 'avanzo', 'vale_per' => $valePer ?? $x->s->e->id,
        'righe' => [['immobile_id' => $x->s->unita['1']->id, 'anagrafica_id' => $chi === null ? null : $x->id($chi), 'gia_versato' => $centesimi]],
        'liquidita_stato' => ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA, 'cassa_id' => $x->laCassa->id])->assertSessionHasNoErrors();
    $testo = session('message')['text'];
    session()->flush();

    return str_replace("\u{00A0}", ' ', $testo);
}

function b7gvConguaglio(PassaggiNelConguaglio $x, string $chi, string $unita): array
{
    app()->forgetScopedInstances();
    $c = $x->conguaglio(2026, $chi, $unita);

    return [$c['conguaglio'], $c['gia_versato_unita'] + $c['b']['gia_versato_persona']];
}

it('il già versato sceso dopo l\'emissione: la differenza la chiede il conguaglio', function (?string $chi, int $dopo, int $conguaglio) {
    $x = b7gvCaso($this);
    b7gvVersa($this, $x, 20000, $chi);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10', 2);
    $x->emette($p);
    expect($x->quota($p, 'sarti', '1'))->toBe(40000);
    b7gvVersa($this, $x, $dopo, $chi);
    $x->fattura(2026, 120000, '2026-06-12');

    // Le rate emesse restano; di Fusi non cambia niente. Un versato salito dopo (€ 250,00) non entra nel conguaglio: la riga lo dice a parte, come prima.
    expect($x->quota($p, 'sarti', '1'))->toBe(40000)->and(b7gvConguaglio($x, 'sarti', '1'))->toBe([$conguaglio, min(20000, $dopo)])->and(b7gvConguaglio($x, 'fusi', '2'))->toBe([0, 0]);
})->with(['dell\'unità' => [null], 'di Sarti' => ['sarti']])->with([[20000, 0], [15000, 5000], [0, 20000], [25000, 0]]);

it('il messaggio del salvataggio dice che un piano aveva già tolto la cifra di prima', function () {
    $x = b7gvCaso($this);
    expect(b7gvVersa($this, $x, 20000))->not->toContain('piano rate');
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10', 2);

    // Il piano c'è, ma nessuna rata è emessa: si ricalcola.
    expect(b7gvVersa($this, $x, 15000))->toEndWith('Il piano rate «Rate 2026» aveva già tolto dalle rate la cifra di prima: Int. 1 (€ 200,00). Le rate non sono ancora emesse: ricalcola il piano, e chiederà € 50,00 in più.');
    b7gvVersa($this, $x, 20000);
    $x->emette($p);
    expect(b7gvVersa($this, $x, 15000))->toEndWith('Il piano rate «Rate 2026» aveva già tolto dalle rate la cifra di prima: Int. 1 (€ 200,00). Le rate emesse restano come sono, e la differenza, € 50,00, la chiede il conguaglio.')
        // Salvato di nuovo senza scendere, il messaggio non lo ripete; salito, nemmeno.
        ->and(b7gvVersa($this, $x, 15000))->not->toContain('aveva già tolto')->and(b7gvVersa($this, $x, 18000))->not->toContain('aveva già tolto');
});

it('il versato spostato dall\'unità alla persona, o da una voce all\'altra, c\'è ancora: il conguaglio non chiede niente in più', function () {
    $x = b7gvCaso($this);
    $x->s->voce('Ordinaria', 'Luce', 0, ['Proprietà' => 100]);
    b7gvVersa($this, $x, 20000);
    $x->emette($x->piano(2026, 'Rate 2026', '2026-02-10', 2));
    $x->fattura(2026, 120000, '2026-06-12');
    b7gvVersa($this, $x, 20000, 'sarti');
    expect(b7gvConguaglio($x, 'sarti', '1'))->toBe([0, 20000]);

    b7gvVersa($this, $x, 15000, 'sarti');
    b7gvVersa($this, $x, 5000, 'sarti', 'Luce');
    expect(b7gvConguaglio($x, 'sarti', '1'))->toBe([0, 20000]);
});

it('«Tutti gli esercizi»: la differenza la chiede l\'anno il cui piano l\'aveva tolta, e non quello dopo', function () {
    $x = b7gvCaso($this);
    b7gvVersa($this, $x, 20000, valePer: 'tutti');
    $x->emette($x->piano(2026, 'Rate 2026', '2026-02-10', 2));
    $x->fattura(2026, 120000, '2026-06-12');
    $x->il('2027-01-15');
    $x->apri(2027);
    $x->il('2027-02-20');
    $x->fattura(2027, 120000, '2027-02-20');
    $di = function (int $anno) use ($x) {
        app()->forgetScopedInstances();

        return $x->conguaglio($anno, 'sarti', '1')['conguaglio'];
    };
    expect([$di(2026), $di(2027)])->toBe([0, 60000]);
    b7gvVersa($this, $x, 15000, valePer: 'tutti');
    expect([$di(2026), $di(2027)])->toBe([5000, 60000]);
});

it('corretto il versato del 2027, il messaggio parla del piano del 2027 e non di quello del 2026', function () {
    $x = b7gvCaso($this);
    b7gvVersa($this, $x, 20000);
    $x->emette($x->piano(2026, 'Rate 2026', '2026-02-10', 2));
    $x->il('2027-01-15');
    $x->apri(2027);
    b7gvVersa($this, $x, 10000, valePer: $x->e[2027]->id);
    $x->il('2027-02-20');
    $p = $x->piano(2027, 'Rate 2027', '2027-03-10', 2);

    expect(b7gvVersa($this, $x, 4000, valePer: $x->e[2027]->id))
        ->toEndWith('Il piano rate «Rate 2027» aveva già tolto dalle rate la cifra di prima: Int. 1 (€ 100,00). Le rate non sono ancora emesse: ricalcola il piano, e chiederà € 60,00 in più.');
    b7gvVersa($this, $x, 10000, valePer: $x->e[2027]->id);
    $x->emette($p);
    expect(b7gvVersa($this, $x, 4000, valePer: $x->e[2027]->id))->toEndWith('Int. 1 (€ 100,00). Le rate emesse restano come sono, e la differenza, € 60,00, la chiede il conguaglio.')
        // Il 2026 si corregge per conto suo.
        ->and(b7gvVersa($this, $x, 15000, valePer: $x->e[2026]->id))->toEndWith('Il piano rate «Rate 2026» aveva già tolto dalle rate la cifra di prima: Int. 1 (€ 200,00). Le rate emesse restano come sono, e la differenza, € 50,00, la chiede il conguaglio.');
});

it('ristretto al 2027 il già versato di «Tutti gli esercizi», il messaggio nomina il piano del 2026 che lo aveva già tolto', function (int $dopo) {
    $x = b7gvCaso($this);
    b7gvVersa($this, $x, 20000, valePer: 'tutti');
    $x->emette($x->piano(2026, 'Rate 2026', '2026-02-10', 2));
    $x->fattura(2026, 120000, '2026-06-12');
    $x->il('2027-01-15');
    $x->apri(2027);
    expect(b7gvConguaglio($x, 'sarti', '1'))->toBe([0, 20000]);

    // I € 200,00 non valgono più per il 2026, qualunque sia la cifra del 2027: il conguaglio del 2026 li chiede, e il messaggio lo dice.
    expect(b7gvVersa($this, $x, $dopo, valePer: $x->e[2027]->id))->toEndWith('Il già versato prima valeva per tutti gli esercizi, adesso solo per «'.$x->e[2027]->nome.'». Il piano rate «Rate 2026» '
            .'aveva già tolto dalle rate la cifra di prima: Int. 1 (€ 200,00). Le rate emesse restano come sono, e la differenza, € 200,00, la chiede il conguaglio.')
        ->and(b7gvConguaglio($x, 'sarti', '1'))->toBe([20000, 0]);
})->with([15000, 20000, 25000]);

it('ristretto all\'esercizio del piano che lo aveva tolto, il messaggio parla solo se scende', function () {
    $x = b7gvCaso($this);
    b7gvVersa($this, $x, 20000, valePer: 'tutti');
    $x->emette($x->piano(2026, 'Rate 2026', '2026-02-10', 2));
    expect(b7gvVersa($this, $x, 20000, valePer: $x->e[2026]->id))->not->toContain('aveva già tolto')
        ->and(b7gvVersa($this, $x, 15000, valePer: $x->e[2026]->id))->toContain('la differenza, € 50,00, la chiede il conguaglio')->not->toContain('prima valeva per tutti');
});
