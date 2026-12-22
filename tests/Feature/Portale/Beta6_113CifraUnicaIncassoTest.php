<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo studio chiude la segnalazione di più rate (1.13.0-beta.6, Coda 1054): l'incasso, «Fatto», «Non serve».
 *
 * Anna Rossi segnala € 200,00 per la rata 1 dell'ordinaria e la rata 1 dei lavori (€ 100,00 ciascuna, entro il 05/01/2027). Il compito è uno.
 *
 * - **L'incasso** dal collegamento del compito (`related_task_id`): le due rate si allineano, il compito si chiude, e «Bonifico rivisto» parte **una
 *   volta** per la segnalazione, non una per rata.
 * - **Un incasso che va anche altrove**: € 200,00 sulla rata 1 dell'ordinaria e sulla rata 2 (che Anna non ha segnalato). La rata dei lavori resta da
 *   versare, e la frase dice «delle rate che hai segnalato»: la rata dell'ordinaria segnalata insieme non è «un'altra rata».
 * - **«Non serve»**: il rifiuto con il motivo vale per tutte e due le rate, e l'avviso parte una volta.
 * - **«Fatto»** resta spento finché una delle due è in verifica.
 *
 * Cifre in centesimi. Prefisso `cui`.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Models\Evento;
use App\Models\User;
use App\Notifications\Portale\BonificoRivistoNotification;
use App\Services\Gestionale\RispostePromemoria;
use App\Services\Gestionale\SegnalazioneDelBonifico;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/portaleCreditoPerGestione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    adbAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Anna segnala € 200,00 per le due rate del 05/01; il compito dello studio. */
function cuiSegnalate($test): array
{
    $s = pcgAnna('2027-01-05', 12);
    pcgEmetti($test, $s, [1, 2]);
    $s['lavori'] = pcgLavori($test, $s, ['2027-01-05', '2027-02-05']);
    $s['ordinaria1'] = pcgPromemoria($s['piano'], 1);
    $s['lavori1'] = pcgPromemoria($s['lavori']['piano'], 1);
    $test->actingAs($s['condomino'])->post(route('user.posizione.bonifico'), ['condominio' => $s['c']->id, 'promemoria' => [$s['ordinaria1']->id, $s['lavori1']->id],
        'importo' => 20000])->assertSessionHasNoErrors();
    $s['compito'] = Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->sole();

    return $s;
}

/** L'incasso dal collegamento del compito: [id della quota => centesimi]. */
function cuiIncassa($test, array $s, array $righe): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-12-17', 'importo_totale' => number_format(array_sum($righe) / 100, 2, '.', ''),
        'descrizione' => 'Saldo rate condominiali', 'eccedenza' => '0.00', 'related_task_id' => $s['compito']->id,
        'dettaglio_pagamenti' => array_map(fn ($q, $c) => ['rata_id' => $q, 'importo' => number_format($c / 100, 2, '.', '')], array_keys($righe), array_values($righe)),
    ])->assertSessionHasNoErrors();
}

function cuiAvvisi(array $s): array
{
    return Notification::sent($s['condomino'], BonificoRivistoNotification::class)->map(fn (BonificoRivistoNotification $n) => [$n->esito, $n->rata, $n->nota])->values()->all();
}

test('l\'incasso dal compito: le due rate pagate, il compito chiuso, un «Bonifico rivisto» solo per la segnalazione', function () {
    $s = cuiSegnalate($this);
    cuiIncassa($this, $s, [pcgQuota($s['piano'], 1, $s['v']->id) => 10000, pcgQuota($s['lavori']['piano'], 1, $s['v']->id) => 10000]);

    expect($s['compito']->fresh()->is_completed)->toBeTrue()
        ->and([$s['ordinaria1']->fresh()->meta['status'], $s['lavori1']->fresh()->meta['status']])->toBe(['paid', 'paid'])
        ->and(cuiAvvisi($s))->toBe([[BonificoRivistoNotification::REGISTRATO, $s['ordinaria1']->title . '» e «' . $s['lavori1']->title, null]]);
});

test('l\'incasso va anche su una rata non segnalata: la frase parla delle rate segnalate, e la sorella non è «un\'altra rata»', function () {
    $s = cuiSegnalate($this);
    // Lo studio mette € 200,00 sulla rata 1 e sulla rata 2 dell'ordinaria: i lavori restano da versare.
    cuiIncassa($this, $s, [pcgQuota($s['piano'], 1, $s['v']->id) => 10000, pcgQuota($s['piano'], 2, $s['v']->id) => 10000]);

    $lavori = $s['lavori1']->fresh();
    expect($s['ordinaria1']->fresh()->meta['status'])->toBe('paid')
        ->and($lavori->meta['status'])->toBe('pending')
        ->and($lavori->meta['esito_segnalazione'])->toBe('Il tuo versamento del 17/12/2026, € 200,00, ha pagato € 100,00 delle rate che hai segnalato; il resto è andato su altre '
            . 'rate: rata 2 di «Preventivo 2026», € 100,00.')
        ->and(cuiAvvisi($s))->toHaveCount(1);
});

test('«Non serve»: il rifiuto con il motivo vale per tutte e due le rate, e l\'avviso parte una volta', function () {
    $s = cuiSegnalate($this);
    // L'amministratore dello studio, che risponde ai compiti dell'Action inbox.
    $studio = User::factory()->create(['email_verified_at' => now()]);
    $studio->assignRole(Role::AMMINISTRATORE->value);
    $this->actingAs($studio->fresh())->from(route('admin.inbox'))->post(route('admin.inbox.risposta', $s['compito']), ['tipo' => 'non_serve', 'motivo' => 'Il bonifico non c\'è sull\'estratto conto'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $ordinaria = $s['ordinaria1']->fresh();
    $lavori = $s['lavori1']->fresh();
    expect([$ordinaria->meta['status'], $lavori->meta['status']])->toBe(['rejected', 'rejected'])
        ->and([$ordinaria->meta['rejection_reason'], $lavori->meta['rejection_reason']])->toBe(['Il bonifico non c\'è sull\'estratto conto', 'Il bonifico non c\'è sull\'estratto conto'])
        ->and($s['compito']->fresh()->is_completed)->toBeTrue()
        ->and(array_column(cuiAvvisi($s), 0))->toBe([BonificoRivistoNotification::RIFIUTATO]);

    // Le due rate tornano nella cifra, «Da rivedere», e si segnalano di nuovo.
    $b = $this->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->viewData('page')['props']['posizione']['bonifici'][0];
    expect([$b['cifra'], $b['numero_rate']])->toBe([20000, 2])
        ->and(array_map(fn ($r) => [$r['segnalazione'], $r['motivo'], $r['segnalabile']], array_slice($b['rate'], 0, 2)))->toBe([
            ['rifiutata', 'Il bonifico non c\'è sull\'estratto conto', true], ['rifiutata', 'Il bonifico non c\'è sull\'estratto conto', true],
        ]);
});

test('«Fatto» resta spento finché una delle rate segnalate è in verifica; le rate della segnalazione sono quelle del compito', function () {
    $s = cuiSegnalate($this);

    expect(SegnalazioneDelBonifico::idDelleRate($s['compito']))->toBe([$s['ordinaria1']->id, $s['lavori1']->id])
        ->and(app(SegnalazioneDelBonifico::class)->fattoSpento($s['compito']))->toBeTrue()
        ->and(RispostePromemoria::perLeRighe(new \Illuminate\Database\Eloquent\Collection([$s['compito']]))[$s['compito']->id]['fatto_spento'])->toBe(RispostePromemoria::FRASE_PRIMA_L_INCASSO);

    // Una sola delle due ancora in verifica: ancora spento.
    $s['ordinaria1']->forceFill(['meta' => ['status' => 'paid'] + $s['ordinaria1']->fresh()->meta])->save();
    expect(RispostePromemoria::perLeRighe(new \Illuminate\Database\Eloquent\Collection([$s['compito']->fresh()]))[$s['compito']->id]['fatto_spento'])->toBe(RispostePromemoria::FRASE_PRIMA_L_INCASSO);

    // Un compito di prima, di una rata sola, ha solo `related_event_id`.
    $prima = $s['compito']->replicate();
    $meta = $prima->meta;
    unset($meta['context']['related_event_ids']);
    $prima->meta = $meta;
    expect(SegnalazioneDelBonifico::idDelleRate($prima))->toBe([$s['ordinaria1']->id]);
});
