<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Portale;

use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * «Bonifico rivisto» (1.13.0-beta.5, tappa 12; tipo `TRANSFER_REVIEWED`, voce «Bonifico» degli «Avvisi per email», nell'essenziale della decisione
 * 1479): lo studio ha chiuso la segnalazione del bonifico che il condòmino ha fatto dal portale. `registrato`: con l'incasso, o con «Fatto»; la frase di
 * dove è andato il versamento, se è andato anche su altre rate, è quella del portale (`meta.esito_segnalazione`). `rifiutato`: con «Non serve» e il
 * motivo dello studio. La manda {@see \App\Support\Portale\AvvisoDelBonifico}, dopo che la risposta è salvata.
 *
 * La richiesta «Usa il credito» (decisione 1614, rilievo V1 della tappa 5; `$delCredito`) non è un bonifico: «Lo studio ha usato il tuo credito per
 * «Scadenza rata 1 - Preventivo 2026».» e «Lo studio non ha usato il tuo credito per …», senza «Quando hai fatto il bonifico…».
 */
class BonificoRivistoNotification extends LocalizedNotification
{
    use Queueable;
    use TestoScrittoDaAltri;

    public const REGISTRATO = 'registrato';

    public const RIFIUTATO = 'rifiutato';

    public function __construct(public string $esito, public string $rata, public ?string $nota = null, public bool $delCredito = false)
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
        $rifiutato = $this->esito === self::RIFIUTATO;
        // Le frasi della richiesta del credito hanno la coda `_credito`: «subject_rifiutato_credito», «line_registrato_credito».
        $coda = $this->delCredito ? '_credito' : '';
        $mail = (new MailMessage)
            ->subject(__(($rifiutato ? 'notifications.transfer_reviewed.subject_rifiutato' : 'notifications.transfer_reviewed.subject_registrato') . $coda))
            ->greeting(__('notifications.transfer_reviewed.greeting', ['name' => self::nomeComeTesto($notifiable->name ?? $notifiable->nome)]))
            ->line(__(($rifiutato ? 'notifications.transfer_reviewed.line_rifiutato' : 'notifications.transfer_reviewed.line_registrato') . $coda,
                ['rata' => self::testoComeTesto($this->rata)]));

        if ($this->nota !== null && trim($this->nota) !== '') {
            $mail->line($rifiutato
                ? '**' . __('notifications.transfer_reviewed.motivo') . ':** ' . self::testoComeTesto($this->nota)
                : self::testoComeTesto($this->nota));
        }
        if ($rifiutato) {
            $mail->line(__('notifications.transfer_reviewed.line_di_nuovo' . $coda));
        }

        return $mail->action(__('notifications.transfer_reviewed.action'), url('/user/eventi'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
