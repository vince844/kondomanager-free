<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La gestione di una fattura è del suo esercizio, e con l'anno a cavallo la fattura dei primi mesi della gestione è una spesa della gestione.
 *
 * Via Roma: esercizio 2026 (01/01–31/12/2026) con la «Gestione ordinaria» fatta con il condominio e la «Ordinaria 2025/26» (01/11/2025–31/10/2026)
 * fatta dall'amministratore. La fattura delle pulizie del 15/11/2025, € 300,00, registrata sulla 2025/26 senza la spunta della pregressa, va sulla voce
 * «Pulizie» di quella gestione: il server prende la spunta com'è, la pagina ora non la mette più da sola. Una gestione legata a un altro esercizio
 * non si accetta (prima la regola guardava solo il condominio). L'incasso senza righe a importo positivo sceglie la gestione con una regola scritta.
 *
 * Fonte dell'atteso: la decisione 788 e i conti a mano di ogni caso. Cosa resta scoperto: la pagina (`FatturaRegisterNewGestioneAnnoACavallo.test.ts`).
 */

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Models\Esercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoConto;
use App\Services\CondominioService;
use App\Services\Gestionale\SpesaPerVoceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/** La «Ordinaria 2025/26» nell'esercizio 2026, con il suo piano dei conti e la voce «Pulizie». */
function fgeAnnoACavallo($test, array &$s): array
{
    $g = $s['c']->gestioni()->create(['nome' => 'Ordinaria 2025/26', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31']);
    $g->esercizi()->attach($s['e']->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'Piano 2025/26']);

    return ['g' => $g, 'pc' => $pc, 'pulizie' => be52Voce($test, $s, $pc, 'Pulizie', 'spesa', '3.600,00')];
}

it('la fattura del 15/11/2025 sulla gestione 2025/26, non pregressa, va sulla voce «Pulizie» con € 300,00', function () {
    $s = be52Scenario($this);
    $cavallo = fgeAnnoACavallo($this, $s);
    $f = be52Fornitore();

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $cavallo['pulizie']->id, 300.00, [
        'gestione_id' => $cavallo['g']->id, 'data_documento' => '2025-11-15', 'data_scadenza' => '2025-12-15', 'is_pregresso' => false,
    ], 'FT-PUL-11'))->assertSessionHasNoErrors();

    $fattura = FatturaPassiva::where('numero_documento', 'FT-PUL-11')->firstOrFail();
    expect((bool) $fattura->is_pregresso)->toBeFalse()
        ->and((int) $fattura->gestione_id)->toBe($cavallo['g']->id)
        ->and((int) (app(SpesaPerVoceService::class)->perEsercizio($s['e'])[$cavallo['pulizie']->id] ?? 0))->toBe(30000);
});

it('una gestione di un altro esercizio si rifiuta sul campo della gestione, e non nasce niente', function () {
    $s = be52Scenario($this);
    $e2027 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $g2027 = $s['c']->gestioni()->create(['nome' => 'Ordinaria 2027', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    $g2027->esercizi()->attach($e2027->id);
    $f = be52Fornitore();

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 300.00, ['gestione_id' => $g2027->id], 'FT-ALTRO'));

    expect(be52Errori()['gestione_id'][0] ?? null)->toBe('La gestione «Ordinaria 2027» non è dell\'esercizio «Esercizio 2026»: scegline una di questo esercizio.')
        ->and(FatturaPassiva::count())->toBe(0);
});

it('in modifica la gestione deve essere dell\'esercizio della fattura', function () {
    $s = be52Scenario($this);
    $e2027 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $g2027 = $s['c']->gestioni()->create(['nome' => 'Ordinaria 2027', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    $g2027->esercizi()->attach($e2027->id);
    $f = be52Fornitore();
    $ft = be52FatturaDalServizio($s, $f, $s['spesa']->id, 100.00, 'FT-MOD');

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), be52PayloadModifica($ft, $s, [be52Riga($s['spesa']->id, 100.00)], ['gestione_id' => $g2027->id]));

    expect(be52Errori()['gestione_id'][0] ?? null)->toBe('La gestione «Ordinaria 2027» non è dell\'esercizio «Esercizio 2026»: scegline una di questo esercizio.')
        ->and((int) $ft->fresh()->gestione_id)->toBe($s['g']->id);
});

it('controprova: la gestione dell\'esercizio passa, e anche una gestione senza esercizi (dati vecchi)', function () {
    $s = be52Scenario($this);
    $senzaEsercizi = $s['c']->gestioni()->create(['nome' => 'Gestione vecchia', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $f = be52Fornitore();

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 100.00, [], 'FT-OK'))->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, 0, 100.00, [
        'gestione_id' => $senzaEsercizi->id, 'righe' => [['descrizione' => 'Servizio', 'importo_imponibile' => 100.00, 'aliquota_iva' => 0, 'conto_id' => null, 'is_sopravvenienza' => true]],
    ], 'FT-VECCHIA'));

    expect(be52Errori())->not->toHaveKey('gestione_id');
});

it('l\'incasso senza righe con due ordinarie va sull\'ordinaria che contiene la data, poi su quella che comincia prima', function () {
    $s = be52Scenario($this);
    $cavallo = fgeAnnoACavallo($this, $s);
    $e = $s['e']->fresh();

    expect(StoreIncassoRateAction::gestioneSenzaRighe($e, '2025-11-20'))->toBe($cavallo['g']->id)   // solo la 2025/26 contiene novembre 2025
        ->and(StoreIncassoRateAction::gestioneSenzaRighe($e, '2026-12-05'))->toBe($s['g']->id)       // solo la 2026 contiene dicembre 2026
        ->and(StoreIncassoRateAction::gestioneSenzaRighe($e, '2026-03-10'))->toBe($cavallo['g']->id); // tutte e due: la 2025/26, che comincia prima
});

it('controprova: l\'incasso senza righe con una sola gestione va su di lei', function () {
    $s = be52Scenario($this);

    expect(StoreIncassoRateAction::gestioneSenzaRighe($s['e']->fresh(), '2026-03-10'))->toBe($s['g']->id);
});
