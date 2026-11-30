<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import\Parser;

/**
 * I nomi delle tabelle presi dai titoli delle colonne, uno diverso per colonna.
 *
 * Due colonne con lo stesso titolo («Scale» e «Scale», due scale chiamate uguale) sono due ripartizioni: entrano tutte e due, la seconda
 * come «Scale (2)» (o «(3)», se il file ha già una colonna «Scale (2)»), e un avviso dice di rinominarle. Il confronto non bada alle
 * maiuscole, come quello del livello delle tabelle con l'archivio. Lo usano il file dei millesimi di Danea e il foglio delle tabelle del
 * modello Excel.
 */
final class NomiDelleTabelle
{
    /**
     * @param  array<int, string>  $titoli  colonna → titolo, da sinistra
     * @return array{0: array<int, string>, 1: array<string, list<string>>} colonna → nome della tabella; per ogni titolo ripetuto, i nomi dati
     */
    public static function distinti(array $titoli): array
    {
        $tutti = [];
        foreach ($titoli as $titolo) {
            $tutti[mb_strtolower($titolo)] = true;
        }

        $usati = [];
        $nomi = [];
        $ripetuti = [];

        foreach ($titoli as $colonna => $titolo) {
            $minuscolo = mb_strtolower($titolo);

            if (! isset($usati[$minuscolo])) {
                $usati[$minuscolo] = true;
                $nomi[$colonna] = $titolo;

                continue;
            }

            $n = 2;
            while (isset($tutti[mb_strtolower($titolo.' ('.$n.')')]) || isset($usati[mb_strtolower($titolo.' ('.$n.')')])) {
                $n++;
            }

            $nome = $titolo.' ('.$n.')';
            $usati[mb_strtolower($nome)] = true;
            $nomi[$colonna] = $nome;
            $primo = self::primo($titoli, $minuscolo);
            $ripetuti[$primo] ??= [$primo];
            $ripetuti[$primo][] = $nome;
        }

        return [$nomi, $ripetuti];
    }

    /**
     * Le parole dell'avviso per un titolo ripetuto: il messaggio e il rimedio.
     *
     * @param  list<string>  $nomi  i nomi dati alle colonne con quel titolo
     * @return array{0: string, 1: string}
     */
    public static function frasi(string $dove, string $titolo, array $nomi): array
    {
        return [
            sprintf('%s ci sono %d colonne che si chiamano «%s»: entrano tutte, come %s.', $dove, count($nomi), $titolo,
                implode(' e ', array_map(fn (string $n) => '«'.$n.'»', $nomi))),
            'Sono ripartizioni diverse con lo stesso nome. Rinominale dalla pagina delle tabelle, così le distingui nelle voci e nelle stampe.',
        ];
    }

    /** @param array<int, string> $titoli */
    private static function primo(array $titoli, string $minuscolo): string
    {
        foreach ($titoli as $titolo) {
            if (mb_strtolower($titolo) === $minuscolo) {
                return $titolo;
            }
        }

        return $minuscolo;
    }
}
