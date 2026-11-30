<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Gestionale\Conto;
use Illuminate\Support\Collection;

/**
 * Il codice di una voce del piano dei conti è facoltativo ma **unico dentro il piano**, capitoli e voci insieme, di spesa e di entrata, senza badare a
 * maiuscole e spazi: «PU.10», «pu.10» e «PU . 10» sono lo stesso codice. Lo controllano le due richieste della voce solo quando il codice è nuovo o
 * cambia, così una voce che un doppione ce l'ha già si salva se il codice non si tocca. Non c'è un indice unico sul database: i doppi già presenti lo
 * farebbero fallire, e la pagina del piano li nomina ({@see ripetuti()}).
 */
final class CodiceDellaVoce
{
    /** Il codice come si confronta: senza spazi di nessun tipo e in minuscolo. Vuoto per una voce senza codice. */
    public static function normalizza(?string $codice): string
    {
        return mb_strtolower((string) preg_replace('/[\s\p{Z}]+/u', '', (string) $codice));
    }

    /** Il nome della voce del piano che usa già il codice (la più vecchia), o nullo. `$esclusa` è la voce in modifica. */
    public static function usatoDa(int $pianoContoId, ?string $codice, ?int $esclusa = null): ?string
    {
        $cercato = self::normalizza($codice);

        if ($cercato === '') {
            return null;
        }

        return self::vociConCodice($pianoContoId)
            ->first(fn (Conto $voce) => (int) $voce->id !== $esclusa && self::normalizza($voce->codice) === $cercato)
            ?->nome;
    }

    /** La frase sotto il campo. */
    public static function rifiuto(string $nome): string
    {
        return "Codice già usato da «{$nome}».";
    }

    /**
     * I codici che nel piano stanno su più di una voce, in ordine di codice: il codice come lo scrive la voce più vecchia e le voci in ordine di nome.
     *
     * @return list<array{codice: string, voci: list<array{id: int, nome: string}>}>
     */
    public static function ripetuti(int $pianoContoId): array
    {
        return self::vociConCodice($pianoContoId)
            ->groupBy(fn (Conto $voce) => self::normalizza($voce->codice))
            ->filter(fn (Collection $voci, $codice) => (string) $codice !== '' && $voci->count() > 1)
            ->sortKeysUsing(fn ($a, $b) => strnatcmp((string) $a, (string) $b))
            ->map(fn (Collection $voci) => [
                'codice' => trim((string) $voci->first()->codice),
                'voci' => $voci->sortBy([
                    fn (Conto $a, Conto $b) => strnatcasecmp((string) $a->nome, (string) $b->nome),
                    fn (Conto $a, Conto $b) => $a->id <=> $b->id,
                ])->map(fn (Conto $voce) => ['id' => (int) $voce->id, 'nome' => (string) $voce->nome])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /** @return Collection<int, Conto> le voci del piano con un codice scritto, dalla più vecchia */
    private static function vociConCodice(int $pianoContoId): Collection
    {
        return Conto::query()->where('piano_conto_id', $pianoContoId)->whereNotNull('codice')->orderBy('id')->get(['id', 'nome', 'codice']);
    }
}
