<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\RegistraLeModifiche;

class Gestione extends Model
{
    use RegistraLeModifiche;

    use HasFactory;

    protected $table = 'gestioni';

    protected $fillable = [
        'condominio_id',
        'nome',
        'descrizione',
        'tipo',
        'attiva',
        'data_inizio',
        'data_fine',
        'note',
        'saldo_applicato', 
        'nota_saldo',
        // «Si paga a parte» nel portale (1.13.0-beta.6, decisione 1611 (3)): la gestione ha una cifra, un conto e un bonifico suoi; il conto nullo è
        // quello del palazzo. Li scrive solo la sezione «Il portale dei condòmini» delle impostazioni del condominio, che controlla il conto.
        'portale_a_parte',
        'portale_conto_corrente_id',
    ];

    protected $casts = [
        'data_inizio' => 'date',
        'data_fine'   => 'date',
        'saldo_applicato' => 'boolean',
        // Coda 956 (decisione 1288): la gestione è una stagione già conguagliata, e il suo anno legge i millesimi dalla sua fotografia. La scrive la migrazione.
        'stagione_per_anno' => 'boolean',
        'portale_a_parte' => 'boolean',
        'portale_conto_corrente_id' => 'integer',
    ];

    public function condominio()
    {
        return $this->belongsTo(Condominio::class);
    }

    public function esercizi()
    {
        return $this->belongsToMany(Esercizio::class, 'esercizio_gestione')
            ->withPivot(['attiva', 'data_inizio', 'data_fine'])
            ->withTimestamps();
    }

    public function pianoConto() 
    {
        return $this->hasOne(PianoConto::class); 
    }

    /**
     * I piani rate associati a questa gestione.
     */
    public function pianiRate()
    {
        // Usa il path corretto del tuo modello PianoRate
        return $this->hasMany(PianoRate::class, 'gestione_id');
    }

    /**
     * Il conto della gestione che si paga a parte (decisione 1611 (3)): nullo, vale il conto del palazzo. Chi lo legge per il portale o per la lettera
     * guarda anche che sia ancora il conto di una cassa del condominio ({@see \App\Support\Portale\PosizioneDelPortale::gestioniAParte()}).
     */
    public function contoDelPortale()
    {
        return $this->belongsTo(ContoCorrente::class, 'portale_conto_corrente_id');
    }
}
