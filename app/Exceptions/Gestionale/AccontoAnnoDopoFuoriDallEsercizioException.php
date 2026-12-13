<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

/**
 * Il versamento «in anticipo» si registra nell'esercizio della sua data, e l'anno «dopo» è quello che segue (tappa 7, decisione 1352 (2), scettico): la gestione
 * scelta dev'essere di quell'esercizio. Se la data cade in un altro, il versamento finirebbe in un anno che non è quello che la pagina ha detto.
 */
class AccontoAnnoDopoFuoriDallEsercizioException extends IncassoNonRegistrabileException
{
    public function __construct(string $gestione, string $esercizio)
    {
        parent::__construct(sprintf('La data del versamento cade in «%s», e la gestione «%s» non è di quell\'esercizio: scegli la data giusta o la gestione dell\'esercizio.', $esercizio, $gestione));
    }

    public function campo(): string
    {
        return 'acconto';
    }
}
