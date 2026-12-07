<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una riga del primo passaggio di una tabella in due passaggi (issue #75): l'edificio, il suo valore e la tabella interna con cui la sua parte scende
 * sulle unità. I valori delle unità non stanno qui: li calcola {@see \App\Services\Tabelle\TabellaInDuePassaggi} e li scrive in `quote_tabella`.
 */
class RigaPrimoPassaggio extends Model
{
    protected $table = 'tabelle_primo_passaggio';

    protected $fillable = ['tabella_id', 'palazzina_id', 'tabella_interna_id', 'valore', 'created_by', 'updated_by'];

    public function tabella(): BelongsTo
    {
        return $this->belongsTo(Tabella::class);
    }

    public function palazzina(): BelongsTo
    {
        return $this->belongsTo(Palazzina::class);
    }

    public function tabellaInterna(): BelongsTo
    {
        return $this->belongsTo(Tabella::class, 'tabella_interna_id');
    }
}
