<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Elenchi;

use App\Models\CategoriaFornitore;
use App\Models\Fornitore;
use App\Services\Fornitori\CardElencoFornitori;
use Illuminate\Database\Eloquent\Model;

/**
 * Le colonne dell'elenco dei fornitori: quelle di «Esporta CSV» (`fornitori.in_blocco.csv`). La riga vuole la categoria caricata.
 */
class ColonneFornitori extends ColonneElenco
{
    public const CHIAVI = ['ragione_sociale', 'partita_iva', 'codice_fiscale', 'categoria', 'indirizzo', 'email', 'pec', 'telefono', 'cellulare'];

    public const PESI = ['ragione_sociale' => 18, 'partita_iva' => 11, 'codice_fiscale' => 13, 'categoria' => 11, 'indirizzo' => 20, 'email' => 16, 'pec' => 16, 'telefono' => 10, 'cellulare' => 10];

    public function chiavi(): array
    {
        return self::CHIAVI;
    }

    public function etichette(): array
    {
        return array_combine(self::CHIAVI, array_map(fn (string $c) => __('fornitori.in_blocco.csv.' . $c), self::CHIAVI));
    }

    public function pesi(): array
    {
        return self::PESI;
    }

    /** @param  Fornitore  $modello */
    public function riga(Model $modello): array
    {
        return [
            'ragione_sociale' => $modello->ragione_sociale,
            'partita_iva' => $modello->partita_iva,
            'codice_fiscale' => $modello->codice_fiscale,
            'categoria' => $modello->categoria?->name,
            'indirizzo' => self::indirizzo($modello->indirizzo, $modello->cap, $modello->comune, $modello->provincia),
            'email' => $modello->email,
            'pec' => $modello->pec,
            'telefono' => $modello->telefono,
            'cellulare' => $modello->cellulare,
        ];
    }

    public function titolo(): string
    {
        return __('esporta.fornitori.titolo');
    }

    protected function fileCsv(): string
    {
        return __('fornitori.in_blocco.csv.file');
    }

    public function quante(int $righe, bool $scelte): string
    {
        return trans_choice($scelte ? 'esporta.fornitori.scelte' : 'esporta.fornitori.quante', $righe, ['count' => self::numero($righe)]);
    }

    /**
     * La card accesa, le categorie, le voci del menu «Filtri», i condomini, l'ordine e la ricerca.
     *
     * @param  array<string, mixed>  $dati
     * @return array<string, string>
     */
    public function filtri(array $dati): array
    {
        $card = in_array($dati['card'] ?? null, CardElencoFornitori::CARD, true) ? __('esporta.fornitori.card.' . $dati['card']) : null;
        $categorie = array_values(array_filter(array_map('intval', (array) ($dati['categoria_id'] ?? []))));
        $voci = array_values(array_intersect(CardElencoFornitori::filtri(), (array) ($dati['filtri'] ?? [])));
        $condomini = array_values(array_filter(array_map('intval', (array) ($dati['condominio_id'] ?? []))));

        return array_filter([
            __('esporta.filtro') => $card,
            __('esporta.fornitori.categoria') => $categorie === [] ? null
                : CategoriaFornitore::query()->whereIn('id', $categorie)->orderBy('name')->pluck('name')->implode(', '),
            __('esporta.fornitori.filtri') => $voci === [] ? null
                : implode(', ', array_map(fn (string $v) => __('esporta.fornitori.voci.' . $v), $voci)),
            __('esporta.condominio') => $condomini === [] ? null : self::condomini($condomini),
            __('esporta.ordine') => self::ordine(
                [
                    'ragione_sociale' => __('esporta.fornitori.ordine.ragione_sociale'),
                    'categoria' => __('esporta.fornitori.ordine.categoria'),
                    'indirizzo' => __('esporta.fornitori.ordine.indirizzo'),
                    'codice_fiscale' => __('fornitori.in_blocco.csv.codice_fiscale'),
                ],
                $dati['sort'] ?? null,
                $dati['direction'] ?? null,
                'ragione_sociale',
            ),
            __('esporta.cerca') => self::ricerca($dati['ragione_sociale'] ?? null),
        ], fn (?string $v) => $v !== null);
    }
}
