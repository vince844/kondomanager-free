<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La voce sulla riga di un'unità si controlla come quella di una riga comune.
 *
 * Sulla riga di un'unità la voce decide chi paga (proprietario, inquilino, usufruttuario): il servizio la tiene come voce dell'addebito solo se è una
 * voce di spesa della gestione della fattura, altrimenti la butta. Fino a qui la richiesta saltava le righe con l'unità, quindi una voce di entrata o
 * di un'altra gestione si salvava e poi spariva in silenzio: la serratura dell'interno A, € 120,00, finiva al nudo proprietario invece che
 * all'usufruttuario. Ora la richiesta la rifiuta, con la stessa frase della riga comune. Il messaggio della voce mancante sulla riga di un'unità
 * dice perché la chiede.
 *
 * Fonte dell'atteso: `FatturaPassivaService::voceDellAddebito` (le voci che il servizio tiene). Cosa resta scoperto: lo storno e l'importazione, che
 * non passano dalla richiesta e restano sulla rete del servizio; la voce di un piano dei conti senza gestione, che la richiesta ammette come il servizio
 * ma che lo schema non lascia costruire (`piani_conti.gestione_id` è obbligatoria).
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\FatturaPassiva;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

function vruRigaUnita(array $s, ?int $contoId, float $euro = 120.00): array
{
    return be52Riga((int) $contoId, $euro, ['conto_id' => $contoId, 'immobile_id' => $s['unita']['A']->id, 'is_sopravvenienza' => false, 'descrizione' => 'Serratura']);
}

it('la riga di un\'unità con la voce di un\'altra gestione si rifiuta, in registrazione', function () {
    $s = be52Scenario($this);
    $str = be52GestioneStraordinaria($s);
    $tetto = Conto::create(['piano_conto_id' => $str['pc']->id, 'nome' => 'Lavori tetto', 'tipo' => 'spesa', 'importo' => 100000]);

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, be52Fornitore(), $tetto->id, 120.00, [
        'righe' => [vruRigaUnita($s, $tetto->id)],
    ], 'FT-815A'));

    expect(be52Errori()['righe.0.conto_id'][0] ?? null)->toBe('La voce «Lavori tetto» è della gestione «Gestione straordinaria», e la fattura è su «Gestione ordinaria»: '
        . 'scegli una voce di «Gestione ordinaria», oppure la gestione «Gestione straordinaria».')
        ->and(FatturaPassiva::count())->toBe(0);
});

it('la riga di un\'unità con una voce di entrata si rifiuta, in registrazione', function () {
    $s = be52Scenario($this);

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, be52Fornitore(), $s['entrata']->id, 50.00, [
        'righe' => [vruRigaUnita($s, $s['entrata']->id, 50.00)],
    ], 'FT-815B'));

    expect(be52Errori()['righe.0.conto_id'][0] ?? null)->toBe('«Affitto antenna» è una voce di entrata: il capitolo di una fattura è una voce di spesa. Scegli un\'altra voce.')
        ->and(FatturaPassiva::count())->toBe(0);
});

it('la riga di un\'unità con la voce di un\'altra gestione si rifiuta, in modifica, e la fattura resta com\'era', function () {
    $s = be52Scenario($this);
    $str = be52GestioneStraordinaria($s);
    $tetto = Conto::create(['piano_conto_id' => $str['pc']->id, 'nome' => 'Lavori tetto', 'tipo' => 'spesa', 'importo' => 100000]);
    $ft = be52FatturaAdPersonam($s, be52Fornitore(), $s['unita']['A']->id, 120.00, 'FT-815M');

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), be52PayloadModifica($ft, $s, [vruRigaUnita($s, $tetto->id)]));

    expect(be52Errori())->toHaveKey('righe.0.conto_id')
        ->and(DB::table('righe_fattura')->where('fattura_passiva_id', $ft->id)->value('conto_addebito_id'))->toBeNull();
});

it('controprova: la riga di un\'unità con la voce di spesa della gestione si registra e tiene la voce', function () {
    $s = be52Scenario($this);

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, be52Fornitore(), $s['spesa']->id, 70.00, [
        'righe' => [vruRigaUnita($s, $s['spesa']->id, 70.00)],
    ], 'FT-815C'))->assertSessionHasNoErrors();

    expect((int) DB::table('righe_fattura')->value('conto_addebito_id'))->toBe($s['spesa']->id);
});

it('controprova: in modifica la riga di un\'unità senza voce resta ammessa', function () {
    $s = be52Scenario($this);
    $ft = be52FatturaAdPersonam($s, be52Fornitore(), $s['unita']['A']->id, 120.00, 'FT-815S');

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), be52PayloadModifica($ft, $s, [vruRigaUnita($s, null)]));

    expect(be52Errori())->toBe([]);
});

it('la riga di un\'unità senza voce, in registrazione, dice perché la voce serve', function () {
    $s = be52Scenario($this);

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, be52Fornitore(), 0, 120.00, [
        'righe' => [vruRigaUnita($s, null)],
    ], 'FT-761'));

    expect(be52Errori()['righe.0.conto_id'][0] ?? null)
        ->toBe('Scegli la voce: per la riga di un\'unità decide chi paga fra proprietario e inquilino, oppure segna la riga come «fuori preventivo».');
});

it('controprova: la riga comune senza voce ha la frase di sempre', function () {
    $s = be52Scenario($this);

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, be52Fornitore(), 0, 120.00, [
        'righe' => [be52Riga(0, 120.00, ['conto_id' => null, 'is_sopravvenienza' => false])],
    ], 'FT-761C'));

    expect(be52Errori()['righe.0.conto_id'][0] ?? null)->toBe('Il capitolo di spesa è obbligatorio, oppure segna la riga come «fuori preventivo».');
});
