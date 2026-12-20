<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Anagrafiche;

use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Immobile;
use Carbon\Carbon;

/**
 * Le unità delle persone di una pagina dell'elenco delle anagrafiche, per il numero nel piede della card e per il cassetto «Unità della persona»
 * (decisione 1544). Sono le stesse righe della card «Unità immobiliari» della scheda (`AnagraficaController::show()`), tutte, anche quelle
 * finite: il cassetto le mette in fondo. Una query per la pagina, non una per persona.
 */
final class UnitaDellePersone
{
    /**
     * @param  list<int>  $anagraficaIds
     * @return array<int, list<array{id: int, etichetta: string, condominio_id: int|null, condominio: string|null, tipologia: string|null, quota: mixed, attivo: bool, in_corso: bool, data_inizio: string|null, data_fine: string|null}>>
     */
    public static function perLElenco(array $anagraficaIds, ?string $oggi = null): array
    {
        if ($anagraficaIds === []) {
            return [];
        }

        $oggi ??= DateHelper::oggiUtente();

        return Anagrafica::query()
            ->whereKey($anagraficaIds)
            ->with(['immobili' => fn ($q) => $q->with('condominio:id,nome')])
            ->get(['id'])
            ->mapWithKeys(fn (Anagrafica $persona) => [
                (int) $persona->id => $persona->immobili->map(fn (Immobile $immobile) => self::riga($immobile, $oggi))->values()->all(),
            ])
            ->filter(fn (array $righe) => $righe !== [])
            ->all();
    }

    /** @return array{id: int, etichetta: string, condominio_id: int|null, condominio: string|null, tipologia: string|null, quota: mixed, attivo: bool, in_corso: bool, data_inizio: string|null, data_fine: string|null} */
    private static function riga(Immobile $immobile, string $oggi): array
    {
        $attivo = (bool) $immobile->pivot->attivo;
        $fine = self::giorno($immobile->pivot->data_fine);

        return [
            'id' => (int) $immobile->id,
            // Come nella scheda: «Int. 1C (Immobile 1C)» dice più di «Immobile 1C».
            'etichetta' => $immobile->etichetta_estesa,
            'condominio_id' => $immobile->condominio_id !== null ? (int) $immobile->condominio_id : null,
            'condominio' => $immobile->condominio?->nome,
            'tipologia' => $immobile->pivot->tipologia,
            'quota' => $immobile->pivot->quota,
            'attivo' => $attivo,
            // La regola delle unità «in corso» della card «Senza unità» (`AnagraficheInBlocco::unitaInCorso()`): attiva, senza fine o con la fine
            // da oggi in poi.
            'in_corso' => $attivo && ($fine === null || $fine >= $oggi),
            'data_inizio' => self::giorno($immobile->pivot->data_inizio),
            'data_fine' => $fine,
        ];
    }

    private static function giorno(mixed $valore): ?string
    {
        if ($valore === null || $valore === '') {
            return null;
        }

        return $valore instanceof \DateTimeInterface ? $valore->format('Y-m-d') : Carbon::parse((string) $valore)->toDateString();
    }
}
