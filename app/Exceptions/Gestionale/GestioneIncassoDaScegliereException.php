<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

/**
 * La gestione scelta con il filtro «Gestione» non è fra quelle delle rate che l'incasso paga, col denaro o coperte dal credito.
 *
 * Senza il filtro l'incasso non chiede più niente: la gestione che lo intesta la sceglie il programma, la più pagata (a parità l'ordinaria), e quanto va a
 * ogni gestione lo dicono le righe, che portano la loro rata. Resta questo rifiuto, perché una gestione che l'incasso non paga non può intestarlo: la
 * scrittura direbbe una cosa che le sue righe non fanno.
 */
class GestioneIncassoDaScegliereException extends IncassoNonRegistrabileException
{
    /**
     * @param  list<string>  $gestioniDelleRate  le gestioni delle rate che l'incasso paga, col denaro o col credito
     */
    public function __construct(
        protected array $gestioniDelleRate,
    ) {
        parent::__construct(sprintf(
            'La gestione scelta non è fra quelle delle rate che l\'incasso paga (%s): scegline una di queste.',
            implode(', ', $this->gestioniDelleRate),
        ));
    }

    public function campo(): string
    {
        return 'gestione_id';
    }
}
