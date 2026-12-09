<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\RegistroModifiche\RegistroModifiche;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Le date dell'esercizio che cambiano, e la prima ordinaria che le segue (Coda 986, decisione 1206).
 *
 * La competenza di un piano rate è il periodo della sua gestione dentro l'esercizio (`CompetenzaDelPiano::perPiano`): se l'esercizio va dal 01/03/2026 al
 * 28/02/2027 e l'ordinaria è rimasta dal 01/01 al 31/12/2026, i suoi piani contano 306 giorni invece di 365, e in una vendita dal 01/01/2027 chi compra
 * non paga niente. Per questo la prima ordinaria dell'esercizio (la stessa regola dell'apertura, `AperturaDellEsercizio::primaOrdinaria`) segue le date
 * nuove quando aveva le stesse date dell'esercizio: le sue, e la sua riga in `esercizio_gestione` se ha date sue. Una gestione con date diverse da quelle
 * dell'esercizio non si tocca, e nemmeno le altre gestioni.
 *
 * Un'ordinaria agganciata a più esercizi tiene le date del primo anno: lì segue solo la riga della pivot, che dice il periodo nell'esercizio cambiato.
 */
final class DateDellaPrimaOrdinaria
{
    /**
     * Cambia l'esercizio con i dati della modifica e porta con sé la prima ordinaria, in una transazione. Restituisce la frase per il messaggio, o null se
     * nessuna gestione ha seguito: «La gestione «Ordinaria» segue le date nuove: dal 01/03/2026 al 28/02/2027.»
     *
     * @param  array<string, mixed>  $dati
     */
    public static function aggiorna(Esercizio $esercizio, array $dati): ?string
    {
        return DB::transaction(function () use ($esercizio, $dati) {
            $prima = [self::giorno($esercizio->data_inizio), self::giorno($esercizio->data_fine)];
            $ordinaria = AperturaDellEsercizio::primaOrdinaria($esercizio);
            $esercizio->update($dati);
            $esercizio->refresh();
            $dopo = [self::giorno($esercizio->data_inizio), self::giorno($esercizio->data_fine)];
            if ($ordinaria === null || $dopo === $prima) {
                return null;
            }

            $segue = false;
            if ([self::giorno($ordinaria->data_inizio), self::giorno($ordinaria->data_fine)] === $prima) {
                $ordinaria->update(['data_inizio' => $dopo[0], 'data_fine' => $dopo[1]]);
                $segue = true;
            }
            $riga = DB::table('esercizio_gestione')->where('esercizio_id', $esercizio->id)->where('gestione_id', $ordinaria->id)->first();
            if ($riga !== null && [self::giorno($riga->data_inizio), self::giorno($riga->data_fine)] === $prima) {
                RegistroModifiche::legame($ordinaria, 'esercizi', 'Esercizi', fn () => $ordinaria->esercizi()->updateExistingPivot($esercizio->id, ['data_inizio' => $dopo[0], 'data_fine' => $dopo[1]]));
                $segue = true;
            }

            return $segue ? 'La gestione «' . $ordinaria->nome . '» segue le date nuove: dal ' . self::data($dopo[0]) . ' al ' . self::data($dopo[1]) . '.' : null;
        });
    }

    /** Il giorno di una data del modello o della pivot, o null. */
    private static function giorno(mixed $data): ?string
    {
        return $data === null ? null : substr($data instanceof \DateTimeInterface ? $data->format('Y-m-d') : (string) $data, 0, 10);
    }

    private static function data(string $giorno): string
    {
        return CarbonImmutable::parse($giorno)->format('d/m/Y');
    }
}
