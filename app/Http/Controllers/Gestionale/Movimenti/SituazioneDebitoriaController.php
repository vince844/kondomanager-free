<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Http\Controllers\Controller;
use App\Helpers\MoneyHelper; 
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestionale\RataQuote; 
use App\Traits\HasEsercizio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Services\Riparto\RisolutoreTitolari;
use App\Services\Gestionale\Debiti\Scadenza;
use App\Services\Gestionale\Incassi\OrdineImputazione;

class SituazioneDebitoriaController extends Controller
{
    use HasEsercizio;

    public function __invoke(Request $request, Condominio $condominio): JsonResponse
    {
        // 1. Base Query
        $query = RataQuote::query()
            ->whereHas('rata', function($q) use ($condominio) {
                $q->whereHas('pianoRate', fn($p) => $p->where('condominio_id', $condominio->id));
            });

        // Coda 1092 (decisione 1377): con la data del versamento, per una persona, le rate sono quelle di quel giorno: le quote di oggi più ciò che hanno
        // pagato i versamenti con una data dopo, che si possono rimettere in ordine ({@see \App\Services\Gestionale\Incassi\OrdineDelleDate}). La riga dice
        // anche quanto resta oggi e quali versamenti dopo la pagano. Senza la data, con la data di oggi o con una data che non si legge: le rate di oggi.
        $oggi = \App\Helpers\DateHelper::oggiUtente();
        $alla = null;
        $pagatoDopo = [];
        $versamentiDopo = [];
        if ($request->filled('data') && $request->filled('anagrafica_id') && ! $request->filled('immobile_id')) {
            try {
                $giorno = Scadenza::giorno((string) $request->input('data'));
            } catch (\Throwable) {
                $giorno = null;
            }
            if ($giorno !== null && $giorno < $oggi) {
                $alla = $giorno;
                $ordineDate = app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class);
                $pagatoDopo = $ordineDate->pagatoDopo((int) $condominio->id, (int) $request->anagrafica_id, $alla);
                $versamentiDopo = $ordineDate->versamentiDopo((int) $condominio->id, (int) $request->anagrafica_id, $alla);
            }
        }
        $pagatoAlla = fn (RataQuote $q) => (int) $q->importo_pagato - (int) ($pagatoDopo[(int) $q->id] ?? 0);

        // 2. Filtro Logico: Rate non ancora pagate del tutto o a credito.
        // Include anche le quote STRAPAGATE (importo_pagato > importo): sono
        // credito disponibile e devono nettare il residuo della rata, altrimenti
        // la UI mostra un debito inesistente (rischio doppio addebito).
        $query->where(function($q) use ($pagatoDopo) {
            $q->whereRaw('importo > importo_pagato')
              ->orWhereRaw('importo_pagato > importo')
              ->orWhere('importo', '<', 0);
            // Alla data: anche le quote che oggi risultano pagate da un versamento con una data dopo.
            if ($pagatoDopo !== []) {
                $q->orWhereIn('id', array_keys($pagatoDopo));
            }
        });

        // 3. Filtri Contestuali
        // B2, S7: insieme alle rate, la nota di solidarietà dell'art. 63 co. 4 per chi è entrato (per persona)
        // o sull'unità (per immobile): un fatto da sapere mentre si incassa, non una quota da incassare.
        $note = [];
        if ($request->has('immobile_id') && $request->immobile_id) {
            $query->where('immobile_id', $request->immobile_id);
            $immobile = \App\Models\Immobile::where('condominio_id', $condominio->id)->find($request->immobile_id);
            $note = $immobile ? app(\App\Services\Subentro\NotaSolidarieta::class)->per($condominio, null, $immobile) : [];
        } elseif ($request->has('anagrafica_id') && $request->anagrafica_id) {
            $query->where('anagrafica_id', $request->anagrafica_id);
            $anagrafica = \App\Models\Anagrafica::find($request->anagrafica_id);
            $note = $anagrafica ? app(\App\Services\Subentro\NotaSolidarieta::class)->per($condominio, $anagrafica) : [];
        } else {
            return response()->json(['rate' => [], 'note_solidarieta' => [], 'accordo' => null]);
        }

        // 4. Esecuzione
        $rawQuotes = $query->with(['rata.pianoRate.gestione', 'immobile', 'rata', 'anagrafica'])
            ->orderBy('data_scadenza', 'asc') 
            ->get();

        // Gli accordi di rientro in corso oggi delle persone delle quote: la parte di ogni (persona, rata, unità) che l'accordo copre esce
        // dall'ordine proposto, e «Versamento dell'accordo» la paga, nel suo ordine.
        // Alla data del versamento, gli accordi in corso quel giorno.
        $accordi = app(\App\Services\Gestionale\Debiti\AccordiRientro::class);
        $partiInAccordo = $accordi->partiInCorso((int) $condominio->id, $rawQuotes->pluck('anagrafica_id')->filter()->unique()->map(fn ($id) => (int) $id)->values()->all(), $alla ?? $oggi);

        // 5. AGGREGAZIONE PER RATA PADRE
        $groupedRate = $rawQuotes->groupBy('rata_id')->map(function ($gruppoQuotes) use ($condominio, $partiInAccordo, $pagatoAlla, $alla, $versamentiDopo) {
            
            $first = $gruppoQuotes->first();
            
            // Calcoli Matematici sui Centesimi (Interi)
            $importoTotale = $gruppoQuotes->sum('importo');
            $importoPagato = $gruppoQuotes->sum(fn ($q) => $pagatoAlla($q));
            $residuoNetto = ($importoTotale - $importoPagato);
            $residuoOggi = (int) ($importoTotale - $gruppoQuotes->sum('importo_pagato'));

            // Se il residuo netto totale è 0, controlliamo se è una "Compensazione Mista"
            if (abs($residuoNetto) < 1) {
                $hasDebiti = $gruppoQuotes->contains(fn($q) => ($q->importo - $pagatoAlla($q)) > 0);
                $hasCrediti = $gruppoQuotes->contains(fn($q) => ($q->importo - $pagatoAlla($q)) < 0);
                
                // Se NON contiene sia debiti che crediti (cioè è solo una rata vuota/pagata), allora ignorala
                if (!($hasDebiti && $hasCrediti)) {
                    return null;
                }
            }

            // Prepariamo dati per il fallback (Legacy V1.7)
            $pianoRate = $first->rata->pianoRate;
            $metodoDist = $pianoRate->metodo_distribuzione ?? 'prima_rata'; 
            $numeroRata = $first->rata->numero_rata;
            $totaleRatePiano = $pianoRate->numero_rate;

            $esercizioId = null;

            // --- MAPPATURA DETTAGLIO QUOTE PER IL FRONTEND VUE ---
            $dettaglioTooltip = $gruppoQuotes->map(function($q) use ($condominio, &$esercizioId, $metodoDist, $numeroRata, $totaleRatePiano, $first, $pagatoAlla) {
                
                $residuoNettoQuota = ($q->importo - $pagatoAlla($q)); 
                // `etichetta`: con l'interno facoltativo questa riga diceva «Int. » e non identificava
            // niente, proprio nella schermata dove si sta per incassare da qualcuno.
            $unita = $q->immobile ? $q->immobile->etichetta : 'Generico';

                // 1. RECUPERO RUOLO DALLA TUA TABELLA PIVOT
                $ruoloIniziale = 'P'; // Default fallback
                if ($q->anagrafica_id && $q->immobile_id) {
                    // B1 (1.11.0-beta.30): titolarità dal risolutore, e ordine deterministico
                    // — con una riga per coppia dall'interfaccia (guardia 1 del trait, sulle sole
                    // FormRequest) è identico a prima; l'importatore può scriverne due con ruoli
                    // diversi, e lì l'ordine di prima era indefinito; con due periodi (B2) non
                    // sceglie più «la prima che capita».
                    $titolari = app(RisolutoreTitolari::class);
                    $relazione = $titolari->ordinePreferenza($titolari->vincolaQuery(
                        DB::table('anagrafica_immobile')
                            ->where('anagrafica_id', $q->anagrafica_id)
                            ->where('immobile_id', $q->immobile_id)
                    ))->first();
                        
                    if ($relazione) {
                        // Prende la prima lettera: 'proprietario' -> 'P', 'inquilino' -> 'I', 'usufruttuario' -> 'U'
                        $ruoloIniziale = strtoupper(substr($relazione->tipologia, 0, 1));
                    }
                }
                
                $componenteSaldo = 0;
                $componenteSpesa = 0;

                // 1. Lettura JSON (V1.9) - SICURA SUL CAST ARRAY DI LARAVEL
                $regole = $q->regole_calcolo;

                if (!empty($regole)) {
                    // Forziamo in array per sicurezza, nel caso il cast sia stato object
                    $jsonArr = json_decode(json_encode($regole), true);
                    
                    $componenteSaldo = $jsonArr['importi']['saldo_usato'] ?? ($jsonArr['audit']['saldo_usato'] ?? 0);
                    $componenteSpesa = $jsonArr['importi']['quota_pura_gestione'] ?? ($jsonArr['audit']['quota_pura'] ?? 0);

                } 
                // 2. Fallback Legacy (V1.7)
                else {
                    // ... [Codice di fallback rimasto identico per compatibilità] ...
                    if (!$esercizioId) {
                        if ($first->data_scadenza) {
                            $esercizioId = DB::table('esercizi')
                                ->where('condominio_id', $condominio->id)
                                ->whereDate('data_inizio', '<=', $first->data_scadenza)
                                ->whereDate('data_fine', '>=', $first->data_scadenza)
                                ->value('id');
                        }
                        if (!$esercizioId) {
                            $esercizioCorrente = $this->getEsercizioCorrente($condominio);
                            $esercizioId = $esercizioCorrente ? $esercizioCorrente->id : null;
                        }
                    }

                    $saldoInizialeTrovato = 0;
                    if ($q->anagrafica_id && $esercizioId) {
                        $saldoInizialeTrovato = DB::table('saldi')
                            ->where('condominio_id', $condominio->id)
                            ->where('esercizio_id', $esercizioId)
                            ->where('anagrafica_id', $q->anagrafica_id)
                            ->sum('saldo_iniziale'); 
                    }

                    $applicareSaldoQui = ($q->id === $first->id);

                    if ($applicareSaldoQui) {
                        if ($metodoDist === 'prima_rata' && $numeroRata == 1) {
                            $componenteSaldo = $saldoInizialeTrovato;
                        } elseif ($metodoDist === 'tutte_rate' && $totaleRatePiano > 0) {
                            $componenteSaldo = intval($saldoInizialeTrovato / $totaleRatePiano);
                        }
                    }
                    $componenteSpesa = $residuoNettoQuota - $componenteSaldo;
                }

                // Ritorniamo i dati formattati per la UI e per il motore composable Vue
                return [
                    'unita'             => $unita,
                    'anagrafica'        => $q->anagrafica ? $q->anagrafica->nome : 'Generico',
                    // Serve all'interfaccia per sapere DI CHI è il credito di questa quota.
                    // Cercando per immobile il gruppo raccoglie le quote di tutti i
                    // comproprietari (vedi il filtro a :39-45), quindi una riga a saldo misto
                    // può contenere il credito di una persona e il debito di un'altra: senza
                    // questo id la pagina offrirebbe il credito altrui a chi sta incassando.
                    'anagrafica_id'     => $q->anagrafica_id,
                    'ruolo'             => $ruoloIniziale, // INIETTIAMO IL RUOLO [P, I, U]
                    'residuo'           => MoneyHelper::fromCents($residuoNettoQuota), 
                    'residuo_originale' => MoneyHelper::fromCents($residuoNettoQuota), 
                    // Coda 1092: quanto resta oggi della quota (uguale a `residuo` senza la data del versamento).
                    'residuo_oggi'      => MoneyHelper::fromCents($q->importo - $q->importo_pagato),
                    'is_credito'        => $residuoNettoQuota < 0,
                    'componente_saldo'  => MoneyHelper::fromCents($componenteSaldo), 
                    'componente_spesa'  => MoneyHelper::fromCents($componenteSpesa)  
                ];
            })->values();

            // COMPRESSORE NOMI E STRINGA COMPLETA
            $nomiUnici = $gruppoQuotes->map(function($q) {
                return $q->anagrafica ? $q->anagrafica->nome : null;
            })->filter()->unique()->values();

            // 1. Stringa Completa per il Tooltip (Es: "Rossi Mario, Bianchi Anna, Erede 3, Erede 4...")
            $intestatariCompleti = $nomiUnici->join(', ');

            // 2. Stringa Compressa per non rompere la UI
            if ($nomiUnici->count() > 2) {
                $intestatariCoinvolti = $nomiUnici->take(2)->join(', ') . ' (+ altri ' . ($nomiUnici->count() - 2) . ')';
            } else {
                $intestatariCoinvolti = $nomiUnici->join(' & ');
            }

            $unitaCoinvolte = $gruppoQuotes->map(function($q) {
                // `etichetta`: senza interno restava «Int.  (Posto auto 3)», con la parentesi orfana
                    // e nessun numero davanti. Reperto della revisione della beta.58.
                    return $q->immobile ? $q->immobile->etichettaEstesa : null;
            })->filter()->unique()->join(', ');

            $isEmitted = $gruppoQuotes->contains(fn($q) => !is_null($q->scrittura_contabile_id));

            // ID Rata sicuro
            $rataId = (int) $first->rata_id;

            // Cerchiamo l'evento specifico del condòmino per questa rata
            $eventoRata = Evento::where('meta->type', 'scadenza_rata_condomino')
                ->where(function($q) use ($rataId) {
                    $q->where('meta->context->rata_id', $rataId)
                      ->orWhere('meta->context->rata_id', (string) $rataId);
                })
                ->first();

            // LOGICA DI PUBBLICAZIONE:
            // 1. Se non c'è l'evento, la consideriamo pubblicata (fallback)
            // 2. Se c'è l'evento, leggiamo il flag 'is_published' dentro il meta
            // 3. Verifichiamo anche che la visibilità non sia 'hidden'
            $isPublished = true;
            if ($eventoRata) {
                $meta = $eventoRata->meta;
                $isPublished = (isset($meta['is_published']) && $meta['is_published'] === true) 
                               && $eventoRata->visibility !== 'hidden';
            }

            // La scadenza della rata, letta dal predicato comune: il giorno della scadenza non è scaduto, e il giorno è quello
            // dell'amministratore. Il campo guarda solo la data: che la rata sia emessa lo dice `is_emitted` (il badge «Scaduta» del
            // modulo li guarda tutti e due; «Mostra scadute» e «Paga scadute» solo la data, per restare in testa all'ordine).
            $scadenza = Scadenza::giorno($first->rata->data_scadenza);
            $accessorio = $gruppoQuotes->contains(fn ($q) => $q->tipo === \App\Models\Gestionale\RataQuote::TIPO_ACCESSORIO);
            // La parte della rata in un accordo di rientro in corso, per le quote a debito di chi ha l'accordo; mai più del residuo della riga.
            $inAccordo = (int) $gruppoQuotes->sum(fn ($q) => ($q->importo - $pagatoAlla($q)) > 0
                ? min($q->importo - $pagatoAlla($q), $partiInAccordo[(int) $q->anagrafica_id][\App\Services\Gestionale\Debiti\AccordiRientro::chiave($q->rata_id, $q->immobile_id)] ?? 0) : 0);
            $inAccordo = max(0, min($inAccordo, $residuoNetto));

            return [
                'id'              => $first->id,
                'rata_padre_id'   => $first->rata_id,
                'descrizione'     => $first->rata->descrizione ?? ("Rata n." . ($first->rata->numero_rata ?? '-')),
                'scadenza_human'  => $first->data_scadenza ? Carbon::parse($first->data_scadenza)->format('d/m/Y') : 'N/D',
                'importo_totale'  => MoneyHelper::fromCents($importoTotale),
                'residuo'         => MoneyHelper::fromCents($residuoNetto),
                'gestione'        => $first->rata->pianoRate->gestione->nome ?? 'Generica',
                'gestione_id'     => $first->rata->pianoRate->gestione_id,
                // Il tipo della gestione («ordinaria»...): a parità di cifra l'incasso su più gestioni è intestato all'ordinaria, e la pagina lo sa come il server.
                'gestione_tipo'   => $first->rata->pianoRate->gestione->tipo ?? null,
                // Il giorno della scadenza (aaaa-mm-gg), lo stesso con cui il server mette le rate in ordine: le rate con lo stesso giorno sono alla pari, e il
                // versamento si può dividere in proporzione fra loro.
                'scadenza_giorno' => $scadenza,
                'unita'           => $unitaCoinvolte ?: 'Generico',
                'intestatario'    => $intestatariCoinvolti ?: 'N/D',          // La scritta corta
                'intestatari_full'=> $intestatariCompleti ?: 'N/D',           // La lista completa per il tooltip
                'tipologia'       => 'Aggregato',
                'da_pagare'       => 0,     
                'selezionata'     => false, 
                'scaduta'         => Scadenza::scaduta($scadenza, $alla),
                'is_credito'      => $residuoNetto < 0,
                'is_emitted'      => $isEmitted,
                // Il pregresso è la rata 0, non la descrizione né `rate_quote.tipo` (i piani di prima del 19/02/2026 hanno la rata 0
                // a `tipo = 'ordinaria'`, e il passaggio scrive gemelle `saldo_iniziale` su qualunque rata).
                'pregresso'       => (int) $first->rata->numero_rata === 0,
                // La posizione nell'ordine proposto: solo le righe con una quota a debito (sotto, dopo l'ordinamento).
                // Un interesse o una spesa addebitati alla persona, scaduti o del giorno, vengono prima del capitale (art. 1194 c.c.):
                // `in_testa`, che «Paga scadute» paga con le rate scadute; uno che scade più avanti sta fra le rate.
                'accessorio'      => $accessorio,
                'in_testa'        => OrdineImputazione::inTesta($accessorio, $scadenza, $alla),
                // La parte nell'accordo di rientro, in euro come `residuo`: fuori dall'ordine proposto; «Versamento dell'accordo» paga solo questa.
                'in_accordo'      => MoneyHelper::fromCents($inAccordo),
                'in_accordo_cents' => $inAccordo,
                'chiave_ordine'   => OrdineImputazione::chiave($scadenza, (int) $first->rata->numero_rata, $isEmitted, (int) $first->rata_id, $accessorio, $alla),
                'a_debito'        => $gruppoQuotes->contains(fn ($q) => ($q->importo - $pagatoAlla($q)) > 0),
                // Coda 1092, con la data del versamento: quanto resta oggi della rata, e i versamenti con una data dopo che oggi la pagano («oggi pagata dal
                // versamento del 25/01/2027»), con la cifra di ognuno sulla rata. Senza la data `residuo_oggi` è `residuo` e la lista è vuota.
                'residuo_oggi'    => MoneyHelper::fromCents($residuoOggi),
                'pagata_dopo'     => $alla === null ? [] : $gruppoQuotes->flatMap(fn ($q) => $versamentiDopo[(int) $q->id] ?? [])->groupBy('scrittura_id')
                    ->map(fn ($g) => ['scrittura_id' => (int) $g->first()['scrittura_id'], 'protocollo' => (string) $g->first()['protocollo'], 'data' => (string) $g->first()['data'],
                        'importo' => (int) $g->sum('importo')])->sortBy(fn ($v) => [$v['data'], $v['scrittura_id']])->values()->all(),
                'is_published'    => $isPublished,
                'dettaglio_quote' => $dettaglioTooltip 
            ];
        })
        ->filter()
        ->sortBy('chiave_ordine')
        ->values();

        // Le righe nell'ordine che il programma propone, con la posizione fra quelle a debito (una riga solo a credito non ne ha); e la posizione
        // nell'ordine dell'accordo, fra le righe con una parte nell'accordo: lo stesso ordine, ristretto a loro.
        $posizione = 0;
        $posizioneAccordo = 0;
        $groupedRate = $groupedRate->map(function (array $r) use (&$posizione, &$posizioneAccordo) {
            $r['ordine'] = $r['a_debito'] ? ++$posizione : null;
            $r['ordine_accordo'] = $r['in_accordo_cents'] > 0 ? ++$posizioneAccordo : null;
            unset($r['chiave_ordine'], $r['a_debito'], $r['in_accordo_cents']);

            return $r;
        });

        // Per la persona cercata, l'accordo di rientro in corso oggi: il giorno, quanto è ancora nell'accordo, la prossima rata del calendario non versata.
        $accordo = null;
        if ($request->filled('anagrafica_id') && ! $request->filled('immobile_id') && isset($partiInAccordo[(int) $request->anagrafica_id])) {
            $suoi = $accordi->inCorso((int) $condominio->id, $oggi, [(int) $request->anagrafica_id])[(int) $request->anagrafica_id] ?? collect();
            $lettura = app(\App\Services\Gestionale\Debiti\LetturaDebiti::class)->perPersona((int) $condominio->id, (int) $request->anagrafica_id, $oggi)['rate'];
            $segno = $accordi->segni($suoi, $lettura, $oggi, false)['accordi'][0] ?? null;
            $accordo = $segno === null ? null : [
                'id' => $segno['id'], 'data_accordo' => $segno['data_accordo'], 'in_accordo' => (int) array_sum($partiInAccordo[(int) $request->anagrafica_id]),
                'prossima' => $segno['prossima'] === null ? null : ['numero' => $segno['prossima']['numero'], 'data' => $segno['prossima']['data'], 'mancano' => $segno['prossima']['mancano']],
                'rate_non_versate' => $segno['rate_non_versate'],
            ];
        }

        // `alla`: il giorno delle rate (la data del versamento), o null se sono quelle di oggi.
        return response()->json(['rate' => $groupedRate, 'note_solidarieta' => array_map(fn ($n) => $n['testo'], $note), 'accordo' => $accordo, 'alla' => $alla]);
    }
}