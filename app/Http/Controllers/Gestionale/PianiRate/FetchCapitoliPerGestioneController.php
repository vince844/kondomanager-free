<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiRate;

use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Models\Gestionale\BudgetMovement;
use App\Models\Gestionale\Conto;
use App\Services\Gestionale\BudgetCoverageService;
use App\Services\Gestionale\Esercizi\CoperturaPerEsercizio;
use App\Services\Riparto\CompetenzaDichiarataPerVoce;
use App\Services\Riparto\VoceDiSpesaNegativa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FetchCapitoliPerGestioneController extends Controller
{
    public function __invoke(Condominio $condominio, Request $request): JsonResponse
    {
        // Fuori dal `try`: un campo mancante è un 422 con il campo, non un «Errore interno» (Coda 948).
        $request->validate([
            'gestione_id' => 'required|integer|exists:gestioni,id',
            'esercizio_id' => 'required|integer|exists:esercizi,id'
        ]);

        $gestioneId = $request->input('gestione_id');
        $esercizioId = $request->input('esercizio_id');
        $currentPlanId = $request->input('piano_rate_id');

        // Ogni id che arriva dal browser si controlla sul condominio della rotta, anche l'esercizio: lo speso si
        // calcola su di lui, e prima ne accettava uno di un altro condominio (Coda 948).
        $gestione = Gestione::with('pianoConto')->findOrFail($gestioneId);
        if ($gestione->condominio_id !== $condominio->id) {
            return response()->json(['error' => 'La gestione non è di questo condominio.'], 403);
        }
        $esercizioDelPiano = Esercizio::findOrFail($esercizioId);
        if ((int) $esercizioDelPiano->condominio_id !== (int) $condominio->id) {
            return response()->json(['error' => "L'esercizio non è di questo condominio."], 403);
        }

        try {
            if (!$gestione->pianoConto) return response()->json([]);

            $conti = $gestione->pianoConto->conti()
                ->visibili() // <-- Filtro che nasconde sopravvenienze e Ad Personam
                ->with(['parent', 'sottoconti' => function($query) {
                    $query->visibili(); // <-- Filtriamo anche i figli per estrema sicurezza
                }])
                ->get();
            
            $contiById = $conti->keyBy('id');
            $allContiIds = $conti->pluck('id')->toArray();

            // Speso reale letto dal libro giornale: include regolazioni immediate e
            // fatture pregresse. Le spese ad personam restano fuori da sé (nascono
            // con voce_spesa_id = null), il filtro esplicito non serve più. Di una stagione a cavallo lo speso di tutti i suoi esercizi (Coda 1366).
            $fatturatoMap = CoperturaPerEsercizio::speso($gestione, $esercizioDelPiano, $allContiIds);

            $rawImpegni = DB::table('piano_rate_capitoli')
                ->join('piani_rate', 'piano_rate_capitoli.piano_rate_id', '=', 'piani_rate.id')
                ->where('piani_rate.gestione_id', $gestioneId)
                ->whereIn('piani_rate.stato', ['bozza', 'approvato'])
                ->when($currentPlanId, fn($q) => $q->where('piani_rate.id', '!=', $currentPlanId))
                ->select('piano_rate_capitoli.conto_id', 'piano_rate_capitoli.importo')
                ->get();

            $mapImpegnato = [];
            foreach ($rawImpegni as $row) {
                $c = $contiById[$row->conto_id] ?? null;
                if (!$c) continue;

                $valoreImpegno = is_null($row->importo) ? (int)$c->importo : (int)$row->importo;
                $this->propagaImpegno($c, $valoreImpegno, $mapImpegnato);
            }

            // Utilizziamo il nuovo BudgetCoverageService per la logica condivisa
            $coverageService = app(BudgetCoverageService::class);
            
            // Dobbiamo estrarre la mappa virtuale per la gestione
            $fattureSforo = DB::table('righe_fattura')
                ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
                ->whereIn('fatture_passive.esercizio_id', array_column(CoperturaPerEsercizio::eserciziDelloSpeso($gestione, $esercizioDelPiano), 'id'))
                ->where(\App\Models\Gestionale\FatturaPassiva::condizioneSforoPerLaCopertura()) // Coda 1014: anche lo sforo ordinario
                ->whereIn('righe_fattura.conto_id', $allContiIds)
                ->whereNull('righe_fattura.immobile_id')
                ->select(
                    'righe_fattura.conto_id', 
                    'righe_fattura.is_sopravvenienza',
                    'fatture_passive.dati_extra', 
                    'righe_fattura.importo_imponibile', 
                    'righe_fattura.importo_iva'
                )
                ->get();

            $coperturaVirtualeMap = [];
            foreach ($fattureSforo as $row) {
                $datiExtra = is_string($row->dati_extra) ? json_decode($row->dati_extra, true) : (array) $row->dati_extra;
                $strat = \App\Models\Gestionale\FatturaPassiva::strategiaDellaRigaInSforo($datiExtra, (bool) $row->is_sopravvenienza);
                $importoRiga = abs((int)$row->importo_imponibile + (int)$row->importo_iva);

                if (in_array($strat, ['conguaglio_fine_anno', 'fondo_riserva'])) {
                    $coperturaVirtualeMap[(int)$row->conto_id] = ($coperturaVirtualeMap[(int)$row->conto_id] ?? 0) + $importoRiga;
                }
            }

            // ⚠️ Beta.73: quali voci hanno ancora un residuo aperto da "Sposta spesa" — è qui,
            // nel selettore di un piano NUOVO, che l'amministratore deve sapere perché una voce
            // risulta scoperta, non solo che lo è. Saldo netto, non semplice presenza: una voce
            // stornata per intero non deve portare l'etichetta (Fase 1-bis, stesso fix di
            // PianoRateController). Solo i piani di questo esercizio (1159, come la Coda 438 per il pianificato): l'ordinaria che continua ha anche
            // il piano dell'anno prima, e lo spostamento fatto lì non lascia scoperta la voce nel nuovo.
            $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);
            $pianiRateIds = $gestione->pianiRate()->get()
                ->filter(fn ($piano) => (int) ($competenza->esercizioDelPiano($piano)?->id ?? 0) === (int) $esercizioId)->pluck('id');
            $ceduto = BudgetMovement::whereIn('piano_rate_id', $pianiRateIds)
                ->selectRaw('source_conto_id, SUM(amount) as tot')
                ->groupBy('source_conto_id')
                ->pluck('tot', 'source_conto_id');
            $ricevuto = BudgetMovement::whereIn('piano_rate_id', $pianiRateIds)
                ->selectRaw('destination_conto_id, SUM(amount) as tot')
                ->groupBy('destination_conto_id')
                ->pluck('tot', 'destination_conto_id');
            $vociDaSpostaSpesa = [];
            foreach ($ceduto as $contoId => $totCeduto) {
                if (((int) $totCeduto - (int) ($ricevuto[$contoId] ?? 0)) > 0) {
                    $vociDaSpostaSpesa[(int) $contoId] = true;
                }
            }

            // Chiamata al servizio
            // Coda 438: il pianificato dei soli piani di questo esercizio, come lo speso (`$fatturatoMap`): sulla gestione usata in più esercizi le voci
            // del piano dell'anno prima si scelgono nel piano dell'anno dopo. Non per la straordinaria che continua: il suo preventivo è quello dei
            // lavori, e la voce a rate nel piano dell'anno prima resta coperta (decisione 1147; 1.13.0-beta.2). Né per la stagione a cavallo: il riscaldamento
            // già a rate nel piano dell'anno in cui comincia non si propone di nuovo (Coda 1366).
            $analisiBilancio = $coverageService->analyze($gestione, $fatturatoMap, $coperturaVirtualeMap,
                CoperturaPerEsercizio::eserciziDeiPiani($gestione, $esercizioDelPiano), (int) $esercizioId);
            $capitoliFinanziabiliRaw = collect($coverageService->getCapitoliFinanziabili($analisiBilancio, $vociDaSpostaSpesa))->keyBy('id');

            // La competenza già dichiarata sulla voce in un piano di questa gestione (decisione 20): la scheda
            // «Competenza delle voci» la propone invece del periodo della gestione, dicendo da quale piano viene.
            $dichiarate = app(CompetenzaDichiarataPerVoce::class)->perConti(
                $conti->pluck('id')->map(fn ($id) => (int) $id)->all(),
                $conti->mapWithKeys(fn ($c) => [(int) $c->id => $c->parent_id !== null ? (int) $c->parent_id : null])->all(),
                (int) $gestioneId,
                (int) $esercizioId,
            );

            // Le voci di spesa scritte con il meno, i piani della gestione che le addebitano già e quelli che ne bloccano l'importo: la nota dice dove stanno.
            $speseNegative = $conti->filter(fn ($c) => Conto::eSpesaNegativa((string) $c->tipo, (int) $c->importo));
            $pianiDelleNegative = VoceDiSpesaNegativa::pianiPerVoce($speseNegative->pluck('id')->map(fn ($id) => (int) $id)->all(), (int) $gestioneId);
            $bloccoDelleNegative = Conto::pianiCheBloccanoLaVoce($speseNegative->pluck('id')->map(fn ($id) => (int) $id)->all());
            $negativeAlTerzoLivello = VoceDiSpesaNegativa::alTerzoLivello($speseNegative->pluck('id')->map(fn ($id) => (int) $id)->all());

            // Lo speso senza gli incassi da terzi: l'incasso di una voce di entrata non è uno speso negativo da sommare al capitolo.
            $spesoDelleSpese = CoperturaPerEsercizio::speso($gestione, $esercizioDelPiano, $allContiIds, soloSpese: true);

            // Il capitolo con un importo suo e delle sottovoci, chiesto con una cifra, ha come tetto il capitolo intero (`TettoSulleVoci::capitoloIntero`): il
            // modulo dice quanto vale e quanto ne resta dopo gli altri piani, così «Residuo» e «supera il residuo» dicono quello che la creazione accetta.
            // Il piano in memoria porta la gestione, l'esercizio e l'id del piano da lasciare fuori.
            $pianoInMemoria = new \App\Models\Gestionale\PianoRate();
            $pianoInMemoria->forceFill(['gestione_id' => (int) $gestioneId, 'esercizio_id' => (int) $esercizioId, 'condominio_id' => (int) $condominio->id]);
            $pianoInMemoria->id = $currentPlanId ? (int) $currentPlanId : 0;
            $tetto = app(\App\Services\Gestionale\TettoSulleVoci::class);

            $capitoli = $conti->map(function($c) use ($capitoliFinanziabiliRaw, $spesoDelleSpese, $dichiarate, $pianiDelleNegative, $bloccoDelleNegative, $negativeAlTerzoLivello, $tetto, $pianoInMemoria, $esercizioDelPiano) {
                // Troviamo il budget per l'interfaccia
                // Ogni voce vale il suo valore assoluto, come per il motore e per la copertura: un'entrata scritta con il meno non è uno sforo,
                // e una spesa scritta con il meno il motore la addebita in positivo.
                $budgetTeorico = BudgetCoverageService::importoDellaVoce($c, (int) $c->importo);
                if ($budgetTeorico === 0 && $c->sottoconti->isNotEmpty()) {
                    $budgetTeorico = (int) $c->sottoconti->sum(fn ($figlio) => BudgetCoverageService::importoDellaVoce($figlio, (int) $figlio->importo));
                }

                $spesoReale = $this->getSpesoRealeRicorsivo($c, $spesoDelleSpese);

                // Se il capitolo è tra quelli restituito dal servizio come 'finanziabile'
                $finanziabileData = $capitoliFinanziabiliRaw->get($c->id);

                if ($finanziabileData) {
                    $residuo = $finanziabileData['importo_suggerito'];
                    $isDisabled = false;
                    $isSforo = $spesoReale > $budgetTeorico;
                } else {
                    // Se non è restituito, non c'è debito aperto
                    $residuo = 0;
                    $isDisabled = true;
                    $isSforo = false; // Se è scudato, non è uno sforo "attivo"
                }

                $intero = $c->sottoconti->isNotEmpty() && (int) $c->importo !== 0 && in_array($c->tipo, Conto::TIPI_DI_SPESA, true)
                    ? $tetto->capitoloIntero($pianoInMemoria, $esercizioDelPiano, (int) $c->id) : null;
                if ($intero !== null) {
                    $budgetTeorico = $intero['preventivo'];
                    $residuo = $intero['residuo'];
                    $isDisabled = $residuo <= 0;
                    $isSforo = ! $isDisabled && $spesoReale > $budgetTeorico;
                }

                // Una voce di spesa scritta con il meno non si propone mai: spenta, senza sforo, con la nota che dice la strada (correggerla, o la
                // pagina del piano che la addebita già). Prima diceva «Esaurito» senza piano e «Sforo da recuperare» con il piano che la addebita.
                $spesaNegativa = Conto::eSpesaNegativa((string) $c->tipo, (int) $c->importo);
                if ($spesaNegativa) {
                    $residuo = 0;
                    $isDisabled = true;
                    $isSforo = false;
                }

                $nome = $c->parent_id ? "{$c->parent->nome} > {$c->nome}" : "[CAPITOLO] {$c->nome}";
                $daSpostaSpesa = $finanziabileData['da_sposta_spesa'] ?? false;

                // ⚠️ MoneyHelper::format() include già il simbolo — un "€ " scritto qui davanti
                // produceva "€ € 150,00" su tutt'e tre i rami. Preesistente sui primi due,
                // trovato scrivendo il terzo: stessa regola della beta.72, si corregge insieme.
                $nota = "Disp: " . MoneyHelper::format($residuo);
                if ($isSforo) {
                    $nota = "Sforo da recuperare: " . MoneyHelper::format($residuo);
                } elseif ($daSpostaSpesa) {
                    $nota = "Residuo da Sposta Spesa: " . MoneyHelper::format($residuo);
                } elseif ($isDisabled && max($budgetTeorico, $spesoReale) > 0) {
                    $nota = "Interamente finanziato/Esaurito";
                } elseif (max($budgetTeorico, $spesoReale) === 0) {
                    $nota = "Nessun budget o spesa";
                }
                if ($spesaNegativa) {
                    $nota = VoceDiSpesaNegativa::nota((string) $c->nome, (int) $c->importo, $pianiDelleNegative[(int) $c->id] ?? [], $bloccoDelleNegative[(int) $c->id] ?? [], in_array((int) $c->id, $negativeAlTerzoLivello, true));
                }

                return [
                    'id'              => $c->id,
                    'nome'            => $nome,
                    // Il tipo serve alla pagina per contare le voci di entrata con il segno meno, come il motore.
                    'tipo'            => $c->tipo,
                    'importo_totale'  => MoneyHelper::fromCents($budgetTeorico),
                    'speso_reale'     => MoneyHelper::fromCents($spesoReale),
                    'residuo'         => MoneyHelper::fromCents($residuo),
                    'disabled'        => $isDisabled,
                    'is_sforo'        => $isSforo,
                    'da_sposta_spesa' => $daSpostaSpesa,
                    'spesa_negativa'  => $spesaNegativa,
                    'note'            => $nota,
                    // B2, S6: la sezione «Competenza delle voci» elenca le radici quando il piano include tutto.
                    'is_radice'       => $c->parent_id === null,
                    'parent_id'       => $c->parent_id,
                    'competenza_dichiarata' => $dichiarate[(int) $c->id] ?? null,
                ];
            });

            return response()->json($capitoli->values());

        } catch (\Exception $e) {
            Log::error('Errore residui finanziari: ' . $e->getMessage());
            return response()->json(['error' => 'Errore interno'], 500);
        }
    }

    private function propagaImpegno($conto, $valore, &$map)
    {
        $map[$conto->id] = ($map[$conto->id] ?? 0) + $valore;
        if ($conto->sottoconti->isNotEmpty()) {
            foreach ($conto->sottoconti as $figlio) {
                $this->propagaImpegno($figlio, (int)$figlio->importo, $map);
            }
        }
    }

    private function getSpesoRealeRicorsivo($conto, $fatturatoMap)
    {
        $totale = $fatturatoMap[$conto->id] ?? 0;
        foreach ($conto->sottoconti as $figlio) {
            $totale += $this->getSpesoRealeRicorsivo($figlio, $fatturatoMap);
        }
        return $totale;
    }
}