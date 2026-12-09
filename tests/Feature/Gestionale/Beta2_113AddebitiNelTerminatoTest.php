<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B2 (decisione 1101; righe G30, P05, X05): l'addebito di una spesa fatturata nel terminato nasce nel piano degli addebiti
 * del terminato, e la sua scrittura di emissione sta nell'in corso, con una data del suo periodo (1100). Nel terminato non nasce un addebito senza una
 * spesa fatturata in quell'anno; in approvato e bloccato non nasce niente (1096). Nel terminato l'addebito si annulla ancora.
 *
 * Il caso: Via Roma (Ugo su A, Bice su C); il fabbro di € 180,00 fatturato il 10/12/2026 sulla riga di C; il 10/02/2027 il 2026 è terminato (o bloccato)
 * e il 2027 in corso. Centesimi.
 */

use App\Models\Esercizio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/RendicontoViaRomaScenario.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/AddebitiInOgniCombinazioneScenario.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/** Via Roma con la fattura del fabbro sulla riga di C, il 2026 nello stato dato e il 2027 in corso; il giorno è il 10/02/2027. */
function b2adScenario($test, string $stato2026): array
{
    $s = vrmScenario($test);
    vrmGiorno($test, '2026-12-10');
    $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], 0, 0, [
        'data_documento' => '2026-12-10', 'data_scadenza' => '2027-01-10',
        'righe' => [['descrizione' => 'Fabbro, serratura di C', 'importo_imponibile' => 180.00, 'aliquota_iva' => 0, 'conto_id' => null, 'immobile_id' => $s['unita']['C']->id,
            'is_sopravvenienza' => true, 'concorre_base_ritenuta' => true]],
    ], 'FT-FABBRO'))->assertSessionHasNoErrors();
    $riga = (int) DB::table('righe_fattura as rf')->join('fatture_passive as fp', 'fp.id', '=', 'rf.fattura_passiva_id')->where('fp.numero_documento', 'FT-FABBRO')
        ->where('fp.condominio_id', $s['c']->id)->value('rf.id');
    $e27 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    app(\App\Services\CondominioService::class)->createDefaultGestione($s['c'], $e27);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => $stato2026]);
    vrmGiorno($test, '2027-02-10');

    return [$s, $e27, $riga];
}

it('1101 — il fabbro di € 180,00 fatturato nel 2026 terminato si addebita a Bice nel piano degli addebiti del 2026; l\'emissione sta nel 2027, il 10/02/2027', function () {
    [$s, $e27, $riga] = b2adScenario($this, 'terminato');

    $rataId = aocAddebita($this, $s, [['chi' => 'bice', 'unita' => 'C', 'euro' => '180,00', 'causale' => 'Fabbro, serratura di C', 'natura' => 'contributo',
        'riga_fattura_id' => $riga, 'scadenza' => '2027-02-28']])->assertCreated()->json('rate.0');

    $piano = DB::table('piani_rate')->join('rate', 'rate.piano_rate_id', '=', 'piani_rate.id')->where('rate.id', $rataId)->first(['piani_rate.natura', 'piani_rate.esercizio_id']);
    $scrittura = aocScrittura($s, (int) aocQuota($rataId)->scrittura_contabile_id, $rataId);
    expect([$piano->natura, (int) $piano->esercizio_id])->toBe(['addebiti', (int) $s['e']->id])
        ->and([$scrittura['esercizio'], $scrittura['giorno']])->toBe([(int) $e27->id, '2027-02-10'])
        ->and((int) aocQuota($rataId)->importo)->toBe(18000);

    // X05: nel terminato l'addebito si annulla ancora.
    aocAnnulla($this, $s, $rataId)->assertOk();
});

it('1101 — nel 2026 terminato un addebito senza una spesa fatturata in quell\'anno si rifiuta: va nell\'esercizio in corso', function () {
    [$s] = b2adScenario($this, 'terminato');

    aocAddebita($this, $s, [['chi' => 'bice', 'unita' => 'C', 'euro' => '25,00', 'causale' => 'Spese di sollecito', 'scadenza' => '2027-02-28']])->assertStatus(422)
        ->assertJsonPath('errors.addebiti.0', 'L\'esercizio «Esercizio 2026», terminato, riceve solo l\'addebito di una spesa fatturata nel suo periodo: «Spese di sollecito» '
            . 'si registra nell\'esercizio in corso.');
});

it('1096 — nel 2026 bloccato anche il fabbro fatturato nel 2026 non si addebita lì: va nell\'esercizio in corso', function () {
    [$s, , $riga] = b2adScenario($this, 'bloccato');

    aocAddebita($this, $s, [['chi' => 'bice', 'unita' => 'C', 'euro' => '180,00', 'causale' => 'Fabbro, serratura di C', 'natura' => 'contributo',
        'riga_fattura_id' => $riga, 'scadenza' => '2027-02-28']])->assertStatus(422)
        ->assertJsonPath('errors.addebiti.0', 'L\'esercizio «Esercizio 2026», bloccato, non cambia più: l\'addebito si registra nell\'esercizio in corso.');
});
