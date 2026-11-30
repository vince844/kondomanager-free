<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La regolazione immediata si protegge dai doppioni con la chiave del modulo (`idempotency_key`): lo stesso invio due volte (un doppio clic, la rete
 * che ritenta) fa una registrazione sola, e il secondo porta alla prima. La chiave si cerca dentro il condominio e il tipo di movimento: la chiave di un
 * altro movimento, o di un altro condominio, si rifiuta senza scrivere niente. Senza chiave (una richiesta scritta a mano) due invii fanno due
 * registrazioni, come prima: il programma non distingue un doppione da due spese vere.
 *
 * Le cifre: una regolazione di € 50,00 il 30/06/2026.
 */

use App\Models\Gestionale\ScritturaContabile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $this->travelTo(Carbon::parse('2026-06-30 10:00', 'Europe/Rome'));
    $this->s = be52Scenario($this);
    app(\App\Actions\Cassa\RegistraAperturaCassaAction::class)->execute($this->s['cassa']->fresh());
});

function rdiInvia($test, array $extra = [])
{
    $s = $test->s;

    return $test->actingAs($test->user)->post(route('admin.gestionale.regolazioni-immediate.store', [$s['c']]), array_merge([
        'gestione_id' => $s['g']->id, 'esercizio_id' => $s['e']->id, 'conto_id' => $s['spesa']->id, 'cassa_id' => $s['cassa']->id, 'fornitore_id' => null,
        'data_operazione' => '2026-06-30', 'causale' => 'Commissione tenuta conto', 'importo' => 50.00,
    ], $extra));
}

function rdiRegolazioni($test)
{
    return ScritturaContabile::where('condominio_id', $test->s['c']->id)->where('tipo_movimento', 'regolazione_immediata')->orderBy('id')->get();
}

it('lo stesso invio due volte con la stessa chiave fa una registrazione sola, e il secondo porta alla prima con la frase che lo dice', function () {
    $chiave = (string) Str::uuid();
    rdiInvia($this, ['idempotency_key' => $chiave])->assertRedirect()->assertSessionHasNoErrors();
    $prima = rdiRegolazioni($this)->sole();

    rdiInvia($this, ['idempotency_key' => $chiave])
        ->assertRedirect(route('admin.gestionale.scritture.show', ['condominio' => $this->s['c']->id, 'scrittura' => $prima->id]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => $m['type'] === 'info' && $m['message'] === "Questa regolazione era già registrata: {$prima->numero_protocollo}.");

    expect(rdiRegolazioni($this)->pluck('id')->all())->toBe([$prima->id])
        ->and($prima->fresh()->idempotency_key)->toBe($chiave)
        ->and(DB::table('righe_scritture')->where('scrittura_id', $prima->id)->count())->toBe(2);

    // Con «Registra e nuova» il secondo invio torna al modulo, come il primo.
    rdiInvia($this, ['idempotency_key' => $chiave, 'crea_altro' => true])
        ->assertRedirect(route('admin.gestionale.regolazioni-immediate.create', ['condominio' => $this->s['c']->id]));
    expect(rdiRegolazioni($this))->toHaveCount(1);
});

it('la chiave di un altro movimento si rifiuta, e non si scrive niente', function () {
    $chiave = (string) Str::uuid();
    $altro = ScritturaContabile::create(['condominio_id' => $this->s['c']->id, 'esercizio_id' => $this->s['e']->id, 'gestione_id' => $this->s['g']->id,
        'tipo_movimento' => 'giroconto', 'data_registrazione' => '2026-06-30', 'data_competenza' => '2026-06-30', 'causale' => 'Giroconto', 'stato' => 'registrata',
        'idempotency_key' => $chiave]);

    rdiInvia($this, ['idempotency_key' => $chiave])->assertSessionHasErrors(['regolazione_non_ammessa' => 'La chiave è già usata da un altro movimento: ricarica il modulo.']);
    expect(rdiRegolazioni($this))->toHaveCount(0)->and($altro->fresh()->tipo_movimento->value)->toBe('giroconto');
});

it('la chiave di una regolazione di un altro condominio si rifiuta, e non si scrive niente', function () {
    $chiave = (string) Str::uuid();
    $altro = be52Scenario($this);
    ScritturaContabile::create(['condominio_id' => $altro['c']->id, 'esercizio_id' => $altro['e']->id, 'gestione_id' => $altro['g']->id,
        'tipo_movimento' => 'regolazione_immediata', 'data_registrazione' => '2026-06-30', 'data_competenza' => '2026-06-30', 'causale' => 'Altrove', 'stato' => 'registrata',
        'idempotency_key' => $chiave]);

    rdiInvia($this, ['idempotency_key' => $chiave])->assertSessionHasErrors(['regolazione_non_ammessa' => 'La chiave è già usata da un altro movimento: ricarica il modulo.']);
    expect(rdiRegolazioni($this))->toHaveCount(0);
});

it('senza chiave due invii uguali fanno due registrazioni, come prima; due chiavi diverse anche', function () {
    rdiInvia($this)->assertRedirect()->assertSessionHasNoErrors();
    rdiInvia($this)->assertRedirect()->assertSessionHasNoErrors();
    rdiInvia($this, ['idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    rdiInvia($this, ['idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();

    expect(rdiRegolazioni($this))->toHaveCount(4);
});

it('una chiave che non è un identificativo del modulo è un errore sul campo', function () {
    rdiInvia($this, ['idempotency_key' => 'non-una-chiave'])->assertSessionHasErrors('idempotency_key');
    expect(rdiRegolazioni($this))->toHaveCount(0);
});
