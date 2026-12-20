<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use App\Models\Documento;
use App\Support\InBlocco\ApplicaInBlocco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Le azioni in blocco sui documenti di una scheda, la persona o il fornitore (decisione 1006). Il permesso è quello della
 * scheda, chiesto una volta da chi chiama, come per le azioni della card; qui il perimetro: un documento scelto che non è
 * del proprietario dell'indirizzo (o che non c'è più) non si tocca e si conta fra i rifiutati, come in `ApplicaInBlocco`.
 * Si guarda la coppia intera, tipo e id, perché il solo id combacerebbe anche con il documento di un altro proprietario.
 */
trait DocumentiDelProprietarioInBlocco
{
    /**
     * @param  list<int>  $ids
     * @return Builder<Documento>
     */
    protected function documentiDelProprietario(Model $proprietario, array $ids): Builder
    {
        return Documento::query()
            ->whereIn('id', $ids)
            ->where('documentable_type', $proprietario->getMorphClass())
            ->where('documentable_id', $proprietario->getKey())
            ->orderBy('id');
    }

    /**
     * @param  list<int>  $ids
     * @param  callable(Documento): string  $lavoro  `ApplicaInBlocco::FATTO` o `ApplicaInBlocco::GIA`
     * @return array{fatti: int, gia: int, esclusi: int, rifiutati: int}
     */
    protected function aOgnunoDelProprietario(Model $proprietario, array $ids, callable $lavoro): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0)));
        $trovati = $this->documentiDelProprietario($proprietario, $ids)->get()->keyBy(fn (Documento $d) => (int) $d->id);
        $esito = ['fatti' => 0, 'gia' => 0, 'esclusi' => 0, 'rifiutati' => 0];

        foreach ($ids as $id) {
            $documento = $trovati->get($id);
            if ($documento === null) {
                $esito['rifiutati']++;

                continue;
            }

            try {
                $risultato = $lavoro($documento);
            } catch (\Throwable $e) {
                Log::error('Errore in blocco sui documenti di ' . class_basename($proprietario) . " {$proprietario->getKey()}, documento {$id}: " . $e->getMessage());
                $esito['rifiutati']++;

                continue;
            }

            $risultato === ApplicaInBlocco::GIA ? $esito['gia']++ : $esito['fatti']++;
        }

        return $esito;
    }
}
