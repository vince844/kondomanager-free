<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Models\Anagrafica;
use App\Models\Immobile;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\Cassa; // Importante per la relazione cassa
use App\Traits\SottoLaGuardiaDegliEsercizi;

class RigaScrittura extends Model
{
    // 1.13.0-beta.2: in un esercizio approvato o bloccato non si crea, non si modifica e non si cancella (la guardia comune degli esercizi).
    use SottoLaGuardiaDegliEsercizi;

    protected $table = 'righe_scritture';

    protected $fillable = [
        'scrittura_id',
        'conto_contabile_id',
        'cassa_id',       // Fondamentale per i movimenti bancari
        'voce_spesa_id',  // (Ex conto_id) Per le spese di gestione
        'tipo_riga',      // 'dare' o 'avere'
        'importo',        // Salvato in CENTESIMI (integer)
        'immobile_id',
        'anagrafica_id',
        'rata_id',
        'riferimento_type', // Per il polimorfismo
        'riferimento_id',
        'note',
        // La voce data dalla pagina delle commissioni e degli storni senza voce: quando e chi (`CommissioniSenzaVoce`).
        'voce_assegnata_il',
        'voce_assegnata_da',
    ];

    protected $casts = [
        'voce_assegnata_il' => 'datetime',
    ];

    /**
     * ACCESSOR & MUTATOR: Importo in Euro
     * Ti permette di usare $riga->importo_euro
     * - In lettura: 1050 diventa 10.50
     * - In scrittura: 10.50 diventa 1050
     */
    protected function importoEuro(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->importo / 100,
            set: fn ($value) => ['importo' => (int) round($value * 100)],
        );
    }

    // --- RELAZIONI ---

    public function scrittura(): BelongsTo
    {
        return $this->belongsTo(ScritturaContabile::class, 'scrittura_id');
    }

    public function contoContabile(): BelongsTo
    {
        return $this->belongsTo(ContoContabile::class);
    }

    public function cassa(): BelongsTo
    {
        return $this->belongsTo(Cassa::class);
    }
    
    // Relazione opzionale con la voce di spesa (Preventivo)
    public function voceSpesa(): BelongsTo
    {
        // Punta alla tabella 'conti' (o 'voci_spesa' se l'hai rinominata)
        return $this->belongsTo(Conto::class, 'voce_spesa_id');
    }

    public function anagrafica(): BelongsTo
    {
        return $this->belongsTo(Anagrafica::class);
    }

    public function immobile(): BelongsTo
    {
        return $this->belongsTo(Immobile::class);
    }

    public function rata(): BelongsTo
    {
        return $this->belongsTo(Rata::class);
    }

    public function riferimento(): MorphTo
    {
        return $this->morphTo();
    }
}