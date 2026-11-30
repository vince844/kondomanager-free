<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Comunicazioni;

use App\Helpers\RouteHelper;
use App\Http\Resources\Documenti\DocumentoResource;
use App\Models\Comunicazione;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class NewComunicazioneNotification extends LocalizedNotification implements ShouldQueue
{
    use Queueable;
    use TestoScrittoDaAltri;

    public $comunicazione;

    /**
     * Create a new notification instance.
     */
    public function __construct(Comunicazione $comunicazione)
    {   
        // Important to load translations
        parent::__construct(); 
        $this->comunicazione = $comunicazione;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {

        $routePrefix = RouteHelper::getRoutePrefixForUser($notifiable);

        return (new MailMessage)
            ->subject(__('notifications.new_communication.subject'))
            ->greeting(__('notifications.new_communication.greeting', [
                'name' => self::nomeComeTesto($notifiable->name ?? $notifiable->nome),
            ]))
            ->line(__('notifications.new_communication.line_1', [
                'user' => self::nomeComeTesto($this->comunicazione->createdBy?->name ?? DocumentoResource::AUTORE_ELIMINATO),
            ]))
            ->line(
                '**' . __('notifications.new_communication.object') . ':** ' .
                self::testoComeTesto($this->comunicazione->subject)
            )
            ->line(
                '**' . __('notifications.new_communication.priority') . ':** ' .
                Str::ucfirst($this->comunicazione->priority)
            )
            ->action(
                __('notifications.new_communication.action'),
                url("/{$routePrefix}/comunicazioni/{$this->comunicazione->id}")
            );
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
