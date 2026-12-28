<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'aliquota IVA della fattura dal lato del server (Coda 1307). La pagina legge «10,5» come 10,5 e la manda così: € 100,00 si registrano a € 110,50.
 * Un'aliquota che non è un numero arriva com'è scritta e si rifiuta con una frase che dice che cosa scrivere, nella registrazione, nella pregressa e nella
 * modifica; non nasce e non cambia niente. Prima la pagina metteva 22 al suo posto e il rifiuto non partiva mai.
 *
 * Fonte dell'atteso: € 100,00 × 10,5 % = € 10,50. Cosa resta scoperto: la pagina (`FatturaAliquotaEIban.test.ts`).
 */

use App\Models\Gestionale\FatturaPassiva;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

const FAN_FRASE = 'L\'aliquota IVA deve essere un numero, per esempio 10 o 10,5.';

beforeEach(function () {
    $this->user = be52Utente();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

it('€ 100,00 al 10,5 % si registrano a € 110,50, con l\'aliquota scritta sulla riga', function () {
    $s = be52Scenario($this);

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, be52Fornitore(), $s['spesa']->id, 100.00, [
        'righe' => [be52Riga($s['spesa']->id, 100.00, ['aliquota_iva' => 10.5])],
    ], 'FT-105'))->assertSessionHasNoErrors();

    $ft = FatturaPassiva::where('numero_documento', 'FT-105')->firstOrFail();
    expect([(int) $ft->importo_imponibile, (int) $ft->importo_iva, (int) $ft->totale_documento])->toBe([10000, 1050, 11050])
        ->and((float) $ft->righe()->first()->aliquota_iva)->toBe(10.5);
});

it('nella registrazione «dieci» si rifiuta con la frase, sulla riga e sulla pregressa, e non nasce niente', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 100.00, [
        'righe' => [be52Riga($s['spesa']->id, 100.00, ['aliquota_iva' => 'dieci'])],
    ], 'FT-DIECI'));
    expect(be52Errori()['righe.0.aliquota_iva'] ?? null)->toBe([FAN_FRASE]);

    $this->flushSession();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadPregressa($s, $f, [
        'imponibile_pregresso' => 100, 'aliquota_iva_pregressa' => 'dieci',
    ], 'FT-PREG'));
    expect(be52Errori()['aliquota_iva_pregressa'] ?? null)->toBe([FAN_FRASE])
        ->and(FatturaPassiva::count())->toBe(0);
});

it('nella modifica «dieci» si rifiuta con la stessa frase, e la fattura resta com\'era', function () {
    $s = be52Scenario($this);
    $ft = be52FatturaDalServizio($s, be52Fornitore(), $s['spesa']->id, 100.00, 'FT-MOD');

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), be52PayloadModifica($ft, $s, [be52Riga($s['spesa']->id, 100.00, ['aliquota_iva' => 'dieci'])]));

    expect(be52Errori()['righe.0.aliquota_iva'] ?? null)->toBe([FAN_FRASE])
        ->and((int) $ft->fresh()->totale_documento)->toBe(10000);
});
