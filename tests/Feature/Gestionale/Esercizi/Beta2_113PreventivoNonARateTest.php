<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: la parte del preventivo dell'esercizio che termina che nessun piano chiede (decisioni 1159 (b) e 1160), il 04/01/2027, prima
 * del clic. Il controllo «Da guardare» del passo 1 e le voci con le tre cifre (preventivo, chiesto, speso) del passo «Il preventivo».
 *
 * - K127: Pulizie € 1.230,00 e Giardino € 400,00; «Sposta spesa» di € 200,00 da Pulizie a Giardino. Pulizie dice € 200,00 non a rate, ceduti a
 *   Giardino, niente speso: la riga grigia (niente da recuperare per ora).
 * - K128: Pulizie € 1.230,00; «Sposta spesa» di € 200,00 a «Riparazione tetto». (a) fatture di Pulizie € 1.230,00 pagate, (b) le stesse non pagate:
 *   € 200,00 da recuperare, la riga ambra; (c) fatture di Pulizie € 1.030,00: niente da recuperare, la riga grigia.
 * - Fuori: la voce che il piano chiede tutta, lo sforo puro (preventivo e chiesto pari, speso oltre), le straordinarie, le voci tecniche, lo spostamento
 *   stornato.
 */

use App\Models\Gestionale\BudgetMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta2_113ControlliInFrasi.php';

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Il 2026 in corso con l'ordinaria e le voci `$voci` (nome => centesimi), il piano 2026 con tutte le voci, generato. */
function a3bpScenario($test, array $voci): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    foreach ($voci as $nome => $importo) {
        $s->voce('Ordinaria', $nome, $importo, ['Proprietà' => 100]);
    }
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');

    return $s;
}

function a3bpSposta($test, Beta51Scenario $s, string $da, string $a, string $importo)
{
    return $test->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.piani-rate.move-budget', [$s->c, $s->piano('Preventivo 2026')]),
        ['source_id' => $s->voci[$da]['conto']->id, 'destination_id' => $s->voci[$a]['conto']->id, 'amount' => $importo, 'reason' => 'Un\'emergenza']);
}

/** Una fattura della voce, a giornale nel 2026: dare sul costo con la voce, avere sul debito verso il fornitore o, pagata, sulla banca. */
function a3bpSpesa(Beta51Scenario $s, string $voce, string $giorno, int $importo, bool $pagata): void
{
    $adesso = now()->format('Y-m-d H:i:s');
    $conto = fn (string $codice, string $nome, string $tipo, string $categoria) => DB::table('conti_contabili')->where('condominio_id', $s->c->id)->where('codice', $codice)->value('id')
        ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => $codice, 'nome' => $nome, 'tipo' => $tipo, 'categoria' => $categoria,
            'created_at' => $adesso, 'updated_at' => $adesso]);
    $costi = $conto('A3BP-C', 'Costi', 'costo', 'costi');
    $contro = $pagata ? $conto('A3BP-B', 'Banca', 'attivo', 'liquidita') : $conto('A3BP-D', 'Debiti verso fornitori', 'passivo', 'debiti');
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $s->e->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'A3BP-' . $giorno . '-' . $importo, 'causale' => 'Fattura ' . $voce,
        'tipo_movimento' => 'altro', 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $costi, 'voce_spesa_id' => $s->voci[$voce]['conto']->id, 'tipo_riga' => 'dare', 'importo' => $importo,
            'created_at' => $adesso, 'updated_at' => $adesso],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $contro, 'voce_spesa_id' => null, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
    ]);
}

/** Le props della pagina il 04/01/2027. */
function a3bpPagina($test, Beta51Scenario $s): array
{
    $test->travelTo('2027-01-04 10:00:00');

    return $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];
}

function a3bpControllo(array $props): ?array
{
    return controlloInFrasi(collect($props['controlli'])->firstWhere('chiave', 'preventivo_non_a_rate'));
}

it('K127: «Sposta spesa» di € 200,00 da Pulizie a Giardino; il controllo e la voce grigia, con i € 200,00 ceduti a Giardino e niente speso', function () {
    $s = a3bpScenario($this, ['Pulizie' => 123000, 'Giardino' => 40000]);
    a3bpSposta($this, $s, 'Pulizie', 'Giardino', '200,00')->assertSessionHasNoErrors();

    $props = a3bpPagina($this, $s);
    $piano = '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/piani-rate/' . $s->piano('Preventivo 2026')->id;

    expect(a3bpControllo($props))->toBe(['chiave' => 'preventivo_non_a_rate', 'livello' => 'da_guardare',
        'frase' => 'Pulizie: € 200,00 del preventivo 2026 non sono a rate',
        'dettaglio' => 'Per chiederli subito a chi è condòmino nel 2026, mettili a rate prima di aprire; altrimenti li recupererà il conguaglio, quando si '
            . 'approverà il rendiconto 2026. Le voci sono nel passo «Il preventivo»',
        'collegamento' => ['etichetta' => 'Apri il piano', 'href' => $piano], 'righe' => [], 'altre' => 0, 'gruppi' => null, 'motivo' => null])
        ->and($props['proposta']['preventivo']['non_a_rate'])->toBe(['voci' => [[
            'id' => (int) $s->voci['Pulizie']['conto']->id, 'nome' => 'Pulizie', 'gestione' => 'Ordinaria', 'preventivo_cents' => 123000, 'chiesto_cents' => 103000,
            'speso_cents' => 0, 'non_a_rate_cents' => 20000, 'da_recuperare_cents' => 0, 'ceduti' => [['a' => 'Giardino', 'importo_cents' => 20000]],
            'piani' => ['etichetta' => 'Apri il piano', 'href' => $piano],
        ]], 'non_a_rate_cents' => 20000, 'da_recuperare_cents' => 0, 'piani' => ['etichetta' => 'Apri il piano', 'href' => $piano]])
        // Il controllo sta dopo i piani senza esercizio e prima della gestione ordinaria mancante e dei saldi (l'ordine della guida).
        ->and(collect($props['controlli'])->pluck('chiave')->search('preventivo_non_a_rate'))
        ->toBeGreaterThan(collect($props['controlli'])->pluck('chiave')->search('in_corso'))
        ->toBeLessThan(collect($props['controlli'])->pluck('chiave')->search('passaggi_da_registrare'));
});

it('K128: «Sposta spesa» di € 200,00 a «Riparazione tetto»; con le fatture di Pulizie a € 1.230,00, pagate o no, € 200,00 da recuperare; a € 1.030,00 niente', function (int $speso, bool $pagata, int $daRecuperare) {
    $s = a3bpScenario($this, ['Pulizie' => 123000, 'Riparazione tetto' => 0]);
    a3bpSposta($this, $s, 'Pulizie', 'Riparazione tetto', '200,00')->assertSessionHasNoErrors();
    a3bpSpesa($s, 'Pulizie', '2026-06-30', (int) ($speso / 2), $pagata);
    a3bpSpesa($s, 'Pulizie', '2026-12-15', $speso - (int) ($speso / 2), $pagata);

    $nonARate = a3bpPagina($this, $s)['proposta']['preventivo']['non_a_rate'];

    expect($nonARate['voci'])->toHaveCount(1)
        ->and(\Illuminate\Support\Arr::except($nonARate['voci'][0], ['id', 'gestione', 'piani']))->toBe(['nome' => 'Pulizie', 'preventivo_cents' => 123000,
            'chiesto_cents' => 103000, 'speso_cents' => $speso, 'non_a_rate_cents' => 20000, 'da_recuperare_cents' => $daRecuperare,
            'ceduti' => [['a' => 'Riparazione tetto', 'importo_cents' => 20000]]])
        ->and([$nonARate['non_a_rate_cents'], $nonARate['da_recuperare_cents']])->toBe([20000, $daRecuperare]);
})->with([
    '(a) pagate' => [123000, true, 20000],
    '(b) non pagate' => [123000, false, 20000],
    '(c) € 1.030,00' => [103000, true, 0],
]);

it('fuori: la voce chiesta tutta, lo sforo puro, la straordinaria, le voci tecniche e lo spostamento stornato; senza voci, niente controllo', function () {
    $s = a3bpScenario($this, ['Pulizie' => 123000, 'Giardino' => 40000]);
    $s->gestione('Rifacimento facciata', 'straordinaria')->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100]);
    // Una voce tecnica dell'ordinaria con un importo, fuori dal piano: la sopravvenienza riparte da € 0,00 e non si mette a rate.
    $s->voce('Ordinaria', 'Sopravvenienze passive', 50000, ['Proprietà' => 100]);
    DB::table('conti')->where('id', $s->voci['Sopravvenienze passive']['conto']->id)->update(['is_tecnico' => true]);
    a3bpSposta($this, $s, 'Pulizie', 'Giardino', '200,00')->assertSessionHasNoErrors();
    $this->actingAs($s->admin)->post(route('admin.gestionale.piani-rate.budget-movements.reverse', [$s->c, $s->piano('Preventivo 2026'), BudgetMovement::sole()]))
        ->assertSessionHasNoErrors();
    // Lo sforo puro: Giardino chiesto tutto (€ 400,00), speso € 550,00.
    a3bpSpesa($s, 'Giardino', '2026-09-10', 55000, false);

    $props = a3bpPagina($this, $s);

    expect($props['proposta']['preventivo']['non_a_rate'])->toBe(['voci' => [], 'non_a_rate_cents' => 0, 'da_recuperare_cents' => 0, 'piani' => null])
        ->and(a3bpControllo($props))->toBeNull();
});

it('più voci: il totale nella frase, una riga per voce con il collegamento all\'elenco dei piani quando sono due', function () {
    $s = a3bpScenario($this, ['Pulizie' => 123000, 'Giardino' => 40000, 'Ascensore' => 90000]);
    // Il piano non chiede Ascensore: la voce si toglie dalle sue righe.
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Preventivo 2026')->id)->where('conto_id', $s->voci['Ascensore']['conto']->id)->delete();
    a3bpSposta($this, $s, 'Pulizie', 'Giardino', '200,00')->assertSessionHasNoErrors();
    $this->travelTo('2026-03-10 10:00:00');
    $s->pianoOrdinario('Preventivo 2026 bis', 'Ordinaria', numeroRate: 2, primaScadenza: '2026-04-05', capitoli: true, bozza: true);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Preventivo 2026 bis')->id)->delete();

    $controllo = a3bpControllo(a3bpPagina($this, $s));
    $elenco = '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/piani-rate';

    expect($controllo['frase'])->toBe('€ 1.100,00 del preventivo 2026 non sono a rate, in 2 voci')
        ->and($controllo['collegamento'])->toBe(['etichetta' => 'Apri i piani', 'href' => $elenco])
        // Una riga per voce con la sua gestione e il suo collegamento (1229 (5)): l'ordinaria ha due piani nel 2026, quindi l'elenco.
        ->and(array_map(fn ($r) => array_intersect_key($r, array_flip(['descrizione', 'nota', 'importo', 'href'])), $controllo['righe']))->toBe([
            ['descrizione' => 'Pulizie', 'nota' => 'Ordinaria', 'importo' => 20000, 'href' => $elenco],
            ['descrizione' => 'Ascensore', 'nota' => 'Ordinaria', 'importo' => 90000, 'href' => $elenco]]);
});
