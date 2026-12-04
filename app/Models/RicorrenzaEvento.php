<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RicorrenzaEvento extends Model
{
    protected $table = 'ricorrenze_eventi';

    protected $fillable = [
        'frequency',
        'interval',
        'by_day',
        'by_month_day',
        'until',
        'type',
        'rrule',
        'timezone',
    ];

    protected $casts = [
        'by_day' => 'array',
        'until'  => 'datetime',
    ];

    /**
     * I giorni della settimana come elenco («MO», «TH»), qualunque sia la forma salvata (Coda 925). Fino alla 1.12.0-beta.18
     * chi creava la serie (`EventoService`, i due `EventoController`) la scriveva con `json_encode` su una colonna che il cast
     * codifica già: la colonna teneva una stringa dentro una stringa, e `by_day` tornava `'["MO","TH"]'`. La «Modifica
     * evento» la rimandava così e la regola `array` la respingeva: la serie non si salvava più. Le righe già scritte restano
     * come sono e si leggono qui; le serie delle rate (`RicorrenzaRata`) sono un'altra tabella.
     *
     * @return list<string>
     */
    public function giorni(): array
    {
        $giorni = $this->by_day;
        if (is_string($giorni)) {
            $giorni = json_decode($giorni, true);
        }

        return is_array($giorni) ? array_values(array_filter($giorni, 'is_string')) : [];
    }
}
