<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use App\Models\Gestione;

/** Ciò che dà {@see CreazioneDellEsercizio::crea()}: l'esercizio nato e l'ordinaria che gli è stata agganciata (nessuna, se l'apertura non ne ha chiesta una). */
final readonly class EsercizioCreato
{
    public function __construct(public Esercizio $esercizio, public ?Gestione $gestione) {}
}
