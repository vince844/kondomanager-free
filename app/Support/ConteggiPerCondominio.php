<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use App\Models\Comunicazione;
use App\Models\Segnalazione;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Il numero accanto ai nomi in «Tutti i condomini» delle pagine «Allegati» e «Commenti» (decisione 940): quante righe di
 * chi guarda stanno in ogni condominio, con la stessa regola del filtro. Una segnalazione sta nel suo condominio; una
 * comunicazione in tutti i suoi, e lì conta in ognuno, perché in ognuno la si trova.
 *
 * Tre richieste in tutto, senza unire le tabelle al perimetro: il perimetro usa colonne senza il nome della tabella
 * (`created_by`, `is_published`), che un'unione con le segnalazioni renderebbe ambigue.
 */
final class ConteggiPerCondominio
{
    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $perimetro  le righe che chi guarda può vedere
     * @param  string  $tabella  `documenti` o `commenti`
     * @param  string  $morph  `documentable` o `commentable`
     * @return array<int, int> id del condominio => righe
     */
    public static function conta(Builder $perimetro, string $tabella, string $morph): array
    {
        $perElemento = $perimetro->toBase()
            ->selectRaw("{$tabella}.{$morph}_type AS tipo, {$tabella}.{$morph}_id AS elemento, COUNT(*) AS righe")
            ->groupBy("{$tabella}.{$morph}_type", "{$tabella}.{$morph}_id")
            ->get();

        $segnalazioni = $perElemento->where('tipo', (new Segnalazione)->getMorphClass())->pluck('righe', 'elemento');
        $comunicazioni = $perElemento->where('tipo', (new Comunicazione)->getMorphClass())->pluck('righe', 'elemento');

        $conteggi = [];
        $aggiungi = function (int $condominio, int $righe) use (&$conteggi): void {
            $conteggi[$condominio] = ($conteggi[$condominio] ?? 0) + $righe;
        };

        if ($segnalazioni->isNotEmpty()) {
            DB::table('segnalazioni')->whereIn('id', $segnalazioni->keys()->all())->whereNotNull('condominio_id')
                ->get(['id', 'condominio_id'])
                ->each(fn ($s) => $aggiungi((int) $s->condominio_id, (int) $segnalazioni[$s->id]));
        }

        if ($comunicazioni->isNotEmpty()) {
            $pivot = (new Comunicazione)->condomini();
            DB::table($pivot->getTable())->whereIn($pivot->getForeignPivotKeyName(), $comunicazioni->keys()->all())
                ->get([$pivot->getForeignPivotKeyName() . ' AS comunicazione', $pivot->getRelatedPivotKeyName() . ' AS condominio'])
                ->each(fn ($c) => $aggiungi((int) $c->condominio, (int) $comunicazioni[$c->comunicazione]));
        }

        ksort($conteggi);

        return $conteggi;
    }
}
