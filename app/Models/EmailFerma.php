<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un'email ferma: un lavoro della coda rimasto in attesa più di 72 ore, trattenuto con il suo payload intatto finché chi lavora non sceglie «Manda» o «Non
 * mandare» ({@see \App\Services\Coda\EmailFerme}). Non ha scadenza: finché nessuno decide, resta qui e non parte.
 *
 * @property int $id
 * @property ?int $condominio_id
 * @property string $classe
 * @property string $connessione
 * @property string $coda
 * @property string $payload
 * @property ?\Illuminate\Support\Carbon $accodata_il
 * @property ?\Illuminate\Support\Carbon $ferma_dal
 * @property ?array $righe_registro
 * @property ?string $argomento
 * @property ?int $destinatari
 */
class EmailFerma extends Model
{
    protected $table = 'email_ferme';

    protected $fillable = [
        'condominio_id',
        'classe',
        'connessione',
        'coda',
        'payload',
        'accodata_il',
        'ferma_dal',
        'righe_registro',
        'argomento',
        'destinatari',
    ];

    protected $casts = [
        'accodata_il' => 'datetime',
        'ferma_dal' => 'datetime',
        'righe_registro' => 'array',
        'destinatari' => 'integer',
        'condominio_id' => 'integer',
    ];

    /** Il payload resta sul database dello studio, come in `jobs`: non esce mai in una risposta. */
    protected $hidden = ['payload'];

    public function condominio(): BelongsTo
    {
        return $this->belongsTo(Condominio::class);
    }
}
