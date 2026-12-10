<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use App\Models\Gestionale\Conto;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\RegistraLeModifiche;

class Tabella extends Model
{
    use RegistraLeModifiche;

    use HasFactory;

    protected $table = 'tabelle';

    protected $fillable = [
        'condominio_id',
        'palazzina_id',
        'scala_id',
        'nome',
        'tipo',
        'quota',
        'numero_decimali',
        'regole_calcolo',
        'descrizione',
        'note',
        'attiva',
        'data_inizio',
        'data_fine',
        // Il segno della tabella di un gruppo (Coda 734): lo mette l'amministratore, dalla pagina della tabella o dalla finestra del punto.
        'di_un_gruppo',
        // Come si forma la tabella (issue #75): a mano, o in due passaggi. La cambia solo la pagina degli edifici.
        'formazione',
        // La tabella interna messa in via provvisoria (issue #75): la segna «Usa parti uguali» nella pagina degli edifici.
        'provvisoria',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'regole_calcolo' => 'array',
        'attiva' => 'boolean',
        'di_un_gruppo' => 'boolean',
        'provvisoria' => 'boolean',
        'data_inizio' => 'date',
        'data_fine' => 'date'
    ];

    /*
    |--------------------------------------------------------------------------
    | Relazioni
    |--------------------------------------------------------------------------
    */

    public function condominio()
    {
        return $this->belongsTo(Condominio::class);
    }

    /** Le due forme di `formazione`. */
    public const A_MANO = 'a_mano';
    public const DUE_PASSAGGI = 'due_passaggi';

    /** La tabella si forma in due passaggi: i valori delle unità li scrive il programma, e la pagina delle quote è in sola lettura. */
    public function inDuePassaggi(): bool
    {
        return $this->formazione === self::DUE_PASSAGGI;
    }

    /** Le righe del primo passaggio: una per edificio. */
    public function righePrimoPassaggio()
    {
        return $this->hasMany(RigaPrimoPassaggio::class, 'tabella_id');
    }

    public function quote()
    {
        return $this->hasMany(QuotaTabella::class);
    }

    // Relazione con la palazzina
    public function palazzina()
    {
        return $this->belongsTo(Palazzina::class);
    }

    public function conti()
    {
        return $this->belongsToMany(Conto::class, 'conto_tabella_millesimale');
    }

    // Relazione con la scala
    public function scala()
    {
        return $this->belongsTo(Scala::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // Accessor: nome leggibile della quota
    public function getQuotaLabelAttribute(): string
    {
        return self::etichettaQuota((string) $this->quota);
    }

    /**
     * L'etichetta dell'unità di misura di una tabella, scritta una volta sola: la leggono
     * l'accessor qui sopra e le stampe del riparto (`MatriceRipartoBuilder`), che dal dettaglio
     * congelato hanno il tipo di quota ma non il modello.
     */
    public static function etichettaQuota(string $quota): string
    {
        return match ($quota) {
            'millesimi' => 'Millesimi',
            'persone'  => 'Persone',
            'kwatt'    => 'kW',
            'mtcubi'   => 'Metri Cubi',
            'quote'    => 'Quote',
            default    => ucfirst($quota),
        };
    }
}
