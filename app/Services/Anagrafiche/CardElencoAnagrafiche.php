<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Anagrafiche;

use App\Enums\Assemblee\MezzoConvocazione;
use App\Helpers\DateHelper;
use App\Http\Requests\Anagrafica\AnagraficaIndexRequest;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\User;
use App\Traits\OrdinaElenco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conteggi e filtri delle 4 card in cima all'elenco anagrafiche (decisione 923):
 * «Tutte», «Senza unità» (prende il posto della fascia ambra della decisione 830),
 * «Non convocabili» (stessa regola di `MezzoDiConvocazione::per`) e «Senza accesso al portale».
 *
 * Tutti i conteggi e tutti i filtri lavorano sulla stessa base visibile all'utente (e sui
 * condomìni filtrati se scelti), così chi vede meno condomìni ottiene numeri più piccoli
 * e nessuna clausola `OR` scavalca il perimetro.
 */
class CardElencoAnagrafiche
{
    use OrdinaElenco;

    public const FILTRO_NON_CONVOCABILI = 'non_convocabili';

    public const FILTRO_SENZA_PORTALE = 'senza_portale';

    /** @var list<string> */
    public const FILTRI = [
        self::FILTRO_NON_CONVOCABILI,
        self::FILTRO_SENZA_PORTALE,
    ];

    /**
     * I condomìni del filtro «Tutti i condomini» come li manda la pagina (`condominio_id[]`): solo gli id positivi. La pagina non li valida, li
     * pulisce; l'esportazione fa lo stesso, così lo stesso indirizzo dà lo stesso elenco.
     *
     * @return list<int>
     */
    public static function condominiDelFiltro(mixed $valore): array
    {
        return array_values(array_filter(array_map('intval', (array) ($valore ?? [])), fn (int $id) => $id > 0));
    }

    /**
     * L'elenco della pagina con tutto ciò che la pagina sceglie: il perimetro dell'utente, i condomìni del filtro, la ricerca per nome, la card
     * accesa, «Senza unità» e l'ordine (decisione 1466). Lo usano la pagina, che lo divide in pagine, e l'esportazione, che lo prende tutto: i
     * filtri sono scritti una volta sola. Con la base e le coppie senza unità, che servono alle card della pagina.
     *
     * @param  array<string, mixed>  $validated  i dati validati da `AnagraficaIndexRequest`
     * @param  list<int>  $condominiIds  da {@see condominiDelFiltro()}
     * @return array{elenco: Builder<Anagrafica>, base: Builder<Anagrafica>, senza_unita: Collection<int, object{anagrafica_id: int, condominio_id: int}>}
     */
    public function elenco(User $user, array $validated, array $condominiIds): array
    {
        $condominiVisibili = $this->condominiVisibili($user);
        $base = $this->baseVisibile($condominiVisibili, $condominiIds);
        $senzaUnita = $this->senzaUnita($condominiVisibili, $condominiIds);
        $soloSenzaUnita = filter_var($validated['senza_unita'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $elenco = (clone $base)
            ->when($validated['nome'] ?? false, fn (Builder $query, $nome) => $query->where('nome', 'like', "%{$nome}%"))
            ->tap(fn (Builder $q) => $this->applicaFiltro($q, $validated['filtro'] ?? null, $soloSenzaUnita, $senzaUnita))
            ->tap(fn (Builder $q) => $this->ordina($q, $validated, AnagraficaIndexRequest::colonneOrdinabili(), predefinita: 'nome', versoPredefinito: 'asc'));

        return ['elenco' => $elenco, 'base' => $base, 'senza_unita' => $senzaUnita];
    }

    /**
     * ID dei condomìni visibili all'utente, oppure `null` se l'utente vede tutti i condomìni.
     *
     * @return list<int>|null
     */
    public function condominiVisibili(User $user): ?array
    {
        return null;
    }

    /**
     * Intersezione fra il perimetro visibile all'utente e l'eventuale filtro `condominio_id`.
     * `null` = nessun limite per condominio; `[]` = perimetro vuoto (nessuna persona visibile).
     *
     * @param  list<int>|null  $condominiVisibili
     * @param  list<int>  $condominiFiltro
     * @return list<int>|null
     */
    public function condominiEffettivi(?array $condominiVisibili, array $condominiFiltro = []): ?array
    {
        $filtroPulito = array_values(array_unique(array_filter(array_map('intval', $condominiFiltro), fn (int $id) => $id > 0)));

        if ($condominiVisibili === null) {
            return $filtroPulito === [] ? null : $filtroPulito;
        }

        $visibiliPuliti = array_values(array_unique(array_filter(array_map('intval', $condominiVisibili), fn (int $id) => $id > 0)));

        if ($filtroPulito === []) {
            return $visibiliPuliti;
        }

        return array_values(array_intersect($visibiliPuliti, $filtroPulito));
    }

    /**
     * Base dell'elenco anagrafiche per il perimetro visibile e l'eventuale filtro per condominio.
     *
     * @param  list<int>|null  $condominiVisibili
     * @param  list<int>  $condominiFiltro
     * @return Builder<Anagrafica>
     */
    public function baseVisibile(?array $condominiVisibili, array $condominiFiltro = []): Builder
    {
        $effettivi = $this->condominiEffettivi($condominiVisibili, $condominiFiltro);
        $query = Anagrafica::query();

        if ($effettivi === null) {
            return $query;
        }

        if ($effettivi === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('condomini', fn (Builder $q) => $q->whereIn('condomini.id', $effettivi));
    }

    /**
     * Le coppie persona–condominio di chi non ha più un'unità nel suo condominio:
     * è fra le persone del condominio, ha avuto almeno una riga di titolarità su un'unità
     * di quel condominio, e oggi non ne ha nessuna in corso lì (attiva, senza fine o con fine da oggi in poi). «Oggi» è il giorno
     * dello studio (`DateHelper::oggiUtente`): fra mezzanotte e l'una di Roma (le due d'estate) `now()` è ancora il giorno prima.
     *
     * @param  list<int>|null  $condominiVisibili
     * @param  list<int>  $condominiFiltro
     * @return Collection<int, object{anagrafica_id: int, condominio_id: int}>
     */
    public function senzaUnita(?array $condominiVisibili, array $condominiFiltro = [], ?string $oggi = null): Collection
    {
        $effettivi = $this->condominiEffettivi($condominiVisibili, $condominiFiltro);
        if ($effettivi === []) {
            return collect();
        }

        $dataOggi = $oggi ?? DateHelper::oggiUtente();
        $righe = fn ($q) => $q->selectRaw('1')
            ->from('anagrafica_immobile')
            ->join('immobili', 'immobili.id', '=', 'anagrafica_immobile.immobile_id')
            ->whereColumn('anagrafica_immobile.anagrafica_id', 'anagrafica_condominio.anagrafica_id')
            ->whereColumn('immobili.condominio_id', 'anagrafica_condominio.condominio_id');

        return DB::table('anagrafica_condominio')
            ->when($effettivi !== null, fn ($q) => $q->whereIn('anagrafica_condominio.condominio_id', $effettivi))
            ->whereExists(fn ($q) => $righe($q))
            ->whereNotExists(fn ($q) => $righe($q)
                ->where('anagrafica_immobile.attivo', true)
                ->where(fn ($w) => $w->whereNull('anagrafica_immobile.data_fine')->orWhere('anagrafica_immobile.data_fine', '>=', $dataOggi)))
            ->distinct()
            ->get(['anagrafica_condominio.anagrafica_id', 'anagrafica_condominio.condominio_id'])
            ->map(fn ($r) => (object) ['anagrafica_id' => (int) $r->anagrafica_id, 'condominio_id' => (int) $r->condominio_id]);
    }

    /**
     * Il payload `senza_unita` mandato alla pagina (stessa forma della decisione 830; `null` se nessuno).
     *
     * @param  Collection<int, object{anagrafica_id: int, condominio_id: int}>  $senzaUnita
     * @return array{totale: int, condomini: list<array{id: int, nome: string, persone: int}>}|null
     */
    public function payloadSenzaUnita(Collection $senzaUnita): ?array
    {
        if ($senzaUnita->isEmpty()) {
            return null;
        }

        $perCondominio = $senzaUnita->groupBy('condominio_id');
        $nomi = Condominio::whereIn('id', $perCondominio->keys()->all())->orderBy('nome')->pluck('nome', 'id');

        return [
            'totale' => $senzaUnita->pluck('anagrafica_id')->unique()->count(),
            'condomini' => $nomi->map(fn ($nome, $id) => [
                'id' => (int) $id,
                'nome' => (string) $nome,
                'persone' => $perCondominio[$id]->count(),
            ])->values()->all(),
        ];
    }

    /**
     * I 4 numeri delle card sulla base dell'elenco, indipendenti dalla card attiva e dalla ricerca per nome.
     *
     * @param  Builder<Anagrafica>  $base
     * @param  Collection<int, object{anagrafica_id: int, condominio_id: int}>  $senzaUnita
     * @return array{tutte: int, senza_unita: int, non_convocabili: int, senza_portale: int}
     */
    public function conteggi(Builder $base, Collection $senzaUnita): array
    {
        return [
            'tutte' => (clone $base)->count(),
            'senza_unita' => $senzaUnita->pluck('anagrafica_id')->unique()->count(),
            'non_convocabili' => $this->applicaNonConvocabili(clone $base)->count(),
            'senza_portale' => $this->applicaSenzaPortale(clone $base)->count(),
        ];
    }

    /**
     * Applica alla query dell'elenco il filtro «Senza unità» e/o il filtro della card scelta.
     *
     * @param  Builder<Anagrafica>  $query
     * @param  Collection<int, object{anagrafica_id: int, condominio_id: int}>|null  $senzaUnita
     * @return Builder<Anagrafica>
     */
    public function applicaFiltro(
        Builder $query,
        ?string $filtro = null,
        bool $soloSenzaUnita = false,
        ?Collection $senzaUnita = null,
    ): Builder {
        if ($soloSenzaUnita) {
            $ids = ($senzaUnita ?? collect())->pluck('anagrafica_id')->unique()->all();
            $query->whereIn('anagrafiche.id', $ids);
        }

        return match ($filtro) {
            self::FILTRO_NON_CONVOCABILI => $this->applicaNonConvocabili($query),
            self::FILTRO_SENZA_PORTALE => $this->applicaSenzaPortale($query),
            default => $query,
        };
    }

    /**
     * Persone non convocabili in assemblea: stessa regola di `MezzoDiConvocazione::per($persona)` senza
     * vincolo art. 1117-ter, senza guardare `email` né `email_secondaria`:
     * - PEC scelta con PEC vuota;
     * - raccomandata scelta con indirizzo vuoto;
     * - nessun mezzo scelto valido e né PEC né indirizzo.
     *
     * @param  Builder<Anagrafica>  $query
     * @return Builder<Anagrafica>
     */
    public function applicaNonConvocabili(Builder $query): Builder
    {
        $mezziValidi = array_map(fn (MezzoConvocazione $m) => $m->value, MezzoConvocazione::cases());

        return $query->where(function (Builder $q) use ($mezziValidi) {
            $q->where(function (Builder $pec) {
                $pec->where('anagrafiche.mezzo_convocazione', MezzoConvocazione::PEC->value)
                    ->where(fn (Builder $v) => $v->whereNull('anagrafiche.pec')->orWhereRaw("TRIM(anagrafiche.pec) = ''"));
            })->orWhere(function (Builder $raccomandata) {
                $raccomandata->where('anagrafiche.mezzo_convocazione', MezzoConvocazione::RACCOMANDATA->value)
                    ->where(fn (Builder $v) => $v->whereNull('anagrafiche.indirizzo')->orWhereRaw("TRIM(anagrafiche.indirizzo) = ''"));
            })->orWhere(function (Builder $nessuno) use ($mezziValidi) {
                $nessuno
                    ->where(fn (Builder $m) => $m
                        ->whereNull('anagrafiche.mezzo_convocazione')
                        ->orWhereNotIn('anagrafiche.mezzo_convocazione', $mezziValidi))
                    ->where(fn (Builder $v) => $v->whereNull('anagrafiche.pec')->orWhereRaw("TRIM(anagrafiche.pec) = ''"))
                    ->where(fn (Builder $v) => $v->whereNull('anagrafiche.indirizzo')->orWhereRaw("TRIM(anagrafiche.indirizzo) = ''"));
            });
        });
    }

    /**
     * Persone senza accesso al portale (`user_id` vuoto).
     *
     * @param  Builder<Anagrafica>  $query
     * @return Builder<Anagrafica>
     */
    public function applicaSenzaPortale(Builder $query): Builder
    {
        return $query->whereNull('anagrafiche.user_id');
    }
}
