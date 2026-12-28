<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Gestionale\Conto;
use App\Models\Gestione;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BudgetCoverageService
{
    /**
     * @param  int|list<int>|null  $esercizioId  Coda 438: con l'esercizio, il pianificato conta i soli piani di quell'esercizio
     *                                 (`CompetenzaDelPiano::esercizioDelPiano`): sulla gestione usata in più esercizi una voce del piano dell'anno prima resta da
     *                                 finanziare nell'anno dopo. Con una lista, i piani di quegli esercizi (la stagione, `CoperturaPerEsercizio`). Senza, tutti i
     *                                 piani della gestione, com'era.
     * @param  int|null  $esercizioDegliImporti  decisione 1122: l'esercizio di cui si leggono gli importi delle voci (la fotografia se c'è, altrimenti
     *                                 `conti.importo`); senza, quello di `$esercizioId`.
     */
    public function analyze(Gestione $gestione, array $fatturatoMap = [], array $coperturaVirtualeMap = [], int|array|null $esercizioId = null, ?int $esercizioDegliImporti = null): array
    {
        $gestione->load(['pianoConto.conti.sottoconti', 'pianiRate.capitoli', 'pianiRate.fattureStraordinarie']);
        if ($gestione->pianoConto) {
            ImportoDellaVoce::sovrapponi($gestione->pianoConto->conti, $esercizioDegliImporti ?? (is_int($esercizioId) ? $esercizioId : null));
        }
        
        if (!$gestione->pianoConto) {
            return [
                'status' => 'empty', 
                'items'  => [],
                'totali' => ['budget' => 0, 'pianificato' => 0]
            ];
        }

        $contiRadice = $gestione->pianoConto->conti->whereNull('parent_id');
        
        $pianiRateAttivi = $gestione->pianiRate->filter(function ($piano) {
            $stato = is_object($piano->stato) ? $piano->stato->value : $piano->stato;
            return in_array($stato, ['bozza', 'approvato']);
        });
        if ($esercizioId !== null) {
            $pianiRateAttivi = $pianiRateAttivi->filter(fn ($piano) => \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::conta($piano, (array) $esercizioId));
        }
        
        $coperturaRealeMap = $this->calcolaCoperturaReale($contiRadice, $pianiRateAttivi);

        $report = [];
        
        foreach ($this->appiattisciConti($contiRadice) as $conto) {
            $isLeaf = $conto->sottoconti->isEmpty();
            
            $budgetTeorico   = self::importoDellaVoce($conto, (int) $conto->importo);
            $spesoReale      = $fatturatoMap[$conto->id] ?? 0;
            $fabbisognoReale = max($budgetTeorico, $spesoReale);

            $pianificato = (int) ($coperturaRealeMap[$conto->id] ?? 0);
            
            // Rilievo A3 dello scettico della tappa 2 (1.13.0-beta.3): la copertura virtuale conta solo la parte oltre il preventivo. La mappa porta le righe
            // intere delle fatture in sforo, ma di una spesa di € 2.570,00 su una voce da € 2.400,00 solo € 170,00 aspettano il conguaglio, il fondo o la rata
            // integrativa: gli altri € 2.400,00 sono il preventivo, e il piano nuovo li chiede. Senza il tetto sullo sforo il piano del secondo semestre
            // chiedeva € 720,00 invece di € 1.200,00 (€ 480,00 di spesa preventivata senza nessuno che la chiedesse). Una voce a preventivo zero (la voce
            // nata da «Fuori preventivo») ha lo sforo uguale allo speso: invariata.
            $virtuale = min(
                (int) ($coperturaVirtualeMap[$conto->id] ?? 0),
                max(0, $spesoReale - $budgetTeorico),
                max(0, $fabbisognoReale - $pianificato)
            );
            
            $delta = ($pianificato + $virtuale) - $fabbisognoReale;

            $status   = 'ok';
            $severity = 'success';
            $message  = 'Copertura perfetta.';

            if ($delta < -100) {
                $status   = 'deficit';
                $severity = 'danger';
                $percent  = $fabbisognoReale > 0 ? round(($pianificato / $fabbisognoReale) * 100) : 0;
                $message  = "Deficit: coperto al {$percent}%.";
            } elseif ($delta > 100) {
                $status   = 'surplus';
                $severity = 'warning';
                $extra    = number_format($delta / 100, 2, ',', '.');
                $message  = "Surplus di € {$extra}.";
            }

            $report[] = [
                'id'                 => $conto->id,
                'parent_id'          => $conto->parent_id,
                'nome'               => $conto->nome,
                'padre'              => $conto->parent?->nome,
                'is_leaf'            => $isLeaf,
                'tipo'               => $conto->tipo,
                'segno'              => Conto::segnoDelTipo((string) $conto->tipo),
                // Una voce di spesa scritta con il meno: la copertura la conta in positivo, come il motore, ma un piano nuovo non la finanzia.
                'spesa_negativa'     => Conto::eSpesaNegativa((string) $conto->tipo, (int) $conto->importo),
                // Coda 693 (f): la voce generata dal programma (la voce nata da «Fuori preventivo» e il suo capitolo), con il segno della voce e non con il nome.
                'is_tecnico'         => (bool) $conto->is_tecnico,
                'budget'             => $fabbisognoReale,
                'budget_teorico'     => $budgetTeorico,
                'pianificato'        => $pianificato,
                'copertura_virtuale' => $virtuale, 
                'delta'              => $delta,
                'status'             => $status,
                'severity'           => $severity,
                'message'            => $message,
                'gestione'           => $gestione->nome,
                'piani_coinvolti'    => $this->trovaPianiCoinvolti($conto->id, $pianiRateAttivi),
            ];
        }

        $totBudget      = 0;
        $totPianificato = 0;
        
        // I totali contano le entrate col segno meno, come le distribuisce il motore: il fabbisogno e il pianificato
        // sono il netto da ripartire. Per voce la copertura resta sul valore assoluto.
        foreach ($report as $r) {
            if ($r['is_leaf']) {
                $totBudget      += $r['segno'] * $r['budget'];
                $totPianificato += $r['segno'] * $r['pianificato'];
            }
        }

        return [
            'status' => 'analyzed',
            'items'  => $report,
            'totali' => ['budget' => $totBudget, 'pianificato' => $totPianificato],
        ];
    }

    /**
     * L'importo di una voce come lo legge il motore: il valore assoluto, dal lato del suo tipo (`Conto::partiDelTipo`). Il motore toglie il segno a
     * ogni voce, quindi una voce scritta con il meno (dato delle versioni dalla 1.7.0 alla 1.11.0-beta.51) conta come una positiva: un'entrata
     * accredita, una spesa addebita, e la copertura non le deve vedere in deficit né scoperte per il loro segno.
     * Una spesa negativa non si finanzia con un piano nuovo (`getCapitoliFinanziabili` la salta): un piano che la tiene la addebita già, e
     * la creazione che la prende dalla voce la ferma il fermo del piano (`SpeseNegativeNelPiano`).
     * Il tipo manca sugli oggetti semplici dei test unitari: senza tipo la voce è di spesa.
     *
     * @param  object  $conto  una voce del piano dei conti (o un oggetto con `tipo`)
     */
    public static function importoDellaVoce(object $conto, int $importo): int
    {
        $parti = Conto::partiDelTipo((string) ($conto->tipo ?? 'spesa'), $importo);

        return $parti['spese'] + $parti['entrate'];
    }

    private function calcolaCoperturaReale($contiRadice, $pianiRate): array
    {
        $map            = [];
        $tuttiContiFlat = $this->appiattisciConti($contiRadice);
        $contiById      = $tuttiContiFlat->keyBy('id');

        // Le rate di un piano straordinario chiedono le sue fatture (passo 3), mai le voci: quelle che «Sincronizza» ci metteva fino alla 1.13.0-beta.6
        // risultavano coperte, e con le rate emesse non si potevano più mettere a rate («Giardino», € 300,00 che nessuno chiedeva).
        $conLeVoci = collect($pianiRate)->reject(fn ($p) => ($p->tipo ?? null) === 'straordinario');

        // STEP 1: PUSH-DOWN DAI PADRI CON LIMITE BUDGET
        foreach ($conLeVoci as $piano) {
            foreach ($piano->capitoli as $capitolo) {
                $contoModel = $contiById[$capitolo->id] ?? null;

                if ($contoModel && $contoModel->sottoconti->isNotEmpty()) {

                    // FIX: solo sottoconti che esistevano alla creazione del piano.
                    // Guard difensiva: se created_at è assente o NULL (es. stdClass
                    // nei test unitari) includiamo tutti i sottoconti correnti.
                    $pianoCreatedAt = $piano->created_at ?? null;
                    $sottocontiValidi = ($pianoCreatedAt instanceof \Carbon\Carbon)
                        ? $contoModel->sottoconti->filter(
                            fn($s) => $s->created_at?->lte($pianoCreatedAt) ?? true
                          )
                        : $contoModel->sottoconti;

                    if ($sottocontiValidi->isEmpty()) {
                        // FALLBACK identico a CalcoloQuoteService (commit 3dc7981):
                        // se il filtro snapshot svuota la lista ma la pivot ha un
                        // importo congelato > 0, usiamo tutti i figli correnti.
                        // Il valore pivot è già uno snapshot — non si gonfia.
                        // Caso reale: piano creato alle 13:28, sottoconti aggiunti
                        // alle 13:37-43, migration popola la pivot giorni dopo.
                        $pivotImporto = (int) ($capitolo->pivot->importo ?? 0);
                        if ($pivotImporto > 0) {
                            $sottocontiValidi = $contoModel->sottoconti;
                        } else {
                            continue;
                        }
                    }

                    $residuoPiano = is_null($capitolo->pivot->importo)
                        ? (function () use ($capitolo, $contoModel): int {
                            // L'importo della voce del piano dei conti, che ha quello dell'esercizio (decisione 1122): è la stessa riga del capitolo.
                            $padreBudget = self::importoDellaVoce($contoModel, (int) $contoModel->importo);
                            // Mastro padre (importo=0): NULL significa "copri tutto il fabbisogno dei figli"
                            if ($padreBudget === 0) {
                                $padreBudget = (int) $contoModel->sottoconti->sum(fn ($figlio) => self::importoDellaVoce($figlio, (int) $figlio->importo));
                            }
                            return $padreBudget;
                          })()
                        : self::importoDellaVoce($contoModel, (int) $capitolo->pivot->importo);

                    $map[$contoModel->id] = ($map[$contoModel->id] ?? 0) + $residuoPiano;

                    $figliDaSoddisfare = [];
                    foreach ($sottocontiValidi as $figlio) {
                        $budgetTeorico  = self::importoDellaVoce($figlio, (int) $figlio->importo);
                        $copertoAttuale = $map[$figlio->id] ?? 0;
                        $deficit        = $budgetTeorico - $copertoAttuale;
                        if ($deficit > 0) {
                            $figliDaSoddisfare[] = ['id' => $figlio->id, 'deficit' => $deficit];
                        }
                    }

                    if (!empty($figliDaSoddisfare) && $residuoPiano > 0) {
                        $figliFonte = $figliDaSoddisfare;

                        while ($residuoPiano > 0 && !empty($figliFonte)) {
                            $n         = count($figliFonte);
                            $quotaBase = (int) floor($residuoPiano / $n);

                            if ($quotaBase === 0) {
                                foreach ($figliFonte as $f) {
                                    if ($residuoPiano <= 0) break;
                                    $map[$f['id']] = ($map[$f['id']] ?? 0) + 1;
                                    $residuoPiano -= 1;
                                }
                                break;
                            }

                            $nuoviFigli = [];
                            foreach ($figliFonte as $f) {
                                $daAssegnare   = min($f['deficit'], $quotaBase);
                                $map[$f['id']] = ($map[$f['id']] ?? 0) + $daAssegnare;
                                $residuoPiano -= $daAssegnare;
                                $f['deficit'] -= $daAssegnare;
                                if ($f['deficit'] > 0) {
                                    $nuoviFigli[] = $f;
                                }
                            }
                            $figliFonte = $nuoviFigli;
                        }
                    }
                }
            }
        }

        // STEP 2: ASSEGNAZIONE DIRETTA SULLE FOGLIE
        foreach ($conLeVoci as $piano) {
            foreach ($piano->capitoli as $capitolo) {
                $contoModel = $contiById[$capitolo->id] ?? null;

                if ($contoModel && $contoModel->sottoconti->isEmpty()) {
                    $impegnato = self::importoDellaVoce(
                        $contoModel,
                        !is_null($capitolo->pivot->importo) ? (int) $capitolo->pivot->importo : (int) $contoModel->importo
                    );

                    $map[$contoModel->id] = ($map[$contoModel->id] ?? 0) + $impegnato;
                }
            }
        }

        // STEP 3: COPERTURA DA FATTURE STRAORDINARIE
        // FIX: Le righe con conto_id = NULL (spese private ad personam) vengono escluse
        // sia dal totale della fattura che dalla distribuzione della copertura.
        $straordinari = $pianiRate->filter(fn($p) => $p->tipo === 'straordinario');

        if ($straordinari->isNotEmpty()) {
            $fattureIds = $straordinari->flatMap->fattureStraordinarie->pluck('id')->unique()->toArray();

            if (!empty($fattureIds)) {
                $righe = DB::table('righe_fattura')
                    ->whereIn('fattura_passiva_id', $fattureIds)
                    ->get()
                    ->groupBy('fattura_passiva_id');

                foreach ($straordinari as $piano) {
                    // Coda 165: un piano con una fattura rettificata da note collegate e con le quote già generate si legge
                    // da ciò che ha registrato — le note arrivate dopo non l'hanno cambiato (W1 del terzo giro). Tutto il
                    // piano, anche le fatture senza note: le righe di riparto non portano la fattura (X2 del quarto giro).
                    $conNote = NettoNoteCollegate::perFatture($piano->fattureStraordinarie->pluck('id')->all()) !== [];
                    if ($conNote) {
                        if (($registrato = NettoNoteCollegate::ripartoRegistratoPerConto((int) $piano->id)) !== null) {
                            foreach ($registrato as $contoId => $quota) {
                                if (isset($contiById[$contoId])) {
                                    $map[$contoId] = ($map[$contoId] ?? 0) + $quota;
                                }
                            }
                            continue;
                        }
                        // Le quote ci sono ma le righe no (piano generato prima della beta.29): si legge senza note, come
                        // la stampa ricostruita (R6) — le rate restano quelle di prima (X1 del quarto giro).
                        $conNote = ! $piano->rate()->whereHas('rateQuote')->exists();
                    }

                    foreach ($piano->fattureStraordinarie as $fattura) {
                        $importoFinanziato = (int) ($fattura->pivot->importo_collegato ?? 0);
                        if ($importoFinanziato <= 0) continue;

                        // Coda 165 (1.11.0-beta.36): con note di credito collegate, quanto il piano ripartisce su ogni voce
                        // lo dice la stessa regola del motore — la scala sul lordo qui sotto ignorava la nota, e la voce
                        // coperta per intero risultava in deficit (V6 della verifica delle correzioni della Fase 1-bis).
                        if ($conNote && ($riparto = NettoNoteCollegate::ripartoPerConto((int) $fattura->id, $importoFinanziato)) !== null) {
                            foreach ($riparto as $contoId => $quota) {
                                if (isset($contiById[$contoId])) {
                                    $map[$contoId] = ($map[$contoId] ?? 0) + $quota;
                                }
                            }
                            continue;
                        }

                        $righeFattura = $righe->get($fattura->id, collect());
                        if ($righeFattura->isEmpty()) continue;

                        $righeComuniFattura = $righeFattura->filter(fn($r) => !is_null($r->conto_id));
                        $totaleComune       = $righeComuniFattura->sum(fn($r) => $r->importo_imponibile + $r->importo_iva);

                        // FIX: scala importo_collegato alla sola quota comune
                        // $righeFattura include anche le private → è il totale lordo reale
                        $totaleLordo = $righeFattura->sum(fn($r) => $r->importo_imponibile + $r->importo_iva);
                        $importoFinanziatoScalato = $totaleLordo > 0
                            ? (int) round(($totaleComune / $totaleLordo) * $importoFinanziato)
                            : $importoFinanziato;

                        foreach ($righeFattura as $riga) {
                            if (is_null($riga->conto_id)) continue;

                            $importoRiga = $riga->importo_imponibile + $riga->importo_iva;
                            if ($totaleComune > 0) {
                                $quota = (int) round(($importoRiga / $totaleComune) * $importoFinanziatoScalato);
                                if (isset($contiById[$riga->conto_id])) {
                                    $map[$riga->conto_id] = ($map[$riga->conto_id] ?? 0) + $quota;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $map;
    }

    private function appiattisciConti($conti)
    {
        $flat = collect();
        foreach ($conti as $c) {
            $flat->push($c);
            if ($c->sottoconti->isNotEmpty()) {
                $flat = $flat->merge($this->appiattisciConti($c->sottoconti));
            }
        }
        return $flat;
    }

    private function trovaPianiCoinvolti($contoId, $piani)
    {
        $names = [];
        foreach ($piani as $p) {
            $coinvolto = $p->capitoli->contains(function ($c) use ($contoId) {
                return $c->id == $contoId || ($c->sottoconti && $c->sottoconti->contains('id', $contoId));
            });
            if ($coinvolto) {
                $names[] = $p->nome;
            }
        }
        return $names;
    }

    /**
     * Estrae i capitoli che necessitano di finanziamento tramite Piano Rate Ordinario/Integrativo.
     * Esclude i capitoli scudati da Fondi o Conguaglio.
     *
     * @param  array<int,true>  $vociDaSpostaSpesa  conto_id => true per le voci che hanno ceduto
     *         budget con "Sposta spesa" — beta.73. Il chiamante lo costruisce con una query reale
     *         (`BudgetMovement`), questo metodo resta senza accesso al database, com'è sempre
     *         stato: stesso motivo per cui `analyze()` prende `$fatturatoMap` già calcolato invece
     *         di interrogare `righe_fattura` da sé.
     */
    public function getCapitoliFinanziabili(array $analysisReport, array $vociDaSpostaSpesa = []): array
    {
        $capitoliFinanziabili = [];

        foreach ($analysisReport['items'] as $item) {
            if (!($item['is_leaf'] ?? false)) {
                continue;
            }

            // Una voce di spesa scritta con il meno non si finanzia: un piano che la tiene la addebita già, e un piano nuovo la addebiterebbe in
            // positivo. Fuori da qui la creazione ricade sull'importo della voce, negativo, e il fermo del piano la ferma con il suo testo.
            if ($item['spesa_negativa'] ?? false) {
                continue;
            }

            $daFinanziare = 0;

            if (isset($item['delta']) && $item['delta'] < 0) {
                $daFinanziare = abs($item['delta']);
            }

            if ($daFinanziare > 0) {
                $capitoliFinanziabili[] = [
                    'id'                => $item['id'],
                    'nome'              => $item['nome'],
                    'padre'             => $item['padre'],
                    'importo_suggerito' => $daFinanziare,
                    // ⚠️ Non è un'affermazione di causa esatta: dice solo che questa voce ha
                    // ceduto budget con Sposta Spesa *in qualche momento*, non che il deficit
                    // misurato ora coincide centesimo per centesimo con quella cessione. Un
                    // indizio per l'amministratore, non un calcolo di riconciliazione.
                    'da_sposta_spesa'   => $vociDaSpostaSpesa[$item['id']] ?? false,
                    'dettagli_calcolo'  => [
                        'fabbisogno_reale'   => $item['budget'],
                        'gia_pianificato'    => $item['pianificato'],
                        'copertura_virtuale' => $item['copertura_virtuale']
                    ]
                ];
            }
        }

        usort($capitoliFinanziabili, function ($a, $b) {
            $padreCmp = strcmp($a['padre'] ?? '', $b['padre'] ?? '');
            if ($padreCmp === 0) {
                return strcmp($a['nome'], $b['nome']);
            }
            return $padreCmp;
        });

        return $capitoliFinanziabili;
    }
}