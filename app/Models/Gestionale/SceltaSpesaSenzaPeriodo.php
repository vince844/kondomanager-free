<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Models\Anagrafica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A chi va una spesa di una sola unità senza periodo, con la data fuori dal periodo del piano da fatture (prima del suo inizio o dopo la sua fine):
 * una riga per riga di fattura. La scelta è della spesa, non del piano: il motore del riparto, il consuntivo per persona e il conguaglio la leggono da
 * qui ({@see \App\Services\Gestionale\AChiVaLaSpesaVecchia}).
 *
 * Senza una riga vale la divisione sui giorni del periodo del piano, come prima: chi aggiorna non trova niente di cambiato.
 */
class SceltaSpesaSenzaPeriodo extends Model
{
    /** Sui giorni del periodo del piano: la scelta già proposta. */
    public const GIORNI_DEL_PIANO = 'giorni_del_piano';

    /** A chi era titolare il giorno della fattura. */
    public const GIORNO_DELLA_FATTURA = 'giorno_della_fattura';

    /** A chi indica l'amministratore (`anagrafica_id`). */
    public const PERSONA = 'persona';

    public const SCELTE = [self::GIORNI_DEL_PIANO, self::GIORNO_DELLA_FATTURA, self::PERSONA];

    protected $table = 'scelte_spese_senza_periodo';

    protected $fillable = ['riga_fattura_id', 'condominio_id', 'scelta', 'anagrafica_id', 'piano_rate_id', 'user_id'];

    public function rigaFattura(): BelongsTo
    {
        return $this->belongsTo(RigaFattura::class, 'riga_fattura_id');
    }

    public function anagrafica(): BelongsTo
    {
        return $this->belongsTo(Anagrafica::class);
    }

    public function pianoRate(): BelongsTo
    {
        return $this->belongsTo(PianoRate::class);
    }

    /**
     * Le scelte delle righe date: `riga_fattura_id => scelta`.
     *
     * @param  list<int>  $righe
     * @return array<int, self>
     */
    public static function perRighe(array $righe): array
    {
        if ($righe === []) {
            return [];
        }

        return self::whereIn('riga_fattura_id', $righe)->get()->keyBy(fn (self $s) => (int) $s->riga_fattura_id)->all();
    }
}
