<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use App\Models\Esercizio;
use Illuminate\Contracts\Validation\Validator;

/**
 * Le date degli esercizi di un condominio che si sovrappongono (Coda 525): un giorno sta in un esercizio solo. La guardia delle richieste di creazione e di
 * modifica, e l'avviso nell'elenco per gli esercizi già sovrapposti (da versioni di prima, o dall'importazione).
 */
final class EserciziSovrapposti
{
    /**
     * La guardia delle richieste: l'errore su `data_inizio`, con il primo esercizio che le date toccano. `$escluso` è l'esercizio in modifica.
     */
    public static function controlla(Validator $validator, int $condominioId, mixed $dal, mixed $al, ?int $escluso = null): void
    {
        if ($validator->errors()->hasAny(['data_inizio', 'data_fine'])) {
            return;
        }
        $dal = \Illuminate\Support\Carbon::parse($dal)->toDateString();
        $al = \Illuminate\Support\Carbon::parse($al)->toDateString();
        $altro = Esercizio::where('condominio_id', $condominioId)
            ->when($escluso, fn ($q) => $q->where('id', '!=', $escluso))
            ->whereDate('data_inizio', '<=', $al)
            ->whereDate('data_fine', '>=', $dal)
            ->orderBy('data_inizio')->orderBy('id')
            ->first();

        if ($altro) {
            $validator->errors()->add('data_inizio', sprintf(
                'Le date si sovrappongono all\'esercizio «%s» (%s–%s): un giorno sta in un esercizio solo.',
                $altro->nome, $altro->data_inizio->format('d/m/Y'), $altro->data_fine->format('d/m/Y')
            ));
        }
    }

    /**
     * Per l'elenco: di ogni esercizio sovrapposto ad altri, i nomi di quelli, in ordine di data; chi non si sovrappone non compare.
     *
     * @return array<int, list<string>>
     */
    public static function delCondominio(int $condominioId): array
    {
        $tutti = Esercizio::where('condominio_id', $condominioId)->orderBy('data_inizio')->orderBy('id')->get(['id', 'nome', 'data_inizio', 'data_fine']);
        $esito = [];
        foreach ($tutti as $e) {
            foreach ($tutti as $altro) {
                if ($e->id !== $altro->id && $e->data_inizio <= $altro->data_fine && $altro->data_inizio <= $e->data_fine) {
                    $esito[(int) $e->id][] = \Illuminate\Support\Str::ucfirst($altro->nome);
                }
            }
        }

        return $esito;
    }
}
