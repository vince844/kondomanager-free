<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Saldo;
use App\Models\User;
use App\Traits\ContaNelGesto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una chiusura dell'esercizio: un «Approva il …» con le sue scelte, il riporto di ciascuno e ciò che il clic ha tolto (1.13.0-beta.3, tappa 4a).
 *
 * **Approvata**: il conguaglio è nel nuovo esercizio. **Riporto rinviato**: l'assemblea ha approvato il consuntivo e non il riparto (decisione 1258): lo
 * stato dell'esercizio è cambiato, le cifre di nessuno. **Annullata**: «Annulla l'approvazione» o «Rifai le scelte» hanno rimesso tutto com'era; la riga
 * resta come traccia e non conta più. Al più una non annullata per esercizio.
 *
 * La scrive solo {@see \App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio}. Le righe del riporto stanno in `saldi.chiusura_id`, le quote portate in
 * `rate_quote.chiusura_id`.
 */
class ChiusuraEsercizio extends Model
{
    use ContaNelGesto;

    protected $table = 'chiusure_degli_esercizi';

    public const APPROVATA = 'approvata';

    public const RIPORTO_RINVIATO = 'riporto_rinviato';

    public const ANNULLATA = 'annullata';

    /** Le rate emesse e non pagate (decisione 1183): restano sulle rate, o vanno nel saldo del nuovo esercizio. */
    public const RESTANO = 'restano';

    public const NEL_SALDO = 'nel_saldo';

    public const RATE_NON_PAGATE = [self::RESTANO, self::NEL_SALDO];

    /** Le rate mai emesse (decisioni 1184 e 1261): si portano con il conguaglio, che le conta già come chieste. */
    public const NEL_CONGUAGLIO = 'nel_conguaglio';

    /** I tre motivi di «Annulla l'approvazione» (decisione 1265). */
    public const ERRORE_MATERIALE = 'errore_materiale';

    public const DELIBERA_IMPUGNATA = 'delibera_impugnata';

    public const FATTO_SOPRAVVENUTO = 'fatto_sopravvenuto';

    public const MOTIVI = [self::ERRORE_MATERIALE, self::DELIBERA_IMPUGNATA, self::FATTO_SOPRAVVENUTO];

    /** Il motivo scritto da «Rifai le scelte» (decisione 1271 (2)): non lo sceglie l'amministratore. */
    public const SCELTE_RIFATTE = 'scelte_rifatte';

    protected $fillable = [
        'condominio_id', 'esercizio_id', 'versione_id', 'nuovo_esercizio_id', 'stato', 'rate_non_pagate', 'rate_mai_emesse', 'scelte', 'righe', 'tolto',
        'approvata_da', 'approvata_il', 'riportata_il', 'annullata_da', 'annullata_il', 'motivo', 'nota', 'bloccata_da', 'bloccata_il',
    ];

    protected $casts = [
        'scelte' => 'array',
        'righe' => 'array',
        'tolto' => 'array',
        'approvata_il' => 'datetime',
        'riportata_il' => 'datetime',
        'annullata_il' => 'datetime',
        'bloccata_il' => 'datetime',
    ];

    public function condominio(): BelongsTo
    {
        return $this->belongsTo(Condominio::class);
    }

    public function esercizio(): BelongsTo
    {
        return $this->belongsTo(Esercizio::class);
    }

    public function nuovoEsercizio(): BelongsTo
    {
        return $this->belongsTo(Esercizio::class, 'nuovo_esercizio_id');
    }

    /** @var array<int, ?Esercizio> */
    private array $esercizi = [];

    /** @var array<int,int>|null quota => l'esercizio dov'è andata, per quelle portate in un esercizio dopo quello del primo riporto */
    private ?array $altrove = null;

    /**
     * L'esercizio dov'è andata una quota: quello della chiusura, o uno dopo se la riga era rimasta fuori e si è portata più tardi. Il conto si fa una
     * volta sola per chiusura, perché una pagina lo chiede per ogni quota.
     */
    public function nuovoEsercizioDella(int $quotaId): ?Esercizio
    {
        $this->altrove ??= array_filter(array_map(fn ($q) => (int) ($q['nuovo_esercizio_id'] ?? 0), (array) ($this->tolto['quote'] ?? [])));
        $id = $this->altrove[$quotaId] ?? null;

        return $id === null ? $this->nuovoEsercizio : ($this->esercizi[$id] ??= Esercizio::find($id));
    }

    public function versione(): BelongsTo
    {
        return $this->belongsTo(RendicontoVersione::class, 'versione_id');
    }

    public function approvataDa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approvata_da');
    }

    public function saldi(): HasMany
    {
        return $this->hasMany(Saldo::class, 'chiusura_id');
    }

    public function quote(): HasMany
    {
        return $this->hasMany(RataQuote::class, 'chiusura_id');
    }

    /** Le chiusure che contano: tutte tranne le annullate. */
    public function scopeValide(Builder $query): Builder
    {
        return $query->where('stato', '!=', self::ANNULLATA);
    }

    /** La chiusura che conta per l'esercizio, se c'è. */
    public static function dellEsercizio(int $esercizioId): ?self
    {
        return self::query()->valide()->where('esercizio_id', $esercizioId)->latest('id')->first();
    }

    /** Il riporto è scritto: il conguaglio di ciascuno è nel nuovo esercizio. */
    public function riportata(): bool
    {
        return $this->stato === self::APPROVATA;
    }
}
