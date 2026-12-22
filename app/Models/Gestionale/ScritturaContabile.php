<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Enums\TipoMovimentoContabile;
use App\Traits\HasProtocolNumber;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Traits\ContaNelGesto;
use App\Traits\SottoLaGuardiaDegliEsercizi;

/**
 * Rappresenta un movimento in Prima Nota (Libro Giornale) del gestionale.
 * Ogni scrittura è composta da una testata e da più righe di dettaglio in Dare/Avere.
 *
 * PRINCIPIO LEDGER-CENTRIC: questa tabella è la verità immutabile.
 * - Gli storni creano scritture inverse (scrittura_padre_id → originale), mai soft-delete.
 * - Il blocco per esercizio chiuso si applica su questa tabella (esercizio_id),
 *   non sulle fatture passive.
 *
 * NOTA SoftDeletes: presente per retrocompatibilità con codice pre-v1.9.1.
 * Le nuove operazioni (pagamenti, storni) NON devono mai usare soft-delete:
 * il ledger è append-only per principio architetturale.
 */
class ScritturaContabile extends Model
{
    use ContaNelGesto;

    use SoftDeletes, HasProtocolNumber;

    // 1.13.0-beta.2: in un esercizio approvato o bloccato non si crea, non si modifica e non si cancella (la guardia comune degli esercizi).
    use SottoLaGuardiaDegliEsercizi;

    protected $table = 'scritture_contabili';

    protected $fillable = [
        'condominio_id',
        'gestione_id',
        'esercizio_id',
        'data_registrazione',
        'data_competenza',
        'numero_protocollo',
        'causale',
        'descrizione',
        'tipo_movimento',
        'scrittura_padre_id',
        'stato',
        'created_by',
        'registrata_by',
        'registrata_at',
        'note',
        // v1.9.1: UUID per prevenire doppi inserimenti su retry/concorrenza.
        // Il service lo imposta prima del DB::transaction().
        // Su duplicato: QueryException su UNIQUE → IdempotencyKeyDuplicateException.
        'idempotency_key',
        // 1.12.0-beta.3 (decisioni 217 e 218): a che cosa va un incasso e chi l'ha dichiarato (`OrdineImputazione`), e perché un incasso
        // è stato stornato (`StornoIncassoRateAction`), sull'incasso stornato; in un esercizio approvato o bloccato sulla rettifica (decisione 1081).
        'imputazione',
        'imputazione_nota',
        'natura_storno',
        // Il fornitore di una regolazione immediata e del suo storno, scritto sulla registrazione: il registro lo nomina qualunque cosa succeda alla
        // rubrica dei suoi rappresentanti.
        'fornitore_id',
        // 1.13.0-beta.3: la chiusura dell'esercizio che l'ha scritta (`ScrittureDiChiusura`), anche sul suo storno.
        'chiusura_id',
        // 1.13.0-beta.3, tappa 7 (decisione 1352 (2)): l'acconto versato per le rate dell'esercizio dopo (`RegistraAccontoAction`).
        'acconto_anno_dopo',
        // 1.13.0-beta.4, Coda 1092 (decisione 1380 (3)): l'incasso che questo sostituisce, registrato di nuovo da «Rimetti in ordine» (`OrdineDelleDate`).
        'sostituisce_id',
    ];

    protected $casts = [
        'condominio_id'      => 'integer',
        'data_registrazione' => 'date',
        'data_competenza'    => 'date',
        'registrata_at'      => 'datetime',
        'acconto_anno_dopo'  => 'boolean',
        // v1.9.1: tipo_movimento era ENUM MySQL, ora VARCHAR(50).
        // Il Backed Enum gestisce sia lettura che scrittura.
        'tipo_movimento'     => TipoMovimentoContabile::class,
    ];

    /** I caratteri della colonna `causale` (`string`): oltre, MySQL rifiuta la registrazione con un errore del database. */
    public const LUNGHEZZA_CAUSALE = 255;

    /**
     * Coda 1110 (1.13.0-beta.6): una causale che il programma compone (un prefisso davanti a un nome, a una descrizione, a un motivo) può superare i
     * 255 caratteri della colonna, e su MySQL la registrazione falliva con un errore del database al posto di un messaggio. Si accorcia qui, per ogni
     * strada che passa dal model, con «…» in fondo perché si veda che è accorciata. Le strade che tagliano già da sé ai 255 (`mb_substr(…, 0, 255)`
     * nello storno degli incassi, nelle scritture di chiusura, nel giroconto) arrivano qui già dentro e restano senza «…»; la migrazione dell'apertura
     * delle casse, che scrive con `DB::table()`, accorcia allo stesso modo da sé. Il caso: lo storno di una delega F24 con un motivo di 300 caratteri
     * («Storno versamento F24 — » davanti) si registra, e la causale finisce con «…». Il testo intero resta dov'era (il motivo sulla delega).
     */
    protected function causale(): Attribute
    {
        return Attribute::make(set: fn ($valore) => self::causaleNeiLimiti($valore === null ? null : (string) $valore));
    }

    /** La causale dentro i 255 caratteri: com'è se ci sta, altrimenti i primi 254 e «…». */
    public static function causaleNeiLimiti(?string $causale): ?string
    {
        if ($causale === null || mb_strlen($causale) <= self::LUNGHEZZA_CAUSALE) {
            return $causale;
        }

        return mb_substr($causale, 0, self::LUNGHEZZA_CAUSALE - 1) . '…';
    }

    // ── Relazioni ────────────────────────────────────────────────────────────

    public function fornitore(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Fornitore::class);
    }

    public function gestione(): BelongsTo
    {
        return $this->belongsTo(Gestione::class, 'gestione_id');
    }

    public function condominio(): BelongsTo
    {
        return $this->belongsTo(Condominio::class);
    }

    public function esercizio(): BelongsTo
    {
        return $this->belongsTo(Esercizio::class);
    }

    public function righe(): HasMany
    {
        return $this->hasMany(RigaScrittura::class, 'scrittura_id');
    }

    public function documentabile(): MorphTo
    {
        return $this->morphTo();
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(ScritturaContabile::class, 'scrittura_padre_id');
    }

    public function figlie(): HasMany
    {
        return $this->hasMany(ScritturaContabile::class, 'scrittura_padre_id');
    }

    public function quotePagate(): BelongsToMany
    {
        return $this->belongsToMany(
            RataQuote::class,
            'quota_scrittura',
            'scrittura_contabile_id',
            'rate_quota_id'
        )
        ->withPivot(['importo_pagato', 'data_pagamento'])
        ->withTimestamps();
    }

    /**
     * Fatture passive collegate tramite la pivot fattura_scrittura.
     *
     * FK esplicite necessarie: la pivot usa fattura_passiva_id e scrittura_contabile_id
     * che NON seguono la convenzione Laravel (che inferisce fattura_id / scrittura_id).
     *
     * Relazione inversa di FatturaPassiva::scritture().
     * Usata da PagamentoFornitore::fatture() tramite delega.
     */
    public function fatture(): BelongsToMany
    {
        return $this->belongsToMany(
            FatturaPassiva::class,
            'fattura_scrittura',          // tabella pivot
            'scrittura_contabile_id',     // FK di questa classe nella pivot
            'fattura_passiva_id'          // FK dell'altra classe nella pivot
        )
        ->using(FatturaScrittura::class)
        ->withPivot(['importo_allocato', 'tipo'])
        ->withTimestamps();
    }

    /**
     * Il pagamento fornitore collegato a questa scrittura (1:1 inversa).
     *
     * v1.9.1: ogni scrittura di tipo pagamento_fornitore ha esattamente
     * un record PagamentoFornitore che ne contiene i metadati documentali.
     * NULL se la scrittura non è legata a un pagamento fornitore.
     */
    public function pagamentoFornitore(): HasOne
    {
        return $this->hasOne(PagamentoFornitore::class, 'scrittura_contabile_id');
    }

    // ── Metodi ───────────────────────────────────────────────────────────────

    /**
     * Verifica il principio della Partita Doppia.
     * La somma in Dare deve essere uguale alla somma in Avere.
     */
    public function isQuadrata(): bool
    {
        $dare  = $this->righe->where('tipo_riga', 'dare')->sum('importo');
        $avere = $this->righe->where('tipo_riga', 'avere')->sum('importo');

        return $dare === $avere;
    }
}