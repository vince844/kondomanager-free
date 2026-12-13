<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use Illuminate\Support\Facades\DB;
use App\Models\Gestionale\FatturaPassiva;

trait HasProtocolNumber
{
    protected static function bootHasProtocolNumber()
    {
        static::creating(function ($model) {
            if (empty($model->numero_protocollo)) {
                $model->numero_protocollo = static::generateProtocolNumber($model);
            }
        });
    }

    protected static function generateProtocolNumber($model): string
    {
        // FIX v1.9.1: tipo_movimento su ScritturaContabile ora ha cast Enum.
        // $model->tipo_movimento restituisce un BackedEnum, non una stringa.
        // Estraiamo il valore stringa esplicitamente per il match.
        $tipoMov = $model->tipo_movimento;
        if ($tipoMov instanceof \BackedEnum) {
            $tipoMov = $tipoMov->value;
        }
        $tipoMov = (string) ($tipoMov ?? '');

        $prefix = ($model instanceof FatturaPassiva) ? 'FTP' : match($tipoMov) {
            'incasso_rata'                => 'INC',
            'pagamento_fornitore'         => 'PAG',
            'storno_pagamento_fornitore'  => 'STO',
            'giroconto'                   => 'GIR',
            'storno_giroconto'            => 'STO',
            'rettifica'                   => 'RET',
            'fattura_acquisto'            => 'FTP',
            'regolazione_immediata'       => 'RIM',
            'storno_regolazione_immediata'=> 'STO',
            'pagamento_f24'               => 'F24',
            'storno_pagamento_f24'        => 'STO',
            // Aggiunto nella beta.45, quando l'apertura ha smesso di essere una scrittura
            // che nasceva solo dentro la creazione di una cassa. Cadeva nel `default`, cioè
            // in `SCR` — il prefisso che significa «non classificata» — mentre l'apertura è
            // un fatto classificatissimo.
            //
            // Non si è scelto `AP` per somiglianza con le quattro righe del backfill del
            // 24/07 (`AP-000011`…): quelle non sono protocolli del sistema ma stringhe
            // inventate da una migrazione, senza anno e fuori dallo schema
            // `PREFISSO-ANNO-NNNNN`. Con `AP` il generatore produrrebbe `AP-2026-00001`,
            // che accanto a `AP-000011` confonde due famiglie invece di unirle.
            'apertura'                    => 'APE',
            // 1.11.0-beta.31 (B2, S6): il rimborso del credito a chi esce. `RIM` era già della
            // regolazione immediata, quindi `RMB`: due famiglie diverse non condividono un prefisso.
            'rimborso_condomino'          => 'RMB',
            // 1.12.0-beta.5: l'incasso da terzi ha un movimento suo e un prefisso suo (in `SCR` sarebbe «non classificata»); il suo storno
            // è `STO`, come gli altri storni di scrittura.
            'incasso_diverso'             => 'ENT',
            'storno_incasso_diverso'      => 'STO',
            // 1.12.0-beta.14 (Coda 743): il ripianamento del debito ereditato ha un prefisso suo; il suo storno è `STO`, come gli altri storni di scrittura.
            'ripianamento_debito'         => 'RIP',
            'storno_ripianamento_debito'  => 'STO',
            // 1.13.0-beta.3 (Coda 1078): lo spostamento di un acconto da una gestione a un'altra ha un prefisso suo; il suo storno è una rettifica (`RET`).
            'spostamento_acconto'         => 'SPA',
            // 1.13.0-beta.3: i conguagli e il risultato di un esercizio approvato; il loro storno è una rettifica (`RET`).
            'chiusura'                    => 'CHI',
            default                       => 'SCR',
        };

        return DB::transaction(fn () => static::nextNumberFor($model->condominio_id, $prefix));
    }

    /**
     * Anteprima non vincolante del prossimo numero, per mostrarlo in form PRIMA
     * del salvataggio (es. Regolazione immediata). Nessuna transazione/lock: è
     * solo indicativo e può scostarsi se nel frattempo viene registrato un altro
     * movimento con lo stesso prefisso — il numero vero resta quello assegnato
     * da generateProtocolNumber() al salvataggio effettivo.
     */
    public static function previewNextProtocolNumber(int $condominioId, string $prefix): string
    {
        return static::nextNumberFor($condominioId, $prefix);
    }

    private static function nextNumberFor(int $condominioId, string $prefix): string
    {
        // L'anno è quello del giorno dell'amministratore, non dell'ora UTC del server: fra le 00:00 e le 01:00 (o le 02:00) di Roma del 01/01
        // `now()` è ancora l'anno prima, e una scrittura del nuovo anno prendeva il numero di quello vecchio.
        $year = \App\Helpers\DateHelper::adessoUtente()->format('Y');

        $maxInFatture = DB::table('fatture_passive')
            ->where('condominio_id', $condominioId)
            ->where('numero_protocollo', 'like', "{$prefix}-{$year}-%")
            ->max('numero_protocollo');

        $maxInScritture = DB::table('scritture_contabili')
            ->where('condominio_id', $condominioId)
            ->where('numero_protocollo', 'like', "{$prefix}-{$year}-%")
            ->max('numero_protocollo');

        $lastProtocol = max($maxInFatture, $maxInScritture);

        $lastNumber = 0;
        if ($lastProtocol) {
            $parts = explode('-', $lastProtocol);
            $lastNumber = (int) end($parts);
        }

        return sprintf('%s-%s-%05d', $prefix, $year, $lastNumber + 1);
    }
}