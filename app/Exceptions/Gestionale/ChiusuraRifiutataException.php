<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use RuntimeException;

/**
 * Un gesto della chiusura dell'esercizio che non si fa (1.13.0-beta.3, tappa 4a): «Approva», «Riporta il conguaglio», «Annulla l'approvazione», «Rifai le
 * scelte», «Blocca». La frase dice perché e la strada; niente è scritto.
 *
 * `motivo` è la sigla del rifiuto, per chi la legge da codice; `dettagli` gli elenchi che la pagina mostra (le scelte che mancano, i piani, le persone).
 */
final class ChiusuraRifiutataException extends RuntimeException
{
    /** @param list<mixed> $dettagli */
    public function __construct(public readonly string $motivo, string $frase, public readonly array $dettagli = [])
    {
        parent::__construct($frase);
    }
}
