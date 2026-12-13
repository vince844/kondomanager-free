<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

/**
 * La gestione scelta per la parte in più non è fra quelle delle rate del pagante che l'incasso paga.
 *
 * Senza «Versato da» la parte in più resta credito del pagante, sull'ultima sua quota toccata dall'incasso; con più gestioni l'amministratore dice in
 * quale. Il credito nasce su una quota del pagante che l'incasso ha pagato: una gestione che non paga, o che è solo quella del debito ereditato, non ha una
 * quota dove farlo nascere, e ripiegare su un'altra sostituirebbe in silenzio la sua scelta. Non resta scritto niente.
 */
class GestioneParteInPiuNonValidaException extends IncassoNonRegistrabileException
{
    /**
     * @param  list<string>  $gestioniDelleRate  le gestioni delle rate del pagante che l'incasso paga, col denaro o col credito
     */
    public function __construct(
        protected array $gestioniDelleRate,
    ) {
        parent::__construct(sprintf(
            'La gestione scelta per la parte in più non è fra quelle delle rate che l\'incasso paga (%s): scegline una di queste.',
            implode(', ', $this->gestioniDelleRate),
        ));
    }

    public function campo(): string
    {
        return 'gestione_parte_in_piu_id';
    }
}
