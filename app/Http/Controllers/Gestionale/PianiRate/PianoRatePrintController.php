<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiRate;

use App\Enums\StatoPianoRate;
use App\Helpers\DateHelper;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Http\Controllers\Gestionale\PianiConti\PianoContiPrintController;
use App\Models\Gestionale\PianoRate;
use App\Services\PDF\PdfService;
use App\Services\PianoRateQuoteService;
use App\Services\RipartoCapitoliService;
use App\Services\RipartoTabelleService;
use Illuminate\Http\Request;
use App\Services\PDF\GruppoCarta;
use App\Services\Gestionale\QuantoRestaDaPagare;

class PianoRatePrintController extends Controller
{
    /**
     * Stampa lo Scadenziario / Prospetto Rate.
     *
     * Supporta tre modalità di aggregazione tramite query param ?modalita=:
     *   - "anagrafica" (default): 1 riga per condòmino, somma tutti i suoi immobili
     *   - "immobile":             1 riga per unità immobiliare
     *   - "entrambi":             prima tabella per anagrafica, poi tabella per immobile (pagina nuova)
     *
     * E due scelte degli importi con ?importi= (Coda 1126, decisione 1598): senza, o con un valore che non conosce, «Tutto il piano», le rate come sono
     * nel piano, la stampa di sempre; con "resta", «Solo quanto resta»: ogni rata al netto di quanto è già pagato e dell'acconto non ancora scalato, al
     * giorno della stampa ({@see QuantoRestaDaPagare}).
     *
     * Orientamento: Landscape.
     */
    public function scadenziario(
        Request $request,
        Condominio $condominio,
        Esercizio $esercizio,
        PianoRate $pianoRate,
        PdfService $pdfService,
        PianoRateQuoteService $quoteService
    ) {
        $modalita = $request->input('modalita', 'anagrafica');
        if (!in_array($modalita, ['anagrafica', 'immobile', 'entrambi'])) {
            $modalita = 'anagrafica';
        }
        $soloQuantoResta = $request->input('importi') === 'resta';

        $pianoRate->load([
            'rate'           => fn($q) => $q->orderBy('numero_rata'),
            'rate.rateQuote' => fn($q) => $q->with(['anagrafica', 'immobile', 'rata']),
        ]);

        // --- Costruisce le colonne rata (comuni a tutti i tipi) ---
        $colonneRate = [];
        foreach ($pianoRate->rate as $rata) {
            $colonneRate[$rata->numero_rata] = [
                'nome'    => $rata->numero_rata . 'ª Rata',
                'scadenza'=> $rata->data_scadenza?->format('d/m/Y') ?? '',
            ];
        }
        ksort($colonneRate);

        // --- Matrice per ANAGRAFICA ---
        $matriceAnagrafica = null;
        if (in_array($modalita, ['anagrafica', 'entrambi'])) {
            $matriceAnagrafica = $this->buildMatriceAnagrafica($pianoRate, $colonneRate);
        }

        // --- Matrice per IMMOBILE ---
        $matriceImmobile = null;
        if (in_array($modalita, ['immobile', 'entrambi'])) {
            $matriceImmobile = $this->buildMatriceImmobile($pianoRate, $colonneRate);
        }

        $data = [
            'condominio'        => $condominio,
            'esercizio'         => $esercizio,
            'pianoRate'         => $pianoRate,
            'colonneRate'       => $colonneRate,
            'modalita'          => $modalita,
            'matriceAnagrafica' => $matriceAnagrafica,
            'matriceImmobile'   => $matriceImmobile,
            // «Solo quanto resta»: le righe con quanto resta, la data e la frase in testa; null per «Tutto il piano», che resta com'era.
            'quantoResta'       => $soloQuantoResta ? $this->quantoResta($pianoRate, $modalita, $colonneRate) : null,
        ];

        $mpdf = $pdfService->generate('pdf.gestionale.prospetto_rate', $data + ['gruppo_carta' => GruppoCarta::RENDICONTO_E_ASSEMBLEA], [
            'orientation' => 'L',
            'margin_top'  => 32,
        ]);

        // ⚠️ `Output(..., 'I')` scrive sull'output buffer e torna vuota: il browser riceveva il PDF
        // (e il nome fisso `prospetto_rate.pdf`) dall'echo di mPDF, ma il corpo della risposta Laravel
        // era vuoto e nessun test poteva ispezionarlo. STRING_RETURN restituisce i byte veri; il nome
        // parlante viene da PdfService::nomeFile. Stessa trappola e stessa cura del Libro Giornale (beta.23).
        $nomeFile = PdfService::nomeFile('scadenziario-rate', $condominio->nome, $esercizio->data_inizio->format('Y'), null);

        return response($mpdf->Output($nomeFile, \Mpdf\Output\Destination::STRING_RETURN))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$nomeFile.'"');
    }

    // -------------------------------------------------------------------------
    // RIPARTO PER TABELLA × SOGGETTO
    // -------------------------------------------------------------------------

    /**
     * Stampa il Riparto Bilancio Preventivo per Tabella × Soggetto.
     *
     * Per ogni unità immobiliare e ogni soggetto (Proprietario / Inquilino /
     * Usufruttuario / Comodatario) mostra la quota millesimale e l'importo
     * ripartito su ciascuna tabella millesimale configurata nel piano dei conti.
     *
     * Orientamento: orizzontale, formato A4 sempre (dalla 1.11.0-beta.27: prima A3 oltre cinque tabelle).
     */
    public function ripartoTabelle(
        Request $request,
        Condominio $condominio,
        Esercizio $esercizio,
        PianoRate $pianoRate,
        PdfService $pdfService,
        RipartoTabelleService $ripartoService
    ) {
        $matrice = $ripartoService->buildMatrice($pianoRate);

        $nTabelle = count($matrice['tabelle']);

        // ⚠️ **Sempre A4, orizzontale.** Fino alla 1.11.0-beta.26 oltre cinque tabelle il foglio
        // diventava A3: nessuna stampante di casa o di studio lo ha, e un amministratore ci ha
        // mostrato il risultato — l'A3 ristampato dal browser su un A4 verticale, illeggibile e su
        // due pagine, contro l'A4 orizzontale a una pagina del programma che usava prima. Deciso da
        // Vincenzo il 13/09/2026: si stampa sempre in A4 e si sceglie solo l'orientamento; con molte
        // tabelle il modello spezza in blocchi di pagina (`array_chunk`), non allarga il foglio.
        $formato = 'A4-L';

        $data = [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'pianoRate'  => $pianoRate,
            'matrice'    => $matrice,
            'nTabelle'   => $nTabelle,
            // La firma dell'amministratore in una riga sola, sotto le note, e un piè di pagina che
            // sta nel margine: vedi `pdf.base`.
            'firma_compatta' => true,
            'piede_compatto' => true,
        ];

        $mpdf = $pdfService->generate('pdf.gestionale.riparto_tabelle', $data + ['gruppo_carta' => GruppoCarta::RENDICONTO_E_ASSEMBLEA], [
            'format'      => $formato,
            'orientation' => 'L',
            // 31: l'intestazione di pagina parte a 10 mm (margin_header); il suo testo finisce a 27,4 mm
            // ma il filetto sotto (`.header` in pdf/styles: padding-bottom 10px + bordo 2px) arriva a
            // 30,95 mm. A 30 le maiuscole del titolo gli stavano a 0,2 mm e le parentesi di «(Blocco 2
            // di 2)» lo toccavano; a 28 lo barrava. Su un A4 orizzontale ogni millimetro è una riga in
            // più per pagina. Se il nome del condominio va a capo (oltre ~88 caratteri a 16pt)
            // l'intestazione cresce di 7,9 mm: il margine si allunga sulla testata (`PdfService`) e il
            // titolo scende sotto il filetto.
            'margin_top'  => 31,
            'margin_left' => 8,
            'margin_right'=> 8,
            // Il piè di pagina standard misura 10,6 mm (mPDF rende la tabella a 9pt, non ai 7 del div)
            // e con margin_footer 5 non sta nei 7 mm di 12 − 5: il filetto tagliava firma e ultima
            // riga. La variante `piede_compatto` di pdf.base sta in 6,5 mm; 15 di margine erano aria,
            // e con 48 righe quei millimetri decidono se legenda e firma stanno nella seconda pagina.
            'margin_bottom' => 12,
        ]);

        $nomeFile = PdfService::nomeFile('riparto-tabelle', $condominio->nome, $esercizio->data_inizio->format('Y'), null);

        return response($mpdf->Output($nomeFile, \Mpdf\Output\Destination::STRING_RETURN))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$nomeFile.'"');
    }

    /**
     * Stampa il Riparto Bilancio Preventivo per Capitolo di Spesa × Soggetto (Modello Danea).
     *
     * Per ogni unità immobiliare e ogni soggetto mostra l'importo calcolato 
     * su ciascun capitolo di spesa (conto foglia).
     */
    public function ripartoCapitoli(
        Request $request,
        Condominio $condominio,
        Esercizio $esercizio,
        PianoRate $pianoRate,
        PdfService $pdfService,
        RipartoCapitoliService $ripartoService
    ) {
        $matrice = $ripartoService->buildMatrice($pianoRate);

        $nCapitoli = count($matrice['capitoli']);

        // Sempre A4 orizzontale, come la gemella per tabelle: vedi la nota lì (beta.27).
        $formato = 'A4-L';

        $data = [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'pianoRate'  => $pianoRate,
            'matrice'    => $matrice,
            'nCapitoli'  => $nCapitoli,
            'firma_compatta' => true,
            'piede_compatto' => true,
        ];

        $mpdf = $pdfService->generate('pdf.gestionale.riparto_capitoli', $data + ['gruppo_carta' => GruppoCarta::RENDICONTO_E_ASSEMBLEA], [
            'format'      => $formato,
            'orientation' => 'L',
            // Stessi margini e stesse ragioni del riparto per tabella, qui sopra.
            'margin_top'  => 31,
            'margin_left' => 8,
            'margin_right'=> 8,
            'margin_bottom' => 12,
        ]);

        $nomeFile = PdfService::nomeFile('riparto-capitoli', $condominio->nome, $esercizio->data_inizio->format('Y'), null);

        return response($mpdf->Output($nomeFile, \Mpdf\Output\Destination::STRING_RETURN))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$nomeFile.'"');
    }

    // -------------------------------------------------------------------------
    // HELPERS PRIVATI
    // -------------------------------------------------------------------------

    /**
     * Aggrega per anagrafica_id: 1 riga = 1 condòmino (somma tutti i suoi immobili).
     * Stessa logica del PianoRateQuoteService::quotePerAnagrafica() usata nel frontend.
     */
    private function buildMatriceAnagrafica(PianoRate $pianoRate, array $colonneRate): array
    {
        $matrice = [];

        foreach ($pianoRate->rate as $rata) {
            $quotePerAnagrafica = $rata->rateQuote->groupBy('anagrafica_id');

            foreach ($quotePerAnagrafica as $anagraficaId => $quotes) {
                if (!$anagraficaId) continue;
                $anagrafica = $quotes->first()->anagrafica;
                if (!$anagrafica) continue;

                if (!isset($matrice[$anagraficaId])) {
                    $matrice[$anagraficaId] = [
                        'etichetta'       => $anagrafica->nome ?? '—',
                        'importi_per_rata'=> [],
                        'totale'          => 0,
                    ];
                }

                $importoRata = $quotes->sum('importo');
                $matrice[$anagraficaId]['importi_per_rata'][$rata->numero_rata] = $importoRata;
                $matrice[$anagraficaId]['totale'] += $importoRata;
            }
        }

        uasort($matrice, fn($a, $b) => strcmp($a['etichetta'], $b['etichetta']));
        return array_values($matrice);
    }

    /**
     * Una riga per unità immobiliare e, dentro l'unità, una per ogni soggetto con il suo ruolo (decisione 696, D4): la stessa forma
     * della ripartizione spese, costruita nello stesso punto (`PianoContiPrintController::matricePerSoggetto`).
     */
    private function buildMatriceImmobile(PianoRate $pianoRate, array $colonneRate): array
    {
        return PianoContiPrintController::matricePerSoggetto(collect([$pianoRate]), 'etichetta', conQuoteSenzaUnita: false);
    }

    // -------------------------------------------------------------------------
    // «SOLO QUANTO RESTA» (Coda 1126, decisione 1598)
    // -------------------------------------------------------------------------

    /**
     * Le due forme di «Solo quanto resta», con le stesse righe di «Tutto il piano» (le persone nello stesso ordine, le unità con i loro soggetti): in
     * ogni cella quanto resta della rata, sotto il nome l'acconto e la rata da cui è tolto, nell'ultima colonna quanto resta in tutto con il perché. Il
     * calcolo è di {@see QuantoRestaDaPagare}; qui si mettono le cifre nelle righe. La data è il giorno della stampa: conta ciò che è registrato.
     * Le quote annullate restano fuori, come nella forma per unità.
     *
     * @param  array<int, array{nome:string, scadenza:string}>  $colonneRate
     */
    private function quantoResta(PianoRate $pianoRate, string $modalita, array $colonneRate): array
    {
        $calcolo = app(QuantoRestaDaPagare::class)->delPiano($pianoRate);
        $al = DateHelper::oggiUtenteImmutable()->format('d/m/Y');
        $approvato = $pianoRate->stato === StatoPianoRate::APPROVATO;

        $emessa = [];
        foreach ($pianoRate->rate as $rata) {
            $emessa[(int) $rata->numero_rata] = (bool) ($calcolo['emesse'][(int) $rata->id] ?? false);
        }
        // Sotto il nome della rata la scadenza, e «· emessa» per le rate a giornale; la rata 0 porta i saldi dell'anno prima.
        $sottoLaRata = fn (int $numero, string $scadenza) => implode(' · ', array_filter([$numero === 0 ? 'saldi dell\'anno prima' : $scadenza, ($emessa[$numero] ?? false) ? 'emessa' : null]));

        $colonne = [];
        foreach ($colonneRate as $numero => $c) {
            $colonne[$numero] = ['nome' => $c['nome'], 'sotto' => $sottoLaRata((int) $numero, (string) $c['scadenza'])];
        }

        $perCondomino = in_array($modalita, ['anagrafica', 'entrambi'], true) ? $this->restaPerCondomino($pianoRate, $calcolo, array_keys($colonne)) : null;
        $perUnita = null;
        if (in_array($modalita, ['immobile', 'entrambi'], true)) {
            $perUnita = $this->restaPerUnita($pianoRate, $calcolo);
            foreach ($perUnita['colonne'] as $chiave => &$c) {
                $c['sotto'] = $sottoLaRata((int) explode(':', (string) $chiave)[1], (string) $c['scadenza']);
            }
            unset($c);
        }
        if ($perCondomino !== null) {
            $perCondomino['frase'] = self::fraseInTesta($perCondomino['totali'], $approvato, $al);
        }
        if ($perUnita !== null) {
            $perUnita['frase'] = self::fraseInTesta($perUnita['totali'], $approvato, $al);
        }

        return ['al' => $al, 'colonne' => $colonne, 'perCondomino' => $perCondomino, 'perUnita' => $perUnita];
    }

    /**
     * Una riga per condòmino, come «Tutto il piano»: le quote di tutte le sue unità sommate, rata per rata.
     *
     * @param  list<int>  $numeri
     */
    private function restaPerCondomino(PianoRate $pianoRate, array $calcolo, array $numeri): array
    {
        $persone = [];
        foreach ($pianoRate->rate as $rata) {
            foreach ($rata->rateQuote->sortBy('id') as $q) {
                if (! $q->anagrafica_id || ! $q->anagrafica || $q->stato === 'annullata') {
                    continue;
                }
                $id = (int) $q->anagrafica_id;
                $persone[$id] ??= ['etichetta' => $q->anagrafica->nome ?? '—', 'parti' => [], 'unita' => []];
                $persone[$id]['parti'][(int) $rata->numero_rata][] = $calcolo['quote'][(int) $q->id];
                if ($q->immobile_id !== null && $q->immobile !== null) {
                    $persone[$id]['unita'][(int) $q->immobile_id] ??= (string) ($q->immobile->nome ?: $q->immobile->codice_immobile);
                }
            }
        }

        $righe = [];
        foreach ($persone as $id => $p) {
            $riga = $this->rigaQuantoResta($p['parti'], $numeri);
            // Sotto il nome: le unità, se sono più d'una, e l'acconto con la rata da cui è tolto.
            $sotto = [];
            if (count($p['unita']) > 1) {
                $sotto[] = count($p['unita']) . ' unità: ' . implode(', ', $p['unita']);
            }
            if (isset($calcolo['acconti'][$id])) {
                $sotto[] = QuantoRestaDaPagare::fraseDellAcconto($calcolo['acconti'][$id]);
            }
            $righe[] = ['etichetta' => $p['etichetta'], 'sotto' => $sotto === [] ? null : implode(' · ', $sotto)] + $riga;
        }
        usort($righe, fn ($a, $b) => strcmp($a['etichetta'], $b['etichetta']));

        return ['righe' => $righe, 'totali' => self::totali($righe, $numeri)];
    }

    /**
     * Le unità con i loro soggetti, come «Tutto il piano» (`matricePerSoggetto`): in ogni riga le quote del soggetto in quell'unità. Sotto il nome la parte
     * dell'acconto tolta da quell'unità; quel che avanza lo dice la prima riga della persona che ne ha una parte, o la prima riga se nessuna rata lo prende.
     */
    private function restaPerUnita(PianoRate $pianoRate, array $calcolo): array
    {
        $matrice = PianoContiPrintController::matricePerSoggetto(collect([$pianoRate]), 'etichetta', conQuoteSenzaUnita: false);
        $chiavi = array_keys($matrice['colonne']);
        $indice = [];
        // Le quote senza unità, che questa tabella non ha (come «Tutto il piano»): la riga sotto la tabella dice quanto sono.
        $senzaUnita = [];
        foreach ($pianoRate->rate as $rata) {
            foreach ($rata->rateQuote as $q) {
                if ($q->stato === 'annullata') {
                    continue;
                }
                if (! $q->immobile_id) {
                    if ($q->anagrafica_id) {
                        $senzaUnita[(string) ($q->anagrafica->nome ?? '—')][] = $calcolo['quote'][(int) $q->id];
                    }
                    continue;
                }
                $indice[(int) $q->immobile_id . '|' . (int) $q->anagrafica_id][$pianoRate->id . ':' . $rata->numero_rata][] = $calcolo['quote'][(int) $q->id];
            }
        }

        $righe = [];
        $dovePersona = [];
        foreach ($matrice['righe'] as $u => $unita) {
            $soggetti = [];
            $restaUnita = 0;
            foreach ($unita['soggetti'] as $s => $soggetto) {
                $persona = (int) $soggetto['anagrafica_id'];
                $riga = $this->rigaQuantoResta($indice[(int) $unita['immobile_id'] . '|' . $persona] ?? [], $chiavi);
                $qui = $calcolo['acconti'][$persona]['per_unita'][(int) $unita['immobile_id']] ?? null;
                $soggetti[] = ['nome' => $soggetto['nome'], 'ruolo' => $soggetto['ruolo'], 'persona' => $persona,
                    'sotto' => $qui === null ? null : QuantoRestaDaPagare::fraseNellUnita($qui['tolto'], $qui['rate'])] + $riga;
                $restaUnita += $riga['resta'];
                $dovePersona[$persona]['prima'] ??= [$u, $s];
                if ($qui !== null) {
                    $dovePersona[$persona]['con_parte'] ??= [$u, $s];
                }
            }
            $righe[] = ['etichetta' => $unita['etichetta'], 'dettaglio' => $unita['dettaglio'], 'soggetti' => $soggetti, 'resta' => $restaUnita];
        }
        // Dove va il resto dell'acconto (gli altri piani della gestione, ciò che avanza) lo dice la prima riga della persona con una parte; se nessuna sua
        // unità ne ha una, la frase intera va sulla sua prima riga, senza il giorno.
        foreach ($calcolo['acconti'] as $persona => $a) {
            if (! isset($dovePersona[$persona])) {
                continue;
            }
            if (isset($dovePersona[$persona]['con_parte'])) {
                $coda = QuantoRestaDaPagare::doveVaIlResto($a);
                if ($coda !== []) {
                    [$u, $s] = $dovePersona[$persona]['con_parte'];
                    $righe[$u]['soggetti'][$s]['sotto'] .= '; ' . implode('; ', $coda);
                }
            } else {
                [$u, $s] = $dovePersona[$persona]['prima'];
                $righe[$u]['soggetti'][$s]['sotto'] = QuantoRestaDaPagare::fraseDellAcconto($a, conIlGiorno: false);
            }
        }

        $tutti = [];
        foreach ($righe as $unita) {
            array_push($tutti, ...$unita['soggetti']);
        }
        $totali = self::totali($tutti, $chiavi);

        return ['righe' => $righe, 'colonne' => $matrice['colonne'], 'totali' => $totali, 'senza_unita' => self::notaSenzaUnita($senzaUnita, $totali['resta'])];
    }

    /**
     * La riga sotto la tabella per unità quando il piano ha quote senza unità, che la tabella non mostra come «Tutto il piano»: di chi sono, la loro cifra
     * e quanto resta con loro, così le due tabelle di «Entrambi i prospetti» si leggono insieme. «* Non sono in questa tabella le quote senza unità
     * immobiliare, come nella stampa «Tutto il piano»: di Bianchi, piano € 100,00 · acconto € 50,00, resta € 50,00. Con queste, quanto resta è € 2.150,00.»
     *
     * @param  array<string, list<array>>  $senzaUnita  nome => le sue quote senza unità
     */
    private static function notaSenzaUnita(array $senzaUnita, int $restaDellaTabella): ?string
    {
        $parti = array_merge(...array_values($senzaUnita ?: ['' => []]));
        $somma = fn (string $k) => array_sum(array_column($parti, $k));
        if ($parti === [] || ($somma('piano') === 0 && $somma('acconto') === 0 && $somma('pagati') === 0)) {
            return null;
        }
        $dove = null;
        foreach ($parti as $p) {
            $dove ??= $p['riportata_nel'];
        }
        $cifre = array_filter([
            'piano ' . QuantoRestaDaPagare::cifra($somma('piano')),
            $somma('pagati') !== 0 ? 'pagati ' . QuantoRestaDaPagare::cifra($somma('pagati')) : null,
            $somma('riportati') !== 0 ? 'riportati ' . QuantoRestaDaPagare::nel($dove) . ' ' . QuantoRestaDaPagare::cifra($somma('riportati')) : null,
            $somma('acconto') !== 0 ? 'acconto ' . QuantoRestaDaPagare::cifra($somma('acconto')) : null,
        ]);
        $nomi = array_keys($senzaUnita);
        sort($nomi);

        return '* Non sono in questa tabella le quote senza unità immobiliare, come nella stampa «Tutto il piano»: di ' . implode(', ', $nomi) . ', '
            . implode(' · ', $cifre) . ', resta ' . QuantoRestaDaPagare::cifra($somma('resta')) . '. Con queste, quanto resta è '
            . QuantoRestaDaPagare::cifra($restaDellaTabella + $somma('resta')) . '.';
    }

    /**
     * Le celle di una riga, rata per rata, e quanto resta in tutto con la riga piccola del perché.
     *
     * @param  array<int|string, list<array>>  $parti  colonna => le quote della riga in quella rata
     * @param  list<int|string>  $chiavi  le colonne, nell'ordine
     */
    private function rigaQuantoResta(array $parti, array $chiavi): array
    {
        $celle = [];
        $somma = ['piano' => 0, 'pagati' => 0, 'riportati' => 0, 'acconto' => 0, 'resta' => 0];
        $dove = null;
        foreach ($chiavi as $chiave) {
            $celle[$chiave] = QuantoRestaDaPagare::cella($parti[$chiave] ?? []);
            foreach ($parti[$chiave] ?? [] as $p) {
                foreach ($somma as $k => $v) {
                    $somma[$k] = $v + (int) $p[$k];
                }
                $dove ??= $p['riportata_nel'];
            }
        }

        return ['celle' => $celle] + $somma + ['dove' => $dove,
            'piccola' => QuantoRestaDaPagare::rigaPiccola($somma['piano'], $somma['pagati'], $somma['riportati'], $dove, $somma['acconto'])];
    }

    /** I totali di una tabella: per colonna (le celle che si leggono), e il piano, i pagati, i riportati, gli acconti tolti e quanto resta. */
    private static function totali(array $righe, array $chiavi): array
    {
        $colonne = array_fill_keys($chiavi, 0);
        $totali = ['piano' => 0, 'pagati' => 0, 'riportati' => 0, 'acconto' => 0, 'resta' => 0, 'dove' => null];
        foreach ($righe as $r) {
            foreach ($chiavi as $chiave) {
                $colonne[$chiave] += (int) ($r['celle'][$chiave]['conta'] ?? 0);
            }
            foreach (['piano', 'pagati', 'riportati', 'acconto', 'resta'] as $k) {
                $totali[$k] += (int) $r[$k];
            }
            $totali['dove'] ??= $r['dove'];
        }

        return ['colonne' => $colonne] + $totali;
    }

    /**
     * La frase sopra la tabella: la data, che cosa toglie la stampa, il piano intero e i totali della tabella. «Le rate del piano approvato restano quelle:
     * € 5.840,00 in tutto, …»; per un piano in bozza «Le rate del piano restano quelle».
     *
     * @return array{testa:string, corpo:string}
     */
    private static function fraseInTesta(array $totali, bool $approvato, string $al): array
    {
        $parti = [];
        if ($totali['pagati'] !== 0) {
            $parti[] = 'pagati ' . QuantoRestaDaPagare::cifra($totali['pagati']);
        }
        if ($totali['riportati'] !== 0) {
            $parti[] = 'riportati ' . QuantoRestaDaPagare::nel($totali['dove']) . ' ' . QuantoRestaDaPagare::cifra($totali['riportati']);
        }
        if ($totali['acconto'] !== 0) {
            $parti[] = 'acconti da scalare ' . QuantoRestaDaPagare::cifra($totali['acconto']);
        }
        $parti[] = 'restano ' . QuantoRestaDaPagare::cifra($totali['resta']);

        return [
            'testa' => 'Quanto resta da pagare al ' . $al . '.',
            'corpo' => 'Ogni rata è al netto di quanto risulta pagato a questa data e degli acconti non ancora scalati, tolti dalla rata da cui li scalerà '
                . 'l\'emissione. Le rate del piano' . ($approvato ? ' approvato' : '') . ' restano quelle: ' . QuantoRestaDaPagare::cifra($totali['piano'])
                . ' in tutto, con le cifre intere nella stampa «Tutto il piano». Nella tabella: ' . implode(', ', $parti) . '.',
        ];
    }
}
