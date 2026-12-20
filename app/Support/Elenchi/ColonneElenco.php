<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Elenchi;

use Illuminate\Database\Eloquent\Model;

/**
 * Le colonne di un elenco dello studio da esportare (decisione 1466): le stesse del CSV di «Esporta CSV», nello stesso ordine e con le stesse
 * etichette, per l'Excel, il CSV e la stampa. La prima colonna è il nome: nella stampa c'è sempre.
 *
 * Ogni elenco dice anche il suo titolo, il nome del file (quello del CSV di prima, senza l'estensione) e le frasi della testa della stampa.
 */
abstract class ColonneElenco
{
    /** @return list<string> le chiavi delle colonne, nell'ordine del CSV; la prima è il nome */
    abstract public function chiavi(): array;

    /** @return array<string, string> chiave => etichetta, nell'ordine di {@see chiavi()} */
    abstract public function etichette(): array;

    /** @return array<string, int> le larghezze delle colonne nella stampa, in proporzione */
    abstract public function pesi(): array;

    /** @return array<string, string|int|null> il valore di ogni colonna per una riga dell'elenco */
    abstract public function riga(Model $modello): array;

    /**
     * I filtri della pagina in parole, per la testa della stampa: «Condominio» => «Tutti i condomini».
     *
     * @param  array<string, mixed>  $dati  i dati validati della pagina
     * @return array<string, string>
     */
    abstract public function filtri(array $dati): array;

    /** Il titolo della stampa e del foglio Excel: «Anagrafiche». */
    abstract public function titolo(): string;

    /** Il nome del file del CSV di «Esporta CSV» (`anagrafiche.csv`). */
    abstract protected function fileCsv(): string;

    /** «26 anagrafiche» per tutto l'elenco, «3 anagrafiche scelte» per le righe scelte. */
    abstract public function quante(int $righe, bool $scelte): string;

    /** La chiave del nome: la colonna che la stampa tiene sempre. */
    public function nome(): string
    {
        return $this->chiavi()[0];
    }

    /** Il nome del file con la data e l'estensione: «anagrafiche-2026-12-17.xlsx». */
    public function nomeFile(string $estensione, string $giorno): string
    {
        return pathinfo($this->fileCsv(), PATHINFO_FILENAME) . '-' . $giorno . '.' . $estensione;
    }

    /** Il nome del CSV delle righe scelte, com'era prima: «anagrafiche.csv». */
    public function nomeCsvDelleScelte(): string
    {
        return $this->fileCsv();
    }

    /**
     * L'ordine della pagina in parole, per la testa della stampa: «Nome (A–Z)».
     *
     * @param  array<string, string>  $nomi  chiave dell'ordine => nome della colonna
     */
    protected static function ordine(array $nomi, ?string $chiave, ?string $verso, string $predefinita): string
    {
        $chiave = $chiave !== null && isset($nomi[$chiave]) ? $chiave : $predefinita;

        return $nomi[$chiave] . ' ' . __($verso === 'desc' ? 'esporta.z_a' : 'esporta.a_z');
    }

    /** «1.234», come nelle altre stampe. */
    protected static function numero(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    /** La ricerca scritta, fra caporali, o «nessuna ricerca». */
    protected static function ricerca(mixed $testo): string
    {
        $testo = trim((string) ($testo ?? ''));

        return $testo === '' ? __('esporta.nessuna_ricerca') : '«' . $testo . '»';
    }

    /**
     * I nomi dei condomini scelti, in ordine alfabetico, o «Tutti i condomini». `null` se il filtro ha degli id ma nessun nome torna
     * (condominio cancellato): la testa della stampa allora non dice niente del condominio.
     *
     * @param  list<int>  $ids
     */
    protected static function condomini(array $ids): ?string
    {
        if ($ids === []) {
            return __('esporta.tutti_i_condomini');
        }

        $nomi = \App\Models\Condominio::query()->whereIn('id', $ids)->orderBy('nome')->pluck('nome')->implode(', ');

        return $nomi === '' ? null : $nomi;
    }

    /** «Via Roma 1, 20100 Milano (MI)», senza i pezzi che mancano. */
    public static function indirizzo(?string $via, ?string $cap, ?string $comune, ?string $provincia): string
    {
        $luogo = trim(implode(' ', array_filter([trim((string) $cap), trim((string) $comune)])));
        if (trim((string) $provincia) !== '') {
            $luogo = trim($luogo . ' (' . trim((string) $provincia) . ')');
        }

        return implode(', ', array_filter([trim((string) $via), $luogo], fn (string $p) => $p !== ''));
    }
}
