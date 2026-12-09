<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi;

/**
 * L'ultima linea della guardia comune degli esercizi (1.13.0-beta.2, progetto dell'apertura, sezione 2, parte 3): creare, modificare e cancellare una
 * scrittura contabile, una sua riga o un saldo in un esercizio approvato o bloccato si rifiuta. Lo portano `ScritturaContabile`, `RigaScrittura` e
 * `Saldo`; la regola e l'uscita dichiarata per le scritture di chiusura sono in `GuardiaDegliEsercizi`.
 *
 * Gli eventi non vedono le operazioni in blocco: la prova `Beta2_113PuntiCheScrivonoTest` le elenca, una per una.
 */
trait SottoLaGuardiaDegliEsercizi
{
    public static function bootSottoLaGuardiaDegliEsercizi(): void
    {
        static::creating(fn ($modello) => GuardiaDegliEsercizi::controllaIlModello($modello, 'creating'));
        static::updating(fn ($modello) => GuardiaDegliEsercizi::controllaIlModello($modello, 'updating'));
        static::deleting(fn ($modello) => GuardiaDegliEsercizi::controllaIlModello($modello, 'deleting'));
    }
}
