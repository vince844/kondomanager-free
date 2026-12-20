<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Elenchi;

use App\Models\Anagrafica;
use App\Services\Anagrafiche\CardElencoAnagrafiche;
use Illuminate\Database\Eloquent\Model;

/**
 * Le colonne dell'elenco delle anagrafiche: quelle di «Esporta CSV» (`anagrafiche.in_blocco.csv`). La riga vuole i condomini caricati
 * (`condomini:id,nome`).
 */
class ColonneAnagrafiche extends ColonneElenco
{
    public const CHIAVI = ['nome', 'codice_fiscale', 'indirizzo', 'email', 'pec', 'telefono', 'cellulare', 'condomini'];

    /** Le larghezze nella stampa, in proporzione: il nome e i condomini più larghi. */
    public const PESI = ['nome' => 16, 'codice_fiscale' => 13, 'indirizzo' => 20, 'email' => 17, 'pec' => 17, 'telefono' => 11, 'cellulare' => 11, 'condomini' => 22];

    public function chiavi(): array
    {
        return self::CHIAVI;
    }

    public function etichette(): array
    {
        return array_combine(self::CHIAVI, array_map(fn (string $c) => __('anagrafiche.in_blocco.csv.' . $c), self::CHIAVI));
    }

    public function pesi(): array
    {
        return self::PESI;
    }

    /** @param  Anagrafica  $modello */
    public function riga(Model $modello): array
    {
        return [
            'nome' => $modello->nome,
            'codice_fiscale' => $modello->codice_fiscale,
            'indirizzo' => $modello->indirizzo,
            'email' => $modello->email,
            'pec' => $modello->pec,
            'telefono' => $modello->telefono,
            'cellulare' => $modello->cellulare,
            'condomini' => $modello->condomini->sortBy('nome')->pluck('nome')->implode(', '),
        ];
    }

    public function titolo(): string
    {
        return __('esporta.anagrafiche.titolo');
    }

    protected function fileCsv(): string
    {
        return __('anagrafiche.in_blocco.csv.file');
    }

    public function quante(int $righe, bool $scelte): string
    {
        return trans_choice($scelte ? 'esporta.anagrafiche.scelte' : 'esporta.anagrafiche.quante', $righe, ['count' => self::numero($righe)]);
    }

    /**
     * I filtri della pagina in parole: il condominio, la card accesa, l'ordine e la ricerca.
     *
     * @param  array<string, mixed>  $dati  i dati validati, con `condominio_id` già pulito
     * @return array<string, string>
     */
    public function filtri(array $dati): array
    {
        $card = match ($dati['filtro'] ?? null) {
            CardElencoAnagrafiche::FILTRO_NON_CONVOCABILI => __('esporta.anagrafiche.card.non_convocabili'),
            CardElencoAnagrafiche::FILTRO_SENZA_PORTALE => __('esporta.anagrafiche.card.senza_portale'),
            default => null,
        };
        $senzaUnita = filter_var($dati['senza_unita'] ?? false, FILTER_VALIDATE_BOOLEAN) ? __('esporta.anagrafiche.card.senza_unita') : null;
        $accese = array_values(array_filter([$senzaUnita, $card]));

        return array_filter([
            __('esporta.condominio') => self::condomini((array) ($dati['condominio_id'] ?? [])),
            __('esporta.filtro') => $accese === [] ? null : implode(', ', $accese),
            __('esporta.ordine') => self::ordine(
                ['nome' => __('esporta.anagrafiche.ordine.nome'), 'indirizzo' => __('esporta.anagrafiche.ordine.indirizzo')],
                $dati['sort'] ?? null,
                $dati['direction'] ?? null,
                'nome',
            ),
            __('esporta.cerca') => self::ricerca($dati['nome'] ?? null),
        ], fn (?string $v) => $v !== null);
    }
}
