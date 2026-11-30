<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Pagamenti;

/**
 * Il pagamento di una fattura in contanti, sotto il limite, senza il motivo scritto.
 *
 * In contanti vuol dire con il metodo «Contanti» o dalla cassa dei contanti. La pagina apre la finestra del motivo con le cifre che porta: l'importo
 * in contanti, il fornitore, le fatture, e se è la cassa (non il metodo) a farlo in contanti. Si supera rimandando il pagamento con `motivo_contanti`.
 */
class PagamentoInContantiSenzaMotivoException extends PagamentoException
{
    public function __construct(
        string $message,
        public readonly int $importoCents,
        public readonly string $fornitore,
        public readonly string $documenti,
        public readonly bool $dallaCassa,
    ) {
        parent::__construct($message);
    }

    /** I dati della finestra, come la pagina li legge. */
    public function dati(): array
    {
        return ['importo_cents' => $this->importoCents, 'fornitore' => $this->fornitore, 'documenti' => $this->documenti, 'dalla_cassa' => $this->dallaCassa];
    }
}
