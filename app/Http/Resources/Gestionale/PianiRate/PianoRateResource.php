<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Gestionale\PianiRate;

use App\Http\Resources\Gestionale\Gestioni\GestioneResource;
use App\Services\PianoRateQuoteService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

class PianoRateResource extends JsonResource
{
    /**
     * Le quote non assegnate le legge solo la pagina del piano (`PianiRateShow.vue`): l'elenco dei piani non le riceve, né la cifra per voce.
     */
    private bool $conQuoteNonAssegnate = false;

    public function conQuoteNonAssegnate(): static
    {
        $this->conQuoteNonAssegnate = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $isStraordinario = $this->tipo === 'straordinario';

        // 1. CARICAMENTO RELAZIONI E TOTALI
        if ($isStraordinario) {
            // SCENARIO 2: Leggiamo le fatture
            if (!$this->relationLoaded('fattureStraordinarie')) {
                $this->load('fattureStraordinarie.fornitore');
            }
        } else {
            // SCENARIO 1: Leggiamo i capitoli (Vecchia logica invariata)
            if (!$this->relationLoaded('capitoli')) {
                $this->load(['capitoli' => function($q) {
                    $q->withPivot(['importo', 'note']);
                }]);
            }
        }

        // Le spese e le entrate che il piano chiede, con lo stesso segno e lo stesso arrotondamento dell'atteso del badge:
        // le voci di entrata non si sommano alle spese.
        $totali = app(PianoRateQuoteService::class)->totaliPerSegnoCents($this->resource);

        // Gestione Stato
        $statoValue = $this->stato instanceof \UnitEnum ? $this->stato->value : $this->stato;

        // Coda 414: le quote non assegnate dell'ultima generazione, e per ogni voce del piano la loro somma (anche quelle dei suoi sottoconti).
        // Coda 433: e le loro chiavi, con cui la pagina nomina le unità sotto la voce anche quando la quota è di un sottoconto.
        $quoteNonAssegnate = $this->conQuoteNonAssegnate && is_array($this->quote_non_assegnate) ? $this->quote_non_assegnate : null;
        $nonAssegnatePerConto = [];
        $chiaviPerConto = [];
        foreach ($quoteNonAssegnate['voci'] ?? [] as $voce) {
            if (! empty($voce['conto_id'])) {
                $nonAssegnatePerConto[(int) $voce['conto_id']] = ($nonAssegnatePerConto[(int) $voce['conto_id']] ?? 0) + (int) ($voce['importo_cents'] ?? 0);
                $chiaviPerConto[(int) $voce['conto_id']][] = (string) $voce['chiave'];
            }
        }

        return [
            'id'                            => $this->id,
            'tipo'                          => $this->tipo ?? 'ordinario',
            'nome'                          => $this->nome,
            'descrizione'                   => $this->descrizione,
            'numero_rate'                   => $this->numero_rate,
            'regole_rate'                   => $this->regole_rate,
            // Le due regole dei saldi degli anni prima (PR 86, Coda 782), in parole per la scheda; null per i piani con il solo metodo di una volta.
            'regole_pregresso'              => \App\Models\Gestionale\PianoRate::regolePregressoInParole($this->regole_rate),
            'stato'                         => $statoValue,
            'giorno_scadenza'               => $this->giorno_scadenza,
            'metodo_distribuzione'          => $this->metodo_distribuzione,
            // ⚠️ La chiave resta `data_inizio` **di proposito**, ma legge `created_at`.
            // `piani_rate.data_inizio` era in `$fillable` e nei `$casts` del Model, ma **la
            // colonna non esiste** (26 colonne, verificato): l'accessor restituiva sempre null e
            // il ripiego su `created_at` era già l'unico ramo davvero percorso. Crearla adesso
            // cambierebbe ciò che il frontend riceve, che è l'opposto di una correzione: si
            // toglie la finta colonna, si tiene la chiave in uscita.
            'data_inizio'                   => $this->created_at?->format('Y-m-d'),
            'data_delibera_assemblea'       => $this->data_delibera_assemblea?->format('Y-m-d'),
            'numero_verbale'                => $this->numero_verbale,
            'nota_approvazione'             => $this->nota_approvazione,
            'nota_scoperti'                 => $this->nota_scoperti,
            'quote_non_assegnate'           => $this->when($this->conQuoteNonAssegnate, $quoteNonAssegnate),
            'tipo_autorizzazione'           => $this->tipo_autorizzazione,
            'motivazione_autorizzazione'    => $this->motivazione_autorizzazione,
            'approvato_da_user_id'          => $this->approvato_da_user_id,
            'approvato_il'                  => $this->approvato_il?->format('Y-m-d H:i:s'),
            'totale_spese'                  => $totali['spese'],
            'totale_entrate'                => $totali['entrate'],
            'totale_da_ripartire'           => $totali['spese'] - $totali['entrate'],
            'totale_piano'                  => $this->relationLoaded('rate') ? (int) $this->rate->sum('importo_totale') : 0,
            'gestione'                      => new GestioneResource($this->whenLoaded('gestione')),
            'budget_movements'              => $this->whenLoaded('budgetMovements'),
            
            'has_saldi' => DB::table('rate_quote') 
                ->join('rate', 'rate_quote.rata_id', '=', 'rate.id')
                ->where('rate.piano_rate_id', $this->id)
                ->where(function ($q) {
                    $q->where('rate_quote.tipo', 'saldo_iniziale')
                      ->orWhere(function ($or) {
                          // Confronto bindato: '0' passa come parametro preparato, mai inline nel SQL. SQLite (le prove) non ha JSON_UNQUOTE:
                          // lì il valore si porta a testo, così 0 e '0' si leggono uguali come su MySQL.
                          $or->whereRaw(
                                  DB::connection()->getDriverName() === 'sqlite'
                                      ? "CAST(JSON_EXTRACT(rate_quote.regole_calcolo, '$.importi.saldo_usato') AS TEXT) != ?"
                                      : "JSON_UNQUOTE(JSON_EXTRACT(rate_quote.regole_calcolo, '$.importi.saldo_usato')) != ?",
                                  ['0']
                              )
                             ->whereRaw(
                                  "JSON_EXTRACT(rate_quote.regole_calcolo, '$.importi.saldo_usato') IS NOT NULL"
                              );
                      });
                })
                ->exists(),
            
            // --- IL TRUCCO DI MAGIA: MASCHERIAMO LE FATTURE DA CAPITOLI ---
            'capitoli' => $isStraordinario 
                ? $this->whenLoaded('fattureStraordinarie', function() {
                    return $this->fattureStraordinarie->map(function ($f) {
                        $fornitore = $f->fornitore ? $f->fornitore->ragione_sociale : 'Fornitore Sconosciuto';
                        return [
                            'id'                => $f->id, // <--- RIMOSSO "clone" QUI!
                            'nome'              => "Fattura " . ($f->numero_documento ?? 'S/N') . " - " . $fornitore,
                            'importo'           => (int) $f->pivot->importo_collegato,
                            'importo_originale' => (int) ($f->importo_imponibile + $f->importo_iva),
                            'is_frazionato'     => false,
                            'note'              => 'Spesa straordinaria (Art. 1135 c.c.)',
                            'is_parent'         => false,
                            'figli_names'       => '',
                        ];
                    });
                })
                : $this->whenLoaded('capitoli', function() use ($nonAssegnatePerConto, $chiaviPerConto) {
                    return $this->capitoli->map(function ($c) use ($nonAssegnatePerConto, $chiaviPerConto) {

                        $isParent = $c->sottoconti->isNotEmpty();

                        $importoEffettivo = !is_null($c->pivot->importo) ? $c->pivot->importo : $c->importo;
                        // Un capitolo senza cifra nel piano vale ciò che ne chiede il motore: il suo importo e i sottoconti, ognuno con il suo.
                        if (is_null($c->pivot->importo) && $isParent) {
                            $parti = PianoRateQuoteService::partiSenzaCifra($c, array_fill_keys($this->capitoli->pluck('id')->map(fn ($id) => (int) $id)->all(), true));
                            $importoEffettivo = $c->segno($this->created_at) < 0 ? $parti['entrate'] - $parti['spese'] : $parti['spese'] - $parti['entrate'];
                        }

                        $sottocontiSnapshot = $c->sottoconti->filter(
                            fn($s) => $s->created_at->lte($this->created_at)
                        );

                         $importoOriginale = $isParent 
                            ? $sottocontiSnapshot->sum('importo')  // ← usa snapshot
                            : $c->importo;

                        $isFrazionato = !is_null($c->pivot->importo) && abs($c->pivot->importo - $importoOriginale) > 1;

                        $voce = [
                            'id'                => $c->id,
                            'nome'              => $c->nome,
                            'importo'           => (int) $importoEffettivo,
                            'importo_originale' => (int) $importoOriginale,
                            'is_frazionato'     => $isFrazionato,
                            'note'              => $c->pivot->note,
                            'is_parent'         => $isParent,
                            'figli_names'       => $isParent ? $sottocontiSnapshot->pluck('nome')->join(', ') : '',
                            'tipo'              => $c->segno($this->created_at) < 0 ? 'entrata' : 'spesa',
                        ];

                        // La cifra per voce la legge la pagina del piano; l'elenco non la riceve (come la colonna `quote_non_assegnate`).
                        if ($this->conQuoteNonAssegnate) {
                            $sotto = $nonAssegnatePerConto === [] ? [] : self::contoESottoconti($c);
                            $voce['non_assegnati_cents'] = array_sum(array_map(fn (int $id) => $nonAssegnatePerConto[$id] ?? 0, $sotto));
                            $voce['non_assegnati_chiavi'] = array_merge(...array_map(fn (int $id) => $chiaviPerConto[$id] ?? [], $sotto));
                        }

                        return $voce;
                    });
                }),
        ];
    }

    /**
     * La voce e i suoi sottoconti a ogni livello: le quote non assegnate di un capitolo senza tabelle stanno sui sottoconti a cui il motore
     * passa la sua parte.
     *
     * @return list<int>
     */
    private static function contoESottoconti(\App\Models\Gestionale\Conto $conto): array
    {
        $ids = [(int) $conto->id];
        foreach ($conto->sottoconti as $figlio) {
            array_push($ids, ...self::contoESottoconti($figlio));
        }

        return $ids;
    }
}