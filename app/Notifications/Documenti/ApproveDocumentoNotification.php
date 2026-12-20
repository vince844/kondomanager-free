<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Documenti;

use App\Helpers\RouteHelper;
use App\Models\Documento;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class ApproveDocumentoNotification extends LocalizedNotification implements ShouldQueue
{
    use Queueable;
    use TestoScrittoDaAltri;

    public $documento;

    /**
     * Create a new notification instance.
     */
    /** `$fileCambiato`: tornato da approvare per un file nuovo, non un documento nuovo (19/12/2026, `NotifyAdminOfCreatedDocumento`). */
    public function __construct(Documento $documento, public bool $fileCambiato = false)
    {
        // Important to load translations
        parent::__construct();
        $this->documento = $documento;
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
        return (new MailMessage)
            ->subject(__($this->fileCambiato ? 'notifications.approve_document.subject_file' : 'notifications.approve_document.subject'))
            ->greeting(__('notifications.approve_document.greeting', [
                'name' => self::nomeComeTesto($notifiable->name ?? $notifiable->nome)
            ]))
            ->line(__($this->fileCambiato ? 'notifications.approve_document.line_1_file' : 'notifications.approve_document.line_1', [
                'user' => self::nomeComeTesto($this->documento->createdBy?->name ?? \App\Http\Resources\Documenti\DocumentoResource::AUTORE_ELIMINATO)
            ]))
            ->line(__('notifications.approve_document.line_2'))
            ->line('**' . __('notifications.approve_document.title') . ':** ' . self::testoComeTesto($this->documento->name))
            ->line('**' . __('notifications.approve_document.description') . ':** ' . Str::ucfirst(self::testoComeTesto($this->documento->description)))
            ->action(__('notifications.approve_document.action'), RouteHelper::urlArchivioDocumenti($notifiable));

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
