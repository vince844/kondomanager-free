<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Assemblee;

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\NotificationType;
use App\Helpers\DateHelper;
use App\Models\Assemblee\Assemblea;
use App\Models\User;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use App\Services\Assemblee\Sala\DelegheDellAssemblea;
use App\Support\Portale\EmailDelleAssemblee;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * «Nuova assemblea nel portale» (1.13.0-beta.5, tappa 16, decisione 1554 (3); tipo `MEETING_IN_PORTAL`, voce «Nuova assemblea nel portale» degli «Avvisi per
 * email», spenta di serie): lo studio ha mostrato l'assemblea ai convocati la prima volta. La manda {@see EmailDelleAssemblee}, una per persona, dalla coda.
 *
 * Il caso: lo studio mostra nel portale l'ordinaria del 15/12/2026 di Via Roma 12; Colombo Rita, convocata, con l'account e la voce accesa, riceve «Nuova
 * assemblea nel portale: Condominio Via Roma 12, 15/12/2026», con il pulsante per la pagina dell'assemblea. Se la delega si dà ancora dal portale la mail lo
 * dice; se l'assemblea è ancora da tenere dice anche che la convocazione vale solo per PEC, raccomandata, fax o a mano.
 *
 * Quando la coda manda si rilegge tutto ({@see shouldSend()}): il portale acceso, la voce accesa, l'assemblea che la persona vede ancora.
 */
class AssembleaNelPortaleNotification extends LocalizedNotification implements ShouldQueue
{
    use Queueable;
    use TestoScrittoDaAltri;

    public function __construct(public Assemblea $assemblea)
    {
        parent::__construct();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User && EmailDelleAssemblee::ancoraDaMandare($notifiable, NotificationType::MEETING_IN_PORTAL, $this->assemblea);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->assemblea;
        $parole = EmailDelleAssemblee::parole($a);
        $chiave = 'notifications.assemblee_portale.nuova.';

        $mail = (new MailMessage)
            ->subject(__($chiave . 'subject', $parole))
            ->greeting(__($chiave . 'greeting', ['name' => self::nomeComeTesto($notifiable->name ?? $notifiable->nome ?? null)]))
            ->line(__($chiave . 'line_1', $parole))
            ->line(__($chiave . 'line_pagina'));

        // Prima della riunione: la delega, se si dà ancora dal portale, e la convocazione che vale (decisione 1547 (4), art. 66 disp. att. c.c.).
        $giorno = $a->data?->format('Y-m-d');
        if ($a->stato === StatoAssemblea::CONVOCATA && ($giorno === null || $giorno >= DateHelper::oggiUtente())) {
            if (DelegheDellAssemblea::chiusaDalPortale($a) === null) {
                $mail->line(__($chiave . 'line_delega'));
            }
            $mail->line(__($chiave . 'line_convocazione'));
        }

        return $mail->action(__($chiave . 'action'), route('user.assemblee.show', $a->id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
