<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * La prima apertura di un documento dal portale, per persona (decisione 1545): serve al «nuovo» della persona, non allo studio. La scrive
 * `DocumentiDelPortale::registraApertura()`.
 */
class DocumentoLettura extends Model
{
    protected $table = 'documento_letture';

    protected $fillable = [
        'documento_id',
        'user_id',
        'aperto_il',
    ];

    protected $casts = [
        'aperto_il' => 'datetime',
    ];

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class, 'documento_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
