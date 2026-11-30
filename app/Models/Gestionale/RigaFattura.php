<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Models\Immobile;
use Illuminate\Database\Eloquent\Model;

class RigaFattura extends Model
{
     protected $table = 'righe_fattura';
    protected $guarded = ['id'];

    protected $casts = [
        'dati_extra'             => 'array',
        'importo_imponibile'     => 'integer',
        'importo_iva'            => 'integer',
        'concorre_base_ritenuta' => 'boolean',
        'natura_riga_ritenuta'   => \App\Enums\Fiscale\NaturaRigaRitenuta::class,
    ];

    public function fattura()
    {
        return $this->belongsTo(FatturaPassiva::class);
    }

    public function conto()
    {
        return $this->belongsTo(Conto::class);
    }

    /** La voce scelta sulla riga addebitata a una sola unità (`conto_addebito_id`): la voce comune (`conto`) lì resta vuota. */
    public function contoAddebito()
    {
        return $this->belongsTo(Conto::class, 'conto_addebito_id');
    }

    public function immobile()
    {
        return $this->belongsTo(Immobile::class);
    }
}
