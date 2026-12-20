<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Condomini;

use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\User;
use App\Traits\OrdinaElenco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Conteggi e filtri delle 4 card in cima all'elenco condomini (decisione 923):
 * «Tutti», «Esercizio da chiudere», «Senza unità», «Senza codice fiscale».
 *
 * Ogni conteggio e ogni filtro gira sulla stessa query di base visibile all'utente (`$base`),
 * così chi vede meno condomini ha numeri più piccoli e nessuna clausola `OR` scavalca il perimetro.
 *
 * «Esercizio da chiudere» è la regola di «Apri gli esercizi» ({@see \App\Services\Gestionale\Esercizi\AperturaInBlocco::quanti()}): l'esercizio in corso
 * più recente del condominio (`Esercizio::IN_CORSO`, per data d'inizio e poi per id) ha la fine prima di oggi, nel giorno dell'amministratore. Così il
 * numero della card e quello del pulsante tornano, per chi vede tutti e due.
 */
class CardElencoCondomini
{
    use OrdinaElenco;

    public const FILTRO_ESERCIZIO_DA_CHIUDERE = 'esercizio_da_chiudere';

    public const FILTRO_SENZA_UNITA = 'senza_unita';

    public const FILTRO_SENZA_CODICE_FISCALE = 'senza_codice_fiscale';

    /** @var list<string> */
    public const FILTRI = [
        self::FILTRO_ESERCIZIO_DA_CHIUDERE,
        self::FILTRO_SENZA_UNITA,
        self::FILTRO_SENZA_CODICE_FISCALE,
    ];

    /** Le colonne per cui l'elenco si ordina. ⚠️ Fuori «Anagrafiche», che contiene un elenco di soggetti. */
    public static function colonneOrdinabili(): array
    {
        return [
            'nome'      => 'nome',
            'indirizzo' => 'indirizzo',
        ];
    }

    /**
     * Le regole dell'elenco, per la pagina e per l'esportazione (decisione 1466). ⚠️ `sort` e `direction` vanno **validati**, non solo letti:
     * il perché è in `CondominioController::index`.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function regole(): array
    {
        return array_merge([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer'],
            'nome' => ['sometimes', 'string', 'max:255'],
            'filtro' => ['sometimes', 'nullable', 'string', Rule::in(self::FILTRI)],
        ], self::regoleOrdinamento(array_keys(self::colonneOrdinabili())));
    }

    /**
     * L'elenco della pagina con tutto ciò che la pagina sceglie: il perimetro, la ricerca per nome, la card e l'ordine (decisione 1466). Lo usano
     * la pagina, che lo divide in pagine, e l'esportazione, che lo prende tutto: i filtri sono scritti una volta sola.
     *
     * @param  array<string, mixed>  $validated  i dati validati con {@see regole()}
     * @return Builder<Condominio>
     */
    public function elenco(User $user, array $validated): Builder
    {
        return $this->baseVisibile($user)
            ->when($validated['nome'] ?? false, fn (Builder $query, $nome) => $query->where('nome', 'like', "%{$nome}%"))
            ->tap(fn (Builder $q) => $this->applicaFiltro($q, $validated['filtro'] ?? null))
            ->tap(fn (Builder $q) => $this->ordina($q, $validated, self::colonneOrdinabili(), predefinita: 'nome', versoPredefinito: 'asc'));
    }

    /**
     * Base dell'elenco visibile all'utente autenticato.
     *
     * @return Builder<Condominio>
     */
    public function baseVisibile(User $user): Builder
    {
        return Condominio::query();
    }

    /**
     * I 4 numeri delle card sulla base dell'elenco, indipendenti dalla card attiva e dalla ricerca.
     *
     * @param  Builder<Condominio>  $base
     * @return array{tutti: int, esercizio_da_chiudere: int, senza_unita: int, senza_codice_fiscale: int}
     */
    public function conteggi(Builder $base, ?string $oggi = null): array
    {
        return [
            'tutti' => (clone $base)->count(),
            'esercizio_da_chiudere' => $this->applicaFiltro(clone $base, self::FILTRO_ESERCIZIO_DA_CHIUDERE, $oggi)->count(),
            'senza_unita' => $this->applicaFiltro(clone $base, self::FILTRO_SENZA_UNITA, $oggi)->count(),
            'senza_codice_fiscale' => $this->applicaFiltro(clone $base, self::FILTRO_SENZA_CODICE_FISCALE, $oggi)->count(),
        ];
    }

    /**
     * Applica il filtro della card scelta alla query dell'elenco.
     *
     * @param  Builder<Condominio>  $query
     * @return Builder<Condominio>
     */
    public function applicaFiltro(Builder $query, ?string $filtro, ?string $oggi = null): Builder
    {
        $dataOggi = $oggi ?? DateHelper::oggiUtente();

        return match ($filtro) {
            // L'esercizio in corso più recente è già finito: nessun altro esercizio in corso dello stesso condominio comincia dopo (o lo stesso giorno,
            // con un id più alto), come `AperturaInBlocco::inCorsoPerCondominio`.
            self::FILTRO_ESERCIZIO_DA_CHIUDERE => $query->whereHas('esercizi', fn (Builder $q) => $q
                ->where('esercizi.stato', Esercizio::IN_CORSO)
                ->whereNotNull('esercizi.data_fine')
                ->whereDate('esercizi.data_fine', '<', $dataOggi)
                ->whereNotExists(fn ($dopo) => $dopo->selectRaw('1')
                    ->from('esercizi as piu_recente')
                    ->whereColumn('piu_recente.condominio_id', 'esercizi.condominio_id')
                    ->where('piu_recente.stato', Esercizio::IN_CORSO)
                    ->where(fn ($w) => $w->whereColumn('piu_recente.data_inizio', '>', 'esercizi.data_inizio')
                        ->orWhere(fn ($pari) => $pari->whereColumn('piu_recente.data_inizio', '=', 'esercizi.data_inizio')
                            ->whereColumn('piu_recente.id', '>', 'esercizi.id'))))),

            self::FILTRO_SENZA_UNITA => $query->whereDoesntHave('immobili'),

            self::FILTRO_SENZA_CODICE_FISCALE => $query->where(fn (Builder $q) => $q
                ->whereNull('condomini.codice_fiscale')
                ->orWhereRaw("TRIM(condomini.codice_fiscale) = ''")),

            default => $query,
        };
    }
}
