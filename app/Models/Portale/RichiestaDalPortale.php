<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Portale;

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una richiesta del condòmino allo studio dal suo profilo nel portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480): eliminare l'account o correggere
 * i dati. La scrive e la chiude {@see \App\Services\Portale\RichiesteDalPortale}; la migrazione `2026_12_17_100000_create_richieste_dal_portale_table`
 * spiega le colonne.
 *
 * @property string $tipo
 * @property string $stato
 * @property array<string, mixed>|null $dati
 */
class RichiestaDalPortale extends Model
{
    protected $table = 'richieste_dal_portale';

    public const ELIMINAZIONE = 'eliminazione';

    public const CORREZIONE = 'correzione';

    public const IN_ATTESA = 'in_attesa';

    public const ELIMINATA = 'eliminata';

    public const RISPOSTA = 'risposta';

    public const ESEGUITA = 'eseguita';

    public const ANNULLATA = 'annullata';

    protected $fillable = [
        'tipo', 'stato', 'user_id', 'anagrafica_id', 'condominio_id', 'nome_persona', 'email_persona', 'dati',
        'motivo_risposta', 'deciso_da', 'deciso_il', 'evento_id', 'attesa_chiave',
    ];

    protected $casts = [
        'dati' => 'array',
        'deciso_il' => 'datetime',
    ];

    /** La chiave che tiene una sola richiesta in attesa per persona e tipo. */
    public static function chiaveDellAttesa(int $userId, string $tipo): string
    {
        return $userId . ':' . $tipo;
    }

    /** @param Builder<self> $query */
    public function scopeInAttesa(Builder $query): Builder
    {
        return $query->where('stato', self::IN_ATTESA);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function anagrafica(): BelongsTo
    {
        return $this->belongsTo(Anagrafica::class);
    }

    public function condominio(): BelongsTo
    {
        return $this->belongsTo(Condominio::class);
    }

    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    public function decisore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deciso_da');
    }
}
