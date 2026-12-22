<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use App\Enums\EventoTipo;
use App\Models\Evento;
use App\Models\Gestionale\RataQuote;
use App\Services\Gestionale\CreditoService;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

trait CalculatesFinancialWaterfall
{
    /**
     * Calcola gli arretrati e lo stato dei pagamenti storici.
     * Versione: 1.9.5 (Solo Lettura, NESSUNA alterazione del totale fattura)
     */
    public function applyFinancialWaterfall($events, $anagraficaId, $condominioIds = null, $pianoRateIds = null, array $rateEscluse = [])
    {
        if ($condominioIds !== null && self::idComeLista($condominioIds) === []) {
            return $events;
        }

        $globalRataStatus = $this->storicoDelleRate($anagraficaId, $condominioIds, $pianoRateIds, $rateEscluse);

        if ($globalRataStatus === []) {
            return $events;
        }

        // Iniezione sicura nell'evento
        $collection = $events instanceof \Illuminate\Pagination\AbstractPaginator ? $events->getCollection() : $events;

        $processed = $collection->map(function ($event) use ($globalRataStatus) {
            $meta = $event->meta;
            if (is_string($meta)) $meta = json_decode($meta, true);
            if (!is_array($meta)) $meta = [];

            $rataId = $meta['context']['rata_id'] ?? ($meta['rata_id'] ?? null);

            if ($rataId && isset($globalRataStatus[$rataId])) {
                $status = $globalRataStatus[$rataId];
                
                // ⚠️ Aggiungiamo metadati informativi, SENZA toccare l'importo originale/restante!
                $meta['storico_arretrati'] = $status['arretrati_pregressi'];
                $meta['storico_crediti']   = $status['crediti_pregressi']; 
                // Coda 1051: quanto del credito ha già pagato i debiti di prima. Se non c'è niente da dire la chiave non c'è, e il promemoria resta com'era.
                if ($status['credito_tolto'] > 0) {
                    $meta['storico_credito_tolto'] = $status['credito_tolto'];
                }
                $meta['storico_rate_rif']  = $status['lista_rate_precedenti']; 
                
                $event->setAttribute('meta', $meta);
            }
            return $event;
        });

        if ($events instanceof \Illuminate\Pagination\AbstractPaginator) {
            $events->setCollection($processed);
            return $events;
        }

        return $processed;
    }

    /**
     * Lo storico di ogni rata di una persona, per id della rata: gli arretrati e i crediti delle rate che scadono prima di lei (le rate si mettono in fila
     * per scadenza, palazzo per palazzo; nello stesso giorno la Rata 0 viene prima). Solo lettura: `applyFinancialWaterfall()` lo mette nei promemoria.
     *
     * I crediti e i debiti si tolgono **piano per piano** (Coda 1051): il portale offre il credito solo sulle rate del piano che lo ha, e il credito di una
     * gestione non paga l'altra (decisione 30.11). Tolto anche dalle rate di un altro piano, dove non si offre, il credito si perderebbe.
     *  - `arretrati_pregressi`: gli arretrati di tutti i piani del palazzo, ognuno al netto del credito del suo;
     *  - `crediti_pregressi`: la parte di credito che avanza nel piano di questa rata, dopo le rate di prima;
     *  - `credito_tolto`: quanto credito ha già pagato gli arretrati di prima, che sono già al netto di quella cifra.
     *
     * Una rata segnalata come pagata e ancora in verifica resta fra gli arretrati, ma dal credito toglie solo la parte che la persona ha chiesto di usare:
     * chi l'ha pagata per intero con un bonifico trova il suo credito sulla rata dopo.
     *
     * `$rateEscluse`: le rate che la persona non vede (Coda 1218), come se non ci fossero.
     *
     * @return array<int, array{arretrati_pregressi: int, crediti_pregressi: int, credito_tolto: int, lista_rate_precedenti: string}>
     */
    public function storicoDelleRate($anagraficaId, $condominioIds = null, $pianoRateIds = null, array $rateEscluse = []): array
    {
        // I palazzi: `null` vuol dire «nessun filtro» (chi chiama senza palazzi, come la dashboard del portale); una
        // lista, anche vuota, sono i palazzi dell'anagrafica, e contano solo le loro quote. Senza palazzi non conta
        // nessuna quota, e i promemoria restano come sono (un promemoria di un palazzo lasciato non prende le cifre di lì).
        // I piani: una lista vuota vuol dire ancora «nessun filtro» (nessun esercizio aperto: contano tutti i piani dei palazzi).
        if ($condominioIds !== null) {
            $condominioIds = self::idComeLista($condominioIds);
            if ($condominioIds === []) {
                return [];
            }
        }
        $pianoRateIds = self::idComeLista($pianoRateIds);

        $tutteLeQuote = RataQuote::where('anagrafica_id', $anagraficaId)
            ->whereNotIn('rata_id', $rateEscluse)
            ->whereHas('rata.pianoRate', function ($q) use ($condominioIds, $pianoRateIds) {
                if ($condominioIds !== null) {
                    $q->whereIn('condominio_id', $condominioIds);
                }
                if ($pianoRateIds !== []) {
                    $q->whereIn('id', $pianoRateIds);
                }
            })
            ->with(['rata.pianoRate' => function($q) {
                $q->select('id', 'condominio_id'); 
            }])
            ->get();

        if ($tutteLeQuote->isEmpty()) {
            return [];
        }

        $quotesByCondominio = $tutteLeQuote->groupBy(function ($quota) {
            return $quota->rata->pianoRate->condominio_id;
        });

        $globalRataStatus = [];

        foreach ($quotesByCondominio as $condominioId => $quotesDelCondominio) {
            
            $rateAggregate = $quotesDelCondominio->groupBy('rata_id')->map(function ($quotes) {
                $rata = $quotes->first()->rata;
                
                // Nella V1.9, il totale ufficiale è quello scritto nel DB (non facciamo più reverse engineering)
                $importoTotale = (int)$quotes->sum('importo');
                $importoPagato = (int)$quotes->sum('importo_pagato');

                return [
                    'rata_id'       => $rata->id,
                    'piano'         => (int) $rata->piano_rate_id,
                    'numero_rata'   => $rata->numero_rata,
                    'scadenza'      => $rata->data_scadenza,
                    'importo_netto' => $importoTotale, 
                    'pagato'        => $importoPagato, 
                    'insoluto_rata' => max(0, $importoTotale - $importoPagato), // Quanto NON è stato pagato di QUESTA rata
                    // Il credito che resta della rata, quota per quota: un credito usato su un'altra rata è un pagato NEGATIVO sulla sua quota, e il
                    // pagato di un'altra quota della stessa rata (i contanti di un'unità a debito) è positivo. Sommare i pagati della rata e poi
                    // prenderne il valore assoluto li fa elidere. Stessa regola del «Salvadanaio» del portale: il credito delle quote al netto di
                    // ciò che resta da pagare sulla stessa rata.
                    'credito_netto' => CreditoService::nettoSpendibile($quotes),
                ];
            })->sortBy([['scadenza', 'asc'], ['numero_rata', 'asc'], ['rata_id', 'asc']]);

            // Per piano: i debiti, i crediti, e la parte dei debiti che il credito può coprire (meno dei debiti solo per una rata in verifica).
            $accumuloDebiti = [];
            $accumuloCrediti = [];
            $accumuloCopribile = [];
            $inVerifica = $rateAggregate->contains(fn ($r) => $r['importo_netto'] < 0 && $r['credito_netto'] > 0) ? $this->rateInVerifica((int) $anagraficaId) : [];
            $listaInsoluti = []; 

            foreach ($rateAggregate as $rata) {
                $id = $rata['rata_id'];
                
                // 1. FOTOGRAFIA DEL PASSATO: Cosa è successo PRIMA di questa rata?
                $piano = $rata['piano'];
                $accumuloDebiti[$piano] ??= 0;
                $accumuloCrediti[$piano] ??= 0;
                $accumuloCopribile[$piano] ??= 0;
                $snapshotDebiti = $accumuloDebiti;
                $snapshotCrediti = $accumuloCrediti;
                $snapshotCopribile = $accumuloCopribile;
                // FIX: Dobbiamo fotografare anche la lista dei nomi PRIMA di aggiornarla!
                $snapshotListaInsoluti = implode(', ', $listaInsoluti); 

                // 2. AGGIORNAMENTO DEL FUTURO: Cosa succede DOPO questa rata?
                if ($rata['importo_netto'] < 0) {
                    // Questa rata era a credito (es. Rata 0 negativa)
                    // Aggiungiamo al salvadanaio quello che NON è stato ancora rimborsato/usato
                    $creditoResiduo = $rata['credito_netto'];
                    if ($creditoResiduo > 0) {
                        $accumuloCrediti[$piano] += $creditoResiduo;
                    }
                } elseif ($rata['insoluto_rata'] > 0) {
                    // Questa rata non è stata saldata completamente
                    $accumuloDebiti[$piano] += $rata['insoluto_rata'];
                    $accumuloCopribile[$piano] += min($rata['insoluto_rata'], $inVerifica[$id] ?? $rata['insoluto_rata']);
                    // Aggiungiamo la rata alla lista PER IL FUTURO
                    $listaInsoluti[] = '#' . $rata['numero_rata']; 
                }

                // Se un piano ha sia debiti che crediti vecchi, li compenso virtualmente solo per capire il VERO saldo finale
                $toltoDa = [];
                foreach ($snapshotCrediti as $di => $crediti) {
                    $toltoDa[$di] = min($crediti, $snapshotCopribile[$di]);
                }
                $creditoTolto = array_sum($toltoDa);
                $veroDebitoPregresso = array_sum($snapshotDebiti) - $creditoTolto;
                $veroCreditoPregresso = $snapshotCrediti[$piano] - $toltoDa[$piano];

                // 3. SALVATAGGIO STATO
                $globalRataStatus[$id] = [
                    'arretrati_pregressi'   => $veroDebitoPregresso, 
                    'crediti_pregressi'     => $veroCreditoPregresso,
                    'credito_tolto'         => $creditoTolto,
                    // FIX: Usiamo la fotografia presa all'inizio del loop!
                    'lista_rate_precedenti' => $snapshotListaInsoluti, 
                ];
            }
        }

        return $globalRataStatus;
    }

    /**
     * Le rate che la persona ha segnalato come pagate e che l'amministratore non ha ancora registrato né rifiutato: per id della rata, il credito che ha
     * chiesto di usare lì, in centesimi (zero se ha dichiarato un bonifico per intero).
     *
     * @return array<int, int>
     */
    private function rateInVerifica(int $anagraficaId): array
    {
        return Evento::whereIn('id', DB::table('anagrafica_evento')->where('anagrafica_id', $anagraficaId)->select('evento_id'))
            ->get(['id', 'meta'])
            ->filter(fn (Evento $e) => ($e->meta['type'] ?? null) === EventoTipo::SCADENZA_RATA_CONDOMINO->value
                && ($e->meta['status'] ?? null) === 'reported' && ($e->meta['is_emitted'] ?? null) !== false)
            ->mapWithKeys(fn (Evento $e) => [(int) ($e->meta['context']['rata_id'] ?? 0) => empty($e->meta['intent_usa_credito']) ? 0 : max(0, (int) ($e->meta['credito_richiesto'] ?? 0))])
            ->all();
    }

    /**
     * Gli id dei filtri come lista piatta, qualunque forma abbiano: una Collection (gli id dei palazzi di
     * un'anagrafica, come li dà `HandlesUserCondominioData`), un array, un id solo, oppure niente (lista vuota).
     * Che cosa vuol dire una lista vuota lo decide chi la usa, in `applyFinancialWaterfall()`. `(array)` su una
     * Collection dà le sue proprietà e non i suoi elementi: con zero palazzi o con due il filtro riceveva un array
     * annidato, e l'agenda del portale rispondeva 500.
     *
     * @return list<int|string>
     */
    private static function idComeLista(mixed $ids): array
    {
        if ($ids === null) {
            return [];
        }

        if ($ids instanceof Arrayable) {
            $ids = $ids->toArray();
        }

        return array_values(Arr::flatten(is_array($ids) ? $ids : [$ids]));
    }
}
