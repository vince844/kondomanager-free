<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\InBlocco;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Il giro comune delle azioni in blocco degli elenchi dello studio (decisioni 941 e 946): a ogni elemento scelto la regola
 * dell'azione della card, con il suo permesso, uno per volta, e il conto di ciò che si è fatto.
 *
 * - **rifiutati:** l'elemento che non c'è più (o che `$query` non lascia passare), quello che chi guarda non può toccare,
 *   quello su cui il lavoro si è rotto (va nel registro);
 * - il lavoro dice **fatto**, **già** (non serviva: è già così) o **escluso** (una regola dell'elenco lo tiene fuori, per
 *   esempio una serie dell'agenda, che si elimina dalla sua card).
 */
final class ApplicaInBlocco
{
    public const FATTO = 'fatto';

    public const GIA = 'gia';

    public const ESCLUSO = 'escluso';

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modello
     * @param  list<int>|array<int, mixed>  $ids
     * @param  callable(TModel): string  $lavoro  `FATTO`, `GIA` o `ESCLUSO`
     * @param  (callable(Builder<TModel>): mixed)|null  $query  il perimetro dell'elenco, se c'è
     * @return array{fatti: int, gia: int, esclusi: int, rifiutati: int}
     */
    public static function aOgnuno(User $user, string $modello, array $ids, string $permesso, callable $lavoro, ?callable $query = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0)));
        $q = $modello::query()->whereIn((new $modello)->getQualifiedKeyName(), $ids);
        if ($query !== null) {
            $query($q);
        }
        $trovati = $q->get()->keyBy(fn (Model $m) => (int) $m->getKey());
        $esito = ['fatti' => 0, 'gia' => 0, 'esclusi' => 0, 'rifiutati' => 0];

        foreach ($ids as $id) {
            $elemento = $trovati->get($id);
            if ($elemento === null || Gate::forUser($user)->denies($permesso, $elemento)) {
                $esito['rifiutati']++;

                continue;
            }

            try {
                $risultato = $lavoro($elemento);
            } catch (\Throwable $e) {
                Log::error('Errore in blocco (' . class_basename($modello) . ", {$permesso}) sull'ID {$id}: " . $e->getMessage());
                $esito['rifiutati']++;

                continue;
            }

            match ($risultato) {
                self::FATTO => $esito['fatti']++,
                self::GIA => $esito['gia']++,
                default => $esito['esclusi']++,
            };
        }

        return $esito;
    }
}
