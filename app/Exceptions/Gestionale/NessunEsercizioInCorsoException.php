<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;


/**
 * Il condominio non ha un esercizio in corso, e la data non cade in un esercizio terminato: non c'è dove scrivere (decisione 1121 (e)). Succede con i dati
 * di prima della 1.13 (l'unico esercizio chiuso a mano) o con esercizi tutti approvati o bloccati. La frase non rimanda più alla pagina «Nuovo
 * esercizio», che non c'è (decisione 1216).
 */
final class NessunEsercizioInCorsoException extends RifiutoDellEsercizioDellaData
{
    public const CODICE = 'esercizio_in_corso_mancante';

    public function __construct()
    {
        parent::__construct('Il condominio non ha un esercizio in corso: non c\'è un esercizio dove registrare.');
    }

    public function codice(): string
    {
        return self::CODICE;
    }
}
