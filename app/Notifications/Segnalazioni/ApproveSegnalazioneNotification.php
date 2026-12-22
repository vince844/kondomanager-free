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
use App\Support\Segnalazioni\DoveDellaSegnalazione;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class ApproveSegnalazioneNotification extends LocalizedNotification implements ShouldQueue
{
    use Queueable;
    use TestoScrittoDaAltri;

    public $segnalazione;

    /**
     * Create a new notification instance.
     */
    public function __construct(Segnalazione $segnalazione)
    {
        // Important to load translations
        parent::__construct();
        $this->segnalazione = $segnalazione;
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

        // «Dove» (Coda 1179): la parola dello studio (con «Altro», anche il testo del condòmino, intero e senza Markdown: `testoLiberoComeTesto`), solo se la segnalazione ce l'ha (una dello studio o di prima del portale può non averlo).
        $dove = DoveDellaSegnalazione::parola($this->segnalazione->dove, self::testoLiberoComeTesto($this->segnalazione->dove_altro));

        return (new MailMessage)
            ->subject(__('notifications.approve_ticket.subject'))
            ->greeting(__('notifications.approve_ticket.greeting', [
                'name' => self::nomeComeTesto($notifiable->name ?? $notifiable->nome)
            ]))
            ->line(__('notifications.approve_ticket.line_1', [
                'user' => self::nomeComeTesto($this->segnalazione->createdBy?->name ?? DocumentoResource::AUTORE_ELIMINATO)
            ]))
            ->line(__('notifications.approve_ticket.line_2'))
            ->line('**' . __('notifications.approve_ticket.object') . ':** ' . self::testoComeTesto($this->segnalazione->subject))
            ->when($dove !== null, fn (MailMessage $mail) => $mail->line('**' . __('notifications.approve_ticket.where') . ':** ' . $dove))
            ->line('**' . __('notifications.approve_ticket.priority') . ':** ' . Str::ucfirst($this->segnalazione->priority))
            ->line('**' . __('notifications.approve_ticket.status') . ':** ' . Str::ucfirst($this->segnalazione->stato))
            ->action(__('notifications.approve_ticket.action'), url("/{$routePrefix}/segnalazioni/{$this->segnalazione->id}"));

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
