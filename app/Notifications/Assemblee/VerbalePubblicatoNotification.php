<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Assemblee;

use App\Enums\NotificationType;
use App\Models\Assemblee\VerbaleDellAssemblea;
use App\Models\User;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use App\Support\Portale\EmailDelleAssemblee;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * «Verbale pubblicato» (1.13.0-beta.5, tappa 16, decisione 1554 (3); tipo `MEETING_MINUTES`, voce «Verbale pubblicato» degli «Avvisi per email», spenta di
 * serie): lo studio ha pubblicato nel portale la copia registrata del verbale, la prima volta. La manda {@see EmailDelleAssemblee}, una per persona, dalla coda,
 * solo a chi la copia la legge: chi è convocato solo per alcuni punti non ha la copia intera (la pagina gli dice di chiederla allo studio) e non la riceve.
 *
 * Il caso: lo studio pubblica il verbale n. 42 dell'ordinaria del 15/12/2026 di Via Roma 12; Gallo Enzo, convocato per tutti i punti e con la voce accesa,
 * riceve «Verbale pubblicato: Condominio Via Roma 12, assemblea del 15/12/2026», con il pulsante per la pagina dell'assemblea, dove c'è la copia.
 *
 * Quando la coda manda si rilegge tutto ({@see shouldSend()}): il portale acceso, la voce accesa, la copia ancora pubblicata e ancora per lui.
 */
class VerbalePubblicatoNotification extends LocalizedNotification implements ShouldQueue
{
    use Queueable;
    use TestoScrittoDaAltri;

    public function __construct(public VerbaleDellAssemblea $verbale)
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
        $assemblea = $this->verbale->assemblea;

        return $notifiable instanceof User && $assemblea !== null
            && EmailDelleAssemblee::ancoraDaMandare($notifiable, NotificationType::MEETING_MINUTES, $assemblea, $this->verbale);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->verbale->assemblea()->firstOrFail();
        $parole = EmailDelleAssemblee::parole($a);
        $chiave = 'notifications.assemblee_portale.verbale.';

        return (new MailMessage)
            ->subject(__($chiave . 'subject', $parole))
            ->greeting(__($chiave . 'greeting', ['name' => self::nomeComeTesto($notifiable->name ?? $notifiable->nome ?? null)]))
            ->line(__($chiave . 'line_1', $parole))
            ->line(__($chiave . 'line_pagina'))
            ->action(__($chiave . 'action'), route('user.assemblee.show', $a->id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
