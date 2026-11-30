<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Due cose che il servizio delle fatture buttava in silenzio.
 *
 * Lo storno passa alla nota che genera il suo registro (`dati_extra.audit_trail`: la fattura annullata, chi, quando), e la registrazione ricostruisce
 * `dati_extra` con le sole chiavi che conosce: il registro si perdeva. Solo lo storno lo può scrivere: la richiesta della registrazione scarta le
 * chiavi di `dati_extra` che non hanno una regola, quindi una pagina che lo mandasse non lo salva.
 *
 * In modifica, con la ritenuta spenta e il motivo «Altro», la nota scritta dall'amministratore arrivava al servizio e non si salvava (in
 * registrazione sì). Riaccesa la ritenuta, la nota vecchia non deve restare.
 */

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

it('la nota dello storno ricorda la fattura che annulla e chi l\'ha stornata', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 300.00, [], 'FT-135'))->assertSessionHasNoErrors();
    $ft = FatturaPassiva::where('numero_documento', 'FT-135')->firstOrFail();

    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.storno', [$s['c'], $ft]))->assertRedirect()->assertSessionHasNoErrors();
    $nota = FatturaPassiva::find($ft->fresh()->dati_extra['stornata_da_id']);

    expect($nota->dati_extra['audit_trail'] ?? null)->toBeArray()
        ->and($nota->dati_extra['audit_trail']['evento'])->toBe('storno_fattura')
        ->and((int) $nota->dati_extra['audit_trail']['fattura_originale_id'])->toBe($ft->id)
        ->and((int) $nota->dati_extra['audit_trail']['utente_id'])->toBe($this->user->id);
});

it('una registrazione dalla pagina non può scrivere il registro dello storno', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 300.00, [
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null, 'audit_trail' => ['evento' => 'storno_fattura', 'fattura_originale_id' => 1]],
    ], 'FT-135B'))->assertSessionHasNoErrors();

    expect(FatturaPassiva::where('numero_documento', 'FT-135B')->firstOrFail()->dati_extra['audit_trail'] ?? null)->toBeNull();
});

it('in modifica, con la ritenuta spenta e il motivo «Altro», la nota si salva; riaccesa la ritenuta, la nota sparisce', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();
    DB::table('fornitori')->where('id', $f->id)->update(['soggetto_ritenuta' => true, 'tipo_ritenuta' => 'appalto_4', 'natura_percipiente' => 'persona_fisica_irpef']);
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 300.00, [], 'FT-137'))->assertSessionHasNoErrors();
    $ft = FatturaPassiva::where('numero_documento', 'FT-137')->firstOrFail();
    expect((int) $ft->importo_ritenuta)->toBeGreaterThan(0);
    $righe = [be52Riga($s['spesa']->id, 300.00)];

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), be52PayloadModifica($ft, $s, $righe, [
        'applica_ritenuta' => false,
        'dati_extra' => ['fiscal' => ['motivo_esclusione_ritenuta' => 'override_manuale', 'motivo_esclusione_ritenuta_note' => 'Il fornitore ha già versato la ritenuta da sé']],
    ]))->assertRedirect()->assertSessionHasNoErrors();
    $fiscal = $ft->fresh()->dati_extra['fiscal'];
    expect($fiscal['motivo_esclusione_ritenuta'])->toBe('override_manuale')
        ->and($fiscal['motivo_esclusione_ritenuta_note'] ?? null)->toBe('Il fornitore ha già versato la ritenuta da sé');

    $this->actingAs($this->user)->put(route('admin.gestionale.fatture.update', [$s['c'], $ft]), be52PayloadModifica($ft, $s, $righe, [
        'applica_ritenuta' => true,
        'dati_extra' => ['fiscal' => ['motivo_esclusione_ritenuta' => null, 'motivo_esclusione_ritenuta_note' => 'Il fornitore ha già versato la ritenuta da sé']],
    ]))->assertRedirect()->assertSessionHasNoErrors();
    $fiscal = $ft->fresh()->dati_extra['fiscal'];
    expect((int) $ft->fresh()->importo_ritenuta)->toBeGreaterThan(0)
        ->and($fiscal['motivo_esclusione_ritenuta'] ?? null)->toBeNull()
        ->and($fiscal['motivo_esclusione_ritenuta_note'] ?? null)->toBeNull();
});
