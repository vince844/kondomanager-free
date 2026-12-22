<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Comunicazioni;

use App\Helpers\RouteHelper;
use App\Http\Resources\Documenti\DocumentoResource;
use App\Models\Comunicazione;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * L'email di una comunicazione nuova che chiede la conferma di lettura (1.13.0-beta.5, tappa 12; tipo `COMMUNICATION_TO_CONFIRM`, voce «Comunicazione
 * da confermare» degli «Avvisi per email»). Parte **al posto** di {@see NewComunicazioneNotification}, mai insieme: chi sceglie i destinatari prende il
 * tipo e la classe da {@see \App\Support\Comunicazioni\AvvisoDellaComunicazioneNuova}. Dice che lo studio chiede di confermare, e porta alla scheda, dove
 * c'è «Ho letto».
 *
 * Il caso: lo studio pubblica «Lavori al tetto dal 12 gennaio» con «Chiedi la conferma di lettura»; Marta, che non ha mai scelto gli avvisi, riceve
 * questa email (è nell'essenziale, decisione 1479); Luigi, che aveva spento «Nuova comunicazione» prima della 1.13, non la riceve (eredita la scelta).
 */
class ComunicazioneDaConfermareNotification extends NewComunicazioneNotification
{
    /**
     * @param  bool  $giaInBacheca  Coda 1251: la conferma chiesta modificando una comunicazione già pubblicata. Il testo non la dice pubblicata adesso, e
     *                              nomina chi la chiede, cioè chi l'ha modificata: chi l'ha scritta può essere un'altra persona.
     */
    public function __construct(Comunicazione $comunicazione, public bool $giaInBacheca = false)
    {
        parent::__construct($comunicazione);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $routePrefix = RouteHelper::getRoutePrefixForUser($notifiable);

        return (new MailMessage)
            ->subject(__('notifications.communication_to_confirm.subject'))
            ->greeting(__('notifications.communication_to_confirm.greeting', [
                'name' => self::nomeComeTesto($notifiable->name ?? $notifiable->nome),
            ]))
            ->line(__($this->giaInBacheca ? 'notifications.communication_to_confirm.line_1_gia_in_bacheca' : 'notifications.communication_to_confirm.line_1', [
                'user' => self::nomeComeTesto(($this->giaInBacheca ? $this->comunicazione->updatedBy?->name : null)
                    ?? $this->comunicazione->createdBy?->name ?? DocumentoResource::AUTORE_ELIMINATO),
            ]))
            ->line(
                '**' . __('notifications.communication_to_confirm.object') . ':** ' .
                self::testoComeTesto($this->comunicazione->subject)
            )
            ->line(
                '**' . __('notifications.communication_to_confirm.priority') . ':** ' .
                Str::ucfirst($this->comunicazione->priority)
            )
            ->line(__('notifications.communication_to_confirm.line_2'))
            ->action(
                __('notifications.communication_to_confirm.action'),
                url("/{$routePrefix}/comunicazioni/{$this->comunicazione->id}")
            );
    }
}
