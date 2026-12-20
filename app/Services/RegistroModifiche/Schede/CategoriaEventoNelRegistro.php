<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\RegistroModifiche\Schede;

use App\Enums\ColoreCategoriaEvento;
use App\Models\CategoriaEvento;
use Illuminate\Database\Eloquent\Model;

/** Una categoria dell'agenda: è dello studio (nessun condominio). */
final class CategoriaEventoNelRegistro extends SchedaNelRegistro
{
    public const MODELLO = CategoriaEvento::class;

    public const AREA = 'agenda';

    public const TIPO = 'categoria_evento';

    public const PAROLA = 'Categoria dell\'agenda';

    public const ETICHETTE = [
        'name' => 'Nome',
        'description' => 'Descrizione',
        'colore' => 'Colore',
    ];

    /** La chiave fissa di quelle di serie. */
    public const DEL_PROGRAMMA = ['slug'];

    public function nome(Model $modello): string
    {
        return 'Categoria dell\'agenda «' . $modello->getAttribute('name') . '»';
    }

    public function condomini(Model $modello): array
    {
        return [];
    }

    public function formato(string $colonna): string|array
    {
        return $colonna !== 'colore' ? parent::formato($colonna)
            : ['scelta', array_combine(array_column(ColoreCategoriaEvento::cases(), 'value'), array_map(fn ($c) => $c->nome(), ColoreCategoriaEvento::cases()))];
    }
}
