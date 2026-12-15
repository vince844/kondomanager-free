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
    /**
     * La frase dice il gesto (Coda 1088): la pagina offre l'acconto solo a chi non ha rate nella gestione, quindi le rate sono nate dopo che si è aperta.
     * Sull'ordinaria dell'esercizio della data dice anche «In anticipo», per un versamento che è per le rate dell'anno dopo (`$annoDopo`, come lo scrive la
     * pagina); sulle altre gestioni no, perché «In anticipo» vale solo per l'ordinaria.
     */
    public function __construct(string $nome, string $gestione, ?string $annoDopo = null)
    {
        parent::__construct(sprintf('%s ha delle rate nella gestione «%s»: il versamento va sulle sue rate. Ricarica la pagina e registra l\'incasso sulle sue rate.%s',
            $nome, $gestione, $annoDopo !== null && $annoDopo !== ''
                ? sprintf(' Se è per le rate del %s, accendi «In anticipo, per le rate del %s».', $annoDopo, $annoDopo) : ''));
    }

    public function campo(): string
    {
        return 'acconto';
    }
}
