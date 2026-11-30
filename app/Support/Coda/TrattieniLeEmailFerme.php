<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Coda;

use App\Services\Coda\EmailFerme;
use App\Support\Pianificatore\AggiornamentoNonFinito;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\DatabaseJobRecord;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Queue;

/**
 * Prima di ogni lavoro della coda, in ogni worker (il contenitore, il cron, il pianificatore, il webhook, il pianificatore alle richieste): un'email in attesa da
 * più di 72 ore non parte. `Worker::process()` lancia `JobProcessing` e subito dopo, se il lavoro è stato tolto, si ferma senza eseguirlo e senza segnarlo
 * fallito: il lavoro si copia in `email_ferme` e si toglie dalla coda, e nasce il compito ({@see EmailFerme::trattieni()}).
 *
 * Si trattengono solo le classi di {@see ClassiInCoda::TRATTENUTE}; un lavoro rimandato da «Manda» porta la chiave `decisione` e passa. Un lavoro della coda
 * `sync` parte quando nasce e non ha mai 72 ore.
 *
 * Il default sicuro è «aspetta», mai «manda»:
 * - **a metà di un aggiornamento** ({@see AggiornamentoNonFinito}: file nuovi, database non migrato) nessun lavoro parte, nemmeno del gestionale: torna in
 *   coda fra {@see RINVIO} secondi, con i tentativi da capo, e parte quando l'aggiornamento è finito;
 * - **se il fermo non riesce** per un'email da trattenere, l'email non parte: torna in coda allo stesso modo. Un'email più vecchia di 72 ore non parte mai
 *   senza una decisione.
 *
 * Sta fuori da `app/Listeners` perché la scoperta automatica degli ascoltatori non lo registri una seconda volta: lo registra `EmailFermeServiceProvider`.
 */
final class TrattieniLeEmailFerme
{
    /** I secondi dopo i quali un lavoro rinviato torna disponibile. */
    public const RINVIO = 120;

    public function handle(JobProcessing $evento): void
    {
        $job = $evento->job;
        if ($job instanceof SyncJob || $job->isDeleted()) {
            return;
        }

        if (AggiornamentoNonFinito::adesso()) {
            $this->rinvia($job);

            return;
        }

        $daTrattenere = false;
        try {
            $payload = $job->payload();
            $natoIl = EmailFerme::natoIl($job);
            $daTrattenere = EmailFerme::vaTrattenuto($payload, $natoIl);
            if (! $daTrattenere) {
                return;
            }

            app(EmailFerme::class)->trattieni($job, (int) $natoIl);
        } catch (\Throwable $e) {
            report($e);
            if ($daTrattenere && ! $job->isDeleted()) {
                $this->rinvia($job);
            }
        }
    }

    /**
     * Il lavoro torna in coda, intatto, disponibile fra {@see RINVIO} secondi e con i tentativi a zero (un rinvio non è un tentativo fallito); quello preso
     * si toglie, così il worker non lo esegue. Sulla coda del database con il suo `pushToDatabase`; sulle altre con il `release` del lavoro.
     */
    private function rinvia(Job $job): void
    {
        try {
            $coda = Queue::connection($job->getConnectionName());
            if ($coda instanceof DatabaseQueue) {
                $coda->release($job->getQueue(), new DatabaseJobRecord((object) ['payload' => $job->getRawBody(), 'attempts' => 0]), self::RINVIO);
                $job->delete();

                return;
            }
            $job->release(self::RINVIO);
            $job->delete();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
