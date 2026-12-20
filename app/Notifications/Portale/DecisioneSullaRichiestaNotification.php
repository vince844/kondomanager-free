<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Portale;

use App\Models\Portale\RichiestaDalPortale;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use App\Services\Portale\RichiesteDalPortale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * L'email alla persona con la decisione dello studio sulla sua richiesta di eliminare l'account (1.13.0-beta.5, tappa 11; decisione 709 (3)):
 * l'account è stato eliminato, o lo studio ha risposto senza eliminarlo, con il motivo. Parte dopo che la decisione è salvata (`DB::afterCommit`), verso
 * l'indirizzo scritto nella richiesta (`Notification::route`): quando parte, l'account eliminato non c'è più; se l'eliminazione non va a buon fine,
 * l'email non parte. Per la correzione non c'è (scelta 7 della tappa 11).
 */
class DecisioneSullaRichiestaNotification extends LocalizedNotification
{
    use Queueable;
    use TestoScrittoDaAltri;

    public function __construct(public RichiestaDalPortale $richiesta)
    {
        parent::__construct();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->richiesta;
        $giorno = ['giorno' => RichiesteDalPortale::giorno($r)];

        if ($r->stato === RichiestaDalPortale::ELIMINATA) {
            return (new MailMessage)
                ->subject(__('richieste_portale.persona.subject_eliminata'))
                ->line(__('richieste_portale.persona.line_eliminata', $giorno))
                ->line(__('richieste_portale.persona.line_dati'));
        }

        return (new MailMessage)
            ->subject(__('richieste_portale.persona.subject_risposta'))
            ->line(__('richieste_portale.persona.line_risposta', $giorno))
            ->line(__('richieste_portale.persona.line_motivo', ['motivo' => self::testoComeTesto($r->motivo_risposta)]))
            ->line(__('richieste_portale.persona.line_entra'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
