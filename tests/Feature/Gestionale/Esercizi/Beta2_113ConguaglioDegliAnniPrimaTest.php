<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, decisione 1222: il conguaglio di un passaggio rimasto nei saldi dell'anno della vendita, dopo «Apri il 2027».
 *
 * Il caso in cifre: Ugo vende l'Interno 4 a Elsa il 01/07/2026; la coppia del conguaglio è +€ 1.814,79 per Elsa e −€ 1.814,79 per Ugo, nei saldi del
 * 2026, e nessun piano l'ha presa. Il 04/01/2027, con il 2027 aperto e il 2026 terminato, l'estratto conto di Elsa sul 2027 diceva «Saldo € 0,00», e la
 * scheda del credito «il saldo e questa scheda lo contano già», che sul 2027 non è vero.
 * - (1) La riga rapida «Dagli anni prima» lo dice: «Conguaglio della vendita del 01/07/2026: € 1.814,79 da versare (2026), lo prende un piano rate del
 *   2027»; per Ugo «di credito». Quando il piano del 2027 l'ha preso, la riga non lo dice più. La frase della scheda del credito dice che il saldo di
 *   questo esercizio non lo conta.
 * - (2) Preso dal piano del 2027 nella rata 1 di Elsa (€ 600,00 + € 1.814,79), «Rate scadute» dice «pregresso dell'esercizio 2026», come per la stessa
 *   vendita registrata dopo il clic, dove l'origine la scrive `Saldo::doveScriveIlPassaggio`. Un pregresso scritto a mano senza la voce resta «origine
 *   non dichiarata»: la regola vale solo per il conguaglio di un passaggio.
 *
 * Non copre: la vendita dalla rotta (le righe sono scritte come le lascia, con il loro passaggio), la stampa delle rate scadute (stessa lettura).
 */

use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/** Il 04/01/2027: Elsa sull'Interno 4 dal 01/07/2026 (prima Ugo), Rossi sull'Interno 5, la coppia della vendita nel 2026 terminato, il 2027 aperto. */
function c1222Caso($test): array
{
    $test->travelTo('2027-01-04 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 500, '5' => 500])
        ->titolare('4', 'ugo', dal: '2019-01-01')->titolare('4', 'elsa', dal: '2026-07-01')->titolare('5', 'rossi')->gestione('Ordinaria');
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s->persona('ugo')->id)->update(['data_fine' => '2026-06-30', 'attivo' => false]);
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $vendita = DB::table('subentri')->insertGetId(['condominio_id' => $s->c->id, 'immobile_id' => $s->unita['4']->id, 'anagrafica_uscente_id' => $s->persona('ugo')->id,
        'anagrafica_entrante_id' => $s->persona('elsa')->id, 'tipologia' => 'proprietario', 'tipo_passaggio' => 'vendita', 'decorrenza' => '2026-07-01',
        'created_at' => '2026-07-01 12:00:00', 'updated_at' => '2026-07-01 12:00:00']);
    $ugo = $s->saldo('ugo', '4', 'Ordinaria', -181479);
    $elsa = $s->saldo('elsa', '4', 'Ordinaria', 181479);
    DB::table('saldi')->whereIn('id', [$ugo->id, $elsa->id])->update(['subentro_id' => $vendita]);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');

    return [$s, $e2027];
}

/** L'estratto conto della persona, aperto di serie (l'esercizio in corso in testa). */
function c1222Estratto($test, Beta51Scenario $s, string $chi): array
{
    return $test->actingAs($s->admin)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s->c, $s->persona($chi)]))->assertOk()->viewData('page')['props'];
}

/** Il piano 2027 della stessa ordinaria che prende i saldi liberi del 2026, in 4 rate dal 05/02/2027, «nella prima rata». */
function c1222Piano($test, Beta51Scenario $s, $e2027): PianoRate
{
    $test->actingAs($s->admin)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $e2027]), [
        'tipo' => 'ordinario', 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'nome' => 'Preventivo 2027', 'metodo_distribuzione' => 'prima_rata',
        'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-02-05', 'genera_subito' => true,
        'accetta_destinatari' => true, 'nota_destinatari' => 'Letto: la vendita Ugo → Elsa nella prova', 'esercizi_dei_saldi' => [(int) $s->e->id],
    ])->assertSessionHasNoErrors();
    $piano = PianoRate::where('gestione_id', $s->gestioni['Ordinaria']['g']->id)->where('nome', 'Preventivo 2027')->latest('id')->firstOrFail();
    $s->piani['Preventivo 2027'] = ['p' => $piano, 'gestione' => 'Ordinaria', 'tipo' => 'ordinario'];

    return $piano;
}

it('1222 (1) — dopo il clic la riga rapida di Elsa dice il conguaglio della vendita rimasto nel 2026, e la scheda del credito non dice più che il saldo lo conta', function () {
    [$s] = c1222Caso($this);

    $elsa = c1222Estratto($this, $s, 'elsa');
    expect($elsa['stats']['saldo_raw'])->toBe(0)
        ->and($elsa['stats']['credito_conguaglio_raw'])->toBe(181479)
        ->and($elsa['riga_rapida']['conguagli'])->toBe([['importo_cents' => 181479, 'passaggio' => 'della vendita del 1 luglio 2026', 'anno' => '2026']])
        ->and($elsa['riga_rapida']['anno_in_corso'])->toBe('2027')
        ->and($elsa['conguaglio_fuori_dal_saldo'])->toBe(181479);

    $ugo = c1222Estratto($this, $s, 'ugo');
    expect($ugo['riga_rapida']['conguagli'])->toBe([['importo_cents' => -181479, 'passaggio' => 'della vendita del 1 luglio 2026', 'anno' => '2026']])
        ->and($ugo['conguaglio_fuori_dal_saldo'])->toBe(-181479);

    // Rossi non ha conguagli: niente riga, niente frase.
    $rossi = c1222Estratto($this, $s, 'rossi');
    expect($rossi['riga_rapida'])->toBeNull()->and($rossi['conguaglio_fuori_dal_saldo'])->toBe(0);
});

it('1222 (1) — con il 2026 in testa il saldo lo conta: niente frase «fuori dal saldo»', function () {
    [$s] = c1222Caso($this);

    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s->c, $s->persona('elsa')]) . '?esercizi=' . $s->e->id)
        ->assertOk()->viewData('page')['props'];

    expect($props['conguaglio_fuori_dal_saldo'])->toBe(0)->and($props['riga_rapida'])->toBeNull();
});

it('1222 (1) — preso dal piano del 2027, il conguaglio esce dalla riga rapida', function () {
    [$s, $e2027] = c1222Caso($this);
    c1222Piano($this, $s, $e2027);

    expect(Saldo::whereNotNull('subentro_id')->pluck('is_applicato')->map(fn ($x) => (bool) $x)->all())->toBe([true, true]);
    $elsa = c1222Estratto($this, $s, 'elsa');
    expect($elsa['riga_rapida']['conguagli'] ?? [])->toBe([])->and($elsa['conguaglio_fuori_dal_saldo'])->toBe(0);
});

it('1222 (2) — in «Rate scadute» la parte di prima della rata 1 di Elsa è «pregresso dell\'esercizio 2026»; un pregresso a mano senza la voce resta «origine non dichiarata»', function () {
    [$s, $e2027] = c1222Caso($this);
    // Rossi: € 50,00 di pregresso scritto a mano nel 2026, senza la voce dell'origine.
    $s->saldo('rossi', '5', 'Ordinaria', 5000);
    c1222Piano($this, $s, $e2027);
    $s->emetti('Preventivo 2027', '2027-02-05')->assertSessionHasNoErrors();
    $this->travelTo('2027-03-15 10:00:00');

    $tutte = $this->actingAs($s->admin)->get(route('admin.gestionale.rate-scadute.index', [$s->c]))->assertOk()->viewData('page')['props'];
    $righe = collect($tutte['righe']['data'])
        ->keyBy('nome');

    // Pulizie € 1.200,00 a metà fra le due unità, in 4 rate: € 150,00 a rata. Elsa: € 150,00 + € 1.814,79 = € 1.964,79; Rossi € 150,00 + € 50,00.
    expect($righe['Elsa']['importo'])->toBe(196479)
        ->and($righe['Elsa']['rate'][0]['di_prima'])->toBe(['importo' => 181479, 'etichetta' => 'pregresso dell\'esercizio 2026'])
        ->and($righe['Rossi']['importo'])->toBe(20000)
        ->and($righe['Rossi']['rate'][0]['di_prima'])->toBe(['importo' => 5000, 'etichetta' => 'origine non dichiarata']);
});
