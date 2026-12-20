<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Fornitori;

use App\Enums\StatoPagamentoFattura;
use App\Helpers\DateHelper;
use App\Http\Requests\Fornitore\FornitoreIndexRequest;
use App\Models\Fornitore;
use App\Models\User;
use App\Traits\OrdinaElenco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Le card dei numeri e il menu «Filtri» dell'elenco dei fornitori (decisione 926).
 *
 * - Le card: «Tutti», «Da pagare», «Senza IBAN», «Con ritenuta». Una alla volta, come nelle anagrafiche.
 * - Il menu «Filtri»: le voci a gruppi. Dentro un gruppo le voci si sommano (Stato: attivi **o** sospesi);
 *   fra gruppi diversi valgono tutte insieme.
 * - «Tutti i condomini»: i fornitori con almeno una fattura nei condomini scelti.
 *
 * I numeri contano tutti i fornitori dello studio, indipendenti dalla card, dai filtri e dalla ricerca:
 * l'elenco dei fornitori non ha un perimetro per utente, come quelli di condomini e anagrafiche. «Da pagare»
 * conta quindi le fatture di tutti i condomini. Se all'unione nel core l'elenco prende un perimetro, i numeri
 * lo seguono (decisioni 828 e 907).
 */
class CardElencoFornitori
{
    use OrdinaElenco;

    public const CARD_DA_PAGARE = 'da_pagare';

    public const CARD_SENZA_IBAN = 'senza_iban';

    public const CARD_CON_RITENUTA = 'con_ritenuta';

    /** @var list<string> */
    public const CARD = [self::CARD_DA_PAGARE, self::CARD_SENZA_IBAN, self::CARD_CON_RITENUTA];

    /**
     * Le voci del menu «Filtri», per gruppo, nell'ordine in cui la pagina le mostra.
     *
     * @var array<string, list<string>>
     */
    public const GRUPPI_FILTRI = [
        'da_sistemare' => ['senza_categoria', 'senza_contatti', 'senza_piva_cf'],
        'fatture' => ['scadute', 'senza_fatture'],
        'fisco' => ['forfetari', 'non_residenti'],
        'stato' => ['stato_attivo', 'stato_sospeso', 'stato_cessato'],
    ];

    /**
     * La base dell'elenco per l'utente. Oggi sono tutti i fornitori dello studio: l'elenco non ha un perimetro per utente (qui sopra). Sta qui
     * perché la pagina e l'esportazione partano dallo stesso punto: se un giorno il perimetro arriva, arriva a tutte e due.
     *
     * @return Builder<Fornitore>
     */
    public function baseVisibile(User $user): Builder
    {
        return Fornitore::query();
    }

    /**
     * L'elenco della pagina con tutto ciò che la pagina sceglie: la ricerca per ragione sociale, le categorie, la card, il menu «Filtri», i
     * condomini e l'ordine (decisione 1466). Lo usano la pagina, che lo divide in pagine, e l'esportazione, che lo prende tutto.
     *
     * @param  array<string, mixed>  $validated  i dati validati da `FornitoreIndexRequest`
     * @return Builder<Fornitore>
     */
    public function elenco(User $user, array $validated): Builder
    {
        return $this->baseVisibile($user)
            ->when($validated['ragione_sociale'] ?? false, fn (Builder $query, $ragioneSociale) => $query->where('ragione_sociale', 'like', "%{$ragioneSociale}%"))
            // Il filtro per categoria, dalla 1.11.0-beta.9: il perché è nel commento di `FornitoreController::index`.
            ->when($validated['categoria_id'] ?? false, fn (Builder $query, array $categorie) => $query->whereIn('categoria_id', $categorie))
            ->tap(fn (Builder $q) => $this->applicaCard($q, $validated['card'] ?? null))
            ->tap(fn (Builder $q) => $this->applicaFiltri($q, array_values((array) ($validated['filtri'] ?? []))))
            ->tap(fn (Builder $q) => $this->applicaCondomini($q, array_values((array) ($validated['condominio_id'] ?? []))))
            ->tap(fn (Builder $q) => $this->ordina($q, $validated, FornitoreIndexRequest::colonneOrdinabili(), predefinita: 'ragione_sociale', versoPredefinito: 'asc'));
    }

    /** @return list<string> */
    public static function filtri(): array
    {
        return array_merge(...array_values(self::GRUPPI_FILTRI));
    }

    /**
     * I quattro numeri delle card.
     *
     * @return array{tutti: int, da_pagare: int, senza_iban: int, con_ritenuta: int}
     */
    public function conteggi(): array
    {
        return [
            'tutti' => Fornitore::query()->count(),
            'da_pagare' => $this->applicaCard(Fornitore::query(), self::CARD_DA_PAGARE)->count(),
            'senza_iban' => $this->applicaCard(Fornitore::query(), self::CARD_SENZA_IBAN)->count(),
            'con_ritenuta' => $this->applicaCard(Fornitore::query(), self::CARD_CON_RITENUTA)->count(),
        ];
    }

    /**
     * Il numero accanto a ogni voce del menu «Filtri», su tutti i fornitori.
     *
     * @return array<string, int>
     */
    public function conteggiFiltri(): array
    {
        $conteggi = [];
        foreach (self::filtri() as $voce) {
            $conteggi[$voce] = Fornitore::query()->where(fn (Builder $q) => $this->applicaVoce($q, $voce))->count();
        }

        return $conteggi;
    }

    /**
     * Quanti fornitori hanno almeno una fattura in ogni condominio: il numero accanto ai nomi in «Tutti i condomini».
     *
     * @return array<int, int> id del condominio => fornitori
     */
    public function fornitoriPerCondominio(): array
    {
        return DB::table('fatture_passive')
            ->whereNotNull('fornitore_id')
            ->groupBy('condominio_id')
            ->selectRaw('condominio_id, COUNT(DISTINCT fornitore_id) AS fornitori')
            ->pluck('fornitori', 'condominio_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (int) $n])
            ->all();
    }

    /**
     * @param  Builder<Fornitore>  $query
     * @return Builder<Fornitore>
     */
    public function applicaCard(Builder $query, ?string $card): Builder
    {
        return match ($card) {
            self::CARD_DA_PAGARE => $query->whereExists(fn (QueryBuilder $q) => $this->fattureDaPagare($q)),
            self::CARD_SENZA_IBAN => $this->applicaSenzaIban($query),
            self::CARD_CON_RITENUTA => $query->where('fornitori.soggetto_ritenuta', true),
            default => $query,
        };
    }

    /**
     * Le voci accese del menu «Filtri»: in OR dentro il gruppo, in AND fra i gruppi.
     *
     * @param  Builder<Fornitore>  $query
     * @param  list<string>  $voci
     * @return Builder<Fornitore>
     */
    public function applicaFiltri(Builder $query, array $voci): Builder
    {
        foreach (self::GRUPPI_FILTRI as $gruppo) {
            $accese = array_values(array_intersect($gruppo, $voci));
            if ($accese === []) {
                continue;
            }

            $query->where(function (Builder $q) use ($accese) {
                foreach ($accese as $voce) {
                    $q->orWhere(fn (Builder $una) => $this->applicaVoce($una, $voce));
                }
            });
        }

        return $query;
    }

    /**
     * I fornitori con almeno una fattura in uno dei condomini scelti.
     *
     * @param  Builder<Fornitore>  $query
     * @param  list<int>  $condomini
     * @return Builder<Fornitore>
     */
    public function applicaCondomini(Builder $query, array $condomini): Builder
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $condomini), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return $query;
        }

        return $query->whereExists(fn (QueryBuilder $q) => $q->selectRaw('1')
            ->from('fatture_passive')
            ->whereColumn('fatture_passive.fornitore_id', 'fornitori.id')
            ->whereIn('fatture_passive.condominio_id', $ids));
    }

    /**
     * Le fatture da pagare: approvate, con un residuo (aperte o pagate in parte) e con il netto positivo. È la base di
     * `FatturaPassiva::scopePagabili`, quella della distinta e del «Pagare» (decisione 1108 (8)): una fattura in attesa di
     * approvazione non si paga ancora. Le note di credito hanno il netto negativo (`FatturaPassivaService` le registra
     * moltiplicate per −1): una nota aperta è un credito, non qualcosa da pagare. Una fattura stornata ha lo stato
     * `stornata` (`StornoFatturaController`), quindi resta fuori.
     */
    public function fattureDaPagare(QueryBuilder $q): QueryBuilder
    {
        return $q->selectRaw('1')
            ->from('fatture_passive')
            ->whereColumn('fatture_passive.fornitore_id', 'fornitori.id')
            ->where('fatture_passive.stato_approvazione', 'approvata')
            ->whereIn('fatture_passive.stato_pagamento', [StatoPagamentoFattura::APERTA->value, StatoPagamentoFattura::PARZIALE->value])
            ->where('fatture_passive.netto_a_pagare', '>', 0);
    }

    /**
     * Il numero di fatture da pagare di ogni fornitore, per la scritta «N fatture da pagare» sulla card.
     *
     * @param  Builder<Fornitore>  $query
     * @return Builder<Fornitore>
     */
    public function conFattureDaPagare(Builder $query): Builder
    {
        return $query->withCount([
            'fatture',
            // La stessa base di `fattureDaPagare` qui sopra: il numero sulla card e la scheda «Da pagare» non si contraddicono.
            'fatture as fatture_da_pagare_count' => fn (Builder $f) => $f
                ->where('stato_approvazione', 'approvata')
                ->whereIn('stato_pagamento', [StatoPagamentoFattura::APERTA->value, StatoPagamentoFattura::PARZIALE->value])
                ->where('netto_a_pagare', '>', 0),
        ]);
    }

    /**
     * Senza IBAN: né l'IBAN principale né un conto corrente ordinario con l'IBAN. È la stessa lettura di
     * `FornitoreResource`, che quando la colonna è vuota prende l'IBAN dal conto ordinario.
     *
     * @param  Builder<Fornitore>  $query
     * @return Builder<Fornitore>
     */
    public function applicaSenzaIban(Builder $query): Builder
    {
        $tipo = (new Fornitore)->getMorphClass();

        return $query
            ->where(fn (Builder $v) => $v->whereNull('fornitori.iban_principale')->orWhereRaw("TRIM(fornitori.iban_principale) = ''"))
            ->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')
                ->from('conti_correnti')
                ->where('conti_correnti.contable_type', $tipo)
                ->whereColumn('conti_correnti.contable_id', 'fornitori.id')
                ->where('conti_correnti.tipo', 'ordinario')
                ->whereNotNull('conti_correnti.iban')
                ->whereRaw("TRIM(conti_correnti.iban) <> ''"));
    }

    /**
     * Una voce del menu «Filtri».
     *
     * @param  Builder<Fornitore>  $q
     * @return Builder<Fornitore>
     */
    private function applicaVoce(Builder $q, string $voce): Builder
    {
        $vuoto = fn (string $colonna) => fn (Builder $v) => $v->whereNull("fornitori.$colonna")->orWhereRaw("TRIM(fornitori.$colonna) = ''");

        return match ($voce) {
            'senza_categoria' => $q->whereNull('fornitori.categoria_id'),
            'senza_contatti' => $q->where($vuoto('email'))->where($vuoto('pec'))->where($vuoto('telefono'))->where($vuoto('cellulare')),
            // La fattura elettronica si aggancia al fornitore solo con la partita IVA o il codice fiscale esatti
            // (`RicercaFornitoreXml`): senza tutti e due non si aggancia mai da sola.
            'senza_piva_cf' => $q->where($vuoto('partita_iva'))->where($vuoto('codice_fiscale')),
            // Scadute prima di oggi, il giorno dello studio: fra mezzanotte e l'una di Roma `now()` è ancora ieri.
            'scadute' => $q->whereExists(fn (QueryBuilder $f) => $this->fattureDaPagare($f)
                ->where('fatture_passive.data_scadenza', '<', DateHelper::oggiUtente())),
            // Gli unici che si possono eliminare: `FornitoreController::destroy` rifiuta chi ha fatture.
            'senza_fatture' => $q->whereNotExists(fn (QueryBuilder $f) => $f->selectRaw('1')
                ->from('fatture_passive')
                ->whereColumn('fatture_passive.fornitore_id', 'fornitori.id')),
            'forfetari' => $q->where('fornitori.regime_forfetario', true),
            'non_residenti' => $q->where('fornitori.residente_fiscale', false),
            'stato_attivo' => $q->where('fornitori.stato', 'attivo'),
            'stato_sospeso' => $q->where('fornitori.stato', 'sospeso'),
            'stato_cessato' => $q->where('fornitori.stato', 'cessato'),
            default => $q,
        };
    }
}
