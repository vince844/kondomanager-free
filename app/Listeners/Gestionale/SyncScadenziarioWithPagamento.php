<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Gestionale;

use App\Events\Gestionale\PagamentoAggiornato;
use App\Events\Gestionale\PagamentoRegistrato;
use App\Events\Gestionale\PagamentoStornato;
use App\Services\Gestionale\Inbox\CompitoPagareDellaFattura;
use App\Services\Gestionale\InboxService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Il «Pagare» delle fatture toccate da un pagamento (Coda 947, decisione 1047): la registrazione, la modifica e lo storno passano tutti dalla regola sola
 * di {@see CompitoPagareDellaFattura}, che rilegge la fattura. Pagata, il compito si chiude con la frase; un pagamento modificato o stornato la riporta da
 * pagare e il compito riapre, o nasce se manca. Lo storno riapre anche un «Fatto» dell'amministratore; la modifica no.
 */
class SyncScadenziarioWithPagamento implements ShouldQueue
{
    use InteractsWithQueue;

    public bool $afterCommit = true;

    /**
     * Sottoscrive la classe a più eventi.
     * Utilizzato dal sistema di event auto-discovery o event mapping manuale.
     */
    public function subscribe($events): void
    {
        $events->listen(
            PagamentoRegistrato::class,
            [SyncScadenziarioWithPagamento::class, 'handlePagamentoRegistrato']
        );

        $events->listen(
            PagamentoAggiornato::class,
            [SyncScadenziarioWithPagamento::class, 'handlePagamentoAggiornato']
        );

        $events->listen(
            PagamentoStornato::class,
            [SyncScadenziarioWithPagamento::class, 'handlePagamentoStornato']
        );
    }

    public function handlePagamentoRegistrato(PagamentoRegistrato $event): void
    {
        $compiti = app(CompitoPagareDellaFattura::class);
        // La relazione fatture() attraversa la pivot fattura_scrittura
        foreach ($event->pagamento->fatture()->get() as $fattura) {
            $compiti->dopoIlPagamento($fattura, $event->pagamento);
        }

        InboxService::clearAdminCache();
    }

    public function handlePagamentoAggiornato(PagamentoAggiornato $event): void
    {
        $compiti = app(CompitoPagareDellaFattura::class);
        foreach ($event->pagamento->fatture()->get() as $fattura) {
            $compiti->dopoIlPagamento($fattura, $event->pagamento);
        }

        InboxService::clearAdminCache();
    }

    public function handlePagamentoStornato(PagamentoStornato $event): void
    {
        $compiti = app(CompitoPagareDellaFattura::class);
        // Quando storniamo, le fatture tornano 'aperta' o 'parziale'
        foreach ($event->pagamento->fatture()->get() as $fattura) {
            $compiti->dopoLoStornoDelPagamento($fattura, $event->pagamento);
        }

        InboxService::clearAdminCache();
    }
}
