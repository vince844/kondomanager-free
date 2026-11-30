<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Impostazioni;

use App\Notifications\Concerns\FirmaDelloStudio;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Services\PDF\CartaDiStampa;
use App\Support\Email\NomeNelleEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * La prova dell'invio, composta come le email vere: stesso modello, oggetto in italiano con il nome e il giorno, chiusura e «Rispondi a» dello
 * studio. Così chi la riceve vede com'è un'email dello studio, e la prova dice qualcosa di quelle che manderà (Coda 875).
 */
class ProvaDellaPostaNotification extends Notification
{
    use FirmaDelloStudio;
    use TestoScrittoDaAltri;

    public function __construct(private readonly string $mittente) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public static function oggetto(): string
    {
        return NomeNelleEmail::nome().' — Prova della posta del '.self::adesso()->format('d/m/Y');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $adesso = self::adesso();
        $messaggio = (new MailMessage)
            ->subject(self::oggetto())
            ->greeting('Buongiorno,')
            ->line('questa è una prova mandata il '.$adesso->format('d/m/Y').' alle '.$adesso->format('H:i').' dall\'indirizzo '.self::testoComeTesto($this->mittente).'.')
            ->line('Se la stai leggendo, le email dello studio partono da qui.');

        $risposte = CartaDiStampa::studio()['email'];
        if ($risposte !== null && filter_var($risposte, FILTER_VALIDATE_EMAIL) !== false) {
            $messaggio->line('Se rispondi, la risposta arriva a '.self::testoComeTesto($risposte).'.');
        }

        return self::rispondiAlloStudio($messaggio->salutation(self::chiusuraDelloStudio(NomeNelleEmail::nome())));
    }

    private static function adesso(): Carbon
    {
        return Carbon::now((string) config('app.user_timezone', 'Europe/Rome'));
    }
}
