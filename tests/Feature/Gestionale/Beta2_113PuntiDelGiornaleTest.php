<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, parte A (A2, A5): i punti del giornale scrivono dove dice la data, con le cifre delle decisioni.
 *
 * - **G07 (1081, 1096, 1095):** l'incasso del 30/12/2026 registrato a gennaio va nel 2026 terminato alla sua data; con il 2026 bloccato nel 2027 al
 *   01/01/2027, e la data del versamento resta sulle quote; il bonifico del 04/01/2027 di € 200,00 senza il 2027 si rifiuta con «apri il 2027».
 * - **A5 (K85):** l'incasso stornato in un anno bloccato resta «registrata»; la pagina lo sa dal server, e il secondo «Storna» lo dice.
 * - **G18 (1097, 1103, 1096, 1111, 1095):** il giorno della scrittura della fattura dentro il periodo dell'esercizio scelto; la nota di credito di € 80,00
 *   del 10/12/2026 con il 2026 bloccato va nel 2027 al 01/01/2027; dopo la fine dell'in corso il rifiuto.
 * - **G19 (1098) e X04:** lo storno della fattura doppia di € 1.220,00 nel 2026 terminato resta nel 2026 alla data della fattura; con il 2026 bloccato va
 *   nel 2027 al 01/01/2027; lo svuota-cestino non tocca le scritture del bloccato.
 * - **G21, PG03 (1114) e G22 (1099):** il pagamento di € 900,00 va dove dice la data; la sua data nuova in un altro esercizio si rifiuta; lo storno
 *   secondo la natura.
 * - **G29 e X01 (1100):** la rata 4/4 di € 3.000,00 del piano 2026 terminato si emette nel 2027 con una data del 2027, non del 31/12/2026; l'emissione di un
 *   anno bloccato non si annulla.
 * - **G02, F01:** senza un esercizio in corso, niente ripiego sull'ultimo esercizio.
 */

use App\Enums\NaturaStorno;
use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Exceptions\Pagamenti\PagamentoModificaVietataException;
use App\Models\Esercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Services\Gestionale\FatturaPassivaService;
use App\Services\Gestionale\PagamentoFornitoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';
require_once __DIR__.'/LetturaDebitiProva.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
});

/** Il 2026 dello scenario nello stato dato e il 2027 in corso, legato alla gestione. */
function pdgApri2027(array $s, string $stato2026): Esercizio
{
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => $stato2026]);
    $e = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'stato' => 'aperto']);
    legaAEsercizio($e, $s['g']->id);

    return $e;
}

/** L'ultima scrittura del tipo, nel condominio: esercizio e giorno. */
function pdgUltima(array $s, string $tipo): array
{
    $r = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', $tipo)->orderByDesc('id')->first();

    return [(int) $r->esercizio_id, substr((string) $r->data_competenza, 0, 10)];
}

it('G07 (1081): l\'incasso del 30/12/2026 registrato il 05/01/2027 va nel 2026 terminato, alla sua data', function () {
    $s = vrmBase($this);
    pdgApri2027($s, 'terminato');
    vrmGiorno($this, '2027-01-05');
    vrmIncassa($this, $s, 'ugo', [vrmQuote($s, 'ugo')[1] => 17125], '2026-12-30');

    expect(pdgUltima($s, 'incasso_rata'))->toBe([(int) $s['e']->id, '2026-12-30']);
});

it('G07 (1096): con il 2026 bloccato lo stesso incasso va nel 2027 al 01/01/2027, e le quote tengono la data del versamento', function () {
    $s = vrmBase($this);
    $e27 = pdgApri2027($s, 'bloccato');
    vrmGiorno($this, '2027-01-05');
    $id = vrmIncassa($this, $s, 'ugo', [vrmQuote($s, 'ugo')[1] => 17125], '2026-12-30');

    expect(pdgUltima($s, 'incasso_rata'))->toBe([(int) $e27->id, '2027-01-01'])
        ->and(DB::table('quota_scrittura')->where('scrittura_contabile_id', $id)->pluck('data_pagamento')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all())
        ->toBe(['2026-12-30']);
});

it('G07 (1096) e la (dd) della prova insieme: la pagina dice dove è andato l\'incasso spostato; senza spostamento resta la frase di sempre', function () {
    $s = vrmBase($this);
    pdgApri2027($s, 'bloccato');
    vrmGiorno($this, '2027-01-05');
    vrmIncassa($this, $s, 'ugo', [vrmQuote($s, 'ugo')[1] => 17125], '2026-12-30');
    $nome2026 = (string) DB::table('esercizi')->where('id', $s['e']->id)->value('nome');

    expect(session('message.message'))->toBe('Incasso registrato. Il 30/12/2026 è nell\'«' . $nome2026 . '», che è bloccato: l\'incasso è andato nell\'«Esercizio 2027» al 01/01/2027; il documento tiene il 30/12/2026.');

    vrmIncassa($this, $s, 'ugo', [vrmQuote($s, 'ugo')[2] => 100], '2027-01-04');
    expect(session('message.message'))->toBe('Incasso registrato con successo.');
});

it('G07 (1095): il bonifico del 04/01/2027 di € 200,00 senza il 2027 si rifiuta con la frase e il codice, e non scrive niente', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2027-01-04');
    $prima = DB::table('scritture_contabili')->count();

    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['persone']['ugo']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-01-04', 'importo_totale' => '200.00',
        'descrizione' => 'Bonifico', 'eccedenza' => '28.75', 'gestione_id' => $s['g']->id,
        'dettaglio_pagamenti' => [['rata_id' => vrmQuote($s, 'ugo')[1], 'importo' => '171.25']],
    ])->assertSessionHasErrors([EsercizioDaAprireException::CODICE => 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.']);

    expect(DB::table('scritture_contabili')->count())->toBe($prima);
});

it('A5 (K85): l\'incasso stornato nel 2026 bloccato resta «registrata»; la pagina riceve «stornato» e il secondo «Storna» dice quando è stato stornato', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-12-10');
    $id = vrmIncassa($this, $s, 'ugo', [vrmQuote($s, 'ugo')[1] => 17125], '2026-12-10');
    pdgApri2027($s, 'bloccato');
    vrmGiorno($this, '2027-01-15');
    lcdStorna($this, $s, $id, ['natura_storno' => 'errore_registrazione']);

    $props = $this->actingAs($this->user)->get(route('admin.gestionale.movimenti-rate.show', [$s['c'], $id]))->viewData('page')['props'];
    $secondo = $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $id]), ['natura_storno' => 'errore_registrazione', 'motivo' => 'Di nuovo']);

    expect(DB::table('scritture_contabili')->where('id', $id)->value('stato'))->toBe('registrata')
        ->and($props['stornato'])->toBeTrue()
        ->and($props['storno']['vale_dal'])->toBe('2027-01-01');
    $secondo->assertSessionHas('message.type', 'error')->assertSessionHas('message.message', "L'incasso è già stornato il 15/01/2027.");
    expect(DB::table('scritture_contabili')->where('scrittura_padre_id', $id)->where('tipo_movimento', 'rettifica')->count())->toBe(1);
});

it('G18 (1097, 1103, 1096, 1111, 1095): il giorno della scrittura della fattura sta nel periodo dell\'esercizio scelto', function () {
    $s = vrmBase($this);
    $e27 = pdgApri2027($s, 'terminato');
    $c = (int) $s['c']->id;

    // La fattura tardiva nel 2026 terminato: la fine del «Costo maturato», o l'ultimo giorno dell'esercizio (1103).
    expect(FatturaPassivaService::giornoNelGiornale($c, (int) $s['e']->id, '2027-01-15', '2026-11-30'))->toBe('2026-11-30')
        ->and(FatturaPassivaService::giornoNelGiornale($c, (int) $s['e']->id, '2027-01-15', null))->toBe('2026-12-31')
        ->and(FatturaPassivaService::giornoNelGiornale($c, (int) $s['e']->id, '2027-01-15', '2027-01-10'))->toBe('2026-12-31')
        // La data del suo esercizio resta la sua; nell'in corso scelto una data del terminato va al suo primo giorno (1096).
        ->and(FatturaPassivaService::giornoNelGiornale($c, (int) $s['e']->id, '2026-12-10', null))->toBe('2026-12-10')
        ->and(FatturaPassivaService::giornoNelGiornale($c, (int) $e27->id, '2026-12-10', null))->toBe('2027-01-01')
        // Prima del primo esercizio: l'in corso, al suo primo giorno (1111), come la pregressa.
        ->and(FatturaPassivaService::giornoNelGiornale($c, (int) $e27->id, '2024-10-31', null))->toBe('2027-01-01');
    // Dopo la fine dell'in corso: il rifiuto (1095).
    expect(fn () => FatturaPassivaService::giornoNelGiornale($c, (int) $e27->id, '2028-01-04', null))
        ->toThrow(EsercizioDaAprireException::class, 'Il 04/01/2028 non cade in nessun esercizio: il 2027 è finito il 31/12/2027. Apri il 2028 e registra di nuovo.');
});

it('G18 (1081, 1103): il gasolio di € 1.200,00 con fattura del 15/01/2027 si registra dal modulo nel 2026 terminato, alla fine del «Costo maturato»; con il 2026 bloccato la richiesta non accetta l\'esercizio', function () {
    $s = vrmBase($this);
    pdgApri2027($s, 'terminato');
    vrmGiorno($this, '2027-01-20');

    $gasolio = vrmFattura($this, $s, $s['fornitore'], 'GASOLIO', [[$s['pulizie']->id, 1200.00]], '2027-01-15', ['competenza_dal' => '2026-11-01', 'competenza_al' => '2026-11-30']);
    expect((int) $gasolio->esercizio_id)->toBe((int) $s['e']->id)->and($gasolio->data_documento->format('Y-m-d'))->toBe('2027-01-15')
        ->and(pdgUltima($s, 'fattura_acquisto'))->toBe([(int) $s['e']->id, '2026-11-30']);

    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'bloccato']);
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), array_merge(be52PayloadFattura($s, $s['fornitore'], $s['pulizie']->id, 0, [
        'data_documento' => '2027-01-16', 'data_scadenza' => '2027-01-16',
        'righe' => [['descrizione' => 'Gasolio', 'importo_imponibile' => 100.00, 'aliquota_iva' => 0, 'conto_id' => $s['pulizie']->id, 'is_sopravvenienza' => false]],
    ], 'GASOLIO-2'), ['competenza_dal' => '2026-11-01', 'competenza_al' => '2026-11-30']))->assertSessionHasErrors('esercizio_id');
    expect(DB::table('fatture_passive')->where('numero_documento', 'GASOLIO-2')->exists())->toBeFalse();
});

it('G18 (1096): la nota di credito di € 80,00 del 10/12/2026, con il 2026 bloccato, va nel 2027 al 01/01/2027 e tiene la sua data di documento', function () {
    $s = vrmBase($this);
    $e27 = pdgApri2027($s, 'bloccato');
    vrmGiorno($this, '2027-01-20');
    $nota = vrmFattura($this, $s, $s['fornitore'], 'NC-80', [[$s['pulizie']->id, 80.00]], '2026-12-10', ['tipo_documento' => 'nota_credito', 'esercizio_id' => $e27->id]);

    expect(pdgUltima($s, 'fattura_acquisto'))->toBe([(int) $e27->id, '2027-01-01'])
        ->and($nota->data_documento->format('Y-m-d'))->toBe('2026-12-10')
        ->and((int) $nota->esercizio_id)->toBe((int) $e27->id);
});

it('G19 (1098) e X04: lo storno della fattura doppia di € 1.220,00 resta nel 2026 terminato alla sua data; con il 2026 bloccato va nel 2027 al 01/01/2027, e il cestino del bloccato resta', function (string $stato, bool $nel2026, string $giorno) {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-12-10');
    $doppia = vrmFattura($this, $s, $s['fornitore'], 'FT-DOPPIA', [[$s['pulizie']->id, 1000.00, 22]], '2026-12-10');
    expect($doppia->totale_documento)->toBe(122000);
    // Una scrittura del 2026 già nel cestino: lo svuota-cestino dello storno non la tocca se il 2026 è bloccato (X04).
    $cestino = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'gestione_id' => $s['g']->id,
        'data_registrazione' => '2026-12-10', 'data_competenza' => '2026-12-10', 'numero_protocollo' => 'CESTINO-1', 'causale' => 'Nel cestino', 'tipo_movimento' => 'rettifica', 'stato' => 'registrata',
        'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $e27 = pdgApri2027($s, $stato);
    vrmGiorno($this, '2027-01-10');

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c'], $doppia]))->assertSessionHasNoErrors();

    expect(pdgUltima($s, 'storno_fattura'))->toBe([(int) ($nel2026 ? $s['e']->id : $e27->id), $giorno])
        ->and(DB::table('scritture_contabili')->where('id', $cestino)->exists())->toBe($stato === 'bloccato');
})->with([
    'terminato' => ['terminato', true, '2026-12-10'],
    'bloccato' => ['bloccato', false, '2027-01-01'],
]);

it('G21, PG03 (1114) e G22 (1099): il pagamento di € 900,00 del 22/12/2026 sta nel 2026 terminato; spostarlo al 2027 si rifiuta; lo storno segue la natura', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-12-01');
    $ft = vrmFattura($this, $s, $s['fornitore'], 'FT-900', [[$s['manutenzioni']->id, 900.00]], '2026-12-01');
    $e27 = pdgApri2027($s, 'terminato');
    vrmGiorno($this, '2027-01-10');
    $p = vrmPaga($this, $s, $s['fornitore'], [[$ft, 'pagamento', 90000]], '2026-12-22', extra: ['esercizio_id' => $e27->id]);

    // Dove dice la data, non dove dice il modulo (1097: il pagamento non si sceglie).
    expect(pdgUltima($s, 'pagamento_fornitore'))->toBe([(int) $s['e']->id, '2026-12-22']);
    expect(fn () => app(PagamentoFornitoreService::class)->aggiornaPagamento($p->fresh(), ['data_pagamento' => '2027-01-05']))
        ->toThrow(PagamentoModificaVietataException::class, "Il 05/01/2027 è nell'«Esercizio 2027»: storna il pagamento e registralo di nuovo con la data giusta.");

    // L'errore resta nel 2026 alla data dell'originale (1099).
    app(PagamentoFornitoreService::class)->stornaPagamento($p->fresh(), 'Registrato due volte', NaturaStorno::ERRORE_REGISTRAZIONE);
    expect(pdgUltima($s, 'storno_pagamento_fornitore'))->toBe([(int) $s['e']->id, '2026-12-22']);
});

it('G22 (1099): il pagamento tornato indietro si storna nel 2027 con la data di oggi', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-12-01');
    $ft = vrmFattura($this, $s, $s['fornitore'], 'FT-900', [[$s['manutenzioni']->id, 900.00]], '2026-12-01');
    vrmGiorno($this, '2026-12-22');
    $p = vrmPaga($this, $s, $s['fornitore'], [[$ft, 'pagamento', 90000]], '2026-12-22');
    $e27 = pdgApri2027($s, 'terminato');
    vrmGiorno($this, '2027-01-15');

    app(PagamentoFornitoreService::class)->stornaPagamento($p->fresh(), 'Bonifico respinto', NaturaStorno::VERSAMENTO_TORNATO);

    expect(pdgUltima($s, 'storno_pagamento_fornitore'))->toBe([(int) $e27->id, '2027-01-15']);
});

it('PG03 (1096): un pagamento di un anno bloccato non si modifica, e la frase dice l\'esercizio', function () {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-12-01');
    $ft = vrmFattura($this, $s, $s['fornitore'], 'FT-900', [[$s['manutenzioni']->id, 900.00]], '2026-12-01');
    vrmGiorno($this, '2026-12-22');
    $p = vrmPaga($this, $s, $s['fornitore'], [[$ft, 'pagamento', 90000]], '2026-12-22');
    pdgApri2027($s, 'bloccato');

    expect(fn () => app(PagamentoFornitoreService::class)->aggiornaPagamento($p->fresh(), ['data_pagamento' => '2026-12-22']))
        ->toThrow(PagamentoModificaVietataException::class, "Il pagamento appartiene all'esercizio «{$s['e']->nome}», bloccato: usa lo storno.");
});

it('G29 (1100): la rata 4/4 di € 3.000,00 del piano 2026 terminato si emette nel 2027 con una data del 2027; con il 31/12/2026 si rifiuta con la frase', function () {
    $this->travelTo('2026-01-02 09:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 4, 'prima_rata', [], 1200000, '2026-03-31', 31);
    $this->travelTo('2026-03-01 10:00:00');
    lcdEmetti($this, $s, [1, 2, 3], '2026-03-01');
    $e27 = pdgApri2027($s, 'terminato');
    $this->travelTo('2027-01-10 10:00:00');
    expect((int) DB::table('rate_quote')->where('rata_id', lcdRata($s, 4))->sum('importo'))->toBe(300000);

    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), ['rate_ids' => [lcdRata($s, 4)], 'data_emissione' => '2026-12-31', 'invia_notifiche' => false])
        ->assertSessionHas('message.type', 'error')
        ->assertSessionHas('message.message', "Il 31/12/2026 è nell'esercizio «{$s['e']->nome}», terminato: l'emissione sta nell'esercizio in corso «Esercizio 2027», con una data dal 01/01/2027 al 31/12/2027.");
    expect(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'emissione_rata')->where('esercizio_id', $e27->id)->count())->toBe(0);

    lcdEmetti($this, $s, [4], '2027-01-10');
    expect(pdgUltima($s, 'emissione_rata'))->toBe([(int) $e27->id, '2027-01-10']);
});

it('X01: l\'emissione di un anno bloccato non si annulla; nel terminato sì', function (string $stato, bool $annullata) {
    $this->travelTo('2026-01-02 09:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 4, 'prima_rata', [], 1200000, '2026-03-31', 31);
    $this->travelTo('2026-03-01 10:00:00');
    lcdEmetti($this, $s, [1], '2026-03-01');
    pdgApri2027($s, $stato);
    $this->travelTo('2027-01-10 10:00:00');

    $r = $this->actingAs($this->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$s['c'], $s['piano'], lcdRata($s, 1)]));

    if ($annullata) {
        $r->assertSessionHas('message.type', 'success');
    } else {
        $r->assertSessionHas('message.message', "L'emissione è nell'esercizio «{$s['e']->nome}», {$stato}: non si annulla.");
    }
    expect(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'emissione_rata')->count())->toBe($annullata ? 0 : 1);
    // Un `chiuso` rimasto è chiuso come il bloccato (scettico della tappa 2, B1): prima passava la guardia dell'emissione e finiva in «Si è verificato un errore».
})->with(['bloccato' => ['bloccato', false], 'approvato' => ['approvato', false], 'chiuso rimasto' => ['chiuso', false], 'terminato' => ['terminato', true]]);

it('G02: senza un esercizio in corso l\'accredito del già versato non ricade sull\'ultimo esercizio bloccato', function () {
    $s = vrmBase($this);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'bloccato']);

    expect(\App\Actions\Cassa\RegistraContributoInCassaAction::motivoDelRifiuto($s['cassa']->fresh()))->toBe(\App\Actions\Cassa\RegistraContributoInCassaAction::SENZA_ESERCIZIO);
});

it('F01: senza un esercizio in corso le deleghe F24 non si preparano nell\'ultimo esercizio scritto', function () {
    $s = vrmBase($this);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);

    $this->actingAs($this->user)->post(route('admin.gestionale.f24.genera', [$s['c']]))
        ->assertSessionHas('message.message', (new \App\Exceptions\Gestionale\NessunEsercizioInCorsoException())->getMessage());
    expect(DB::table('deleghe_f24')->count())->toBe(0);
});
