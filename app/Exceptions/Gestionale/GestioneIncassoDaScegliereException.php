<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Services\Gestionale\Accessori\RegoleDegliEredi;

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
     * La frase dice la gestione scelta nel filtro e le gestioni che l'incasso paga (Coda 1088, come la parte in più): le rate sono cambiate dopo che la
     * pagina si è aperta, o la richiesta non viene dalla pagina.
     *
     * @param  list<string>  $gestioniDelleRate  le gestioni delle rate che l'incasso paga, col denaro o col credito
     * @param  string  $scelta  il nome della gestione scelta nel filtro «Gestione»
     */
    public function __construct(
        protected array $gestioniDelleRate,
        protected string $scelta = 'la gestione scelta',
    ) {
        $g = array_values($this->gestioniDelleRate);
        parent::__construct(count($g) === 1
            ? sprintf('L\'incasso non può essere intestato a %s: paga rate di %s, non di %s, forse cambiate dopo che hai aperto la pagina. Ricaricala: l\'incasso '
                . 'sarà intestato a %s.', $scelta, $g[0], $scelta, $g[0])
            : sprintf('L\'incasso non può essere intestato a %s: paga rate di %s, non di %s. Ricarica la pagina e scegli fra %s nel filtro «Gestione».',
                $scelta, RegoleDegliEredi::elenco($g), $scelta, RegoleDegliEredi::elenco($g)));
    }

    public function campo(): string
    {
        return 'gestione_id';
    }
}
