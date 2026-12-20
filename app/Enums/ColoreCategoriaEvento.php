<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Enums;

/**
 * I dodici colori pronti per le categorie dell'agenda (Coda 936): nel database c'è il nome, l'aspetto chiaro e scuro è in
 * `resources/js/lib/eventi/coloriCategorie.ts`, con gli stessi dodici nomi.
 */
enum ColoreCategoriaEvento: string
{
    case ROSSO = 'rosso';
    case ARANCIONE = 'arancione';
    case GIALLO = 'giallo';
    case LIME = 'lime';
    case VERDE = 'verde';
    case CELESTE = 'celeste';
    case BLU = 'blu';
    case VIOLA = 'viola';
    case FUCSIA = 'fucsia';
    case ROSA = 'rosa';
    case MARRONE = 'marrone';
    case GRIGIO = 'grigio';

    /** Come lo dice il registro delle modifiche. */
    public function nome(): string
    {
        return $this === self::LIME ? 'Verde chiaro' : ucfirst($this->value);
    }
}
