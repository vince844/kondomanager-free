<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use App\Models\Gestionale\RataQuote;
use App\Services\Gestionale\CreditoService;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

trait CalculatesFinancialWaterfall
{
    /**
     * Calcola gli arretrati e lo stato dei pagamenti storici.
     * Versione: 1.9.5 (Solo Lettura, NESSUNA alterazione del totale fattura)
     */
    public function applyFinancialWaterfall($events, $anagraficaId, $condominioIds = null, $pianoRateIds = null)
    {
        // I palazzi: `null` vuol dire «nessun filtro» (chi chiama senza palazzi, come la dashboard del portale); una
        // lista, anche vuota, sono i palazzi dell'anagrafica, e contano solo le loro quote. Senza palazzi non conta
        // nessuna quota, e i promemoria restano come sono (un promemoria di un palazzo lasciato non prende le cifre di lì).
        // I piani: una lista vuota vuol dire ancora «nessun filtro» (nessun esercizio aperto: contano tutti i piani dei palazzi).
        if ($condominioIds !== null) {
            $condominioIds = self::idComeLista($condominioIds);
            if ($condominioIds === []) {
                return $events;
            }
        }
        $pianoRateIds = self::idComeLista($pianoRateIds);

        $tutteLeQuote = RataQuote::where('anagrafica_id', $anagraficaId)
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
            return $events;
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
            })->sortBy('scadenza');

            $accumuloDebiti = 0;
            $accumuloCrediti = 0;
            $listaInsoluti = []; 

            foreach ($rateAggregate as $rata) {
                $id = $rata['rata_id'];
                
                // 1. FOTOGRAFIA DEL PASSATO: Cosa è successo PRIMA di questa rata?
                $snapshotDebiti = $accumuloDebiti;
                $snapshotCrediti = $accumuloCrediti;
                // FIX: Dobbiamo fotografare anche la lista dei nomi PRIMA di aggiornarla!
                $snapshotListaInsoluti = implode(', ', $listaInsoluti); 

                // 2. AGGIORNAMENTO DEL FUTURO: Cosa succede DOPO questa rata?
                if ($rata['importo_netto'] < 0) {
                    // Questa rata era a credito (es. Rata 0 negativa)
                    // Aggiungiamo al salvadanaio quello che NON è stato ancora rimborsato/usato
                    $creditoResiduo = $rata['credito_netto'];
                    if ($creditoResiduo > 0) {
                        $accumuloCrediti += $creditoResiduo;
                    }
                } elseif ($rata['insoluto_rata'] > 0) {
                    // Questa rata non è stata saldata completamente
                    $accumuloDebiti += $rata['insoluto_rata'];
                    // Aggiungiamo la rata alla lista PER IL FUTURO
                    $listaInsoluti[] = '#' . $rata['numero_rata']; 
                }

                // Se ho sia debiti che crediti vecchi, li compenso virtualmente solo per capire il VERO saldo finale
                $veroDebitoPregresso = max(0, $snapshotDebiti - $snapshotCrediti);
                $veroCreditoPregresso = max(0, $snapshotCrediti - $snapshotDebiti);

                // 3. SALVATAGGIO STATO
                $globalRataStatus[$id] = [
                    'arretrati_pregressi'   => $veroDebitoPregresso, 
                    'crediti_pregressi'     => $veroCreditoPregresso,
                    // FIX: Usiamo la fotografia presa all'inizio del loop!
                    'lista_rate_precedenti' => $snapshotListaInsoluti, 
                ];
            }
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
