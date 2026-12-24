<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La scheda di chi è morto, con l'arretrato passato a un erede e un sollecito già registrato (Coda 1262).
 *
 * Neri deve € 394,00 degli anni prima e € 27,47 di un sollecito emesso il 10/07/2026. Muore, e dal 01/09/2026 l'arretrato passa ad Anna. La sua scheda diceva
 * «€ 394,00 di credito»: la riga del sollecito, che non porta mai un riporto, bastava a far credere il saldo già dentro le quote. A mano: ciò che doveva è
 * passato tutto ad Anna, quindi zero.
 *
 * E al contrario: con € 387,00 di credito degli anni prima, passato ad Anna, la sua scheda diceva che doveva € 387,00, e «Rate scadute» teneva la rata 1
 * due volte, a nome di Neri e di Anna, anche senza il sollecito.
 */

use App\Models\Anagrafica;
use App\Models\Saldo;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\Debiti\ElencoRateScadute;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/AccessoriScenario.php';
require_once __DIR__ . '/../../Support/agendaDelPortale.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    cifreDelPortaleAccese();
    adbAdmin($this);
    $this->withoutVite();
});

/** Le cifre in testa all'estratto conto della persona. */
function sdsScheda($test, array $s, Anagrafica $chi): array
{
    app()->forgetScopedInstances();

    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $chi]))->assertOk()->viewData('page')['props']['stats'];
}

it('dopo la successione la scheda di Neri dice zero, con il sollecito e senza', function (int $anniPrima, bool $conIlSollecito) {
    $s = accViaVerdi($this);
    $neri = $s['persone']['Neri'];
    $u1 = $s['unita']['U1'];
    Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $neri->id, 'immobile_id' => $u1->id, 'gestione_id' => $s['g']->id,
        'saldo_iniziale' => $anniPrima, 'origine' => 'manuale', 'is_applicato' => false]);

    $this->travelTo('2026-07-10 10:00:00');
    if ($conIlSollecito) {
        adbRegistra($this, $s, [['chi' => 'Neri', 'unita' => 'U1', 'euro' => '27,47', 'causale' => 'Sollecito', 'scadenza' => '2026-07-10', 'natura' => 'accessorio',
            'tipo_accessorio' => 'sollecito', 'base' => 'delibera', 'riferimento' => 'del 14/03/2026, verbale n. 1', 'conto_id' => $s['postali']->id]])->assertCreated();
    }
    // € 300,00 della rata 1, gli anni prima e, se c'è, € 27,47 del sollecito.
    $doveva = 30000 + $anniPrima + ($conIlSollecito ? 2747 : 0);
    expect((int) sdsScheda($this, $s, $neri)['saldo_raw'])->toBe($doveva);

    $anna = Anagrafica::forceCreate(['nome' => 'Anna', 'email' => 'anna-1262@test.it', 'indirizzo' => 'Via Verdi 1', 'codice_fiscale' => 'ANNA120000000001']);
    $anna->condomini()->attach($s['c']->id);
    $this->travelTo('2026-09-10 10:00:00');
    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $u1]), ['tipo' => 'successione', 'riga_uscente_id' => $s['righe']['Neri'],
        'decorrenza' => '2026-09-01', 'quota' => 100, 'tipologia' => 'proprietario', 'eredi' => [['anagrafica_id' => $anna->id, 'quota' => 100]], 'arretrato' => 'eredi',
        'erede_di_riferimento' => $anna->id, 'copia_autentica' => false, 'estremi_titolo' => 'dichiarazione n. 1', 'pertinenze' => [], 'ho_letto' => true,
        'nota_cancello' => 'Dichiarazione di successione letta'])->assertSessionHasNoErrors();

    expect((int) sdsScheda($this, $s, $neri)['saldo_raw'])->toBe(0);

    // Le altre letture: la scheda del credito, che decide il rimborso e che il portale mostra, e «Rate scadute», da cui parte il sollecito. La rata 1 è una
    // volta sola, a nome di Anna.
    app()->forgetScopedInstances();
    $credito = app(CreditoService::class);
    $netto = $credito->nettoDellaPersona($s['c']->id, $neri->id);
    expect([$netto['netto_cents'], $netto['da_versare_cents'], array_sum($credito->tettoDelRimborso($s['c']->id, $neri->id))])->toBe([0, 0, 0]);
    $elenco = app(ElencoRateScadute::class);
    $scadute = $elenco->righe($s['c'], $elenco->filtriNormalizzati([]))->pluck('importo', 'anagrafica_id');
    expect($scadute->has($neri->id))->toBeFalse()
        ->and((int) $scadute[$anna->id])->toBe(30000 + ($conIlSollecito ? 2747 : 0));

    // Ciò che Neri doveva, o il suo credito, è tutto di Anna.
    expect((int) sdsScheda($this, $s, $anna)['saldo_raw'])->toBe($doveva);
})->with(['un debito' => 39400, 'un credito' => -38700])->with(['con il sollecito' => true, 'senza' => false]);
