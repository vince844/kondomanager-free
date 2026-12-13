<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

/**
 * Il versamento si voleva registrare come acconto, ma la persona ha una rata, emessa o no, nella gestione: il denaro va sulle sue rate (decisione 1311).
 * L'acconto nasce solo quando la persona non ne ha nessuna.
 */
class AccontoConRateException extends IncassoNonRegistrabileException
{
    public function __construct(string $nome, string $gestione)
    {
        parent::__construct(sprintf('%s ha delle rate nella gestione «%s»: il versamento va sulle sue rate, non si registra come acconto.', $nome, $gestione));
    }

    public function campo(): string
    {
        return 'acconto';
    }
}
