<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Models\Anagrafica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Come va, dopo un passaggio, la spesa di una sola unità che l'amministratore ha dato a una persona nel piano («chi indico io»,
 * {@see SceltaSpesaSenzaPeriodo::PERSONA}): una riga per passaggio e riga di fattura, con le due cifre in centesimi (chi esce, chi entra) e la nota del
 * perché. Il motore del riparto, il consuntivo per persona e il conguaglio la leggono tutti da una funzione sola
 * ({@see \App\Services\Subentro\SpeseAssegnateNelPassaggio::perRiga()}), che salta i passaggi annullati.
 */
class SceltaSpesaNelPassaggio extends Model
{
    /** Resta tutta a chi esce: la scelta già proposta. */
    public const RESTA = 'resta';

    /** Si divide per giorni sul tratto di chi esce. */
    public const GIORNI = 'giorni';

    /** Passa tutta a chi entra. */
    public const PASSA = 'passa';

    /** Due importi scritti dall'amministratore. */
    public const A_MANO = 'a_mano';

    public const SCELTE = [self::RESTA, self::GIORNI, self::PASSA, self::A_MANO];

    protected $table = 'scelte_spese_nel_passaggio';

    protected $fillable = ['condominio_id', 'subentro_id', 'riga_fattura_id', 'scelta', 'anagrafica_uscente_id', 'anagrafica_entrante_id', 'importo_uscente',
        'importo_entrante', 'giorni_uscente', 'giorni_entrante', 'importo_nella_coppia', 'gestione_id', 'esercizio_id', 'nota', 'user_id'];

    protected $casts = [
        'importo_uscente' => 'integer',
        'importo_entrante' => 'integer',
        'importo_nella_coppia' => 'integer',
        'giorni_uscente' => 'integer',
        'giorni_entrante' => 'integer',
    ];

    public function subentro(): BelongsTo
    {
        return $this->belongsTo(Subentro::class);
    }

    public function rigaFattura(): BelongsTo
    {
        return $this->belongsTo(RigaFattura::class, 'riga_fattura_id');
    }

    public function uscente(): BelongsTo
    {
        return $this->belongsTo(Anagrafica::class, 'anagrafica_uscente_id');
    }

    public function entrante(): BelongsTo
    {
        return $this->belongsTo(Anagrafica::class, 'anagrafica_entrante_id');
    }

    /** «resta tutta a Bianchi», «divisa per giorni», «passa tutta a Neri», «divisa a mano». */
    public static function inParole(string $scelta, string $uscente, string $entrante): string
    {
        return match ($scelta) {
            self::GIORNI => 'divisa per giorni',
            self::PASSA => 'passa tutta a ' . $entrante,
            self::A_MANO => 'divisa a mano',
            default => 'resta tutta a ' . $uscente,
        };
    }
}
