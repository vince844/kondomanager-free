<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use App\Models\Gestione;

/**
 * Di quali piani si conta il pianificato quando si guarda una voce in un esercizio (`BudgetCoverageService::analyze`, il quarto argomento). Una regola
 * sola per la pagina del piano e per il selettore dei capitoli (1.13.0-beta.2):
 *
 * - l'ordinaria conta i piani del suo esercizio (Coda 438): il preventivo è dell'anno, e il piano dell'anno prima non copre la voce nel nuovo;
 * - la straordinaria conta i piani di tutti gli anni (decisione 1147): il suo preventivo è quello dei lavori, e quando continua nel nuovo esercizio la voce
 *   già a rate nel piano dell'anno prima resta coperta.
 */
final class CoperturaPerEsercizio
{
    /** L'id dell'esercizio con cui filtrare i piani, o null per contarli tutti. */
    public static function esercizioDeiPiani(Gestione $gestione, Esercizio $esercizio): ?int
    {
        return $gestione->tipo === 'straordinaria' ? null : (int) $esercizio->id;
    }
}
