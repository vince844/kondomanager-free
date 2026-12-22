<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Debiti;

use App\Helpers\DateHelper;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\Esercizi\CorrezioneDelRiporto;
use App\Services\Gestionale\Esercizi\ScrittureDiChiusura;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * La lettura comune dei debiti dei condòmini: per un condominio, una data D (di serie l'oggi dell'amministratore) e, se data, una
 * gestione, la posizione di ogni persona letta dal giornale. Sola lettura.
 *
 * Le righe.
 * - **Le rate emesse alla data D**: per ogni (persona, unità, rata) con una scrittura di emissione legata alle sue quote
 *   (`emissione_rata`) con data ≤ D, il dovuto è il DARE e il versato l'AVERE delle righe su «Crediti verso condomini» con la
 *   persona, l'unità e la rata, di scritture non cancellate con data ≤ D, di tutti gli esercizi. Residuo = max(0, dovuto − versato);
 *   credito sulla rata = max(0, versato − dovuto). Lo storno sta alla data della sua rettifica.
 * - **Le righe su rate non ancora emesse alla data D** (un anticipo su una bozza, un rimborso o una compensazione su una quota non a
 *   giornale, una riga senza rata): un gruppo a parte, con il loro saldo; mai nel residuo né nello scaduto.
 * - **Gli anticipi**: le righe della persona su «Anticipi» (l'eccedenza senza una quota d'appoggio), con il loro saldo.
 * - **Il credito disponibile di oggi**: quando D è oggi, quello di {@see CreditoService} (lordo, per gestione: comprende il credito
 *   riportato della rata 0 in bozza). Per una data passata non c'è (null).
 * - Le righe su «Passate gestioni» **non entrano**: sono il rovescio di un credito riportato che il giornale non porta.
 *
 * Le misure, per persona e mai sommate fra persone: l'**emesso non pagato** (tutti i residui), i **crediti** sulle rate, lo
 * **scaduto** alla data D (il residuo delle rate con scadenza < D, {@see Scadenza}) con le fasce per giorni di ritardo; il netto
 * compare solo come ultima voce.
 *
 * **Il pregresso** (dalla 1.12.0-beta.4). Una riga è di pregresso quando le sue quote sono tutte quote di soli saldi (`tipo =
 * saldo_iniziale`: la rata 0, la gemella di chi esce in un passaggio). La rata 0 prende la scadenza della prima rata del piano, e un
 * debito del 2023 risultava «in ritardo di 5 giorni»: i giorni e la fascia seguono l'origine dichiarata sui saldi della quota (attraverso
 * `regole_calcolo.dettagli_saldo`, {@see OriginePregresso}). Con «dovuto con questo piano» i giorni sono quelli della rata; con un
 * esercizio, «prima del primo esercizio» o senza origine non c'è un numero (`giorni_ritardo` nullo), la fascia è «oltre 90 giorni» e il
 * ritardo più vecchio della persona non lo conta: `anzianita_non_nota` lo dice. Una riga ordinaria che porta anche una parte di pregresso
 * (i piani con il pregresso nella prima rata o in tutte) resta una rata, e lo dice `pregresso_nella_rata`; `pregresso_in_rata` è quella parte con il
 * segno (la somma del saldo delle sue quote: positivo un debito di prima, negativo un credito). Di un debito di prima, un versamento parziale paga
 * **prima il debito più vecchio**: `pregresso_residuo` è la parte del residuo che è ancora debito di prima, max(0, parte − versato) e non oltre il
 * residuo, con la sua origine in `pregresso_della_rata`. Il resto del residuo è della rata.
 *
 * **La somma nel database.** Le righe si sommano nella query per (mastro, persona, unità, rata) quando la rata c'è, e per gestione solo
 * per le righe senza rata (un incasso con righe di due gestioni sulla stessa rata non divide la chiave); restano le chiavi a saldo
 * diverso da zero. Una chiave a zero non c'è più (con il suo dovuto e il suo versato), e una persona che ha solo chiavi a zero e nessun
 * credito di oggi non è fra le persone del condominio. Fino alla 1.12.0-beta.3 la lettura caricava in memoria tutte le righe di tutti gli
 * anni: con mille unità e dieci anni 335.210 righe.
 *
 * Che cosa la lettura non dice:
 * - il pregresso dei saldi non ancora in un piano, e quello della rata 0 non ancora emessa: non sono nel giornale e non hanno una
 *   data (la prova per persona li toglie dall'estratto conto, `LetturaDebitiTest`);
 * - il credito riportato fuori dal giornale, per una data passata (provato: il credito della rata 0 prima della sua emissione);
 * - la quota: il giornale ha persona, unità e rata, e due quote gemelle si sommano (non provato);
 * - un'emissione annullata e rifatta, che cancella la scrittura vecchia: una lettura a una data passata rifatta dopo può cambiare
 *   senza traccia (non provato qui; lo storico dell'annullamento è nel rapporto alla data della 1.12.0-beta.3);
 * - le rate di soli crediti che la 1.9 e la 1.10 hanno segnato «emesse» senza righe: il loro credito non c'è finché non si emettono
 *   (non provato);
 * - i prelievi dalla rata 0 in bozza degli esercizi chiusi che il riallineamento dei crediti lascia come sono (non provato).
 */
final class LetturaDebiti
{
    /** Quante regole di calcolo delle quote si leggono insieme (il pregresso): una prova lo abbassa per passare dai confini dei blocchi. */
    private static int $bloccoRegole = 500;

    public function __construct(private readonly CreditoService $crediti) {}

    /**
     * Ogni riga di `rate` porta anche `pregresso` (null, o l'origine con l'esercizio) e `pregresso_nella_rata`; `giorni_ritardo` è nullo per
     * un pregresso scaduto senza un numero di giorni. I totali portano `anzianita_non_nota`.
     *
     * @return array{anagrafica_id:int, alla:string, rate:list<array<string,mixed>>, non_emesse:list<array<string,mixed>>, anticipi:int,
     *     totali:array<string,mixed>, credito_disponibile:array{totale:int, per_gestione:array<int,int>}|null}
     */
    public function perPersona(int $condominioId, int $anagraficaId, ?string $alla = null, ?int $gestioneId = null): array
    {
        $alla = Scadenza::giorno($alla ?? DateHelper::oggiUtente());

        return $this->leggi($condominioId, $alla, $gestioneId, [$anagraficaId])[$anagraficaId]
            ?? $this->vuota($anagraficaId, $alla, $this->creditoDi($condominioId, $alla, $gestioneId, [$anagraficaId])[$anagraficaId] ?? $this->nessunCredito($alla));
    }

    /** @return array<int, array<string,mixed>> per anagrafica: le persone con righe alla data o, oggi, con un credito disponibile. */
    public function perCondominio(int $condominioId, ?string $alla = null, ?int $gestioneId = null): array
    {
        return $this->leggi($condominioId, Scadenza::giorno($alla ?? DateHelper::oggiUtente()), $gestioneId, null);
    }

    /**
     * La stessa lettura di {@see perCondominio()}, fatta per gruppi di persone: ogni gruppo è l'esito di `perCondominio` ristretto alle sue
     * persone, con le stesse regole, e la memoria resta quella di un gruppo. Per chi legge tutto il condominio e tiene solo ciò che mostra (le
     * posizioni dei condòmini e i crediti per anzianità del rendiconto). Le persone sono quelle con righe sui due mastri fino alla data e, oggi,
     * quelle con un credito disponibile: le stesse di `perCondominio`. Con una gestione, la lettura di ogni gruppo è ristretta a quella gestione, come
     * `perCondominio` con la gestione. Con `$solo` le sole persone date, fra quelle della lettura (chi legge poche persone non legge le altre).
     *
     * @param  list<int>|null  $solo
     * @return \Generator<int, array<int, array<string,mixed>>>
     */
    public function perCondominioABlocchi(int $condominioId, ?string $alla = null, int $persone = 250, ?int $gestioneId = null, ?array $solo = null): \Generator
    {
        $alla = Scadenza::giorno($alla ?? DateHelper::oggiUtente());
        $ids = $this->personeDellaLettura($condominioId, $alla);
        if ($solo !== null) {
            $ids = array_values(array_intersect($ids, array_map('intval', $solo)));
        }
        foreach (array_chunk($ids, max(1, $persone)) as $blocco) {
            yield $this->leggi($condominioId, $alla, $gestioneId, $blocco);
        }
    }

    /**
     * Le persone della lettura del condominio alla data, in ordine: quelle con righe sui due mastri fino alla data e, oggi, quelle con un
     * credito disponibile. Le stesse di `perCondominio`; la usano le letture a gruppi di persone.
     *
     * @return list<int>
     */
    private function personeDellaLettura(int $condominioId, string $alla): array
    {
        $dopo = CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');
        $ids = DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')
            ->where('sc.condominio_id', $condominioId)
            ->where('sc.data_competenza', '<', $dopo)
            ->whereIn('cc.ruolo', ['crediti_condomini', 'anticipi_condomini'])
            ->whereNotNull('rs.anagrafica_id')
            // Le scritture di chiusura non sono una posizione della persona: il suo conguaglio è nel saldo del nuovo esercizio (tappa 4b). Fa eccezione il conto
            // degli anticipi: un acconto che la chiusura toglie da una gestione e mette in un'altra è ancora un acconto della persona (Coda 1078).
            ->where(fn ($q) => $q->whereNull('sc.chiusura_id')->orWhere('cc.ruolo', 'anticipi_condomini'))
            ->distinct()->pluck('rs.anagrafica_id')->map(fn ($id) => (int) $id)->all();
        if ($alla === DateHelper::oggiUtente()) {
            $ids = [...$ids, ...array_keys(array_filter($this->creditoDi($condominioId, $alla, null, null), fn ($c) => $c['totale'] > 0))];
        }
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Le righe di «Crediti verso condomini» senza una persona, alla data: le spese anticipate per singole unità e non ancora chieste a nessuno (la
     * parte ad personam di una fattura, art. 63, prima che un piano la emetta), il complemento esatto delle righe che la lettura per persona
     * legge. Il saldo (dare − avere), in tutto e per gestione della scrittura.
     *
     * Comprende le scritture di chiusura: la spesa portata nel conguaglio non è più anticipata. Il rendiconto di un esercizio passa `$senzaLaChiusuraDi`, il suo
     * stesso esercizio, e resta quello votato.
     *
     * @return array{totale:int, per_gestione: array<int, int>}
     */
    public function senzaPersona(int $condominioId, ?string $alla = null, ?int $senzaLaChiusuraDi = null): array
    {
        $alla = Scadenza::giorno($alla ?? DateHelper::oggiUtente());
        $dopo = CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');
        $perGestione = DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')
            ->where('sc.condominio_id', $condominioId)
            ->where('sc.data_competenza', '<', $dopo)
            ->where('cc.ruolo', 'crediti_condomini')
            ->whereNull('rs.anagrafica_id')
            ->tap(fn ($q) => ScrittureDiChiusura::senzaQuelleDi($q, $senzaLaChiusuraDi))
            ->groupBy('sc.gestione_id')
            ->select('sc.gestione_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END) as saldo")
            ->get()
            ->filter(fn ($r) => (int) $r->saldo !== 0)
            ->mapWithKeys(fn ($r) => [(int) $r->gestione_id => (int) $r->saldo])->all();

        return ['totale' => (int) array_sum($perGestione), 'per_gestione' => $perGestione];
    }

    /**
     * Il conguaglio che una chiusura ha approvato e che non è ancora in una rata, alla data, per persona e unità: è ciò che i «Crediti verso condomini» hanno in
     * più delle posizioni di {@see perCondominio()}. Sono le scritture di chiusura con la persona, meno la correzione delle rate portate, che quella lettura ha
     * già tolto. Il rendiconto di un esercizio lo legge senza la sua chiusura.
     *
     * @return array<string, int> persona|unità => centesimi, i soli diversi da zero
     */
    public function conguagliSenzaRata(int $condominioId, string $alla, ?int $senzaLaChiusuraDi = null): array
    {
        $alla = Scadenza::giorno($alla);
        $esito = [];
        foreach (DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')->where('sc.condominio_id', $condominioId)->whereNotNull('sc.chiusura_id')
            ->where('sc.data_competenza', '<', CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d'))
            ->where('cc.ruolo', 'crediti_condomini')->whereNotNull('rs.anagrafica_id')
            ->tap(fn ($q) => ScrittureDiChiusura::senzaQuelleDi($q, $senzaLaChiusuraDi))
            ->groupBy('rs.anagrafica_id', 'rs.immobile_id')->select('rs.anagrafica_id', 'rs.immobile_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END) as saldo")->get() as $r) {
            $esito[(int) $r->anagrafica_id . '|' . (int) $r->immobile_id] = (int) $r->saldo;
        }
        foreach ((new CorrezioneDelRiporto)->quote($condominioId, $alla) as $q) {
            $k = $q->anagrafica_id . '|' . (int) $q->immobile_id;
            $esito[$k] = ($esito[$k] ?? 0) - $q->correzione;
        }

        return array_filter($esito, fn (int $c) => $c !== 0);
    }

    /**
     * La posizione di ogni persona alla data D per gestione e unità: la stessa lettura di {@see perCondominio()} (le rate emesse, residuo
     * meno credito; le righe su rate non ancora emesse; gli anticipi), divisa per (gestione, unità) invece che sommata. Per persona la somma
     * è il `netto` della lettura. La gestione è quella del piano della rata, o della scrittura per le righe senza rata; 0 e l'unità 0 dove
     * mancano. Il credito disponibile di oggi non c'è: non è una riga del giornale. Senza persone date si legge a gruppi di persone, come
     * {@see perCondominioABlocchi()}: la memoria resta quella di un gruppo.
     *
     * @param  list<int>|null  $anagraficheIds
     * @return array<int, array<int, array<int, int>>>  persona => gestione => unità => centesimi
     */
    public function posizioniPerUnita(int $condominioId, ?string $alla = null, ?array $anagraficheIds = null, int $persone = 250): array
    {
        $alla = Scadenza::giorno($alla ?? DateHelper::oggiUtente());
        $esito = [];
        foreach (array_chunk($anagraficheIds ?? $this->personeDellaLettura($condominioId, $alla), max(1, $persone)) as $blocco) {
            $anticipi = [];
            foreach ($this->leggi($condominioId, $alla, null, $blocco, $anticipi) as $persona => $l) {
                foreach ($l['rate'] as $r) {
                    $esito[$persona][$r['gestione_id'] ?? 0][$r['immobile_id'] ?? 0] = ($esito[$persona][$r['gestione_id'] ?? 0][$r['immobile_id'] ?? 0] ?? 0) + $r['residuo'] - $r['credito'];
                }
                foreach ($l['non_emesse'] as $r) {
                    $esito[$persona][$r['gestione_id'] ?? 0][$r['immobile_id'] ?? 0] = ($esito[$persona][$r['gestione_id'] ?? 0][$r['immobile_id'] ?? 0] ?? 0) + $r['saldo'];
                }
            }
            foreach ($anticipi as $persona => $perGestione) {
                foreach ($perGestione as $gestione => $perUnita) {
                    foreach ($perUnita as $immobile => $saldo) {
                        $esito[$persona][$gestione][$immobile] = ($esito[$persona][$gestione][$immobile] ?? 0) + $saldo;
                    }
                }
            }
        }

        return $esito;
    }

    /**
     * Le anticipazioni per singole unità non ancora chieste a nessuno, alla data, per gestione della scrittura e per unità: le stesse righe
     * di {@see senzaPersona()} (stessi predicati), divise anche per unità. Una riga senza unità sta sotto l'unità 0. Senza le scritture di chiusura: la legge
     * il conguaglio, che conta da sé ciò che una chiusura ha portato.
     *
     * @return array<int, array<int, int>>  gestione => unità => centesimi
     */
    public function anticipazioniPerUnita(int $condominioId, ?string $alla = null): array
    {
        $alla = Scadenza::giorno($alla ?? DateHelper::oggiUtente());
        $dopo = CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');
        $esito = [];
        foreach (DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')
            ->where('sc.condominio_id', $condominioId)
            ->where('sc.data_competenza', '<', $dopo)
            ->where('cc.ruolo', 'crediti_condomini')
            ->whereNull('rs.anagrafica_id')
            ->whereNull('sc.chiusura_id')
            ->groupBy('sc.gestione_id', 'rs.immobile_id')
            ->select('sc.gestione_id', 'rs.immobile_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END) as saldo")
            ->get() as $r) {
            if ((int) $r->saldo !== 0) {
                $esito[(int) $r->gestione_id][(int) $r->immobile_id] = (int) $r->saldo;
            }
        }

        return $esito;
    }

    /**
     * Le quote di tutte le rate dei piani dati, emesse o no, per persona, gestione del piano e unità: la spesa dell'esercizio
     * (`RataQuote::componenti()`, già al netto del già versato), la sua parte personale (`RataQuote::partiAdPersonam`, con il segno), il riporto
     * da esercizi precedenti; e le stesse cifre delle sole quote **non ancora emesse** alla data D, con la regola di «emessa alla data» della
     * lettura per persona e di {@see quoteDeiPiani()}. Le quote si leggono una rata alla volta, a blocchi di mille, con le sole colonne che
     * servono; il registro del riparto per le quote senza la chiave della parte personale si legge una volta sola, la prima che serve.
     *
     * @param  list<int>  $pianiIds
     * @return array<int, array<int, array<int, array{spesa:int, personale:int, riporto:int, spesa_non_emessa:int, personale_non_emessa:int, riporto_non_emesso:int}>>>
     *     persona => gestione => unità => cifre
     */
    public function quoteDeiPianiPerUnita(int $condominioId, array $pianiIds, ?string $alla = null): array
    {
        $alla = Scadenza::giorno($alla ?? DateHelper::oggiUtente());
        $dopo = CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');
        $rate = $pianiIds === [] ? collect() : DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->where('piani_rate.condominio_id', $condominioId)
            ->whereIn('rate.piano_rate_id', $pianiIds)->orderBy('rate.id')->pluck('piani_rate.gestione_id', 'rate.id');
        $vuoto = ['spesa' => 0, 'personale' => 0, 'riporto' => 0, 'spesa_non_emessa' => 0, 'personale_non_emessa' => 0, 'riporto_non_emesso' => 0];
        $esito = [];
        $registro = null;
        foreach ($rate->keys() as $rataId) {
            [$emesse] = $this->emesseAllaData([(int) $rataId], $dopo);
            \App\Models\Gestionale\RataQuote::query()->where('rata_id', (int) $rataId)->whereNotNull('anagrafica_id')
                ->select(['id', 'rata_id', 'anagrafica_id', 'immobile_id', 'importo', 'regole_calcolo'])
                ->chunkById(1000, function ($quote) use (&$esito, &$registro, $emesse, $rate, $vuoto, $pianiIds) {
                if ($registro === null && $quote->contains(fn ($q) => $q->immobile_id !== null && ! array_key_exists('addebito_diretto', (array) ((is_string($q->regole_calcolo) ? json_decode($q->regole_calcolo, true) : $q->regole_calcolo)['importi'] ?? [])))) {
                    $registro = \App\Models\Gestionale\RataQuote::registroAdPersonam(array_map('intval', $pianiIds), conRicostruzione: true);
                }
                $personali = \App\Models\Gestionale\RataQuote::partiAdPersonam($quote, $registro ?? [], true);
                foreach ($quote as $q) {
                    ['spesa' => $spesa, 'riporto' => $riporto] = $q->componenti();
                    $personale = $personali[(int) $q->id] ?? 0;
                    $persona = (int) $q->anagrafica_id;
                    $gestione = (int) $rate[(int) $q->rata_id];
                    $immobile = (int) $q->immobile_id;
                    $e = &$esito[$persona][$gestione][$immobile];
                    $e ??= $vuoto;
                    $e['spesa'] += $spesa;
                    $e['personale'] += $personale;
                    $e['riporto'] += $riporto;
                    if (! isset($emesse[self::chiave($q->anagrafica_id, $q->immobile_id, $q->rata_id)])) {
                        $e['spesa_non_emessa'] += $spesa;
                        $e['personale_non_emessa'] += $personale;
                        $e['riporto_non_emesso'] += $riporto;
                    }
                    unset($e);
                }
                });
        }

        return $esito;
    }

    /**
     * @param list<int>|null $anagraficheIds
     * @param array<int, array<int, array<int, int>>>|null $anticipiPer se dato, riceve gli anticipi anche per persona, gestione e unità (0 se mancano)
     */
    private function leggi(int $condominioId, string $alla, ?int $gestioneId, ?array $anagraficheIds, ?array &$anticipiPer = null): array
    {
        $dopo = CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');

        // Le righe con la rata per (mastro, persona, unità, rata); quelle senza rata anche per gestione. Solo le chiavi a saldo diverso da zero.
        $righe = $this->righeSommate($condominioId, $dopo, $anagraficheIds, true)->concat($this->righeSommate($condominioId, $dopo, $anagraficheIds, false));

        // Le quote che una chiusura dell'esercizio ha portato nel nuovo (1.13.0-beta.3): la correzione al netto del giornale, che non ha ancora le scritture
        // di chiusura ({@see CorrezioneDelRiporto}). Prima del giorno del riporto non c'è.
        $portate = (new CorrezioneDelRiporto)->quote($condominioId, $alla, $anagraficheIds);
        $rataIds = $righe->pluck('rata_id')->merge($portate->pluck('rata_id'))->filter()->unique()->values()->all();
        $rate = $rataIds === [] ? collect() : DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->whereIn('rate.id', $rataIds)
            ->get(['rate.id', 'rate.numero_rata', 'rate.data_scadenza', 'rate.piano_rate_id', 'piani_rate.gestione_id', 'piani_rate.metodo_distribuzione', 'piani_rate.regole_rate', 'piani_rate.esercizio_id as esercizio_del_piano'])
            ->keyBy('id');

        [$emesse, $tipi] = $this->emesseAllaData($rataIds, $dopo, $anagraficheIds);

        $gruppi = [];
        $anticipi = [];
        foreach ($righe as $r) {
            $rata = $r->rata_id !== null ? $rate->get($r->rata_id) : null;
            $gestione = $rata !== null ? (int) $rata->gestione_id : ($r->gestione_id !== null ? (int) $r->gestione_id : null);
            if ($gestioneId !== null && $gestione !== $gestioneId) {
                continue;
            }
            $persona = (int) $r->anagrafica_id;
            if ($r->ruolo === 'anticipi_condomini') {
                $anticipi[$persona] = ($anticipi[$persona] ?? 0) + (int) $r->dovuto - (int) $r->versato;
                if ($anticipiPer !== null) {
                    $anticipiPer[$persona][$gestione ?? 0][(int) $r->immobile_id] = ($anticipiPer[$persona][$gestione ?? 0][(int) $r->immobile_id] ?? 0) + (int) $r->dovuto - (int) $r->versato;
                }

                continue;
            }
            $k = self::chiave($r->anagrafica_id, $r->immobile_id, $r->rata_id);
            // Le righe senza rata di due gestioni restano due gruppi: la chiave porta anche la gestione.
            $kg = $r->rata_id === null ? $k . '|' . ($gestione ?? '') : $k;
            $gruppi[$persona][$kg] ??= ['chiave' => $k, 'rata' => $rata, 'rata_id' => $r->rata_id === null ? null : (int) $r->rata_id,
                'immobile_id' => $r->immobile_id === null ? null : (int) $r->immobile_id, 'gestione_id' => $gestione, 'dovuto' => 0, 'versato' => 0];
            $gruppi[$persona][$kg]['dovuto'] += (int) $r->dovuto;
            $gruppi[$persona][$kg]['versato'] += (int) $r->versato;
        }
        $this->sommaLeQuotePortate($gruppi, $portate, $rate, $gestioneId);

        $pregressi = $this->pregressi($gruppi, $emesse, $tipi);

        $persone = array_unique([...array_keys($gruppi), ...array_keys($anticipi)]);
        $crediti = $this->creditoDi($condominioId, $alla, $gestioneId, $anagraficheIds);
        if ($alla === DateHelper::oggiUtente()) {
            $persone = array_unique([...$persone, ...array_keys(array_filter($crediti, fn ($c) => $c['totale'] > 0))]);
        }

        $esito = [];
        foreach ($persone as $persona) {
            $l = $this->vuota($persona, $alla, $crediti[$persona] ?? $this->nessunCredito($alla));
            foreach ($gruppi[$persona] ?? [] as $g) {
                $k = $g['chiave'];
                if ($g['rata'] !== null && isset($emesse[$k])) {
                    $scadenza = Scadenza::giorno($g['rata']->data_scadenza);
                    // Il netto della chiave: il giornale più la correzione del riporto (zero se nessuna quota è stata portata nel nuovo esercizio).
                    $netto = $g['dovuto'] - $g['versato'] + $g['correzione'];
                    $residuo = max(0, $netto);
                    $scaduta = Scadenza::scaduta($scadenza, $alla);
                    $pregresso = $pregressi['origini'][$k] ?? null;
                    // La parte di pregresso dentro una rata ordinaria: il versamento paga prima il debito più vecchio.
                    $inRata = (int) ($pregressi['parte_nella_rata'][$k] ?? 0);
                    $pregressoResiduo = $inRata > 0 ? min($residuo, max(0, $inRata - $g['versato'] - $g['riportato'])) : 0;
                    // Un pregresso senza un numero di giorni (un esercizio, prima del primo, non dichiarata): la lettura non dice un'età.
                    $giorni = $pregresso !== null && ! OriginePregresso::haGiorni($pregresso['origine']) && $scaduta
                        ? null
                        : Scadenza::giorniDiRitardo($scadenza, $alla);
                    $l['rate'][] = [
                        'rata_id' => $g['rata_id'], 'immobile_id' => $g['immobile_id'], 'numero_rata' => (int) $g['rata']->numero_rata,
                        'piano_rate_id' => (int) $g['rata']->piano_rate_id, 'gestione_id' => $g['gestione_id'], 'scadenza' => $scadenza,
                        'dovuto' => $g['dovuto'], 'versato' => $g['versato'], 'residuo' => $residuo, 'credito' => max(0, -$netto),
                        // Quanto della rata la chiusura ha portato nel saldo del nuovo esercizio: non è versato, e non è più da pagare.
                        'riportato' => $g['riportato'],
                        'scaduta' => $scaduta, 'giorni_ritardo' => $giorni,
                        'pregresso' => $pregresso, 'pregresso_nella_rata' => isset($pregressi['nella_rata'][$k]),
                        'pregresso_in_rata' => $inRata, 'pregresso_residuo' => $pregressoResiduo,
                        'pregresso_della_rata' => $pregressoResiduo > 0 ? ($pregressi['origini_nella_rata'][$k] ?? ['origine' => OriginePregresso::NON_DICHIARATA, 'esercizio' => null]) : null,
                    ];
                } else {
                    $l['non_emesse'][] = [
                        'rata_id' => $g['rata_id'], 'immobile_id' => $g['immobile_id'], 'numero_rata' => $g['rata'] !== null ? (int) $g['rata']->numero_rata : null,
                        'gestione_id' => $g['gestione_id'], 'dovuto' => $g['dovuto'], 'versato' => $g['versato'], 'saldo' => $g['dovuto'] - $g['versato'] + $g['correzione'],
                        'riportato' => $g['riportato'],
                    ];
                }
            }
            usort($l['rate'], fn ($a, $b) => [$a['scadenza'], $a['numero_rata'], $a['immobile_id'] ?? 0] <=> [$b['scadenza'], $b['numero_rata'], $b['immobile_id'] ?? 0]);
            $l['anticipi'] = $anticipi[$persona] ?? 0;
            $l['totali'] = self::totaliDi($l);
            $esito[$persona] = $l;
        }

        return $esito;
    }

    /**
     * Somma ai gruppi del giornale la correzione delle quote portate nel nuovo esercizio (1.13.0-beta.3), e toglie i gruppi che con la correzione tornano a zero:
     * una chiave a zero non c'è più, come per le chiavi del giornale. I gruppi che il giornale non ha (una quota mai emessa e senza acconti) nascono qui, con
     * dovuto e versato a zero, perché uno storno dopo il riporto può riaprirne una parte. Ogni gruppo ha `correzione` e `riportato` (la parte portata delle
     * quote emesse: quella che le righe della rata dicono come «riportata», e che nel pregresso conta come già pagata).
     *
     * @param array<int, array<string, array<string,mixed>>> $gruppi
     */
    private function sommaLeQuotePortate(array &$gruppi, \Illuminate\Support\Collection $portate, \Illuminate\Support\Collection $rate, ?int $gestioneId): void
    {
        foreach ($gruppi as $persona => $chiavi) {
            foreach ($chiavi as $kg => $g) {
                $gruppi[$persona][$kg]['correzione'] = 0;
                $gruppi[$persona][$kg]['riportato'] = 0;
            }
        }
        if ($portate->isEmpty()) {
            return;
        }
        foreach ($portate as $q) {
            $rata = $rate->get($q->rata_id);
            $gestione = $rata !== null ? (int) $rata->gestione_id : null;
            if ($rata === null || ($gestioneId !== null && $gestione !== $gestioneId)) {
                continue;
            }
            // Una quota emessa senza righe di giornale sulla sua chiave è a saldo zero: non c'è niente da correggere, e un credito finto non nasce.
            if ($q->emessa && ! isset($gruppi[$q->anagrafica_id][$q->chiave])) {
                continue;
            }
            if ($q->correzione === 0 && ! isset($gruppi[$q->anagrafica_id][$q->chiave])) {
                continue; // mai emessa e riportata per intero: la chiave non c'è, come prima del riporto
            }
            $gruppi[$q->anagrafica_id][$q->chiave] ??= ['chiave' => $q->chiave, 'rata' => $rata, 'rata_id' => $q->rata_id, 'immobile_id' => $q->immobile_id,
                'gestione_id' => $gestione, 'dovuto' => 0, 'versato' => 0, 'correzione' => 0, 'riportato' => 0];
            $gruppi[$q->anagrafica_id][$q->chiave]['correzione'] += $q->correzione;
            if ($q->emessa) {
                $gruppi[$q->anagrafica_id][$q->chiave]['riportato'] += $q->riportato;
            }
        }
        foreach ($gruppi as $persona => $chiavi) {
            foreach ($chiavi as $kg => $g) {
                if ($g['correzione'] !== 0 && $g['dovuto'] - $g['versato'] + $g['correzione'] === 0) {
                    unset($gruppi[$persona][$kg]);
                }
            }
            if ($gruppi[$persona] === []) {
                unset($gruppi[$persona]);
            }
        }
    }

    /**
     * Emessa entro D: la quota (rata, persona, unità) ha la sua scrittura di emissione con data ≤ D. Con il tipo di ogni quota: una chiave fatta di sole
     * quote di saldi è un pregresso. Una regola sola per «emessa alla data», per la lettura per persona e per le quote dei piani. Con le persone date,
     * solo le loro quote: la chiave porta la persona, e la lettura di un gruppo non legge le quote degli altri.
     *
     * @param  list<int>  $rataIds
     * @param  list<int>|null  $anagraficheIds
     * @return array{0: array<string,true>, 1: array<string, array<int,string>>}
     */
    private function emesseAllaData(array $rataIds, string $dopo, ?array $anagraficheIds = null): array
    {
        $emesse = [];
        $tipi = [];
        if ($rataIds !== []) {
            foreach (DB::table('rate_quote as q')
                ->leftJoin('scritture_contabili as em', 'em.id', '=', 'q.scrittura_contabile_id')
                ->whereIn('q.rata_id', $rataIds)
                ->when($anagraficheIds !== null, fn ($q) => $q->whereIn('q.anagrafica_id', $anagraficheIds))
                ->get(['q.id', 'q.rata_id', 'q.anagrafica_id', 'q.immobile_id', 'q.tipo', 'em.deleted_at', 'em.tipo_movimento', 'em.data_competenza']) as $q) {
                $k = self::chiave($q->anagrafica_id, $q->immobile_id, $q->rata_id);
                $tipi[$k][(int) $q->id] = (string) $q->tipo;
                $tipo = $q->tipo_movimento instanceof \BackedEnum ? $q->tipo_movimento->value : $q->tipo_movimento;
                if ($q->data_competenza !== null && $q->deleted_at === null && $tipo === 'emissione_rata' && substr((string) $q->data_competenza, 0, 10) < $dopo) {
                    $emesse[$k] = true;
                }
            }
        }

        return [$emesse, $tipi];
    }

    /**
     * Le quote delle rate dei piani dati, alla data D, per gestione (la gestione del piano), con il pregresso a parte: le chiavi di sole quote di saldi.
     * Stessi predicati della lettura per persona: emessa alla data D (`emesseAllaData`), le righe del mastro dei condòmini con la persona e la rata, di
     * scritture non cancellate con data ≤ D, di tutti gli esercizi. Le chiavi a zero **non** si scartano: servono le emesse e le pagate.
     *
     * - emesse: il DARE delle scritture di emissione;
     * - non pagate: il residuo di ogni chiave, max(0, dare − avere), lordo come nella lettura per persona (il credito di un'altra rata non lo riduce);
     * - crediti sulle rate: max(0, avere − dare) di ogni chiave;
     * - riportate: ciò che una chiusura dell'esercizio ha portato nel saldo del nuovo (la parte non pagata delle quote emesse), dal giorno del riporto. Non è
     *   pagato né da pagare: emesse = pagate + non pagate + riportate − crediti + credito riportato;
     * - pagate (versate o compensate): emesse − non pagate + crediti, cioè quanto chiude le quote, in cassa o con un credito (il credito riportato chiuso
     *   all'emissione, una compensazione): quanto di questo è passato dalla cassa lo dice il registro di contabilità, non la chiave;
     * - credito riportato: sulle chiavi del pregresso, l'avere scritto dall'emissione oltre il suo dare (il credito di un esercizio prima, chiuso in
     *   avere sulla rata 0), per la parte non ancora usata (non oltre il credito che la chiave ha ancora): non chiude nessuna quota, quindi non è fra le
     *   pagate; è un termine suo, e emesse = pagate + non pagate − crediti + credito riportato;
     * - scadute: il residuo delle rate con la scadenza prima di D;
     * - emesse altrove: il DARE delle scritture di emissione scritte in un esercizio diverso da `$esercizioId` (una rata del piano emessa nell'esercizio dopo).
     *
     * Una chiave ordinaria con un debito di prima dentro la rata (il pregresso nella prima rata o in tutte, `regole_calcolo.importi.saldo_usato` positivo) si
     * divide: la parte di prima va nel pregresso, il resto nelle quote. Il versato paga prima il debito più vecchio: il non pagato del pregresso è
     * max(0, parte − avere), non oltre il residuo della chiave; i crediti sulla rata restano alle quote. Un credito di prima dentro la rata non si divide: ha
     * ridotto le quote dell'esercizio.
     *
     * @param  list<int>  $pianiIds
     * @param  list<int>|null  $soloRate  se dato, le sole rate di questi piani con questi id (le due parti del piano degli addebiti)
     * @return array<int, array{quote: array<string,int>, pregresso: array<string,int>}>  per gestione
     */
    public function quoteDeiPiani(int $condominioId, array $pianiIds, ?string $alla = null, ?int $esercizioId = null, ?array $soloRate = null): array
    {
        $alla = Scadenza::giorno($alla ?? DateHelper::oggiUtente());
        $dopo = CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');
        $rate = $pianiIds === [] ? collect() : DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->whereIn('rate.piano_rate_id', $pianiIds)->when($soloRate !== null, fn ($q) => $q->whereIn('rate.id', $soloRate ?: [0]))
            ->get(['rate.id', 'rate.data_scadenza', 'piani_rate.gestione_id', 'piani_rate.metodo_distribuzione', 'piani_rate.regole_rate'])->keyBy('id');
        if ($rate->isEmpty()) {
            return [];
        }
        [$emesse, $tipi] = $this->emesseAllaData($rate->keys()->map(fn ($id) => (int) $id)->all(), $dopo);
        $parti = $this->partiDiPrimaNelleRate($tipi, $emesse, $rate);
        // Ciò che la chiusura dell'esercizio ha portato nel nuovo, per le quote emesse: non è più da pagare, e non è pagato (1.13.0-beta.3).
        $portata = [];
        foreach ((new CorrezioneDelRiporto)->quote($condominioId, $alla, null, $rate->keys()->map(fn ($id) => (int) $id)->all()) as $q) {
            if ($q->emessa) {
                $portata[$q->chiave] = ($portata[$q->chiave] ?? 0) + $q->riportato;
            }
        }

        $chiavi = [];
        foreach (DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')
            ->where('sc.condominio_id', $condominioId)
            ->where('sc.data_competenza', '<', $dopo)
            ->where('cc.ruolo', 'crediti_condomini')
            ->whereNotNull('rs.anagrafica_id')
            ->whereIn('rs.rata_id', $rate->keys()->all())
            ->groupBy('rs.anagrafica_id', 'rs.immobile_id', 'rs.rata_id', 'sc.tipo_movimento', 'sc.esercizio_id')
            ->select('rs.anagrafica_id', 'rs.immobile_id', 'rs.rata_id', 'sc.tipo_movimento', 'sc.esercizio_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE 0 END) as dare")
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE 0 END) as avere")
            ->get() as $r) {
            $k = self::chiave($r->anagrafica_id, $r->immobile_id, $r->rata_id);
            $chiavi[$k] ??= ['rata_id' => (int) $r->rata_id, 'dare' => 0, 'avere' => 0, 'emesse' => 0, 'avere_emissione' => 0, 'emesse_altrove' => 0];
            $tipo = (string) $r->tipo_movimento;
            $chiavi[$k]['dare'] += (int) $r->dare;
            $chiavi[$k]['avere'] += (int) $r->avere;
            if ($tipo === 'emissione_rata') {
                $chiavi[$k]['emesse'] += (int) $r->dare;
                $chiavi[$k]['avere_emissione'] += (int) $r->avere;
                if ($esercizioId !== null && (int) $r->esercizio_id !== $esercizioId) {
                    $chiavi[$k]['emesse_altrove'] += (int) $r->dare;
                }
            }
        }

        $vuoto = ['emesse' => 0, 'pagate' => 0, 'non_pagate' => 0, 'riportate' => 0, 'scadute' => 0, 'crediti' => 0, 'credito_riportato' => 0, 'emesse_altrove' => 0, 'emesse_scadute' => 0];
        $esito = [];
        foreach ($chiavi as $k => $c) {
            if (! isset($emesse[$k])) {
                continue;
            }
            $rata = $rate[$c['rata_id']];
            $gestione = (int) $rata->gestione_id;
            $riga = ($tipi[$k] ?? []) !== [] && count(array_filter($tipi[$k], fn ($t) => $t !== 'saldo_iniziale')) === 0 ? 'pregresso' : 'quote';
            $esito[$gestione] ??= ['quote' => $vuoto, 'pregresso' => $vuoto];
            $portataQui = (int) ($portata[$k] ?? 0);
            // Con la quota portata nel nuovo esercizio il netto è quello del giornale meno la parte portata: è come se fosse stata versata, ma non lo è
            // (le «pagate» non la comprendono, le «riportate» la dicono).
            $c['avere'] += $portataQui;
            $residuo = max(0, $c['dare'] - $c['avere']);
            $credito = max(0, $c['avere'] - $c['dare']);
            // Il credito riportato non ancora usato: quello scritto dall'emissione oltre il suo dare, fino al credito che la chiave ha ancora. Usato dopo
            // l'emissione (una compensazione su un'altra rata), esce dalla chiave e le pagate lo contano dove ha chiuso una quota.
            $riportato = $riga === 'pregresso' ? min($credito, max(0, $c['avere_emissione'] - $c['emesse'])) : 0;
            $pagate = $c['emesse'] - $residuo + $credito - $riportato - $portataQui;
            $scaduta = Scadenza::scaduta(Scadenza::giorno($rata->data_scadenza), $alla);
            // La parte di prima dentro una rata ordinaria: al pregresso, con il versato che la paga per prima.
            $parte = $riga === 'quote' ? min(max(0, $parti[$k] ?? 0), $c['emesse']) : 0;
            if ($parte > 0) {
                $nonPagataParte = min($residuo, max(0, $parte - $c['avere']));
                $altroveParte = min($parte, $c['emesse_altrove']);
                $p = &$esito[$gestione]['pregresso'];
                $p['emesse'] += $parte;
                $p['non_pagate'] += $nonPagataParte;
                $p['pagate'] += $parte - $nonPagataParte;
                $p['emesse_altrove'] += $altroveParte;
                if ($scaduta) {
                    $p['scadute'] += $nonPagataParte;
                    $p['emesse_scadute'] += $parte;
                }
                unset($p);
                $c['emesse'] -= $parte;
                $c['emesse_altrove'] -= $altroveParte;
                $residuo -= $nonPagataParte;
                $pagate -= $parte - $nonPagataParte;
            }
            $e = &$esito[$gestione][$riga];
            $e['emesse'] += $c['emesse'];
            $e['non_pagate'] += $residuo;
            $e['crediti'] += $credito;
            $e['pagate'] += $pagate;
            $e['riportate'] += $portataQui;
            $e['credito_riportato'] += $riportato;
            $e['emesse_altrove'] += $c['emesse_altrove'];
            if ($scaduta) {
                $e['scadute'] += $residuo;
                // Le quote emesse delle rate scadute: la base della parte non versata delle rate già scadute.
                $e['emesse_scadute'] += $c['emesse'];
            }
            unset($e);
        }

        return $esito;
    }

    /**
     * Il piano mette una parte dei saldi degli anni prima anche nelle rate ordinarie, dopo la rata 0. Con il metodo di una volta, «prima rata» o «tutte le
     * rate». Con le due regole, una per i debiti e una per i crediti (`regole_rate.pregresso`, PR 86, Coda 782), quando una delle due non è la rata 0:
     * `metodo_distribuzione` lì dice la sola regola dei debiti. Il caso: debiti nella rata 0 e crediti «A esaurimento»; il metodo è «rata 0», e il credito di
     * € 50,00 che ha ridotto la rata 1 restava senza il segno «credito di prima» in «Posizioni dei condòmini».
     */
    private static function conPregressoNelleRate(object $rata): bool
    {
        $regole = $rata->regole_rate ?? null;
        $regole = is_string($regole) ? (json_decode($regole, true) ?: []) : (array) $regole;
        if (isset($regole['pregresso'])) {
            return ($regole['pregresso']['debiti']['modo'] ?? 'rata_zero') !== 'rata_zero' || ($regole['pregresso']['crediti']['modo'] ?? 'rata_zero') !== 'rata_zero';
        }

        return in_array($rata->metodo_distribuzione ?? null, ['prima_rata', 'tutte_rate'], true);
    }

    /**
     * La parte di prima dentro le rate ordinarie dei piani con il pregresso nella prima rata o in tutte ({@see self::conPregressoNelleRate()}), per chiave emessa: la somma del saldo delle sue quote
     * (`regole_calcolo.importi.saldo_usato`, con il segno). Le regole si leggono a blocchi, solo per quelle chiavi.
     *
     * @param  array<string, array<int,string>>  $tipi
     * @param  array<string, true>  $emesse
     * @return array<string, int>
     */
    private function partiDiPrimaNelleRate(array $tipi, array $emesse, \Illuminate\Support\Collection $rate): array
    {
        $chiaveDi = [];
        foreach ($tipi as $k => $quote) {
            $rata = $rate->get((int) explode('|', $k)[2]);
            if (! isset($emesse[$k]) || $rata === null || ! self::conPregressoNelleRate($rata)
                || count(array_filter($quote, fn ($t) => $t !== 'saldo_iniziale')) === 0) {
                continue;
            }
            foreach (array_keys($quote) as $id) {
                $chiaveDi[$id] = $k;
            }
        }
        $parti = [];
        foreach (array_chunk(array_keys($chiaveDi), max(1, self::$bloccoRegole)) as $blocco) {
            foreach (DB::table('rate_quote')->whereIn('id', $blocco)->pluck('regole_calcolo', 'id') as $id => $r) {
                $r = is_string($r) ? (json_decode($r, true) ?: []) : (array) $r;
                $usato = (int) ($r['importi']['saldo_usato'] ?? 0);
                if ($usato !== 0) {
                    $parti[$chiaveDi[$id]] = ($parti[$chiaveDi[$id]] ?? 0) + $usato;
                }
            }
        }

        return $parti;
    }

    /**
     * Le righe del giornale sui due mastri della persona, sommate nel database: con la rata, per (mastro, persona, unità, rata); senza,
     * anche per gestione. Solo le chiavi a saldo diverso da zero.
     *
     * @param list<int>|null $anagraficheIds
     */
    private function righeSommate(int $condominioId, string $dopo, ?array $anagraficheIds, bool $conRata): \Illuminate\Support\Collection
    {
        // «Minore del giorno dopo», come lo stato patrimoniale: su SQLite le DATE sono testo, con o senza l'ora.
        $colonne = $conRata ? ['cc.ruolo', 'rs.anagrafica_id', 'rs.immobile_id', 'rs.rata_id'] : ['cc.ruolo', 'rs.anagrafica_id', 'rs.immobile_id', 'sc.gestione_id'];

        return DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')
            ->where('sc.condominio_id', $condominioId)
            ->where('sc.data_competenza', '<', $dopo)
            ->whereIn('cc.ruolo', ['crediti_condomini', 'anticipi_condomini'])
            ->whereNotNull('rs.anagrafica_id')
            // Le scritture di chiusura non sono una posizione della persona, tranne sul conto degli anticipi (Coda 1078).
            ->where(fn ($q) => $q->whereNull('sc.chiusura_id')->orWhere('cc.ruolo', 'anticipi_condomini'))
            ->when($conRata, fn ($q) => $q->whereNotNull('rs.rata_id'), fn ($q) => $q->whereNull('rs.rata_id'))
            ->when($anagraficheIds !== null, fn ($q) => $q->whereIn('rs.anagrafica_id', $anagraficheIds))
            ->groupBy($colonne)
            ->havingRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE 0 END) <> SUM(CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE 0 END)")
            ->select($colonne)
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE 0 END) as dovuto")
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE 0 END) as versato")
            ->get()
            ->map(function ($r) use ($conRata) {
                $r->rata_id = $conRata ? $r->rata_id : null;
                $r->gestione_id = $conRata ? null : $r->gestione_id;

                return $r;
            });
    }

    /**
     * Le chiavi emesse di pregresso (tutte le loro quote sono quote di saldi) con la loro origine, letta dai saldi della quota; e le chiavi
     * ordinarie che portano anche una parte di pregresso (la rata dei piani con il pregresso nella prima rata o in tutte). Si leggono solo
     * le chiavi con un residuo: il pregresso a credito non ha un'età da dire. Delle chiavi ordinarie, anche la parte di pregresso con il segno (la somma del
     * saldo delle quote) e, per un debito di prima, la sua origine, letta come per le chiavi di soli saldi.
     *
     * @param array<int, array<string, array<string,mixed>>> $gruppi
     * @param array<string, true> $emesse
     * @param array<string, array<int,string>> $tipi
     * @return array{origini: array<string, array{origine:string, esercizio:?array{id:int, nome:string, data_inizio:?string, data_fine:?string}}>, nella_rata: array<string, true>,
     *     parte_nella_rata: array<string, int>, origini_nella_rata: array<string, array{origine:string, esercizio:?array<string,mixed>}>}
     */
    private function pregressi(array $gruppi, array $emesse, array $tipi): array
    {
        $diSaldi = [];
        $miste = [];
        $esercizioDelPiano = [];
        foreach ($gruppi as $chiavi) {
            foreach ($chiavi as $g) {
                $k = $g['chiave'];
                if ($g['rata'] === null || ! isset($emesse[$k]) || $g['dovuto'] - $g['versato'] + ($g['correzione'] ?? 0) <= 0 || ($tipi[$k] ?? []) === []) {
                    continue;
                }
                $esercizioDelPiano[$k] = isset($g['rata']->esercizio_del_piano) ? (int) $g['rata']->esercizio_del_piano : null;
                if (count(array_filter($tipi[$k], fn ($t) => $t !== 'saldo_iniziale')) === 0) {
                    $diSaldi[$k] = array_keys($tipi[$k]);
                } elseif (self::conPregressoNelleRate($g['rata'])) {
                    $miste[$k] = array_keys($tipi[$k]);
                }
            }
        }
        if ($diSaldi === [] && $miste === []) {
            return ['origini' => [], 'nella_rata' => [], 'parte_nella_rata' => [], 'origini_nella_rata' => []];
        }

        // Le regole di calcolo si leggono a blocchi, e di ogni quota si tiene solo ciò che serve: con il pregresso nella prima rata (il metodo di
        // serie) ogni chiave con un residuo ha le sue quote da guardare, e mille persone con dodici rate scadute erano 12.000 regole decodificate
        // insieme, il picco della lettura (circa 40 MB).
        $saldiPerQuota = [];
        $chiaveMista = [];
        foreach ($diSaldi as $ids) {
            foreach ($ids as $id) {
                $saldiPerQuota[$id] = [];
            }
        }
        foreach ($miste as $k => $ids) {
            foreach ($ids as $id) {
                $chiaveMista[$id] = $k;
            }
        }
        $nellaRata = [];
        $parteNellaRata = [];
        $saldiMisti = [];
        // L'origine si legge dai saldi a debito della quota: un saldo a credito (dell'unità, ripartito sulla persona) non ha un'età che faccia sottostimare
        // il ritardo, e la pagina dei saldi non lo fa dichiarare.
        $saldiADebito = function (array $r): array {
            $dettagli = $r['dettagli_saldo'] ?? [];
            $dettagli = isset($dettagli['saldo_origine_id']) ? [$dettagli] : (array) $dettagli;
            $ids = [];
            foreach ($dettagli as $d) {
                if (is_array($d) && isset($d['saldo_origine_id']) && (! isset($d['importo_originale']) || (int) $d['importo_originale'] > 0)) {
                    $ids[] = (int) $d['saldo_origine_id'];
                }
            }

            return $ids;
        };
        foreach (array_chunk([...array_keys($saldiPerQuota), ...array_keys($chiaveMista)], max(1, self::$bloccoRegole)) as $blocco) {
            foreach (DB::table('rate_quote')->whereIn('id', $blocco)->pluck('regole_calcolo', 'id') as $id => $r) {
                $r = is_string($r) ? (json_decode($r, true) ?: []) : (array) $r;
                if (isset($chiaveMista[$id])) {
                    $usato = (int) ($r['importi']['saldo_usato'] ?? 0);
                    if ($usato !== 0) {
                        $k = $chiaveMista[$id];
                        $nellaRata[$k] = true;
                        $parteNellaRata[$k] = ($parteNellaRata[$k] ?? 0) + $usato;
                        if ($usato > 0) {
                            $saldiMisti[$k] = [...($saldiMisti[$k] ?? []), ...$saldiADebito($r)];
                        }
                    }

                    continue;
                }
                array_push($saldiPerQuota[$id], ...$saldiADebito($r));
            }
        }

        $saldiDi = [];
        foreach ($diSaldi as $k => $ids) {
            $saldiDi[$k] = array_merge([], ...array_map(fn ($id) => $saldiPerQuota[$id], $ids));
        }
        // Le chiavi ordinarie con un debito di prima: la sua origine, come quella delle chiavi di soli saldi.
        foreach ($parteNellaRata as $k => $parte) {
            if ($parte > 0) {
                $saldiDi['misto:' . $k] = $saldiMisti[$k] ?? [];
            }
        }
        $tuttiSaldi = array_values(array_unique(array_merge([], ...array_values($saldiDi))));
        $saldi = $tuttiSaldi === [] ? collect() : DB::table('saldi as s')->leftJoin('esercizi as e', 'e.id', '=', 's.esercizio_origine_id')
            ->leftJoin('esercizi as proprio', 'proprio.id', '=', 's.esercizio_id')
            ->whereIn('s.id', $tuttiSaldi)
            ->get(['s.id', 's.origine_dichiarata', 'e.id as esercizio_id', 'e.nome as esercizio_nome', 'e.data_inizio', 'e.data_fine', 's.subentro_id', 's.passaggio_id',
                'proprio.id as proprio_id', 'proprio.nome as proprio_nome', 'proprio.data_inizio as proprio_inizio', 'proprio.data_fine as proprio_fine'])
            ->keyBy('id');
        $esercizioInParole = fn ($id, $nome, $inizio, $fine) => ['id' => (int) $id, 'nome' => (string) $nome,
            'data_inizio' => $inizio === null ? null : Scadenza::giorno($inizio), 'data_fine' => $fine === null ? null : Scadenza::giorno($fine)];

        $origini = [];
        $originiNellaRata = [];
        foreach ($saldiDi as $k => $ids) {
            $voci = [];
            $delPiano = $esercizioDelPiano[str_starts_with($k, 'misto:') ? substr($k, 6) : $k] ?? null;
            foreach (array_unique($ids) as $id) {
                $s = $saldi->get($id);
                if ($s === null) {
                    $voci[] = ['origine' => null, 'esercizio' => null];
                } elseif ($s->origine_dichiarata === null && ($s->subentro_id !== null || $s->passaggio_id !== null) && $s->proprio_id !== null && $delPiano !== null
                    && (int) $s->proprio_id !== $delPiano) {
                    // Decisione 1222 (2): il conguaglio di un passaggio scritto nell'esercizio della vendita, e preso dal piano di un altro esercizio, porta
                    // quell'esercizio come origine, come la coppia che `Saldo::doveScriveIlPassaggio` scrive nell'in corso con l'origine dichiarata: lo stesso
                    // fatto non ha due etichette secondo il giorno in cui è registrato. Gli altri saldi senza la voce restano «origine non dichiarata».
                    $voci[] = ['origine' => OriginePregresso::ESERCIZIO, 'esercizio' => $esercizioInParole($s->proprio_id, $s->proprio_nome, $s->proprio_inizio, $s->proprio_fine)];
                } else {
                    $voci[] = ['origine' => $s->origine_dichiarata, 'esercizio' => $s->esercizio_id === null ? null
                        : $esercizioInParole($s->esercizio_id, $s->esercizio_nome, $s->data_inizio, $s->data_fine)];
                }
            }
            if (str_starts_with($k, 'misto:')) {
                $originiNellaRata[substr($k, 6)] = OriginePregresso::piuVecchia($voci);
            } else {
                $origini[$k] = OriginePregresso::piuVecchia($voci);
            }
        }

        return ['origini' => $origini, 'nella_rata' => $nellaRata, 'parte_nella_rata' => $parteNellaRata, 'origini_nella_rata' => $originiNellaRata];
    }

    /**
     * I totali di una persona dalle sue righe. Pubblica per chi cambia le righe dopo la lettura: «Rate scadute» con il debito ereditato (decisione 493 (12),
     * {@see \App\Services\Gestionale\Accessori\DebitoEreditato::sullaLettura()}).
     *
     * @return array<string,mixed>
     */
    public static function totaliDi(array $l): array
    {
        $fasce = Scadenza::FASCE;
        $scaduto = 0;
        $ritardo = 0;
        $nonNota = false;
        foreach ($l['rate'] as $r) {
            if ($r['residuo'] > 0 && $r['scaduta']) {
                $scaduto += $r['residuo'];
                // La rata mista: la parte di un debito di prima ancora da pagare (pagata per prima) ha l'età della sua origine, come nel § 10 dei crediti
                // per anzianità (`PosizioniDeiCondomini::crediti`); il resto ha quella della rata. Il residuo può essere sceso dopo la lettura (il debito
                // ereditato): la parte di prima non va oltre.
                $diPrima = min((int) $r['residuo'], (int) ($r['pregresso_residuo'] ?? 0));
                if ($diPrima > 0 && ! OriginePregresso::haGiorni((string) ($r['pregresso_della_rata']['origine'] ?? OriginePregresso::NON_DICHIARATA))) {
                    $fasce['oltre_90'] += $diPrima;
                    $nonNota = true;
                    if ($r['residuo'] === $diPrima) {
                        continue;
                    }
                    $r['residuo'] -= $diPrima;
                }
                if ($r['giorni_ritardo'] === null) {
                    // Il pregresso senza un numero di giorni: «oltre 90 giorni», la cifra che non sottostima; il ritardo più vecchio non lo conta.
                    $fasce['oltre_90'] += $r['residuo'];
                    $nonNota = true;

                    continue;
                }
                $fasce[Scadenza::fascia($r['giorni_ritardo'])] += $r['residuo'];
                $ritardo = max($ritardo, $r['giorni_ritardo']);
            }
        }
        $emesso = (int) array_sum(array_column($l['rate'], 'residuo'));
        $crediti = (int) array_sum(array_column($l['rate'], 'credito'));
        $nonEmesse = (int) array_sum(array_column($l['non_emesse'], 'saldo'));

        return [
            'emesso_non_pagato' => $emesso,
            'crediti' => $crediti,
            'scaduto' => $scaduto,
            'fasce' => $fasce,
            'ritardo_massimo' => $ritardo,
            'anzianita_non_nota' => $nonNota,
            'non_emesse' => $nonEmesse,
            'anticipi' => $l['anticipi'],
            'netto' => $emesso - $crediti + $nonEmesse + $l['anticipi'],
        ];
    }

    private function vuota(int $anagraficaId, string $alla, ?array $credito): array
    {
        $l = ['anagrafica_id' => $anagraficaId, 'alla' => $alla, 'rate' => [], 'non_emesse' => [], 'anticipi' => 0, 'credito_disponibile' => $credito];
        $l['totali'] = self::totaliDi($l);

        return $l;
    }

    /**
     * Il credito disponibile di oggi, per persona; vuoto per una data passata.
     *
     * @return array<int, array{totale:int, per_gestione:array<int,int>}>
     */
    private function creditoDi(int $condominioId, string $alla, ?int $gestioneId, ?array $anagraficheIds): array
    {
        if ($alla !== DateHelper::oggiUtente()) {
            return [];
        }
        $esito = [];
        foreach ($this->crediti->disponibilePerGestione($condominioId, $anagraficheIds) as $persona => $perGestione) {
            $perGestione = array_filter($perGestione, fn ($c, $g) => $c > 0 && ($gestioneId === null || $g === $gestioneId), ARRAY_FILTER_USE_BOTH);
            $esito[$persona] = ['totale' => (int) array_sum($perGestione), 'per_gestione' => $perGestione];
        }

        return $esito;
    }

    /** Oggi, una persona senza quote a credito ha un credito disponibile di zero; per una data passata il dato non c'è. */
    private function nessunCredito(string $alla): ?array
    {
        return $alla === DateHelper::oggiUtente() ? ['totale' => 0, 'per_gestione' => []] : null;
    }

    private static function chiave(mixed $anagraficaId, mixed $immobileId, mixed $rataId): string
    {
        return CorrezioneDelRiporto::chiave($anagraficaId, $immobileId, $rataId);
    }
}
