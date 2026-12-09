<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Models\Esercizio;

/**
 * Le date dell'esercizio nuovo toccano un esercizio che c'è già (Coda 525: un giorno sta in un esercizio solo). La porta degli esercizi lo rifiuta sotto il
 * lucchetto del condominio, quando chi chiama lo chiede: `CondominioService::createEsercizioForCondominio`, dove due prime visite insieme possono scrivere
 * lo stesso anno, e la seconda usa l'esercizio della prima. (Lo chiedeva anche la pagina «Nuovo esercizio», che non c'è più: decisione 1216.)
 */
final class EsercizioSovrappostoException extends \DomainException
{
    public function __construct(public readonly Esercizio $esercizio)
    {
        parent::__construct(sprintf('Le date si sovrappongono all\'esercizio «%s» (%s–%s): un giorno sta in un esercizio solo.',
            $esercizio->nome, $esercizio->data_inizio->format('d/m/Y'), $esercizio->data_fine->format('d/m/Y')));
    }
}
