<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\PianoRate;

use App\Enums\OrigineQuota;
use App\Exceptions\Gestionale\MetodoDistribuzioneSconosciutoException;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RigaRiparto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerateRateQuotesAction
{
    /**
     * `regole_calcolo.parametri.titolarita_alla` di B1, e — da B2 — di ogni calcolo in cui la risoluzione
     * per periodo **non ha cambiato destinatari né pesi** rispetto a quella atemporale (decisione 15
     * ➕ 19/09/2026): la quota dichiara che chi paga è lo stesso di sempre. Il periodo e il gradino della
     * singola riga stanno in `righe_riparto` (`competenza_dal/al`, `gradino_competenza`), non qui. Quando
     * invece il periodo ha cambiato qualcuno, `GeneratePianoRateAction` scrive al suo posto
     * `{ risoluzione: 'temporale', destinatari_cambiati: true, nota_cancello, coppie }` — la presa d'atto
     * del cancello (2), decisione 14. Lo stesso quando il piano contiene una pregressa registrata senza
     * periodo (decisione 26, 1.11.0-beta.35), che chiede la nota anche se nessun titolare cambia: allora
     * `coppie` vale 0. E, dalla 1.11.0-beta.51, quando il cancello nomina un defunto che il piano calcola
     * ancora (`DefuntoNelPiano`): la stessa forma, con in più la chiave `defunti`
     * `[{ anagrafica_id, immobile_id, cifra }]` (`GeneratePianoRateAction::titolaritaAlla`).
     */
    public const TITOLARITA_ATEMPORALE = ['risoluzione' => 'atemporale'];

    /**
     * La fettina della rata `$rataAttuale` di `$totale` spalmato su `$numRate` rate, al centesimo: i centesimi del resto vanno
     * sulle prime rate, con il segno del totale. È la regola di tutte le quote del piano, e della parte ad personam di ogni quota
     * (Coda 313, `regole_calcolo.importi.addebito_diretto`): `RataQuote::partiAdPersonam` la rifà con la stessa funzione per le quote
     * generate prima che la chiave ci fosse.
     */
    public static function fettina(int $totale, int $numRate, int $rataAttuale): int
    {
        if ($totale === 0 || $numRate <= 0) {
            return 0;
        }
        $base = intdiv($totale, $numRate);
        $resto = $totale % $numRate;

        return $rataAttuale <= abs($resto) ? $base + ($totale < 0 ? -1 : 1) : $base;
    }

    /** @param list<int> $pesi */
    public static function ripartisci(int $totale, array $pesi): array
    {
        $somma = array_sum($pesi);
        $assoluto = abs($totale);
        $quote = [];
        $resti = [];

        foreach ($pesi as $indice => $peso) {
            $prodotto = bcmul((string) $assoluto, (string) $peso, 0);
            $quote[$indice] = (int) bcdiv($prodotto, (string) $somma, 0);
            $resti[$indice] = (int) bcmod($prodotto, (string) $somma, 0);
        }

        // L'ordinamento mantiene l'ordine cronologico in caso di parità.
        arsort($resti, SORT_NUMERIC);
        foreach (array_slice(array_keys($resti), 0, $assoluto - array_sum($quote)) as $indice) {
            $quote[$indice]++;
        }

        return $totale < 0 ? array_map(fn (int $quota) => -$quota, $quote) : $quote;
    }

    public function execute(
        PianoRate $pianoRate,
        array $totaliPerImmobile,
        array $dateRate,
        array $saldi = [],
        array $dettaglio = [],
        array $titolaritaAlla = self::TITOLARITA_ATEMPORALE,
        array $eccedenze = []
    ): array {
        $numeroRate = count($dateRate);
        $pesi = array_column($pianoRate->regole_rate['rate'] ?? [], 'peso');
        if ($pesi !== [] && count($pesi) !== $numeroRate) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'pesi_rate' => 'Il numero di scadenze generate deve coincidere con il numero di rate configurate.',
            ]);
        }
        $riparti = [];
        $ripartisciQuota = static function (int $totale, int $rata) use ($pesi, $numeroRate, &$riparti): int {
            if ($pesi === []) {
                return self::fettina($totale, $numeroRate, $rata);
            }

            $riparti[$totale] ??= self::ripartisci($totale, $pesi);

            return $riparti[$totale][$rata - 1];
        };
        $rateCreate = 0;
        $quoteCreate = 0;
        $importoTotaleGenerato = 0;
        $now = now(); 
        
        $saldiDaDistribuire = $saldi;
        $pregressoPerRata = isset($pianoRate->regole_rate['pregresso'])
            ? RipartizionePregresso::rate($pianoRate, $saldi, $totaliPerImmobile, $numeroRate, $ripartisciQuota)
            : null;
        $saldiRataZero = $pregressoPerRata === null
            ? ($pianoRate->metodo_distribuzione === 'rata_zero' ? $saldiDaDistribuire : [])
            : ($pregressoPerRata[0] ?? []);

        // -----------------------------------------------------------------------------
        // HELPER: Divisione perfetta dei centesimi (Evita la perdita di decimali)
        // -----------------------------------------------------------------------------
        $calcolaFettina = fn ($totale, $numRate, $rataAttuale) => self::fettina((int) $totale, (int) $numRate, (int) $rataAttuale);

        // Coda 313: la parte ad personam del totale di ogni soggetto (le righe `ad_personam` del dettaglio: la spesa di una sola
        // unità, che la fattura ha già scritto su «Crediti verso condomini» con l'unità). Va nello snapshot di ogni sua quota, con
        // la stessa fettina del totale, perché l'emissione chiuda l'anticipazione invece di contarla fra le entrate della gestione.
        $adPersonam = [];
        foreach ($dettaglio as $riga) {
            if (($riga['tipo'] ?? null) === RigaRiparto::TIPO_AD_PERSONAM && ($riga['anagrafica_id'] ?? null) !== null && ($riga['immobile_id'] ?? null) !== null) {
                $adPersonam[(int) $riga['anagrafica_id']][(int) $riga['immobile_id']] = ($adPersonam[(int) $riga['anagrafica_id']][(int) $riga['immobile_id']] ?? 0) + (int) $riga['importo'];
            }
        }

        DB::beginTransaction();
        try {
            // -----------------------------------------------------------------------------
            // IL DETTAGLIO DEL RIPARTO (1.11.0-beta.29): prima delle rate, nella stessa transazione
            // -----------------------------------------------------------------------------
            //
            // Le righe di `CalcoloQuoteService::getRigheDettaglio()` spiegano i totali che stiamo
            // per spaccare in rate. Si scrivono qui e non nel motore perché questo è l'unico punto
            // da cui passano tutte le porte della generazione (prima e rigenerazione): il dettaglio
            // precedente si cancella **qui**, come le rate vengono cancellate da chi rigenera.
            //
            // ⚠️ Riconciliazione o niente: per ogni soggetto la somma delle righe deve essere
            // esattamente il totale del motore — cioè, a valle, la somma delle sue quote pure di
            // gestione. Se non torna, l'eccezione fa saltare **anche** le quote: un dettaglio che
            // non spiega le quote non viene scritto, e nemmeno le quote che non sa spiegare.
            // Con `$dettaglio` vuoto (chiamanti vecchi, test diretti) le quote si scrivono come prima;
            // il dettaglio precedente del piano viene comunque cancellato, perché non spiegherebbe
            // più le quote nuove — in stampa quel piano sarà «ricostruito».
            RigaRiparto::where('piano_rate_id', $pianoRate->id)->delete();
            if (!empty($dettaglio)) {
                $this->scriviDettaglio($pianoRate, $totaliPerImmobile, $dettaglio, $now);
            }
            // L'eccedenza del già versato che questo piano dà da restituire (`CalcoloQuoteService::getEccedenzeCopertura`), con le righe del riparto:
            // il piano che si genera dopo sulla stessa voce la conta come già data (`QuotaDellaChiamata::dagliAltriPiani`), e non la ridà per intero.
            DB::table('eccedenze_gia_versato')->where('piano_rate_id', $pianoRate->id)->delete();
            $righeEccedenze = [];
            foreach ($eccedenze as $e) {
                if ((int) ($e['eccedenza'] ?? 0) > 0) {
                    $righeEccedenze[] = ['piano_rate_id' => $pianoRate->id, 'conto_id' => (int) $e['conto_id'], 'immobile_id' => (int) $e['immobile_id'],
                        'anagrafica_id' => empty($e['anagrafica_id']) ? null : (int) $e['anagrafica_id'], 'importo' => (int) $e['eccedenza'],
                        'created_at' => $now, 'updated_at' => $now];
                }
            }
            if ($righeEccedenze !== []) {
                DB::table('eccedenze_gia_versato')->insert($righeEccedenze);
            }

            // -----------------------------------------------------------------------------
            // FASE 0: CREAZIONE "RATA ZERO" (SALDO INIZIALE SEPARATO)
            // -----------------------------------------------------------------------------
            if ($saldiRataZero !== []) {
                
                $scadenzaRataZero = $dateRate[0] ?? $now->format('Y-m-d');

                $rataZero = Rata::create([
                    'piano_rate_id'  => $pianoRate->id,
                    'numero_rata'    => 0, 
                    'data_scadenza'  => $scadenzaRataZero,
                    'data_emissione' => $now,
                    'descrizione'    => "Saldo Pregresso - {$pianoRate->nome}",
                    'importo_totale' => 0, 
                    'stato'          => 'bozza',
                ]);

                $importoTotaleRataZero = 0;
                $quotesToInsertZero = [];

                foreach ($saldiRataZero as $aid => $immobiliSaldi) {
                    foreach ($immobiliSaldi as $iid => $datiSaldo) {
                        $importoSaldo = $datiSaldo['importo'];
                        if ($pregressoPerRata === null && $importoSaldo == 0) continue;

                        // Il saldo netto nullo resta come traccia dei due saldi compensati.
                        $statoQuota = match (true) {
                            $importoSaldo === 0 => 'pagata',
                            $importoSaldo < 0 => 'credito',
                            default => 'da_pagare',
                        };

                        // Costruzione JSON Meta (Fondamentale per i subentri)
                        $snapshot = [
                            'origine' => OrigineQuota::CALCOLO_AUTOMATICO->value,
                            'importi' => [
                                'quota_pura_gestione' => 0, 
                                'saldo_usato'         => $importoSaldo, 
                                'totale_calcolato'    => $importoSaldo
                            ],
                            'parametri' => [
                                'metodo_distribuzione'  => 'rata_zero',
                                'numero_rata'           => 0,
                                // B1 (1.11.0-beta.30): come sono stati risolti i titolari. Chiave
                                // additiva: i lettori dello snapshot leggono sottochiavi specifiche.
                                // B2 (decisione 15): `{risoluzione:'temporale', destinatari_cambiati, nota_cancello}`
                                // dove il periodo ha cambiato qualcosa; periodo, gradino e giorni stanno in
                                // `righe_riparto`, non qui.
                                'titolarita_alla'       => $titolaritaAlla,
                            ],
                            'dettagli_saldo' => $datiSaldo['meta_storico'],
                            'audit' => [
                                'versione_calcolo'  => config('app.version', '1.9.0'), 
                                'generato_il'       => $now->toIso8601String(),
                                'generato_da'       => Auth::check() ? 'user_'.Auth::id() : 'sistema',
                            ]
                        ];

                        $quotesToInsertZero[] = [
                            'rata_id'        => $rataZero->id,
                            'anagrafica_id'  => $aid,
                            'immobile_id'    => $iid > 0 ? $iid : null,
                            'importo'        => $importoSaldo,
                            'importo_pagato' => 0, 
                            'stato'          => $statoQuota,
                            'tipo'           => 'saldo_iniziale',
                            // --- NUOVE COLONNE HARDENING LEGALE ---
                            'origine_tipo'   => 'condominiale', 
                            'stato_legale'   => 'certo',
                            // ---------------------------------------
                            'regole_calcolo' => json_encode($snapshot),
                            'data_scadenza'  => $scadenzaRataZero instanceof Carbon ? $scadenzaRataZero->format('Y-m-d') : $scadenzaRataZero,
                            'created_at'     => $now, 
                            'updated_at'     => $now, 
                        ];

                        $importoTotaleRataZero += $importoSaldo;
                        $quoteCreate++;
                    }
                }

                if (!empty($quotesToInsertZero)) {
                    foreach (array_chunk($quotesToInsertZero, 500) as $chunk) {
                        RataQuote::insert($chunk);
                    }
                }

                $rataZero->update(['importo_totale' => $importoTotaleRataZero]);
                $importoTotaleGenerato += $importoTotaleRataZero;
                $rateCreate++;

                if ($pregressoPerRata === null) {
                    $saldiDaDistribuire = [];
                }
            }

            // -----------------------------------------------------------------------------
            // PREPARAZIONE: UNIAMO TUTTI I SOGGETTI (Per intercettare i saldi "Orfani")
            // -----------------------------------------------------------------------------
            $tuttiISoggetti = [];
            foreach ($totaliPerImmobile as $aid => $immobili) {
                foreach ($immobili as $iid => $tot) { $tuttiISoggetti[$aid][$iid] = true; }
            }
            foreach ($saldiDaDistribuire as $aid => $immobiliSaldi) {
                foreach ($immobiliSaldi as $iid => $data) { $tuttiISoggetti[$aid][$iid] = true; }
            }

            // -----------------------------------------------------------------------------
            // FASE 1: CREAZIONE RATE ORDINARIE (1..N)
            // -----------------------------------------------------------------------------
            $soggettiQuotaZeroDocumentati = [];

            foreach ($dateRate as $index => $dataScadenza) {
                $numeroRata = $index + 1;

                $rata = Rata::create([
                    'piano_rate_id'  => $pianoRate->id,
                    'numero_rata'    => $numeroRata,
                    'data_scadenza'  => $dataScadenza,
                    'data_emissione' => $now,
                    'descrizione'    => "Rata n.{$numeroRata} - {$pianoRate->nome}",
                    'importo_totale' => 0, 
                    'stato'          => 'bozza',
                ]);

                $importoTotaleRata = 0;
                $quotesToInsert = []; 

                foreach ($tuttiISoggetti as $aid => $immobili) {
                    foreach ($immobili as $iid => $dummy) {
                        
                        $totaleOrdinario = $totaliPerImmobile[$aid][$iid] ?? 0;
                        $datiSaldo = $pregressoPerRata === null
                            ? ($saldiDaDistribuire[$aid][$iid] ?? null)
                            : ($pregressoPerRata[$numeroRata][$aid][$iid] ?? null);

                        // 1. Quota Pura (Spalmata precisamente)
                        $quotaOrdinariaRata = $ripartisciQuota((int) $totaleOrdinario, $numeroRata);
                        $quotaPersonale = $ripartisciQuota($adPersonam[$aid][$iid] ?? 0, $numeroRata);

                        // 2. Quota Saldo
                        $quotaSaldoRata = 0;
                        $metaStoricoSaldo = null;

                        $pregressoPresente = $pregressoPerRata !== null && $datiSaldo !== null;
                        if ($pregressoPresente) {
                            $quotaSaldoRata = $datiSaldo['importo'];
                            $metaStoricoSaldo = $datiSaldo['meta_storico'];
                        } elseif ($pregressoPerRata === null && $datiSaldo && $datiSaldo['importo'] != 0) {
                            // Era un `if/elseif` **senza else**: con un valore fuori
                            // vocabolario nessuno dei due rami scattava, la quota restava a
                            // zero su OGNI rata e il pregresso spariva senza eccezione e senza
                            // log — mentre il lucchetto si chiudeva lo stesso e
                            // `gestioni.nota_saldo` registrava un importo «processato» che non
                            // esisteva in nessuna quota.
                            //
                            // Il `match` è esaustivo e lo zero di `rata_zero` è **dichiarato**:
                            // quel pregresso vive nella Rata 0, creata prima di questo ciclo
                            // (vedi `:51`), quindi qui non deve toccare le rate ordinarie. Uno
                            // zero scritto è una decisione; uno zero per caduta è un difetto in
                            // attesa.
                            $quotaSaldoRata = match ($pianoRate->metodo_distribuzione) {
                                'prima_rata' => $numeroRata === 1 ? $datiSaldo['importo'] : 0,
                                'tutte_rate' => $calcolaFettina($datiSaldo['importo'], $numeroRate, $numeroRata),
                                'rata_zero' => 0,
                                default => throw new MetodoDistribuzioneSconosciutoException(
                                    $pianoRate->metodo_distribuzione,
                                    $pianoRate->id
                                ),
                            };

                            $metaStoricoSaldo = $datiSaldo['meta_storico'];
                        }

                        $importoFinale = $quotaOrdinariaRata + $quotaSaldoRata;
                        $senzaImporti = $importoFinale == 0 && $quotaOrdinariaRata == 0 && $quotaSaldoRata == 0;
                        $eZero = $senzaImporti && !$pregressoPresente;

                        // Un soggetto presente nel calcolo ($totaliPerImmobile ha
                        // la sua chiave) ma a quota zero — tipicamente perché il
                        // netting del già-versato ha azzerato l'intera quota — non
                        // deve sparire senza lasciare traccia: senza questa riga,
                        // guardando le rate generate non c'è modo di distinguere
                        // "l'unità non doveva nulla" da "un errore di
                        // configurazione l'ha esclusa per sbaglio". Una sola riga
                        // documentaria per soggetto (sulla prima rata), non una per
                        // rata: sarebbe rumore senza aggiungere informazione.
                        $chiaveSoggetto = $aid.'|'.$iid;
                        $daDocumentare = $eZero
                            && ($pesi === [] || $totaleOrdinario == 0)
                            && $numeroRata === 1
                            && array_key_exists($aid, $totaliPerImmobile)
                            && array_key_exists($iid, $totaliPerImmobile[$aid])
                            && !isset($soggettiQuotaZeroDocumentati[$chiaveSoggetto]);

                        if ($eZero && !$daDocumentare && ($pesi === [] || $quotaPersonale === 0)) {
                            continue; // Ignora se tutto è a zero e già documentato (o non documentabile)
                        }

                        if ($daDocumentare) {
                            $soggettiQuotaZeroDocumentati[$chiaveSoggetto] = true;
                        }

                        $statoQuota = match (true) {
                            $senzaImporti && $pregressoPresente => 'pagata',
                            $importoFinale <= 0 => 'credito',
                            default => 'da_pagare',
                        };
                        $tipoRiga = $daDocumentare
                            ? 'coperta_da_versamento'
                            : (($quotaOrdinariaRata == 0 && ($quotaSaldoRata != 0 || $pregressoPresente)) ? 'saldo_iniziale' : 'ordinaria');

                        // 3. Costruzione JSON Meta Tracciabile
                        $snapshot = [
                            'origine' => OrigineQuota::CALCOLO_AUTOMATICO->value,
                            'importi' => [
                                'quota_pura_gestione' => $quotaOrdinariaRata,
                                'saldo_usato'         => $quotaSaldoRata, 
                                'totale_calcolato'    => $importoFinale
                            ],
                            'parametri' => [
                                'metodo_distribuzione'  => $pianoRate->metodo_distribuzione,
                                'numero_rata'           => $numeroRata,
                                'totale_rate_piano'     => $numeroRate,
                                'titolarita_alla'       => $titolaritaAlla,
                            ],
                            'audit' => [
                                'versione_calcolo'  => config('app.version', '1.9.0'), 
                                'generato_il'       => $now->toIso8601String(),
                                'generato_da'       => Auth::check() ? 'user_'.Auth::id() : 'sistema',
                            ]
                        ];

                        if ($pregressoPresente || ($metaStoricoSaldo && $quotaSaldoRata != 0)) {
                            $snapshot['dettagli_saldo'] = $metaStoricoSaldo;
                            if ($pregressoPerRata === null && $pianoRate->metodo_distribuzione === 'tutte_rate') {
                                $snapshot['note_saldo'] = "Quota saldo spalmata ({$numeroRata}/{$numeroRate})";
                            }
                        }

                        // Coda 313: la fettina della parte ad personam, solo per i soggetti che ne hanno una (le altre quote restano
                        // identiche). È il fatto della generazione, con il suo segno; quanta parte chiude l'anticipazione lo dice
                        // `RataQuote::partiAdPersonam`, che non la porta mai sotto zero.
                        if ($pesi !== [] || ($adPersonam[$aid][$iid] ?? 0) !== 0) {
                            $snapshot['importi']['addebito_diretto'] = $quotaPersonale;
                        }
                        if ($pesi !== []) {
                            $snapshot['parametri']['peso_rata'] = $pesi[$numeroRata - 1];
                        }

                        // --- INIZIO NUOVA LOGICA EURISTICA ---
                        $origineTipo = 'condominiale';
                        $statoLegale = 'certo';

                        // Se il piano nasce da fatture (straordinario) e la riga ha un immobile associato,
                        // significa che è un addebito ad personam (es. Art. 63 per danni privati).
                        if ($pianoRate->tipo === 'straordinario') {
                            $origineTipo = ($iid > 0) ? 'ad_personam' : 'condominiale';
                            $statoLegale = ($iid > 0) ? 'contestabile' : 'certo';
                        }
                        // --- FINE NUOVA LOGICA EURISTICA ---

                        $quotesToInsert[] = [
                            'rata_id'        => $rata->id,
                            'anagrafica_id'  => $aid,
                            'immobile_id'    => $iid > 0 ? $iid : null,
                            'importo'        => $importoFinale,
                            'importo_pagato' => 0, 
                            'stato'          => $statoQuota,
                            'tipo'           => $tipoRiga,
                            // --- NUOVE COLONNE HARDENING LEGALE ---
                            'origine_tipo'   => $origineTipo,
                            'stato_legale'   => $statoLegale,
                            // ---------------------------------------
                            'regole_calcolo' => json_encode($snapshot),
                            'data_scadenza'  => $dataScadenza instanceof Carbon ? $dataScadenza->format('Y-m-d') : $dataScadenza,
                            'created_at'     => $now, 
                            'updated_at'     => $now, 
                        ];

                        $importoTotaleRata += $importoFinale;
                        $quoteCreate++;
                    }
                }

                if (!empty($quotesToInsert)) {
                    foreach (array_chunk($quotesToInsert, 500) as $chunk) {
                        RataQuote::insert($chunk); 
                    }
                }

                $rata->update(['importo_totale' => $importoTotaleRata]);
                $importoTotaleGenerato += $importoTotaleRata;
                $rateCreate++;
            }

            DB::commit();

            Log::info("Generazione Rate Completata con nuova logica v1.9", [
                'rate_create' => $rateCreate,
                'quote_create' => $quoteCreate,
                'importo_totale' => $importoTotaleGenerato
            ]);

            return [
                'rate_create' => $rateCreate,
                'quote_create' => $quoteCreate,
                'importo_totale_rate' => $importoTotaleGenerato,
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Errore GenerateRateQuotesAction: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            throw $e;
        }
    }

    /**
     * Scrive le righe del dettaglio, dopo averle riconciliate con i totali del motore.
     *
     * @param array<int,array<int,int>> $totaliPerImmobile  [anagrafica_id][immobile_id] => centesimi
     * @param list<array<string,mixed>> $dettaglio          le righe di `getRigheDettaglio()`
     */
    private function scriviDettaglio(PianoRate $pianoRate, array $totaliPerImmobile, array $dettaglio, Carbon $now): void
    {
        $sommeRighe = [];
        foreach ($dettaglio as $riga) {
            if (($riga['anagrafica_id'] ?? null) === null) continue; // quota_zero: nessun soggetto
            $chiave = $riga['anagrafica_id'].'|'.$riga['immobile_id'];
            $sommeRighe[$chiave] = ($sommeRighe[$chiave] ?? 0) + (int) $riga['importo'];
        }

        $attesi = [];
        foreach ($totaliPerImmobile as $aid => $perImmobile) {
            foreach ($perImmobile as $iid => $importo) {
                $attesi["$aid|$iid"] = (int) $importo;
            }
        }

        foreach ($attesi as $chiave => $totale) {
            if (($sommeRighe[$chiave] ?? 0) !== $totale) {
                throw new \RuntimeException(sprintf(
                    'Dettaglio del riparto non riconciliato per il soggetto %s del piano %d: righe %d, totale del motore %d.',
                    $chiave, $pianoRate->id, $sommeRighe[$chiave] ?? 0, $totale
                ));
            }
        }
        foreach ($sommeRighe as $chiave => $somma) {
            if (!array_key_exists($chiave, $attesi)) {
                throw new \RuntimeException("Dettaglio del riparto con un soggetto ({$chiave}) che il motore non ha nei totali del piano {$pianoRate->id}.");
            }
        }

        $versione = (string) config('app.version', '1.9.0');
        $daInserire = [];
        foreach ($dettaglio as $riga) {
            $daInserire[] = [
                'piano_rate_id'     => $pianoRate->id,
                'tipo'              => $riga['tipo'],
                'anagrafica_id'     => $riga['anagrafica_id'] ?? null,
                'immobile_id'       => $riga['immobile_id'] ?? null,
                // Decisione 55 (1.11.0-beta.43): la riga di titolarità da cui viene la riga di riparto.
                'anagrafica_immobile_id' => $riga['anagrafica_immobile_id'] ?? null,
                'conto_id'          => $riga['conto_id'] ?? null,
                'conto_nome'        => $riga['conto_nome'] ?? null,
                'conto_radice_id'   => $riga['conto_radice_id'] ?? null,
                'conto_radice_nome' => $riga['conto_radice_nome'] ?? null,
                'tabella_id'        => $riga['tabella_id'] ?? null,
                'tabella_nome'      => $riga['tabella_nome'] ?? null,
                'tabella_quota'     => $riga['tabella_quota'] ?? null,
                'coefficiente'      => $riga['coefficiente'] ?? null,
                'valore_millesimo'  => $riga['valore_millesimo'] ?? null,
                'somma_valori'      => $riga['somma_valori'] ?? null,
                'ruolo_richiesto'   => $riga['ruolo_richiesto'] ?? null,
                'ruolo_risolto'     => $riga['ruolo_risolto'] ?? null,
                'quota_possesso'    => $riga['quota_possesso'] ?? null,
                'riga_fattura_id'   => $riga['riga_fattura_id'] ?? null,
                'riga_descrizione'  => $riga['riga_descrizione'] ?? null,
                'importo'           => (int) $riga['importo'],
                // B2 (decisione 15): il congelato temporale per riga; nulli sulle righe atemporali.
                // `insert()` salta i cast: le date arrivano già come `Y-m-d` dal motore.
                'competenza_dal'    => $riga['competenza_dal'] ?? null,
                'competenza_al'     => $riga['competenza_al'] ?? null,
                'gradino_competenza' => $riga['gradino_competenza'] ?? null,
                'giorni_titolarita' => $riga['giorni_titolarita'] ?? null,
                // Migrazione 11 (S8-bis): il tratto che quei giorni coprono, non solo il conteggio.
                'titolarita_dal'    => $riga['titolarita_dal'] ?? null,
                'titolarita_al'     => $riga['titolarita_al'] ?? null,
                'versione_calcolo'  => $versione,
                'created_at'        => $now,
                'updated_at'        => $now,
            ];
        }
        foreach (array_chunk($daInserire, 500) as $chunk) {
            RigaRiparto::insert($chunk);
        }
    }
}