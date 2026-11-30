<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Pagamenti;

/**
 * Una nota di credito senza la ritenuta compensata con una fattura con la ritenuta dello stesso fornitore.
 *
 * Il pagamento trattiene la ritenuta solo su ciò che esce dal conto: la parte compensata dalla nota resta sui debiti verso l'Erario senza un F24, e il
 * fornitore riceve meno di quanto gli spetta. Porta le cifre che il server calcola (`PagamentoFornitoreService::cifreDellaNotaSenzaRitenuta`), così
 * com'è e con la nota con la sua ritenuta. Si supera rimandando il pagamento con `motivo_nota_senza_ritenuta`.
 */
class NotaSenzaRitenutaCompensataException extends PagamentoException
{
    /** @param array<string, mixed> $dati */
    public function __construct(string $message, public readonly array $dati)
    {
        parent::__construct($message);
    }
}
