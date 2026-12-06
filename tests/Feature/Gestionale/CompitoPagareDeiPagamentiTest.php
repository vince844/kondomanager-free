<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

require_once __DIR__.'/GestionaleTestHelpers.php';

use App\Enums\TipoAllocazioneFattura;
use App\Events\Gestionale\PagamentoRegistrato;
use App\Events\Gestionale\PagamentoStornato;
use App\Helpers\DateHelper;
use App\Listeners\Gestionale\SyncScadenziarioWithPagamento;
use App\Models\Evento;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\Gestionale\RispostaPromemoria;
use App\Services\Gestionale\FatturaPassivaService;
use App\Services\Gestionale\Inbox\CompitoPagareDellaFattura;
use App\Services\Gestionale\PagamentoFornitoreService;
use App\Services\Gestionale\RispostePromemoria;

/**
 * Il compito «Pagare» e i pagamenti (1.13.0-beta.1, Coda 947, Fase 1-bis: rilievi RA-3 e RA-4, decisione 1047).
 *
 * Il pagamento che salda la fattura chiude il «Pagare» con la frase; un pagamento parziale lo lascia aperto; lo storno del pagamento e la modifica che
 * lascia qualcosa da pagare lo riaprono. Un «Fatto» o un «Non serve» dell'amministratore torna aperto solo se un pagamento si storna (1047 (1)). Il
 * «Pagare» di una nota non torna mai, nemmeno quello scritto dalla 1.12. Il riallineamento chiude anche i «Pagare» aperti di fatture già pagate (1047 (2)).
 *
 * Qui l'ascoltatore della registrazione della fattura è finto (`setupContabile`) e lo chiama la prova; quelli dei pagamenti passano dalla coda sincrona
 * dopo il commit, e la prova li richiama una seconda volta: la regola rilegge la fattura, e il secondo passaggio non cambia niente.
 * Cosa resta scoperto: il pagamento con più fatture e una nota compensata insieme lo prova solo il caso della 1.12; la ritenuta d'acconto non c'è.
 */

function cppPagare(int $fatturaId): ?Evento
{
    return Evento::where('meta->context->fattura_id', $fatturaId)->where('meta->type', 'pagamento_fornitore')->first();
}

function cppAperti(): array
{
    return Evento::query()->compitiNonChiusi()->where('meta->type', 'pagamento_fornitore')->get()->map(fn ($e) => (int) $e->meta['context']['fattura_id'])->all();
}

function cppUltimaFrase(Evento $compito): ?string
{
    return collect((array) (RispostaPromemoria::where('evento_id', $compito->id)->value('registro') ?? []))->pluck('nota')->last();
}

/** La fattura con il suo «Pagare», come la lascia l'ascoltatore della registrazione. */
function cppFattura(array $ctx): FatturaPassiva
{
    $fattura = registraFatturaServiceTest($ctx);
    app(CompitoPagareDellaFattura::class)->segui($fattura);

    return $fattura;
}

function cppPaga(array $ctx, FatturaPassiva $fattura, int $cents, string $giorno = '2026-03-12'): PagamentoFornitore
{
    $pagamento = (new PagamentoFornitoreService())->registraPagamento(datiPagamento($ctx, $fattura, [
        'data_pagamento' => $giorno,
        'allocazioni'    => [['fattura_id' => $fattura->id, 'tipo' => TipoAllocazioneFattura::PAGAMENTO->value, 'importo_allocato_cents' => $cents]],
    ]));
    (new SyncScadenziarioWithPagamento())->handlePagamentoRegistrato(new PagamentoRegistrato($pagamento));

    return $pagamento;
}

function cppStorna(PagamentoFornitore $pagamento): void
{
    (new PagamentoFornitoreService())->stornaPagamento($pagamento, 'Assegno insoluto');
    (new SyncScadenziarioWithPagamento())->handlePagamentoStornato(new PagamentoStornato($pagamento->fresh(), 'Assegno insoluto'));
}

/** Il «Pagare» come lo scriveva la 1.12 per ogni documento registrato, anche per una nota con l'importo negativo. */
function cppPagareDella112(FatturaPassiva $documento, bool $chiuso = false): Evento
{
    $categoria = \App\Models\CategoriaEvento::where('name', 'Scadenze amministrative')->firstOrFail();
    $compito = Evento::create(['title' => 'Pagare (1.12)', 'start_time' => now(), 'end_time' => now()->addHour(), 'category_id' => $categoria->id,
        'visibility' => 'hidden', 'is_approved' => true, 'is_completed' => $chiuso,
        'meta' => ['type' => 'pagamento_fornitore', 'requires_action' => ! $chiuso, 'is_completed' => $chiuso, 'importo' => $documento->netto_a_pagare,
            'context' => ['fattura_id' => $documento->id, 'fornitore_id' => $documento->fornitore_id]]]);
    $compito->condomini()->syncWithoutDetaching([$documento->condominio_id]);

    return $compito;
}

function cppNota(array $ctx, float $euro): FatturaPassiva
{
    [$condominio, $esercizio, $gestione, $fornitore, , $capitolo] = $ctx;

    return (new FatturaPassivaService())->registraFattura(datiBase([$condominio, $esercizio, $gestione, $fornitore], [
        'tipo_documento' => 'nota_credito', 'applica_ritenuta' => false,
        'righe' => [['descrizione' => 'NC', 'importo_imponibile' => $euro, 'aliquota_iva' => 22, 'conto_id' => $capitolo->id, 'is_sopravvenienza' => false]],
    ]), $condominio->id);
}

beforeEach(function () {
    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Auto']);
    $this->ctx = setupPagamentiService();
});

it('il pagamento che salda la fattura chiude il «Pagare» con la frase e il giorno del pagamento; un parziale lo lascia aperto', function () {
    $fattura = cppFattura($this->ctx);
    cppPaga($this->ctx, $fattura, 50000);
    expect(cppAperti())->toBe([$fattura->id]);

    cppPaga($this->ctx, $fattura->fresh(), $fattura->netto_a_pagare - 50000, '2026-03-20');
    $compito = cppPagare($fattura->id);

    expect($fattura->fresh()->stato_pagamento)->toBe(\App\Enums\StatoPagamentoFattura::PAGATA)
        ->and(cppAperti())->toBe([])
        ->and($compito->is_completed)->toBeTrue()
        ->and($compito->meta['chiuso_dal_programma'])->toBe(CompitoPagareDellaFattura::PAGATA)
        ->and($compito->meta['requires_action'])->toBeFalse()
        ->and($compito->meta['is_completed'])->toBeTrue()
        ->and(cppUltimaFrase($compito))->toBe('Chiuso: la fattura è stata pagata il 20/03/2026.');
});

it('lo storno del pagamento riapre il «Pagare» chiuso dal pagamento, con la frase', function () {
    $fattura = cppFattura($this->ctx);
    $pagamento = cppPaga($this->ctx, $fattura, $fattura->netto_a_pagare);
    expect(cppAperti())->toBe([]);

    cppStorna($pagamento);
    $compito = cppPagare($fattura->id);

    expect(cppAperti())->toBe([$fattura->id])
        ->and($compito->meta)->not->toHaveKey('chiuso_dal_programma')
        ->and(cppUltimaFrase($compito))->toBe('Riaperto: il pagamento del 12/03/2026 è stato stornato.');
});

it('dopo un «Fatto» dell\'amministratore un pagamento parziale lascia il compito chiuso, lo storno di un pagamento lo riapre con la frase (decisione 1047 (1))', function () {
    $fattura = cppFattura($this->ctx);
    $compito = cppPagare($fattura->id);
    app(RispostePromemoria::class)->fattoDelCompito($compito, 'Pagato con l\'assegno', null);

    $parziale = cppPaga($this->ctx, $fattura, 10000);
    expect($compito->fresh()->is_completed)->toBeTrue()
        ->and(RispostaPromemoria::where('evento_id', $compito->id)->value('stato'))->toBe('fatto');

    cppStorna($parziale);
    expect($compito->fresh()->is_completed)->toBeFalse()
        ->and(cppAperti())->toBe([$fattura->id])
        ->and(RispostaPromemoria::where('evento_id', $compito->id)->value('stato'))->toBeNull()
        ->and(cppUltimaFrase($compito))->toBe('Riaperto: il pagamento del 12/03/2026 è stato stornato.');
});

it('la modifica del pagamento: da intero a parziale il «Pagare» torna aperto, riportato all\'intero si chiude di nuovo (decisione 1047 (3))', function () {
    $fattura = cppFattura($this->ctx);
    $pagamento = cppPaga($this->ctx, $fattura, $fattura->netto_a_pagare);
    $dati = fn (int $cents) => ['data_pagamento' => '2026-03-12', 'metodo_pagamento' => $pagamento->metodo_pagamento->value,
        'conto_corrente_id' => $pagamento->conto_corrente_id, 'importo_lordo_cents' => $cents, 'importo_netto_cents' => $cents,
        'importo_commissioni_cents' => 0, 'iban_confermato_manualmente' => true, 'allow_overdraft' => true];
    $service = new PagamentoFornitoreService();

    $service->aggiornaPagamento($pagamento, $dati(100000));
    $compito = cppPagare($fattura->id);
    expect($fattura->fresh()->stato_pagamento)->toBe(\App\Enums\StatoPagamentoFattura::PARZIALE)
        ->and(cppAperti())->toBe([$fattura->id])
        ->and(cppUltimaFrase($compito))->toBe('Riaperto: dopo la modifica del pagamento restano € 220,00 da pagare.');

    $service->aggiornaPagamento($pagamento->fresh(), $dati($fattura->netto_a_pagare));
    expect(cppAperti())->toBe([])->and(cppUltimaFrase(cppPagare($fattura->id)))->toBe('Chiuso: la fattura è stata pagata il 12/03/2026.');
});

it('dati della 1.12: il «Pagare» della nota chiuso dal pagamento resta chiuso quando il pagamento si storna', function () {
    $fattura = registraFatturaServiceTest($this->ctx);
    $nota = cppNota($this->ctx, 200);
    cppPagareDella112($fattura);
    cppPagareDella112($nota, chiuso: true);
    $compensata = abs($nota->netto_a_pagare);
    $pagamento = (new PagamentoFornitoreService())->registraPagamento(datiPagamento($this->ctx, $fattura, ['allocazioni' => [
        ['fattura_id' => $fattura->id, 'tipo' => TipoAllocazioneFattura::PAGAMENTO->value, 'importo_allocato_cents' => $fattura->netto_a_pagare - $compensata],
        ['fattura_id' => $fattura->id, 'tipo' => TipoAllocazioneFattura::COMPENSAZIONE->value, 'importo_allocato_cents' => $compensata],
        ['fattura_id' => $nota->id, 'tipo' => TipoAllocazioneFattura::COMPENSAZIONE->value, 'importo_allocato_cents' => $compensata],
    ]]));
    (new SyncScadenziarioWithPagamento())->handlePagamentoRegistrato(new PagamentoRegistrato($pagamento));
    expect(cppAperti())->toBe([]);

    cppStorna($pagamento);

    expect(cppAperti())->toBe([$fattura->id])->and(cppPagare($nota->id)->is_completed)->toBeTrue();
});

it('dati della 1.12: il «Pagare» della nota chiuso dal riallineamento non torna con una compensazione parziale', function () {
    $fattura = registraFatturaServiceTest($this->ctx);
    $nota = cppNota($this->ctx, 1500);
    cppPagareDella112($fattura);
    cppPagareDella112($nota);
    app(CompitoPagareDellaFattura::class)->riallinea(true);
    expect(cppAperti())->toBe([$fattura->id]);

    $importo = $fattura->netto_a_pagare;
    $pagamento = (new PagamentoFornitoreService())->registraPagamento(datiPagamento($this->ctx, $fattura, ['allocazioni' => [
        ['fattura_id' => $fattura->id, 'tipo' => TipoAllocazioneFattura::COMPENSAZIONE->value, 'importo_allocato_cents' => $importo],
        ['fattura_id' => $nota->id, 'tipo' => TipoAllocazioneFattura::COMPENSAZIONE->value, 'importo_allocato_cents' => $importo],
    ]]));
    (new SyncScadenziarioWithPagamento())->handlePagamentoRegistrato(new PagamentoRegistrato($pagamento));

    expect($nota->fresh()->stato_pagamento)->toBe(\App\Enums\StatoPagamentoFattura::PARZIALE)
        ->and(cppAperti())->toBe([])
        ->and(cppPagare($nota->id)->meta['chiuso_dal_programma'])->toBe(CompitoPagareDellaFattura::NOTA);
});

it('il riallineamento chiude anche i «Pagare» aperti di fatture già pagate, con la frase (decisione 1047 (2))', function () {
    // Nella 1.12 un'installazione senza chi lavora la coda (Coda 601) non passava dall'ascoltatore del pagamento: la fattura pagata, il «Pagare» aperto.
    $fattura = registraFatturaServiceTest($this->ctx);
    (new PagamentoFornitoreService())->registraPagamento(datiPagamento($this->ctx, $fattura));
    $compito = cppPagareDella112($fattura);
    expect($fattura->fresh()->stato_pagamento)->toBe(\App\Enums\StatoPagamentoFattura::PAGATA)
        ->and(cppAperti())->toBe([$fattura->id]);

    $elenco = app(CompitoPagareDellaFattura::class)->riallinea(true);

    expect(collect($elenco)->pluck('motivo')->all())->toBe([CompitoPagareDellaFattura::PAGATA])
        ->and(cppAperti())->toBe([])
        ->and(cppUltimaFrase($compito))->toBe('Chiuso con l\'aggiornamento: la fattura è pagata.');
});

it('il compito chiuso dal pagamento nella 1.12 (senza il motivo e senza una risposta) torna aperto allo storno del pagamento', function () {
    $fattura = registraFatturaServiceTest($this->ctx);
    $compito = cppPagareDella112($fattura, chiuso: true);
    $pagamento = (new PagamentoFornitoreService())->registraPagamento(datiPagamento($this->ctx, $fattura, ['data_pagamento' => '2026-03-12']));

    cppStorna($pagamento);

    expect(cppAperti())->toBe([$fattura->id])->and(cppUltimaFrase($compito))->toBe('Riaperto: il pagamento del 12/03/2026 è stato stornato.');
});

it('il compito chiuso dal pagamento nella 1.12 torna aperto anche con la modifica che lascia qualcosa da pagare: non è un «Fatto» dell\'amministratore', function () {
    $fattura = registraFatturaServiceTest($this->ctx);
    $compito = cppPagareDella112($fattura, chiuso: true);
    $pagamento = (new PagamentoFornitoreService())->registraPagamento(datiPagamento($this->ctx, $fattura, ['data_pagamento' => '2026-03-12']));

    (new PagamentoFornitoreService())->aggiornaPagamento($pagamento, ['data_pagamento' => '2026-03-12', 'metodo_pagamento' => $pagamento->metodo_pagamento->value,
        'conto_corrente_id' => $pagamento->conto_corrente_id, 'importo_lordo_cents' => 100000, 'importo_netto_cents' => 100000,
        'importo_commissioni_cents' => 0, 'iban_confermato_manualmente' => true, 'allow_overdraft' => true]);

    expect(cppAperti())->toBe([$fattura->id])
        ->and(cppUltimaFrase($compito))->toBe('Riaperto: dopo la modifica del pagamento restano € 220,00 da pagare.');
});
