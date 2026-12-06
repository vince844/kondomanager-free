<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

use App\Models\Evento;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\RispostaPromemoria;
use App\Services\Gestionale\Inbox\CompitoPagareDellaFattura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * Il compito «Pagare» dopo lo storno di una fattura (1.13.0-beta.1, Coda 947, decisioni 1032 e 1047).
 *
 * Prima: lo storno lasciava aperti due «Pagare», quello della fattura stornata e quello della nota, con l'importo negativo (provato sulla 1.12.0 il
 * 04/12/2026: una fattura da € 300,00 stornata dalla pagina). Il compito nasceva per ogni fattura registrata e si chiudeva solo con un pagamento.
 * Ora nasce solo per un documento con qualcosa da pagare, si chiude con la frase quando non c'è più niente da pagare e torna se lo storno si annulla.
 * Dalla Fase 1-bis segue la fattura con una regola sola, in qualunque ordine arrivino la coda e i gesti diretti: la modifica riscrive importo,
 * descrizione e giorno, la fattura portata a zero lo chiude e tornata da pagare lo riapre o lo fa nascere, un «Fatto» o un «Non serve»
 * dell'amministratore restano suoi. I pagamenti sono in `CompitoPagareDeiPagamentiTest.php`.
 *
 * Cosa resta scoperto: l'Inbox a video (la riga del registro la prova vitest, `risposteDelCompito.test.ts`); la coda vera, che qui si simula chiamando
 * l'ascoltatore della registrazione prima o dopo i gesti.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Auto']);
    $this->s = be52Scenario($this);
    $this->fornitore = be52Fornitore();
});

function cpsPagare(int $fatturaId): ?Evento
{
    return Evento::where('meta->context->fattura_id', $fatturaId)->where('meta->type', 'pagamento_fornitore')->first();
}

function cpsAperti(): \Illuminate\Support\Collection
{
    return Evento::query()->compitiNonChiusi()->where('meta->type', 'pagamento_fornitore')->get();
}

function cpsRegistro(Evento $compito): array
{
    return (array) (RispostaPromemoria::where('evento_id', $compito->id)->value('registro') ?? []);
}

function cpsFattura($test, string $num = 'FT-15'): FatturaPassiva
{
    $test->actingAs($test->user);

    return be52FatturaDalServizio($test->s, $test->fornitore, $test->s['spesa']->id, 300.0, $num);
}

function cpsStorna($test, FatturaPassiva $fattura): FatturaPassiva
{
    $test->actingAs($test->user)->post(route('admin.gestionale.fatture.storno', [$test->s['c'], $fattura]))->assertRedirect()->assertSessionHasNoErrors();
    expect(session('message')['type'] ?? null)->toBe('success');

    return FatturaPassiva::findOrFail($fattura->fresh()->dati_extra['stornata_da_id']);
}

it('una fattura da pagare ha il suo «Pagare» aperto, come prima', function () {
    $fattura = cpsFattura($this);

    expect(cpsAperti()->pluck('meta.context.fattura_id')->all())->toBe([$fattura->id])
        ->and(cpsPagare($fattura->id)->meta['importo'])->toBe(30000);
});

it('dopo lo storno non resta nessun «Pagare» aperto: quello della fattura si chiude con la frase, la nota non ne ha', function () {
    $fattura = cpsFattura($this);
    $nota = cpsStorna($this, $fattura);

    expect(cpsAperti())->toHaveCount(0)
        ->and(cpsPagare($nota->id))->toBeNull();

    $compito = cpsPagare($fattura->id);
    expect($compito->is_completed)->toBeTrue()
        ->and($compito->meta['chiuso_dal_programma'])->toBe('stornata')
        ->and(collect(cpsRegistro($compito))->pluck('nota')->last())
        ->toBe('Chiuso: la fattura è stata stornata il ' . \App\Helpers\DateHelper::adessoComeSiLegge()->format('d/m/Y') . '.');
});

it('se lo storno si annulla (si elimina la nota) il «Pagare» della fattura torna aperto, con la riga nel registro', function () {
    $fattura = cpsFattura($this);
    $nota = cpsStorna($this, $fattura);

    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$this->s['c'], $nota]))->assertRedirect()->assertSessionHasNoErrors();

    expect(FatturaPassiva::find($nota->id))->toBeNull()
        ->and(cpsAperti()->pluck('meta.context.fattura_id')->all())->toBe([$fattura->id]);
    $compito = cpsPagare($fattura->id);
    expect($compito->meta)->not->toHaveKey('chiuso_dal_programma')
        ->and(collect(cpsRegistro($compito))->last())->toMatchArray(['tipo' => 'riapri'])
        ->and(collect(cpsRegistro($compito))->last()['nota'])->toStartWith('Riaperto: lo storno è stato annullato il ');
});

it('una fattura eliminata chiude il suo «Pagare» con la frase, non lo cancella', function () {
    $fattura = cpsFattura($this);
    $id = $fattura->id;

    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$this->s['c'], $fattura]))->assertRedirect()->assertSessionHasNoErrors();

    expect(FatturaPassiva::find($id))->toBeNull()->and(cpsAperti())->toHaveCount(0);
    $compito = cpsPagare($id);
    expect($compito)->not->toBeNull()
        ->and($compito->is_completed)->toBeTrue()
        ->and($compito->meta['chiuso_dal_programma'])->toBe('eliminata')
        ->and(collect(cpsRegistro($compito))->pluck('nota')->last())
        ->toBe('Chiuso: la fattura è stata eliminata il ' . \App\Helpers\DateHelper::adessoComeSiLegge()->format('d/m/Y') . '.');
});

it('una nota di credito del fornitore non fa nascere un «Pagare»', function () {
    $this->actingAs($this->user);
    $nota = be52FatturaDalServizio($this->s, $this->fornitore, $this->s['spesa']->id, 50.0, 'NC-3', ['tipo_documento' => 'nota_credito']);

    expect(cpsPagare($nota->id))->toBeNull()->and(cpsAperti())->toHaveCount(0)
        ->and(CompitoPagareDellaFattura::perCheNonSiPaga($nota))->toBe(CompitoPagareDellaFattura::NOTA);
});

// --- Fase 1-bis (rilievi RA-1, RA-2, RC-1…RC-5 e decisione 1047): il compito segue la fattura a ogni gesto, con una regola sola. ---

function cpsModifica($test, FatturaPassiva $fattura, array $righe, array $extra = []): void
{
    $test->actingAs($test->user)->put(route('admin.gestionale.fatture.update', [$test->s['c'], $fattura]), be52PayloadModifica($fattura->fresh(), $test->s, $righe, $extra))
        ->assertRedirect()->assertSessionHasNoErrors();
}

it('registrata a € 0,00 non ha un «Pagare»; portata a € 100,00 con una modifica, il «Pagare» nasce', function () {
    $this->actingAs($this->user);
    $sp = $this->s['spesa']->id;
    $fattura = be52FatturaDalServizio($this->s, $this->fornitore, $sp, 100.0, 'FT-ZERO', ['righe' => [be52Riga($sp, 100.0), be52Riga($sp, -100.0)]]);
    expect((int) $fattura->netto_a_pagare)->toBe(0)->and(cpsPagare($fattura->id))->toBeNull();

    cpsModifica($this, $fattura, [be52Riga($sp, 100.0)]);

    expect(cpsAperti()->pluck('meta.context.fattura_id')->all())->toBe([$fattura->id])
        ->and(cpsPagare($fattura->id)->meta['importo'])->toBe(10000);
});

it('la modifica riscrive importo, descrizione e giorno; a zero si chiude con la frase, sopra zero torna aperto con i dati nuovi', function () {
    $this->actingAs($this->user);
    $sp = $this->s['spesa']->id;
    $fattura = cpsFattura($this);

    cpsModifica($this, $fattura, [be52Riga($sp, 200.0)]);
    $compito = cpsPagare($fattura->id);
    expect($compito->meta['importo'])->toBe(20000)->and($compito->description)->toContain('€ 200,00');

    cpsModifica($this, $fattura, [be52Riga($sp, 100.0), be52Riga($sp, -100.0)]);
    $compito = cpsPagare($fattura->id);
    expect($compito->is_completed)->toBeTrue()
        ->and($compito->meta['chiuso_dal_programma'])->toBe(CompitoPagareDellaFattura::A_ZERO)
        ->and(collect(cpsRegistro($compito))->pluck('nota')->last())->toBe('Chiuso: la fattura non ha più niente da pagare.');

    cpsModifica($this, $fattura, [be52Riga($sp, 150.0)], ['data_scadenza' => '2026-05-20']);
    $compito = cpsPagare($fattura->id);
    expect($compito->is_completed)->toBeFalse()
        ->and($compito->meta)->not->toHaveKey('chiuso_dal_programma')
        ->and($compito->meta['importo'])->toBe(15000)
        ->and($compito->description)->toContain('€ 150,00')
        ->and($compito->start_time->format('Y-m-d'))->toBe('2026-05-20')
        ->and($compito->end_time->format('Y-m-d'))->toBe('2026-05-20')
        ->and(collect(cpsRegistro($compito))->pluck('nota')->last())->toBe('Riaperto: la fattura ha di nuovo un importo da pagare.')
        ->and(Evento::where('meta->type', 'pagamento_fornitore')->count())->toBe(1);
});

it('storno e annullamento prima che la coda lavori la registrazione: alla fine un solo «Pagare», aperto', function () {
    $this->actingAs($this->user);
    // La registrazione con l'ascoltatore ancora in coda (nelle installazioni la coda è `database`: la lavora il pianificatore, dopo).
    $fattura = \Illuminate\Support\Facades\Event::fakeFor(fn () => cpsFattura($this, 'FT-CODA'), [\App\Events\Gestionale\FatturaRegistrata::class]);
    $nota = cpsStorna($this, $fattura);
    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$this->s['c'], $nota]))->assertRedirect()->assertSessionHasNoErrors();
    expect(cpsAperti()->pluck('meta.context.fattura_id')->all())->toBe([$fattura->id]);

    // Arriva la coda: il modello si rilegge (SerializesModels), e la regola è la stessa.
    (new \App\Listeners\Gestionale\SyncScadenziarioWithFattura())->handle(new \App\Events\Gestionale\FatturaRegistrata(FatturaPassiva::find($fattura->id), $this->user->id));

    expect(Evento::where('meta->type', 'pagamento_fornitore')->count())->toBe(1)
        ->and(cpsAperti()->pluck('meta.context.fattura_id')->all())->toBe([$fattura->id]);
});

it('registrazione in coda e modifica prima della coda: un solo «Pagare», con l\'importo nuovo', function () {
    $this->actingAs($this->user);
    $sp = $this->s['spesa']->id;
    $fattura = \Illuminate\Support\Facades\Event::fakeFor(fn () => cpsFattura($this, 'FT-CODA2'), [\App\Events\Gestionale\FatturaRegistrata::class]);
    cpsModifica($this, $fattura, [be52Riga($sp, 200.0)]);
    (new \App\Listeners\Gestionale\SyncScadenziarioWithFattura())->handle(new \App\Events\Gestionale\FatturaRegistrata(FatturaPassiva::find($fattura->id), $this->user->id));

    expect(Evento::where('meta->type', 'pagamento_fornitore')->count())->toBe(1)
        ->and(cpsPagare($fattura->id)->meta['importo'])->toBe(20000);
});

it('senza la categoria dei compiti la modifica della fattura non si ferma, e il «Pagare» non nasce', function () {
    $this->actingAs($this->user);
    $sp = $this->s['spesa']->id;
    $fattura = be52FatturaDalServizio($this->s, $this->fornitore, $sp, 100.0, 'FT-SENZA', ['righe' => [be52Riga($sp, 100.0), be52Riga($sp, -100.0)]]);
    \App\Models\CategoriaEvento::where('name', 'Scadenze amministrative')->delete();

    cpsModifica($this, $fattura, [be52Riga($sp, 100.0)]);

    expect((int) $fattura->fresh()->netto_a_pagare)->toBe(10000)->and(cpsPagare($fattura->id))->toBeNull();
});

it('il «Pagare» chiuso dallo storno e cancellato dalla pulizia notturna torna con l\'annullamento dello storno', function () {
    $this->actingAs($this->user);
    $fattura = be52FatturaDalServizio($this->s, $this->fornitore, $this->s['spesa']->id, 300.0, 'FT-POTATA', ['data_documento' => '2026-01-10', 'data_scadenza' => '2026-01-31']);
    $this->travelTo(now()->addYears(2));
    $nota = cpsStorna($this, $fattura);
    $compito = cpsPagare($fattura->id);
    expect((new Evento())->prunable()->whereKey($compito->id)->exists())->toBeTrue();
    (new Evento())->prunable()->whereKey($compito->id)->get()->each->delete();

    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$this->s['c'], $nota]))->assertRedirect()->assertSessionHasNoErrors();

    expect(cpsAperti()->pluck('meta.context.fattura_id')->all())->toBe([$fattura->id]);
});

it('un «Fatto» o un «Non serve» dell\'amministratore restano suoi dopo lo storno e il suo annullamento', function (string $gesto) {
    $this->actingAs($this->user);
    $fattura = cpsFattura($this, 'FT-MANO');
    $risposte = app(\App\Services\Gestionale\RispostePromemoria::class);
    $gesto === 'fatto'
        ? $risposte->fattoDelCompito(cpsPagare($fattura->id), 'Pagato con l\'assegno', $this->user)
        : $risposte->nonServeDelCompito(cpsPagare($fattura->id), 'La paga il costruttore', $this->user);
    $nota = cpsStorna($this, $fattura);
    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$this->s['c'], $nota]))->assertRedirect()->assertSessionHasNoErrors();

    $compito = cpsPagare($fattura->id);
    expect(FatturaPassiva::find($nota->id))->toBeNull()
        ->and($compito->is_completed)->toBeTrue()
        ->and($compito->meta)->not->toHaveKey('chiuso_dal_programma')
        ->and(RispostaPromemoria::where('evento_id', $compito->id)->value('stato'))->toBe($gesto)
        ->and(collect(cpsRegistro($compito))->pluck('tipo')->all())->toBe([$gesto]);
})->with(['fatto', 'non_serve']);

it('il riallineamento non tocca i compiti aperti di un altro tipo, nemmeno con la stessa fattura nel contesto', function () {
    $fattura = cpsFattura($this);
    cpsStorna($this, $fattura);
    $altro = Evento::create(['title' => 'Ratificare lo sforo', 'start_time' => now(), 'end_time' => now()->addHour(), 'category_id' => cpsPagare($fattura->id)->category_id,
        'visibility' => 'hidden', 'is_approved' => true, 'is_completed' => false,
        'meta' => ['type' => 'ratifica_sforo', 'requires_action' => true, 'is_completed' => false, 'context' => ['fattura_id' => $fattura->id]]]);
    $senza = Evento::create(['title' => 'Un compito senza fattura', 'start_time' => now(), 'end_time' => now()->addHour(), 'category_id' => $altro->category_id,
        'visibility' => 'hidden', 'is_approved' => true, 'is_completed' => false,
        'meta' => ['type' => 'controllo_incassi', 'requires_action' => true, 'is_completed' => false, 'context' => []]]);

    app(CompitoPagareDellaFattura::class)->riallinea(true);
    (require database_path('migrations/2026_12_05_100000_chiudi_i_compiti_pagare_senza_niente_da_pagare.php'))->up();

    foreach ([$altro, $senza] as $compito) {
        expect($compito->fresh()->is_completed)->toBeFalse()->and(RispostaPromemoria::where('evento_id', $compito->id)->exists())->toBeFalse();
    }
});

it('il riallineamento chiude il «Pagare» di una fattura segnata stornata anche se il suo stato è rimasto «aperta» (dati vecchi)', function () {
    $fattura = cpsFattura($this);
    $fattura->update(['dati_extra' => array_merge((array) $fattura->dati_extra, ['is_stornata' => true])]);
    expect($fattura->fresh()->stato_pagamento)->toBe(\App\Enums\StatoPagamentoFattura::APERTA);

    expect(Artisan::call('kondomanager:allinea-compiti-pagare'))->toBe(0)
        ->and(cpsAperti())->toHaveCount(0)
        ->and(collect(cpsRegistro(cpsPagare($fattura->id)))->pluck('nota')->last())->toBe('Chiuso con l\'aggiornamento: la fattura è stornata.');
});

it('i «Pagare» sbagliati nati prima si chiudono con il riallineamento; --prova li elenca senza scrivere', function () {
    // I compiti come li lasciava la 1.12.0: la fattura stornata con il suo «Pagare» aperto, quello della nota, e uno di una fattura che non c'è più.
    $fattura = cpsFattura($this);
    $nota = cpsStorna($this, $fattura);
    $daPagare = cpsFattura($this, 'FT-16');
    $compito = cpsPagare($fattura->id);
    $compito->update(['is_completed' => false, 'meta' => [...collect($compito->meta)->except('chiuso_dal_programma')->all(), 'requires_action' => true, 'is_completed' => false]]);
    $copia = fn (int $fatturaId) => Evento::create(['title' => 'Pagare vecchio', 'start_time' => now(), 'end_time' => now()->addHour(), 'category_id' => $compito->category_id,
        'visibility' => 'hidden', 'is_approved' => true, 'is_completed' => false,
        'meta' => ['type' => 'pagamento_fornitore', 'requires_action' => true, 'is_completed' => false, 'context' => ['fattura_id' => $fatturaId]]]);
    $copia($nota->id);
    $copia(999999);
    expect(cpsAperti())->toHaveCount(4);

    expect(Artisan::call('kondomanager:allinea-compiti-pagare', ['--prova' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('3 «Pagare» da chiudere')
        ->and(cpsAperti())->toHaveCount(4);

    expect(Artisan::call('kondomanager:allinea-compiti-pagare'))->toBe(0)
        ->and(cpsAperti()->pluck('meta.context.fattura_id')->all())->toBe([$daPagare->id]);
    expect(collect(cpsRegistro(cpsPagare($nota->id)))->pluck('nota')->last())->toBe('Chiuso con l\'aggiornamento: è una nota di credito, non c\'è niente da pagare.')
        ->and(collect(cpsRegistro(cpsPagare($fattura->id)))->pluck('nota')->last())->toBe('Chiuso con l\'aggiornamento: la fattura è stornata.')
        ->and(cpsPagare(999999)->meta['chiuso_dal_programma'])->toBe('eliminata');

    // La seconda volta non trova niente.
    expect(Artisan::call('kondomanager:allinea-compiti-pagare', ['--prova' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('Nessun «Pagare» da chiudere');
});

it('la migrazione fa lo stesso riallineamento all\'aggiornamento, e si può rieseguire', function () {
    $fattura = cpsFattura($this);
    $nota = cpsStorna($this, $fattura);
    $compito = cpsPagare($fattura->id);
    $compito->update(['is_completed' => false, 'meta' => [...collect($compito->meta)->except('chiuso_dal_programma')->all(), 'requires_action' => true, 'is_completed' => false]]);
    expect(cpsAperti())->toHaveCount(1);

    $migrazione = require database_path('migrations/2026_12_05_100000_chiudi_i_compiti_pagare_senza_niente_da_pagare.php');
    $migrazione->up();
    $migrazione->up();

    expect(cpsAperti())->toHaveCount(0)
        ->and(collect(cpsRegistro($compito->fresh()))->where('nota', 'Chiuso con l\'aggiornamento: la fattura è stornata.'))->toHaveCount(1);
});
