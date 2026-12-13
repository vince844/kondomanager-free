<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

/**
 * Il versamento «in anticipo, per le rate dell'esercizio dopo» (decisione 1352 (2)) si registra come acconto sull'ordinaria: sulla gestione scelta non si può.
 */
class AccontoAnnoDopoNonSullOrdinariaException extends IncassoNonRegistrabileException
{
    public function __construct(string $gestione)
    {
        parent::__construct(sprintf('Il versamento in anticipo per l\'esercizio dopo si registra sull\'ordinaria: la gestione «%s» non lo è.', $gestione));
    }

    public function campo(): string
    {
        return 'acconto';
    }
}
