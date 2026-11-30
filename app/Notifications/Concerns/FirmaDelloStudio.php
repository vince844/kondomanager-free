<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Concerns;

use App\Services\PDF\CartaDiStampa;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * La chiusura e il «Rispondi a» delle email che partono per conto dello studio (le lettere, la ricevuta, l'avviso di compensazione), una regola
 * sola: lo studio delle impostazioni di stampa, se ha il nome; senza, il condominio. La risposta va all'email dello studio, se è un indirizzo.
 *
 * La usano le notifiche che usano anche {@see TestoScrittoDaAltri}: i nomi arrivano nell'email come testo.
 */
trait FirmaDelloStudio
{
    public static function chiusuraDelloStudio(string $condominio): string
    {
        return 'Cordiali saluti, ' . self::testoComeTesto(CartaDiStampa::studio()['nome'] ?? $condominio);
    }

    protected static function rispondiAlloStudio(MailMessage $messaggio): MailMessage
    {
        $studio = CartaDiStampa::studio();
        if ($studio['email'] !== null && filter_var($studio['email'], FILTER_VALIDATE_EMAIL) !== false) {
            $messaggio->replyTo($studio['email'], $studio['nome']);
        }

        return $messaggio;
    }
}
