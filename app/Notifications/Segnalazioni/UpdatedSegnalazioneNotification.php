<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Segnalazioni;

use App\Helpers\RouteHelper;
use App\Http\Resources\Documenti\DocumentoResource;
use App\Models\Segnalazione;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/** Gemella di `UpdatedComunicazioneNotification`: vedi lì il perché di una classe a parte. */
class UpdatedSegnalazioneNotification extends LocalizedNotification implements ShouldQueue
{
    use Queueable;
    use TestoScrittoDaAltri;

    public $segnalazione;

    public function __construct(Segnalazione $segnalazione)
    {
        parent::__construct();
        $this->segnalazione = $segnalazione;
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $routePrefix = RouteHelper::getRoutePrefixForUser($notifiable);

        return (new MailMessage)
            ->subject(__('notifications.updated_ticket.subject'))
            ->greeting(__('notifications.updated_ticket.greeting', [
                'name' => self::nomeComeTesto($notifiable->name ?? $notifiable->nome),
            ]))
            ->line(__('notifications.updated_ticket.line_1', [
                'user' => self::nomeComeTesto($this->segnalazione->updatedBy?->name ?? $this->segnalazione->createdBy?->name ?? DocumentoResource::AUTORE_ELIMINATO),
            ]))
            ->line('**' . __('notifications.updated_ticket.object') . ':** ' . self::testoComeTesto($this->segnalazione->subject))
            ->line('**' . __('notifications.updated_ticket.status') . ':** ' . Str::ucfirst($this->segnalazione->stato))
            ->action(
                __('notifications.updated_ticket.action'),
                url("/{$routePrefix}/segnalazioni/{$this->segnalazione->id}")
            );
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
