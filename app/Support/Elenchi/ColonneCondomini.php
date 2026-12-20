<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Elenchi;

use App\Models\Condominio;
use App\Services\Condomini\CardElencoCondomini;
use Illuminate\Database\Eloquent\Model;

/**
 * Le colonne dell'elenco dei condomini: quelle di «Esporta CSV» (`condomini.in_blocco.csv`). La riga vuole il numero delle persone
 * (`withCount('anagrafiche')`).
 */
class ColonneCondomini extends ColonneElenco
{
    public const CHIAVI = ['nome', 'codice', 'codice_fiscale', 'indirizzo', 'email', 'persone'];

    public const PESI = ['nome' => 24, 'codice' => 10, 'codice_fiscale' => 14, 'indirizzo' => 28, 'email' => 18, 'persone' => 6];

    public function chiavi(): array
    {
        return self::CHIAVI;
    }

    public function etichette(): array
    {
        return array_combine(self::CHIAVI, array_map(fn (string $c) => __('condomini.in_blocco.csv.' . $c), self::CHIAVI));
    }

    public function pesi(): array
    {
        return self::PESI;
    }

    /** @param  Condominio  $modello */
    public function riga(Model $modello): array
    {
        return [
            'nome' => $modello->nome,
            'codice' => $modello->codice_identificativo,
            'codice_fiscale' => $modello->codice_fiscale,
            'indirizzo' => self::indirizzo($modello->indirizzo, $modello->cap, $modello->comune, $modello->provincia),
            'email' => $modello->email,
            'persone' => (int) $modello->anagrafiche_count,
        ];
    }

    public function titolo(): string
    {
        return __('esporta.condomini.titolo');
    }

    protected function fileCsv(): string
    {
        return __('condomini.in_blocco.csv.file');
    }

    public function quante(int $righe, bool $scelte): string
    {
        return trans_choice($scelte ? 'esporta.condomini.scelte' : 'esporta.condomini.quante', $righe, ['count' => self::numero($righe)]);
    }

    /**
     * La card accesa, l'ordine e la ricerca.
     *
     * @param  array<string, mixed>  $dati
     * @return array<string, string>
     */
    public function filtri(array $dati): array
    {
        $filtro = in_array($dati['filtro'] ?? null, CardElencoCondomini::FILTRI, true) ? __('esporta.condomini.card.' . $dati['filtro']) : null;

        return array_filter([
            __('esporta.filtro') => $filtro,
            __('esporta.ordine') => self::ordine(
                ['nome' => __('esporta.condomini.ordine.nome'), 'indirizzo' => __('esporta.condomini.ordine.indirizzo')],
                $dati['sort'] ?? null,
                $dati['direction'] ?? null,
                'nome',
            ),
            __('esporta.cerca') => self::ricerca($dati['nome'] ?? null),
        ], fn (?string $v) => $v !== null);
    }
}
