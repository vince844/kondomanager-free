<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un riquadro che un utente ha chiuso in un condominio: una riga per utente, condominio e riquadro, con l'impronta delle voci che mostrava.
 * Quando le voci cambiano l'impronta non combacia più e il riquadro torna aperto.
 *
 * ⚠️ È una comodità dell'interfaccia, non un dato del condominio: con la tabella vuota il programma funziona come prima, e il riquadro si vede.
 */
class RiquadroChiuso extends Model
{
    /** Il riquadro «Crediti da riallineare» della pagina degli incassi. */
    public const CREDITI_DA_RIALLINEARE = 'crediti_da_riallineare';

    /** Il riquadro «Versamenti fuori dall'ordine delle date» della stessa pagina (Coda 1092, decisione 1377 (2)). */
    public const VERSAMENTI_FUORI_ORDINE = 'versamenti_fuori_ordine';

    protected $table = 'riquadri_chiusi';

    protected $fillable = ['user_id', 'condominio_id', 'riquadro', 'impronta', 'chiuso_il'];

    protected $casts = ['chiuso_il' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function condominio(): BelongsTo
    {
        return $this->belongsTo(Condominio::class);
    }
}
