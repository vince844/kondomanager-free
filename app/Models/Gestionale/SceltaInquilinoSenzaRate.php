<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models\Gestionale;

use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Traits\ContaNelGesto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Che cosa fa l'inquilino senza rate a suo nome con la sua parte a consuntivo, per esercizio, gestione, unità e inquilino: la sceglie l'amministratore
 * nella scheda «Conguaglio» del rendiconto. Il consuntivo per persona, il conguaglio, i fogli e il prospetto degli oneri accessori la leggono da qui
 * ({@see \App\Services\Gestionale\ConsuntivoPerPersona}).
 */
class SceltaInquilinoSenzaRate extends Model
{
    use ContaNelGesto;

    /** Il condominio la chiede a chi ha le rate; l'inquilino gliela rimborsa con il prospetto. */
    public const RIMBORSA = 'proprietario_rimborsa';

    /** Il condominio la chiede all'inquilino, nel suo conguaglio. */
    public const AL_CONDOMINIO = 'inquilino';

    /** Il condominio la chiede a chi ha le rate, e fra loro non c'è rimborso. */
    public const FRA_LORO = 'fra_loro';

    /** All'inquilino l'importo scritto, il resto a chi ha le rate, che se lo fa rimborsare. */
    public const DUE_IMPORTI = 'due_importi';

    public const SCELTE = [self::RIMBORSA, self::AL_CONDOMINIO, self::FRA_LORO, self::DUE_IMPORTI];

    protected $table = 'scelte_inquilino_senza_rate';

    protected $fillable = ['condominio_id', 'esercizio_id', 'gestione_id', 'immobile_id', 'anagrafica_id', 'scelta', 'importo_inquilino', 'nota', 'user_id'];

    protected $casts = ['importo_inquilino' => 'integer'];

    public function anagrafica(): BelongsTo
    {
        return $this->belongsTo(Anagrafica::class);
    }

    /**
     * La proposta per un esercizio senza una scelta salvata: l'ultima scelta salvata nel condominio per un esercizio uguale o precedente (così le righe
     * di un esercizio chiuso non cambiano dopo); «Due importi» non si propone, perché la cifra è di quell'inquilino. Senza nessuna: «Rimborsa».
     */
    public static function proposta(Esercizio $esercizio): string
    {
        $ultima = self::query()->join('esercizi as e', 'e.id', '=', 'scelte_inquilino_senza_rate.esercizio_id')
            ->where('scelte_inquilino_senza_rate.condominio_id', $esercizio->condominio_id)
            ->whereDate('e.data_inizio', '<=', substr((string) $esercizio->data_inizio, 0, 10))
            ->orderByDesc('scelte_inquilino_senza_rate.updated_at')->orderByDesc('scelte_inquilino_senza_rate.id')
            ->value('scelte_inquilino_senza_rate.scelta');

        return $ultima === null || $ultima === self::DUE_IMPORTI ? self::RIMBORSA : (string) $ultima;
    }

    /**
     * L'importo di «Due importi» come vale per una parte (Code 865 e 1220): ha il segno della parte, quindi su un credito vale anche scritto senza il meno, e in
     * valore assoluto non va oltre la parte. `null` se non sta fra € 0,00 e la parte. Lo leggono «Conguaglio» e «Approva il …», perché la stessa cifra scritta
     * nelle due pagine valga lo stesso.
     *
     * @param  int  $parte  la parte dell'inquilino, in centesimi: negativa se è un credito
     */
    public static function importoNellaParte(int $importo, int $parte): ?int
    {
        $importo = $parte < 0 ? 0 - abs($importo) : $importo;

        return $importo < min($parte, 0) || $importo > max($parte, 0) ? null : $importo;
    }

    /**
     * Le scelte salvate di un esercizio: `[gestione][immobile][anagrafica] => SceltaInquilinoSenzaRate`.
     *
     * @return array<int, array<int, array<int, self>>>
     */
    public static function dellEsercizio(int $esercizioId): array
    {
        $esito = [];
        foreach (self::where('esercizio_id', $esercizioId)->get() as $s) {
            $esito[(int) $s->gestione_id][(int) $s->immobile_id][(int) $s->anagrafica_id] = $s;
        }

        return $esito;
    }
}
