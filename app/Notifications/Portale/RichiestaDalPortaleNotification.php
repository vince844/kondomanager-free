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
 * L'email allo studio per una richiesta dal profilo del portale (1.13.0-beta.5, tappa 11; decisioni 709 (1) e 1480): a chi la decide (per
 * l'eliminazione «Elimina utenti», per la correzione «Modifica anagrafiche»), non sospeso. È un'email **di sistema**: non passa dalle preferenze,
 * come gli avvisi di sicurezza, e parte anche a portale spento (è la risposta a un gesto dell'account, non una pubblicazione del portale).
 *
 * Dice chi chiede, quando, che cosa e dove si decide. La password non c'è mai; della correzione ci sono i dati nuovi e la nota, testo scritto da altri.
 */
class RichiestaDalPortaleNotification extends LocalizedNotification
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
        $eliminazione = $r->tipo === RichiestaDalPortale::ELIMINAZIONE;
        $nome = self::nomeComeTesto($r->nome_persona);
        $parametri = ['nome' => $nome, 'email' => (string) $r->email_persona, 'giorno' => RichiesteDalPortale::giorno($r)];

        $mail = (new MailMessage)
            ->subject(__($eliminazione ? 'richieste_portale.studio.subject_eliminazione' : 'richieste_portale.studio.subject_correzione', ['nome' => $nome]))
            ->line($eliminazione
                ? __('richieste_portale.studio.line_eliminazione', $parametri)
                : __('richieste_portale.studio.line_correzione', $parametri + ['campi' => RichiesteDalPortale::campiComeTesto($r)]));

        if (! $eliminazione) {
            if ($r->condominio !== null) {
                $mail->line(__('richieste_portale.studio.line_palazzo', ['palazzo' => self::testoComeTesto($r->condominio->nome)]));
            }
            $riepilogo = RichiesteDalPortale::riepilogo($r);
            if ($riepilogo !== null) {
                $mail->line(__('richieste_portale.studio.line_riepilogo', ['riepilogo' => self::testoComeTesto($riepilogo)]));
            }
        }

        return $mail
            ->action(__('richieste_portale.studio.action'), route('admin.inbox'))
            ->line(__($eliminazione ? 'richieste_portale.studio.come_eliminazione' : 'richieste_portale.studio.come_correzione'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
