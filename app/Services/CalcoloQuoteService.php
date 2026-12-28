<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services;

use App\Enums\RuoloAnagraficaImmobile;
use App\Helpers\MoneyHelper;
use App\Models\Gestione;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\PianoRate;
use App\Enums\NaturaGestione;
use App\Exceptions\Gestionale\RichiedeDeliberaException;
use App\Models\Gestionale\CompetenzaCapitolo;
use App\Services\Gestionale\Esercizi\CoperturaPerEsercizio;
use App\Services\Riparto\EsitoCompetenza;
use App\Services\Riparto\GradinoCompetenza;
use App\Services\Riparto\RisolutoreCompetenza;
use App\Services\Riparto\RisolutoreTitolari;
use App\Services\Riparto\RuoloDellaVoce;
use App\Services\Riparto\UnitaMista;
use App\Services\Riparto\UsufruttoDelPassaggio;
use App\Support\InsiemePeriodi;
use App\Support\PeriodoCompetenza;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Servizio per il calcolo delle quote di spesa/entrata per ogni gestione.
 *
 * VERSION: 1.9.6 (CASCADE RESOLUTION + SCOPERTO BUCKET)
 *
 * =========================================================================
 * ARCHITETTURA DEL RULE ENGINE (Motore di Ripartizione)
 * =========================================================================
 * Livello 1: OVERRIDE STRUTTURALE (immobile_id NOT NULL su riga_fattura).
 * Livello 2: REGOLA NATURA SPESA (conto_id NOT NULL su riga_fattura).
 * Livello 3: FALLBACK LEGALE (Soggetto Pagatore).
 * Livello 4: PENNY-PERFECT ALGORITHM.
 */
class CalcoloQuoteService
{
    /** Le due nature della riga `netting` nel dettaglio (decisione 17), lette dal conguaglio del passaggio. */
    public const NETTING_DELLA_PERSONA = 'già versato della persona';
    public const NETTING_DELL_UNITA = 'già versato dell\'unità';

    /**
     * Quanto può mancare alla somma dei coefficienti prima che sia un difetto e non un
     * arrotondamento — espressa in frazione, cioè 0,0005 = 0,05 punti percentuali.
     *
     * ⚠️ **Non è zero, e la ragione è nella colonna.** `conto_tabella_millesimale.coefficiente`
     * è `decimal(5,2)`: tre platee in parti uguali sommano 99,99 e non si può scrivere meglio.
     * Con due decimali, N platee in parti uguali perdono al massimo N × 0,005 punti — quindi
     * questa soglia copre fino a **dieci** tabelle sullo stesso capitolo senza gridare.
     *
     * Vedi la nota estesa accanto alla guardia, in `distribuisciSuTabelle()`.
     */
    /**
     * Quanti **punti percentuali** possono mancare all'appello senza che sia un difetto.
     *
     * Espressa in punti e non in frazione di proposito: è l'unità in cui è scritta la colonna
     * `conto_tabella_millesimale.coefficiente` (`decimal(5,2)`), e il confronto fatto lì è esatto.
     * Nella prima stesura la soglia era `0.0005` in frazione e il confronto avveniva su una somma
     * di divisioni per 100: a **esattamente 99,95** — cioè il limite che questa costante dichiara
     * accettabile — l'esito dipendeva dal rumore in virgola mobile invece che da questa riga.
     */
    private const TOLLERANZA_COEFFICIENTI_PUNTI = 0.05;

    private ?Gestione $gestioneCorrente = null;
    /** Il tipo della gestione del piano da fatture che si calcola (`calcolaDaFattureStraordinarie`); nullo fuori di lì. */
    private ?string $tipoGestioneDelleFatture = null;
    /** @var array<int, \App\Models\Gestionale\SceltaSpesaSenzaPeriodo> a chi va la spesa di un'unità fuori dal periodo del piano, per riga di fattura */
    private array $scelteSpese = [];

    /** @var array<int, array<int, int>> chi paga quanto della spesa data a una persona nel piano, dopo le scelte dei passaggi, per riga di fattura */
    private array $spesePerPersona = [];
    /** @var list<array{riga_fattura_id: int, frase: string}> le scelte «chi indico io» la cui persona non è più titolare, lette in sola lettura */
    private array $scelteNonValide = [];
    private array $pivotOverrides = [];
    private ?\Carbon\Carbon $pianoRateCreatedAt = null;

    /**
     * Coda 438: l'esercizio del piano che si calcola, per il già versato. Valgono le righe di questo esercizio e quelle senza esercizio
     * (`ContributoVersato::valeNellEsercizio`, decisione 183.1). L'esercizio è quello che il programma legge per il piano, il salvato o il dedotto
     * (`esercizioDi`); senza un piano, o con un piano che non ne ha uno nemmeno dedotto, le sole righe senza esercizio.
     */
    private ?int $esercizioDelGiaVersato = null;

    /**
     * Coda 1001: l'esercizio con i cui importi si divide un capitolo senza tabelle fra le sue sottovoci (`ripartoFraIFigli`), la fotografia della decisione
     * 1122 se c'è, altrimenti `conti.importo` (`ImportoDellaVoce::delleVoci`). È l'esercizio del piano, o quello del consuntivo; nullo senza un piano.
     */
    private ?int $esercizioDegliImporti = null;

    /**
     * Coda 956 (decisioni 1281–1288): i millesimi dell'esercizio che si calcola, la fotografia di ciò che l'anno terminato divideva con le tabelle di allora
     * (`MillesimiDellEsercizio`). Il consuntivo ne ha sempre uno; il piano lo ha con l'esercizio del piano, e se quell'esercizio non ha niente fotografato
     * non cambia nulla. Il lettore legge una volta per calcolo, non una per voce. Nullo fuori dal calcolo.
     */
    private ?\App\Services\Gestionale\MillesimiDellEsercizio $millesimi = null;

    /**
     * Coda 956: quante tabelle aveva una voce nell'esercizio del piano che si legge senza dividere (`chiestoDalPiano`, `comeLaDivideIlMotore`), per le
     * sole voci fotografate: voce => numero. Le altre hanno `tabelle_millesimali_count`, quello di oggi. Vive solo dentro quelle due letture.
     *
     * @var array<int, int>
     */
    private array $tabelleDelleVociNelPiano = [];

    /**
     * Il piano che si calcola, per il già versato che gli altri piani della voce hanno già tolto (`nettingGiaVersato`, con
     * `QuotaDellaChiamata::dagliAltriPiani`); nullo senza un piano, per il piano dalle fatture straordinarie e per il consuntivo.
     */
    private ?PianoRate $pianoDelGiaVersato = null;

    /** Coda 483: il messaggio con cui la guardia del già versato fermerebbe la generazione, nella lettura che la fa girare senza fermarsi; null se non la ferma. */
    private ?string $nonSiGenera = null;

    /**
     * Il periodo di competenza del calcolo in corso: la base passata dal chiamante (`competenzaBase`),
     * raffinata per capitolo (`impostaCompetenzaPerConto`) o per fattura straordinaria. Da B2 (1.11.0-beta.31,
     * S4) governa `RisolutoreTitolari::attiviAlla()` (D7) e `pesiPerGiorni()` (D8); con `null` il calcolo
     * è atemporale e identico alla beta.30 (invariante 1). Progetto `subentro_e_competenza_temporale.md`, §4.
     */
    private PeriodoCompetenza|InsiemePeriodi|null $periodo = null;

    /**
     * B2 (1.11.0-beta.31, S4): **la competenza di base del calcolo**, o `null` per il calcolo atemporale
     * della beta.30. È ciò che il chiamante passa: per l'ordinario la cascata gestione → esercizio
     * (`RisolutoreCompetenza::perOrdinaria(null, …)`), per lo straordinario la data della delibera
     * (`perStraordinaria(null, null, $dataDelibera)`). Il motore la **raffina** da sé: per capitolo con i
     * tratti di `competenze_capitolo` (decisione 20), per fattura straordinaria con la competenza
     * dichiarata (decisione 11/12). `$periodo` qui sopra è il risultato di quel raffinamento, e cambia
     * conto per conto.
     */
    private ?EsitoCompetenza $competenzaBase = null;

    /** Il gradino della cascata che ha deciso `$periodo` per il conto in corso (`GradinoCompetenza`), o `null`. */
    private ?string $gradinoCorrente = null;

    /** `conto_id => id della riga di piano_rate_capitoli`, per leggere i tratti del capitolo (decisione 20). */
    private array $pivotCapitoloIds = [];

    /** Nello straordinario la competenza è per fattura e non per capitolo: il raffinamento per conto si spegne. */
    private bool $competenzaPerConto = true;

    /**
     * Dove la risoluzione **temporale** ha cambiato qualcosa rispetto a quella atemporale: un titolare
     * escluso dal periodo o un pro rata per giorni — e, dalla decisione 26 (1.11.0-beta.35), una pregressa
     * registrata senza periodo, che non cambia nessun titolare ma chiede la nota. È la base del cancello (2)
     * della decisione 14 e di `titolarita_alla` nelle quote (decisione 15).
     *
     * @var list<array<string,mixed>>
     */
    private array $destinatariCambiati = [];
    /** Sola lettura: una fattura straordinaria senza competenza né delibera è stata ripartita atemporale, e va detto. */
    private bool $competenzaNonRisolta = false;
    /** Straordinario: almeno una fattura ha avuto una competenza risolta (dichiarata o delibera). */
    private bool $competenzaRisoltaPerFattura = false;
    /**
     * Straordinario: il totale del piano per conto, sommato su tutte le competenze. Il netting del già
     * versato si applica in proporzione a «questa chiamata / nominale»: con due chiamate sullo stesso conto
     * (due fatture con competenze diverse) e `conti.importo` a zero o più basso della somma, senza questo
     * minimo la copertura si scontava per intero a ogni chiamata (verifica indipendente S4, critico).
     *
     * @var array<int, int> conto_id => centesimi
     */
    private array $nominaleMinimoPerConto = [];

    /** Chi risolve «chi è titolare di questa unità», in un posto solo. */
    private readonly RisolutoreTitolari $titolari;

    /** L'unità mista (Coda 170, decisione 31): con chi si divide un ruolo che copre solo una parte dell'unità. */
    private readonly UnitaMista $unitaMista;
    
    /** @var array Accumulatore per le quote non assegnabili per mancanza di anagrafiche attive */
    private array $scopertiAccumulati = [];

    /**
     * Le righe di tabella millesimale che esistono ma **non hanno ancora un valore**.
     *
     * ⚠️ Non sono scoperti, e tenerle separate è deliberato. Uno scoperto è denaro che non si
     * riesce ad attribuire, e porta con sé un importo; qui l'importo è **esattamente il numero
     * che manca**, quindi non è calcolabile senza inventarlo. Registrarle nel secchio degli
     * scoperti avrebbe voluto dire scrivere un euro finto per far funzionare il cancello.
     *
     * ## Perché ci sono, da questa beta
     *
     * Fino alla .60 `quote.*.valore` era `required` e questo stato non esisteva a database — zero
     * righe NULL su 98, misurate. Il `required` però non proteggeva: chi spuntava «associa tutti
     * gli immobili esistenti» otteneva una tabella non salvabile finché non l'aveva compilata
     * tutta, e la via d'uscita rapida era scrivere `0`. Il motore legge lo zero come «non
     * partecipa» — e quel condòmino sparisce dal piano, mentre gli altri pagano la sua quota.
     * Misurato: dieci unità, nove compilate e una dimenticata, ciascuno dei nove paga
     * **€ 1.111,11 invece di € 1.000,00**, col centesimo di resto su uno solo, e nessun controllo contabile ha niente da segnalare
     * perché il totale del piano resta identico al preventivo.
     *
     * ## Cosa NON fa
     *
     * Non tocca un solo peso e non cambia un solo importo: se l'amministratore accetta e procede,
     * l'aritmetica è quella di sempre. Serve a **dirlo prima**, e a metterlo agli atti nella nota
     * degli scoperti. Il rimedio vero è compilare il millesimo.
     *
     * ⚠️ Guarda **solo il NULL, mai lo zero**. Lo zero significa «non partecipa» ed è legittimo:
     * è così che sono fatte le tabelle parziali vere — ascensore senza i piani terra, scale senza
     * i negozi con ingresso su strada. Avvisare anche lì significherebbe urlare su nove tabelle
     * su sedici che sono corrette, e in due settimane nessuno leggerebbe più l'avviso.
     *
     * @var list<array{immobile_id:int, tabella_id:int, conto_id:int}>
     */
    private array $millesimiNonCompilati = [];

    /** Unità che hanno versato più di quanto la spesa richiedeva loro. */
    private array $eccedenzeCopertura = [];

    /**
     * Quanto netting del già-versato è stato **davvero applicato**, per capitolo e per unità:
     * `conto_id => [immobile_id => centesimi]`, sempre positivo.
     *
     * **Applicato non è registrato**, e la differenza non è teorica: la copertura è limitata dal
     * lordo dell'unità (`min($copertura, $lordoImmobile)`), quindi un'unità che ha versato più
     * della sua parte compare qui con l'importo *assorbito*, non con quello versato — l'eccedenza
     * vive in `$eccedenzeCopertura`. Ed è scalata dalla quota proporzionale fra chiamate
     * indipendenti e dal fattore di copertura degli scoperti: chi volesse ricostruire questo
     * numero da `contributi_versati` dovrebbe riscrivere tre aggiustamenti, che è il modo in cui
     * due copie della stessa aritmetica cominciano a divergere.
     *
     * **Esisteva come promessa prima che come codice.** Il docblock di `getImportiPerConto()`
     * rimandava a `getNettingApplicato()` dalla beta.49 per spiegare perché la colonna di una
     * tabella resta al deliberato — e quell'accessore non era mai stato scritto. Costruito nella
     * beta.76, chiudendo la Coda 76.
     */
    private array $nettingApplicato = [];

    /**
     * Registro per conto (beta.49, coda ⑩): quanto è stato **davvero** portato a riparto, per
     * capitolo. `conto_id => centesimi con segno`, già al netto della decurtazione scoperti e al
     * lordo del netting.
     *
     * È nato perché `RipartoTabelleService` — il servizio che costruisce il PDF del riparto — se
     * lo ricalcolava da solo, e sbagliava: sullo straordinario leggeva `righe_fattura` con venti
     * righe che ignoravano `importo_collegato`, le coperture delle pregresse e la distinzione fra
     * righe ordinarie e sopravvenienze. Fino alla 1.11.0-beta.28 lo leggeva quella stampa; dalla
     * .29 le stampe leggono `righe_riparto`, e questo registro resta la somma di controllo delle
     * righe `riparto` per conto (`RigheRipartoInvariantiTest`).
     */
    private array $importiRipartiti = [];

    /**
     * Gli addebiti ad personam: spese di una sola unità, che **non appartengono a nessuna tabella
     * millesimale** e quindi non possono stare in una colonna del riparto.
     */
    private array $addebitiDiretti = [];

    /**
     * Il dettaglio del riparto (1.11.0-beta.29): **una riga per componente**, costruita nello stesso
     * punto in cui tabella, valore del millesimo, ruolo e quota sono ancora in scope — a
     * `distribuisciSuTabelle()` il motore li fonde in un peso solo e da lì in poi non esistono
     * più. Le righe nascono **accanto** ai totali e ne sono la spiegazione: per ogni
     * (anagrafica, immobile) la somma delle righe con soggetto è esattamente il totale del motore.
     *
     * Tipi: `riparto` (tabella × ruolo richiesto, importo con il segno del conto), `netting` (già
     * versato, negativo, per conto e soggetto), `ad_personam` (con la riga di fattura),
     * `quota_zero` (unità a 0 o NULL in una tabella: nessun soggetto, nessun importo).
     *
     * `GenerateRateQuotesAction` le scrive in `righe_riparto` insieme alle quote; le stampe le
     * leggono invece di ricalcolare. Vuoto finché non si è chiamato uno dei due motori.
     *
     * @var list<array<string,mixed>>
     */
    private array $righeDettaglio = [];

    /** Zeri documentati già registrati, per «tabella|immobile»: una riga sola, non una per conto. */
    private array $zeriRegistrati = [];

    /** Il netting per chiave «aid|iid» dell'ultima chiamata a `nettingGiaVersato()`. */
    private array $ultimoNettingPerChiave = [];

    /**
     * La parte «della persona» dell'ultimo netting, per chiave (decisione 17): si congela come riga a sé nel
     * dettaglio, così il conguaglio del passaggio la rilegge dal registro e non dalla tabella dei contributi di
     * oggi (verifica S8-bis, L1-5).
     */
    private array $ultimoNettingPersonaPerChiave = [];

    /** @var array<int,Conto> radice per conto foglia, entro una chiamata */
    private array $radiciCache = [];

    /** La lettura del consuntivo (`consuntivoPerGestione`): niente già versato tolto, righe solo per chi si mostra, pesi riusati. */
    private bool $consuntivo = false;

    /** Le persone di cui tenere le righe di spiegazione, `anagrafica_id => true`; `null` le tiene tutte, come il preventivo. */
    private ?array $righeSoloPer = null;

    /**
     * Nel consuntivo, con l'opzione `per_tabella`: la spesa per persona, unità e tabella di tutte le persone, sommata mentre la voce si divide,
     * senza tenere le righe di chi non si mostra; con le tabelle, i millesimi delle unità e il ruolo di ognuno. `null` quando non si chiede.
     *
     * @var array{righe: array<int, array<int, array<int,int>>>, tabelle: array<int, array{nome:string, quota:?string, somma_valori:mixed}>, millesimi: array<int, array<int,mixed>>, ruoli: array<int, array<int,string>>}|null
     */
    private ?array $perTabella = null;

    /**
     * La stagione che il consuntivo sta dividendo (Coda 984): il periodo intero della gestione (`dal`, `al`) e i giorni in cui finiscono gli esercizi che la
     * stagione attraversa (`tagli`), dove un tratto di competenza scritto sul piano di un esercizio vale fino alla fine della stagione. Null: l'esercizio da solo.
     *
     * @var array{dal: string, al: string, tagli: list<string>}|null
     */
    private ?array $stagione = null;

    /** Il registro è spento da una lettura in corso ({@see inSilenzio}): le chiamate dentro non lo spengono di nuovo. */
    private bool $inSilenzio = false;

    /**
     * Nel consuntivo: i giorni in cui qualcosa cambia fra i titolari delle unità del condominio (gli inizi, e i giorni dopo le fini), in ordine.
     * Due giorni senza un cambio in mezzo hanno gli stessi titolari, quindi gli stessi pesi: la firma di un periodo di un giorno solo.
     *
     * @var list<string>|null
     */
    private ?array $giorniDiCambio = null;

    /** Nel consuntivo, la firma del periodo dei riusi: quando cambia, i titolari e i giorni riusati della firma di prima non servono più. */
    private ?string $firmaPeriodoRiusi = null;

    /** Nel consuntivo, gli ultimi pesi calcolati e la loro firma: le voci con le stesse tabelle nello stesso periodo li riusano. */
    private ?string $firmaPesi = null;
    private array $pesiRiusabili = [];

    /** Nel consuntivo, le unità con l'usufrutto nato a rate già emesse: la parte «Proprietario» delle voci va all'usufruttuario (Coda 1030). */
    private ?UsufruttoDelPassaggio $usufruttoDelPassaggio = null;

    /** Nel consuntivo, i titolari nel periodo e i pesi per giorni di ogni unità, riusati fra le voci. */
    private array $attiviRiusati = [];
    private array $giorniRiusati = [];

    /**
     * Nel consuntivo, per un periodo di un giorno solo: i giorni in cui cambiano i titolari di ogni unità, e i pesi di ogni unità su ogni tabella
     * delle voci con le stesse tabelle (`firmaPesiPerUnita`), uno per tratto fra due cambi dell'unità. Un passaggio in un'unità rifà i pesi di
     * quell'unità sola: le altre hanno gli stessi titolari, quindi gli stessi pesi.
     *
     * @var array<int, list<string>>|null
     */
    private ?array $giorniDiCambioPerUnita = null;
    private ?string $firmaPesiPerUnita = null;
    private array $pesiPerUnita = [];

    // =========================================================================
    // MOTORE ORDINARIO
    // =========================================================================

    public function __construct(?RisolutoreTitolari $titolari = null)
    {
        // Default esplicito e non iniezione obbligatoria: il motore è costruito a mano in una
        // trentina di punti di quattro file di test (`new CalcoloQuoteService()`) e non ha
        // dipendenze con stato.
        $this->titolari = $titolari ?? new RisolutoreTitolari();
        $this->unitaMista = new UnitaMista($this->titolari);
    }

    /**
     * Calcola le quote per un'intera gestione (preventivo o rateizzazione).
     *
     * @param Gestione $gestione La gestione di riferimento
     * @param PianoRate|null $pianoRate Opzionale piano rate per determinare il momento di validità degli overrides
     * @return array Quote calcolate, raggruppate per anagrafica_id e immobile_id
     */
    /**
     * @param bool $soloLettura Invocazione dalla **stampa**, non dalla generazione: salta la
     *                          guardia di sovra-finanziamento. Un riparto già generato deve poter
     *                          essere ristampato anche se nel frattempo i dati sono cambiati — la
     *                          guardia serve a impedire di *generare* male, non a impedire di
     *                          rileggere. Senza questo, un documento d'assemblea diventerebbe un
     *                          foglio bianco per una modifica avvenuta dopo l'emissione.
     * @param bool $guardiaSenzaFermarsi Coda 483: in sola lettura, la guardia del già versato gira lo stesso e, se la generazione si
     *                          fermerebbe, il suo messaggio si legge da `getNonSiGenera()` invece di essere lanciato. Lo passa solo
     *                          l'anteprima delle stampe del riparto di un piano non generato (`DettaglioRiparto::perPiano`): l'anteprima
     *                          deve dire ciò che la generazione farà, e senza la guardia mostrava un già versato tolto due volte.
     */
    public function calcolaPerGestione(Gestione $gestione, ?PianoRate $pianoRate = null, bool $soloLettura = false, PeriodoCompetenza|EsitoCompetenza|null $periodo = null, bool $guardiaSenzaFermarsi = false, bool $diSoliSaldi = false): array
    {
        // Coda 571: in sola lettura il motore non scrive nel registro, come nel consuntivo.
        if ($soloLettura && ! $this->inSilenzio) {
            return $this->inSilenzio(fn () => $this->calcolaPerGestione($gestione, $pianoRate, $soloLettura, $periodo, $guardiaSenzaFermarsi, $diSoliSaldi));
        }
        $this->gestioneCorrente = $gestione;
        $this->nonSiGenera = null;
        // Decisione 12 anche dal ramo dei capitoli: una gestione **straordinaria** ripartita senza la data
        // della delibera non scende al periodo dell'esercizio, si ferma. Alla generazione; la stampa in
        // sola lettura non riceve mai un esito non risolto (`DettaglioRiparto` lo azzera prima).
        $periodoNonRisolto = false;
        if ($periodo instanceof EsitoCompetenza && $periodo->richiedeDelibera) {
            if ($pianoRate !== null && ! $soloLettura) {
                throw new RichiedeDeliberaException($pianoRate);
            }
            $periodo = null;
            $periodoNonRisolto = true;
        }
        $natura = NaturaGestione::daStringa($gestione->tipo);
        $this->impostaCompetenzaBase($periodo, $natura);
        $this->competenzaNonRisolta = $periodoNonRisolto ?? false;
        $this->competenzaRisoltaPerFattura = false;
        $this->nominaleMinimoPerConto = [];
        // I tratti di `competenze_capitolo` sono un gradino della sola cascata ORDINARIA (D3, decisioni 12 e 20:
        // «lo straordinario resta un giorno»). Su una gestione straordinaria la competenza è la delibera — o
        // quella dichiarata sulla fattura — e chi era titolare quel giorno risponde dell'intera spesa: un tratto
        // scritto sulla pivot (a mano, da un import, da una UI che non lo ha fermato) non deve farla scivolare
        // nel pro rata per giorni. Verifica S6, R1: prima di S6 nessuna riga scriveva i tratti e il ramo era
        // irraggiungibile; la Request rifiuta i tratti sullo straordinario, e qui il motore non li legge comunque.
        $this->competenzaPerConto = $natura !== NaturaGestione::Straordinaria;
        $this->pivotCapitoloIds = [];
        $this->destinatariCambiati = [];
        $this->pivotOverrides   = [];
        $this->pianoRateCreatedAt = $pianoRate?->created_at;
        $this->esercizioDelGiaVersato = $pianoRate !== null ? $this->esercizioDi($pianoRate)?->id : null;
        $this->esercizioDegliImporti = $this->esercizioDelGiaVersato;
        $this->millesimi = $this->esercizioDegliImporti === null ? null : \App\Services\Gestionale\MillesimiDellEsercizio::per($this->esercizioDegliImporti, (int) $gestione->id);
        $this->pianoDelGiaVersato = $pianoRate !== null && $pianoRate->tipo !== 'straordinario' ? $pianoRate : null;
        $this->scopertiAccumulati = [];
        $this->millesimiNonCompilati = [];
        $this->eccedenzeCopertura = [];
        $this->importiRipartiti = [];
        $this->nettingApplicato = [];
        $this->addebitiDiretti  = [];
        $this->righeDettaglio   = [];
        $this->zeriRegistrati   = [];
        $this->radiciCache      = [];
        $totali = [];
        $pianoConto = $gestione->pianoConto;

        if (!$pianoConto) {
            Log::error("calcolaPerGestione: gestione ID={$gestione->id} non ha un piano dei conti associato.");
            return [];
        }

        $capitoliIds = [];
        if ($pianoRate) {
            $pianoRate->load('capitoli');
            foreach ($pianoRate->capitoli as $capitolo) {
                $capitoliIds[] = $capitolo->id;
                if (!is_null($capitolo->pivot->importo)) {
                    $this->pivotOverrides[$capitolo->id] = (int) $capitolo->pivot->importo;
                }
                // La riga di `piano_rate_capitoli` è la chiave dei tratti di competenza (decisione 20).
                if (isset($capitolo->pivot->id)) {
                    $this->pivotCapitoloIds[$capitolo->id] = (int) $capitolo->pivot->id;
                }
            }

            // Il piano di soli saldi (`PianoRate::eDiSoliSaldi`, letto prima che il ricalcolo cancelli le rate) non prende voci: senza righe chiede i soli
            // saldi anche se la gestione ha avuto delle voci dopo di lui. Le voci restano libere per un altro piano.
            if ($diSoliSaldi && $capitoliIds === []) {
                return [];
            }

            if (! $soloLettura) {
                $this->guardiaSovraFinanziamentoGiaVersato($pianoRate, $gestione);
            } elseif ($guardiaSenzaFermarsi) {
                $this->nonSiGenera = $this->rifiutoDelGiaVersato($pianoRate, $gestione);
            }

            // [DIAG] Log capitoli senza override (importo pivot NULL)
            $senzaOverride = $pianoRate->capitoli->filter(fn($c) => is_null($c->pivot->importo));
            if ($senzaOverride->isNotEmpty()) {
                Log::debug("calcolaPerGestione: capitoli senza override (pivot.importo NULL)", [
                    'piano_rate_id' => $pianoRate->id,
                    'capitoli_senza_override' => $senzaOverride->pluck('nome', 'id')->toArray(),
                ]);
            }
        }

        $query = $pianoConto->conti()
            ->with([
                'tabelleMillesimali.tabella.quote.immobile.anagrafiche',
                'tabelleMillesimali.ripartizioni',
                'sottoconti.tabelleMillesimali.tabella.quote.immobile.anagrafiche',
                'sottoconti.tabelleMillesimali.ripartizioni',
                'sottoconti.sottoconti',
            ]);

        $contiImpegnatiIds = [];
        $pianiCheImpegnano = collect();
        if (!empty($capitoliIds)) {
            $query->whereIn('id', $capitoliIds);
        } else {
            // Le voci tecniche (il capitolo «Integrazioni Straordinarie (Scudo Legale)», con le voci delle spese fuori preventivo e dei debiti
            // dell'esercizio precedente) restano fuori, come alla creazione (`PianoRateController::capitoliOrfani`): le chiede il piano del carrello di
            // «Spese fuori preventivo», o il rendiconto, o le copre il fondo. Rilievo 2 dello scettico della tappa 6 della 1.12.0-beta.14: un piano senza la
            // riga delle voci (della 1.10) le prendeva, e chiedeva ai condòmini anche la pregressa di € 610,00 (€ 1.610,00 invece di € 1.000,00).
            $query->whereNull('parent_id')->visibili();
            if ($pianoRate) {
                // Coda 438, decisione 183.2: le voci impegnate sono quelle degli altri piani attivi **dello stesso esercizio**. Sulla gestione usata
                // in più esercizi il piano dell'anno dopo creato senza scegliere le voci prende anche quelle del piano dell'anno prima.
                $pianiCheImpegnano = $this->altriPianiAttiviDelloStessoEsercizio($pianoRate, $gestione);
                $contiImpegnatiIds = DB::table('piano_rate_capitoli')
                    ->whereIn('piano_rate_id', $pianiCheImpegnano->pluck('id')->all())
                    ->pluck('conto_id')
                    ->toArray();
            }
        }

        $conti = $query->get();
        // Il piano di un esercizio fotografato divide con i millesimi di quell'anno (Coda 956, scettico B1): come legge già gli importi del suo anno.
        $this->millesimi?->sovrapponiAlPiano($conti);

        // [DIAG] Log se non vengono trovati conti
        if ($conti->isEmpty()) {
            Log::warning("calcolaPerGestione: nessun conto trovato per il piano dei conti ID={$pianoConto->id}", [
                'piano_rate_id' => $pianoRate?->id,
                'capitoli_cercati' => $capitoliIds,
            ]);
            return [];
        }

        Log::info("=== INIZIO CALCOLO QUOTE ORDINARIO V1.9.6 ===", [
            'piano_rate_id' => $pianoRate?->id,
            'overrides'     => count($this->pivotOverrides),
            'conti_caricati' => $conti->count(),
        ]);

        // [DIAG] Quanto il piano chiede: gli importi forzati delle sole voci del piano (le radici), col segno con cui il
        // motore le distribuisce. Si somma prima di `processaConti`, che aggiunge alla stessa mappa le quote dei figli di un
        // capitolo padre: dopo, il padre conterebbe due volte.
        $totaleOverrides = 0;
        foreach ($conti as $radice) {
            if (in_array($radice->id, $contiImpegnatiIds) || ! isset($this->pivotOverrides[$radice->id])) {
                continue;
            }
            $totaleOverrides += $radice->importoConSegno($this->pivotOverrides[$radice->id], $this->pianoRateCreatedAt);
        }

        $processatiIds = [];
        $this->processaConti($conti, $totali, $contiImpegnatiIds, $processatiIds);

        // [DIAG] Riepilogo delta: importo pianificato vs importo effettivamente distribuito. Il già versato che il motore
        // assorbe riduce le rate, non l'importo del piano: si toglie dal confronto.
        $giaVersatoAssorbito = 0;
        foreach ($this->nettingApplicato as $perUnita) {
            $giaVersatoAssorbito += array_sum($perUnita);
        }
        $totaleDistribuito = 0;
        foreach ($totali as $immobili) {
            foreach ($immobili as $importo) {
                $totaleDistribuito += $importo;
            }
        }
        $delta = $totaleOverrides - $giaVersatoAssorbito - $totaleDistribuito;

        Log::info("Riepilogo Ripartizione", [
            'piano_rate_id'              => $pianoRate?->id,
            'importo_override_pianificato' => $totaleOverrides,
            'gia_versato_assorbito'      => $giaVersatoAssorbito,
            'importo_effettivamente_distribuito' => $totaleDistribuito,
            'delta_non_ripartito'        => $delta,
            'soggetti_trovati'           => count($totali),
        ]);

        if ($delta !== 0) {
            Log::warning("calcolaPerGestione: una parte dell'importo del piano non è stata ripartita: {$delta} centesimi (importo del piano {$totaleOverrides}, già versato assorbito {$giaVersatoAssorbito}, ripartito {$totaleDistribuito}).", [
                'piano_rate_id' => $pianoRate?->id,
            ]);
        }

        // Coda 438, AD3: un piano senza voci scelte, e tutte le voci della gestione già in altri piani attivi dello stesso esercizio. La generazione si
        // ferma comunque (`GeneratePianoRateAction`, nessuna quota calcolata): qui si ferma nello stesso punto, con la causa vera al posto delle tre
        // verifiche che non c'entrano. Solo nella generazione: la lettura (`soloLettura`) non si ferma.
        // Coda 491: una radice conta come impegnata anche quando lo sono tutte le sue sottovoci (un capitolo chiesto dagli altri piani voce per voce).
        $impegnati = array_map('intval', $contiImpegnatiIds);
        if (! $soloLettura && $pianoRate !== null && $totali === [] && $impegnati !== []
            && $conti->every(fn ($conto) => $this->tuttaImpegnata($conto, $impegnati))) {
            $this->fermaPerLeVociGiaNeiPiani($pianiCheImpegnano, $conti->flatMap(fn ($conto) => $this->conLeSottovoci($conto))->all(), $this->esercizioDi($pianoRate));
        }

        return $totali;
    }

    /**
     * Coda 438 (decisione 183.2): gli altri piani attivi della gestione che sono dello stesso esercizio di questo (`CompetenzaDelPiano::esercizioDelPiano`); per
     * una stagione a cavallo quelli di tutti i suoi esercizi, e per la straordinaria di ogni anno, perché il preventivo è uno solo
     * (`CoperturaPerEsercizio::eserciziDeiPiani`, Coda 1366: Gas € 6.000,00, a rate nel 2026, si chiedeva di nuovo nel 2027).
     * Sono loro a impegnare le voci di un piano creato senza sceglierle: un piano di un altro esercizio della gestione usata in più esercizi no, e un piano
     * straordinario nemmeno, perché le sue rate non le chiedono (`PianoRate::chiedeLeVoci`).
     *
     * @return Collection<int, PianoRate>
     */
    private function altriPianiAttiviDelloStessoEsercizio(PianoRate $pianoRate, Gestione $gestione): Collection
    {
        $mio = $this->esercizioDi($pianoRate);
        // Un piano senza esercizio (una gestione senza esercizi) sta con gli altri senza esercizio.
        $esercizi = $mio === null ? [0] : CoperturaPerEsercizio::eserciziDeiPiani($gestione, $mio);

        return PianoRate::where('gestione_id', $gestione->id)->where('attivo', true)->where('id', '!=', $pianoRate->id)->orderBy('id')->get()
            ->filter(fn (PianoRate $p) => $p->chiedeLeVoci() && CoperturaPerEsercizio::conta($p, $esercizi))->values();
    }

    /**
     * Coda 438, AD3: le voci di un piano senza voci scelte sono tutte in altri piani attivi dello stesso esercizio (`calcolaPerGestione`, le voci
     * impegnate). Il rifiuto dice la causa e nomina i piani che hanno le voci, senza indicare una strada: con le voci tutte impegnate un piano senza
     * voci scelte non ha niente da chiedere.
     *
     * @param Collection<int, PianoRate> $piani gli altri piani attivi dello stesso esercizio
     * @param list<int> $vociIds le voci radice della gestione
     * @param \App\Models\Esercizio|null $esercizio quello del piano che si ferma
     * @throws \RuntimeException
     */
    private function fermaPerLeVociGiaNeiPiani(Collection $piani, array $vociIds, ?\App\Models\Esercizio $esercizio): void
    {
        $conLeVoci = DB::table('piano_rate_capitoli')->whereIn('piano_rate_id', $piani->pluck('id')->all())->whereIn('conto_id', $vociIds)
            ->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all();
        $piani = $piani->filter(fn (PianoRate $p) => in_array((int) $p->id, $conLeVoci, true))->values();

        throw new \RuntimeException(self::fraseVociGiaNeiPiani($piani, esercizio: $esercizio));
    }

    /**
     * La frase di AD3 (Coda 438): tutte le voci della gestione sono già nei piani dati, e un piano senza voci scelte non ha niente da chiedere. La dice il
     * motore alla generazione (`fermaPerLeVociGiaNeiPiani`) e, dalla Coda 489, la creazione del piano senza voci scelte quando non ne resta nessuna libera
     * (`PianoRateController::store`), che apre con «Impossibile creare il piano rate» se non genera subito.
     *
     * Con un piano di un altro esercizio (la stagione a cavallo, la straordinaria che continua) la frase dice di quale, e che conta la stessa gestione:
     * nell'elenco dei piani dell'esercizio aperto quel piano non c'è.
     *
     * @param Collection<int, PianoRate> $piani i piani che hanno le voci
     * @param \App\Models\Esercizio|null $esercizio quello del piano che si ferma
     */
    public static function fraseVociGiaNeiPiani(Collection $piani, string $impossibile = 'Impossibile generare il piano rate', ?\App\Models\Esercizio $esercizio = null): string
    {
        $altrove = $esercizio !== null && $piani->contains(fn (PianoRate $p) => ! CoperturaPerEsercizio::conta($p, [(int) $esercizio->id]));

        return sprintf(
            '%s: tutte le voci di questa gestione sono già %s, %s %s, e un piano creato senza '
            .'scegliere le voci prende solo quelle che nessun altro piano attivo %s ha già: non resta nessuna voce intera. Se di una voce resta una parte da chiedere, crea il piano scegliendo quella voce.',
            $impossibile, $altrove ? self::pianiInParole($piani) : ($piani->count() > 1 ? 'nei piani ' : 'nel piano ') . self::nomiDeiPiani($piani),
            $piani->count() > 1 ? 'attivi' : 'attivo', $altrove ? 'nella stessa gestione' : 'nello stesso esercizio', $altrove ? 'della stessa gestione' : 'dello stesso esercizio'
        );
    }

    /**
     * I nomi dei piani, fra virgolette: «A», «A e B», «A, B e C».
     *
     * @param Collection<int, PianoRate> $piani
     */
    private static function nomiDeiPiani(Collection $piani): string
    {
        $nomi = $piani->map(fn (PianoRate $p) => '«' . $p->nome . '»')->values()->all();

        return count($nomi) > 1 ? implode(', ', array_slice($nomi, 0, -1)) . ' e ' . $nomi[count($nomi) - 1] : ($nomi[0] ?? '');
    }

    /** L'esercizio di un piano, quello con cui è stato generato o, per i piani senza colonna, quello dedotto (`CompetenzaDelPiano::esercizioDelPiano`). */
    private static function esercizioDi(PianoRate $pianoRate): ?\App\Models\Esercizio
    {
        return app(\App\Services\Riparto\CompetenzaDelPiano::class)->esercizioDelPiano($pianoRate);
    }

    /**
     * I piani a parole, ognuno con il suo esercizio: «nel piano «Preventivo 2026» dell'esercizio «Esercizio 2026»», «nei piani «A» dell'esercizio
     * «Esercizio 2025» e «B» dell'esercizio «Esercizio 2026»».
     *
     * @param Collection<int, PianoRate> $piani
     */
    private static function pianiInParole(Collection $piani): string
    {
        $parti = $piani->map(fn (PianoRate $p) => '«' . $p->nome . '»' . (($e = self::esercizioDi($p)) !== null ? ' dell\'esercizio «' . $e->nome . '»' : ''))->values()->all();
        $elenco = count($parti) > 1 ? implode(', ', array_slice($parti, 0, -1)) . ' e ' . $parti[count($parti) - 1] : ($parti[0] ?? '');

        return (count($parti) > 1 ? 'nei piani ' : 'nel piano ') . $elenco;
    }

    /**
     * Guardia di sicurezza: un conto con già-versato registrato non deve mai
     * essere finanziato in modo incoerente con `conto->importo`.
     *
     * Il netting proporzionale (`nettingGiaVersato`) presuppone che
     * `conto->importo` sia il vero fabbisogno totale, e che la somma delle
     * chiamate indipendenti sullo stesso conto non lo ecceda — è il caso
     * testato e corretto di acconto+saldo, dove i due pivot sommano
     * esattamente al budget. Due modi distinti in cui questa premessa può
     * saltare, entrambi verificati con un test reale prima di scrivere questa
     * guardia:
     *
     *   1. SOMMA CHE ECCEDE — es. un piano "base" da 100.000 più uno
     *      "integrativo" da 10.000 sullo stesso conto da 100.000: ogni
     *      chiamata calcola la propria quota contro lo STESSO denominatore
     *      statico, e la stessa copertura viene accreditata due volte —
     *      entrambi i piani chiedono zero invece di sommare ai 10.000 dovuti.
     *   2. BUDGET STANTIO — un conto rimasto a 100.000 mentre una fattura REALE
     *      da 110.000 è già stata registrata (lo sforo): un piano "solo per lo
     *      sforo" (pivot 10.000, il 10% del budget VECCHIO) fa calcolare al
     *      netting una quota del 10% sulla copertura, azzerando quei 10.000
     *      invece di chiederli — il primo caso cattura il pivot troppo
     *      GRANDE, questo cattura il budget troppo PICCOLO rispetto al vero
     *      speso, indipendentemente da quanto vale il pivot in sé.
     *
     * Si blocca PRIMA di generare, con un messaggio che dice cosa correggere,
     * sullo stesso principio di `ScopertiNonAccettatiException`: meglio un
     * errore esplicito che un buco silenzioso nello Stato Patrimoniale.
     *
     * Dalla 1.12.0-beta.14 (Code 486 e 487) la guardia guarda le **voci con un già versato che il piano chiede**, comunque le chieda: con la riga
     * della voce, con o senza importo, o con la riga di un capitolo sopra di lei; un piano senza righe con le voci che il motore gli farà prendere.
     * Per ognuna somma quanto la chiede questo piano e quanto la chiedono gli altri piani attivi nell'ambito del già versato
     * (`quantoChiedeSullaVoce`), anche quelli con la riga delle voci vuota, in qualunque esercizio (`chiestoDaUnAltroPiano`).
     * Prima guardava solo le righe con un importo di questo piano, e negli altri piani le righe con un importo sulla stessa voce: una riga senza importo o
     * un capitolo nell'uno e la sua sottovoce nell'altro non si vedevano, e il già versato si toglieva due volte.
     *
     * @throws \RuntimeException
     */
    private function guardiaSovraFinanziamentoGiaVersato(PianoRate $pianoRate, Gestione $gestione): void
    {
        if (($rifiuto = $this->rifiutoDelGiaVersato($pianoRate, $gestione)) !== null) {
            throw new \RuntimeException($rifiuto);
        }
    }

    /**
     * Il messaggio con cui la guardia del già versato ferma il piano (`guardiaSovraFinanziamentoGiaVersato`), o null se il piano si genera. Lo legge
     * anche l'anteprima delle stampe del riparto, che non si ferma e lo stampa (Coda 483).
     */
    private function rifiutoDelGiaVersato(PianoRate $pianoRate, Gestione $gestione): ?string
    {
        // Coda 438 (decisione 183.1): conta il già versato che vale nei piani dell'esercizio di questo piano. Se è tutto di quell'esercizio si divide
        // fra i soli piani di quell'esercizio, e contano solo le sue fatture; se c'è una riga senza esercizio («tutti i piani della voce», il fondo
        // lavori su più anni) si divide fra tutti i piani della voce, e contano le fatture di ogni esercizio, come prima.
        $mio = $this->esercizioDelGiaVersato;

        $voci = $this->vociDellaGestione($gestione);
        if ($voci === []) {
            return null;
        }
        // Le voci che questo piano chiede, come le prenderà il motore: senza righe, le radici che nessun altro piano attivo dello stesso esercizio ha già.
        $haRighe = DB::table('piano_rate_capitoli')->where('piano_rate_id', $pianoRate->id)->exists();
        // Il piano di soli saldi (`PianoRate::eDiSoliSaldi`) non chiede nessuna voce: senza righe non prende quelle libere, e la guardia non ha niente da guardare.
        if (! $haRighe && $pianoRate->tipo !== 'straordinario' && $pianoRate->eDiSoliSaldi()) {
            return null;
        }
        $mie = $this->chiestoDalPiano($pianoRate, $voci, $haRighe ? [] : $this->vociImpegnateDagliAltri($pianoRate, $gestione));
        $conGiaVersato = $mie === [] ? [] : ContributoVersato::query()->where('target_type', Conto::class)->whereIn('target_id', array_keys($mie))
            ->distinct()->pluck('target_id')->map(fn ($id) => (int) $id)->all();
        if ($conGiaVersato === []) {
            return null;
        }

        $altriPiani = null;
        $chiestoDagliAltri = [];
        $rigaDaScrivere = false;
        foreach ($mie as $contoId => [$importoMio, $rigaMia]) {
            if (! in_array((int) $contoId, $conGiaVersato, true)) {
                continue;
            }
            $ambito = ContributoVersato::ambitoNellEsercizio((int) $contoId, $mio);
            if ($ambito === null) {
                continue;
            }

            $conto = $voci[$contoId];
            $perTuttiGliEsercizi = $ambito === ContributoVersato::AMBITO_TUTTI_GLI_ESERCIZI;

            // Caso 2 — budget stantio: una fattura REALE già registrata (non
            // pregressa: stesso filtro già usato da FatturaPassivaController
            // per rilevare lo sforamento) supera conto->importo. Blocca a
            // prescindere dal pivot: qualunque frazione calcolata contro un
            // denominatore troppo piccolo è sbagliata, sia per eccesso che
            // per difetto.
            $spesePerEsercizio = DB::table('righe_fattura')
                ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
                ->where('righe_fattura.conto_id', $contoId)
                ->where('fatture_passive.is_pregresso', false)
                ->when(! $perTuttiGliEsercizi, fn ($q) => $q->where('fatture_passive.esercizio_id', $mio))
                ->groupBy('fatture_passive.esercizio_id')
                ->selectRaw('fatture_passive.esercizio_id as esercizio_id, SUM(righe_fattura.importo_imponibile + righe_fattura.importo_iva) as tot')
                ->pluck('tot', 'esercizio_id')
                ->map(fn ($tot) => (int) $tot);
            $spesoReale = (int) $spesePerEsercizio->sum();

            $budgetConto = max(abs((int) $conto->importo), $spesoReale);

            if ($spesoReale > abs((int) $conto->importo)) {
                // Le fatture sommate non sono tutte dell'esercizio del piano: succede solo con il già versato che vale per tutti gli esercizi. Il rifiuto
                // dice di quali esercizi sono le fatture e la somma, e dove si indica l'esercizio del già versato, senza mandare ad alzare la voce:
                // alzarla farebbe passare la guardia e toglierebbe il già versato solo in parte (decisione 168). Con le fatture tutte dell'esercizio del
                // piano il messaggio di sempre: la voce è rimasta indietro rispetto a quell'esercizio.
                // Un piano senza esercizio (`null`, cioè 0) non ha fatture sue: nessun esercizio ha id 0.
                $tutteDelPiano = $spesePerEsercizio->count() === 1 && (int) $spesePerEsercizio->keys()->first() === (int) $mio;
                if (! $tutteDelPiano) {
                    $esercizi = \App\Models\Esercizio::whereIn('id', $spesePerEsercizio->keys()->all())->orderBy('data_inizio')->orderBy('id')->get();
                    $parti = $esercizi->map(fn (\App\Models\Esercizio $e) => '«' . $e->nome . '» (€ ' . number_format($spesePerEsercizio[$e->id] / 100, 2, ',', '.') . ')')->values()->all();
                    $somma = number_format($spesoReale / 100, 2, ',', '.');
                    $elenco = count($parti) > 1 ? implode(', ', array_slice($parti, 0, -1)) . ' e ' . $parti[count($parti) - 1] : ($parti[0] ?? '');

                    return sprintf('Impossibile generare: la voce di spesa "%s" ha un già versato registrato che vale per tutti gli esercizi, e le fatture reali registrate su questa voce sono ', $conto->nome)
                        . ($spesePerEsercizio->count() > 1
                            ? sprintf('di più esercizi: %s. La loro somma (€ %s) ', $elenco, $somma)
                            : sprintf('di un esercizio diverso da quello di questo piano, «%s»: la loro somma (€ %s) ', $esercizi->first()?->nome ?? '', $somma))
                        . sprintf('supera il budget della voce (€ %s). %s conteranno solo le fatture di quell\'esercizio.',
                            number_format(abs((int) $conto->importo) / 100, 2, ',', '.'), self::DOVE_SI_INDICA_L_ESERCIZIO);
                }

                // Coda 742: la voce vale € 0 e la sua spesa è a rate in un piano delle fatture, che tiene già conto del già versato. Alzare la voce non è la
                // strada (la voce resta ferma finché il piano la tiene, e alzata la spesa si chiederebbe due volte): il programma non sa dividere qui il già
                // versato, si ferma e dice la strada che c'è, il preventivo con le voci scelte senza questa.
                if ((int) $conto->importo === 0 && ($pianiDelleFatture = \App\Services\Gestionale\VoceFuoriDalPreventivo::pianiDelleFattureSullaVoce((int) $contoId)) !== []) {
                    return "Impossibile generare: la voce di spesa \"{$conto->nome}\" ha un già versato registrato e vale € 0 nel preventivo, e la sua spesa "
                        ."(€ ".number_format($spesoReale / 100, 2, ',', '.').") è a rate nel piano «{$pianiDelleFatture[0]['piano']}» con la fattura n. "
                        ."{$pianiDelleFatture[0]['fattura']}, che tiene già conto del già versato. Questo piano non la deve chiedere: scegli le voci del preventivo "
                        ."una per una, senza \"{$conto->nome}\".";
                }

                return "Impossibile generare: la voce di spesa \"{$conto->nome}\" ha un già-versato registrato, "
                    ."ma risulta una fattura reale (€ ".number_format($spesoReale / 100, 2, ',', '.').") "
                    ."superiore al suo budget (€ ".number_format(abs((int) $conto->importo) / 100, 2, ',', '.')."). "
                    ."Aggiorna prima l'importo della voce al costo reale della spesa: altrimenti il già "
                    ."versato viene applicato contro un budget sbagliato, e la quota calcolata — qualunque "
                    ."sia il piano rate — non corrisponde a quanto realmente dovuto.";
            }

            // Caso 1 — somma che eccede: i piani fra cui il già versato si divide (tutti quelli della voce, o i soli dello stesso esercizio), ognuno con
            // quanto chiede sulla voce (Code 486 e 487: con la riga senza importo, o con un capitolo sopra di lei; Coda 489: con la riga delle voci vuota,
            // le voci che il motore gli farà prendere, `chiestoDaUnAltroPiano`).
            // Il piano di soli saldi non chiede voci: non è fra quelli che dividono il già versato, anche se non ha righe.
            $altriPiani ??= PianoRate::where('gestione_id', $gestione->id)->where('attivo', true)->where('id', '!=', $pianoRate->id)->delRiparto()
                ->orderBy('id')->get()->reject(fn (PianoRate $p) => $p->tipo === 'straordinario' || $p->eDiSoliSaldi())->values();
            $altri = [];
            foreach ($altriPiani as $piano) {
                if (! $perTuttiGliEsercizi && $this->esercizioDi($piano)?->id !== $mio) {
                    continue;
                }
                $chiestoDagliAltri[$piano->id] ??= $this->chiestoDaUnAltroPiano($piano, $pianoRate, $gestione, $voci, $haRighe, $rigaDaScrivere);
                [$importo, $riga] = $chiestoDagliAltri[$piano->id]['chiesto'][$contoId] ?? [0, null];
                if ($importo > 0) {
                    $altri[] = ['piano' => $piano, 'importo' => $importo, 'capitolo' => $riga !== null && $riga !== (int) $contoId ? $riga : null,
                        'senzaVoci' => $chiestoDagliAltri[$piano->id]['senzaVoci']];
                }
            }
            $altriPivot = (int) array_sum(array_column($altri, 'importo'));

            $totaleImpegnato = $altriPivot + $importoMio;

            if ($totaleImpegnato > $budgetConto) {
                $coiPiani = collect(array_column($altri, 'piano'));
                $capitoli = $this->frasiDelCapitolo($voci, $haRighe && $rigaMia !== (int) $contoId ? $rigaMia : null, $altri);
                // Il già versato vale per tutti gli esercizi, e la somma supera la voce solo per i piani di un altro esercizio della stessa gestione (la
                // gestione usata in più esercizi). Il rifiuto resta; il messaggio dice il fatto e dove si indica l'esercizio del già versato, e non propone
                // di alzare la voce, che lascerebbe il già versato tolto in tutti i piani che hanno la voce. Nomina tutti quei piani, anche quelli dello
                // stesso esercizio di questo, e dice «in tutti e due» solo se con questo sono due.
                if ($perTuttiGliEsercizi) {
                    $diAltriEsercizi = $coiPiani->filter(fn (PianoRate $p) => $this->esercizioDi($p)?->id !== $mio)->values();
                    $idDiAltri = $diAltriEsercizi->pluck('id')->all();
                    $nelloStesso = (int) array_sum(array_column(array_filter($altri, fn (array $a) => ! in_array($a['piano']->id, $idDiAltri, true)), 'importo'));
                    if ($diAltriEsercizi->isNotEmpty() && $nelloStesso + $importoMio <= $budgetConto) {
                        return sprintf(
                            'Impossibile generare: la voce di spesa "%s" ha un già versato registrato che vale per tutti gli esercizi, ed è già %s, %s sulla '
                            .'stessa gestione: con questo piano la somma degli importi richiesti sulla voce (€ %s) supera il suo budget (€ %s), e il già versato '
                            .'verrebbe tolto %s. %s varrà solo nei piani di quell\'esercizio.',
                            $conto->nome, $this->pianiInParole($coiPiani), $coiPiani->count() > 1 ? 'attivi' : 'attivo',
                            number_format($totaleImpegnato / 100, 2, ',', '.'), number_format($budgetConto / 100, 2, ',', '.'),
                            $coiPiani->count() > 1 ? 'in ognuno' : 'in tutti e due', self::DOVE_SI_INDICA_L_ESERCIZIO
                        ) . $capitoli . $this->frasiDeiPianiSenzaVoci($altri);
                    }
                }
                // AD2: le strade che le pagine offrono. Un piano non si disattiva da nessuna pagina (`piani_rate.attivo` non lo spegne nessuno): la voce si
                // chiede con un importo più basso alla creazione, o si toglie dalla pagina di un piano che ha anche altre voci (il cestino non toglie l'ultima).
                return sprintf(
                    'Impossibile generare: la voce di spesa "%s" ha un già versato registrato, ma la somma degli importi richiesti sulla voce dai piani rate '
                    .'attivi che hanno quel già versato (€ %s%s) supera il suo budget (€ %s): il già versato verrebbe tolto più volte e parte della '
                    .'spesa non verrebbe mai richiesta ai condòmini. Aggiorna prima l\'importo della voce al fabbisogno reale, oppure chiedi la voce con un '
                    .'importo più basso, o toglila dalla pagina di un piano che ha anche altre voci.',
                    $conto->nome, number_format($totaleImpegnato / 100, 2, ',', '.'),
                    $coiPiani->isEmpty() ? '' : ', con ' . ($coiPiani->count() > 1 ? 'i piani ' : 'il piano ') . $this->nomiDeiPiani($coiPiani),
                    number_format($budgetConto / 100, 2, ',', '.')
                ) . $capitoli . $this->frasiDeiPianiSenzaVoci($altri);
            }
        }

        return null;
    }

    /**
     * Quanto chiede sulle voci un altro piano della gestione, per la guardia del già versato (`rifiutoDelGiaVersato`): `chiesto` come
     * `chiestoDalPiano`, e `senzaVoci` se il piano ha la riga delle voci vuota.
     *
     * Rilievo 1 dello scettico della tappa 1 della 1.12.0-beta.14: un piano con la riga vuota (nato con le versioni di prima) conta, in qualunque
     * esercizio della gestione, con le voci che il motore gli farà prendere, le radici che nessun altro piano attivo **del suo esercizio** ha già (decisione
     * 183.2). Prima non contava: sulla gestione usata in più esercizi il P26 della 1.10 senza voci chiedeva «Spese generali», e il piano del 2027 con la
     * stessa voce toglieva una seconda volta il già versato «per tutti gli esercizi».
     *
     * Nello stesso esercizio le righe di questo piano sono già fra le voci prese per l'altro (`vociImpegnateDagliAltri`). Se anche questo piano ha la riga
     * vuota (l'anteprima di stampa di un piano non generato, o il ricalcolo quando la riga non si può scrivere), contano come prese le voci che il suo
     * ricalcolo si scrive prima del motore (`vociDellaRigaVuota`; `GeneratePianoRateAction`, Coda 489): l'anteprima dice ciò che farà «Ricalcola». Una riga
     * che non si può scrivere uguale non toglie niente all'altro piano, e i due chiedono le stesse voci.
     *
     * @param array<int, Conto> $voci `vociDellaGestione`
     * @param list<int>|false|null $rigaDaScrivere le voci che il ricalcolo di questo piano si scrive, calcolate una volta sola (`false`: non ancora)
     * @return array{chiesto: array<int, array{0: int, 1: int}>, senzaVoci: bool}
     */
    private function chiestoDaUnAltroPiano(PianoRate $altro, PianoRate $questo, Gestione $gestione, array $voci, bool $questoHaRighe, array|false|null &$rigaDaScrivere): array
    {
        if (DB::table('piano_rate_capitoli')->where('piano_rate_id', $altro->id)->exists()) {
            return ['chiesto' => $this->chiestoDalPiano($altro, $voci), 'senzaVoci' => false];
        }
        $impegnate = $this->vociImpegnateDagliAltri($altro, $gestione);
        if (! $questoHaRighe && $this->esercizioDi($altro)?->id === $this->esercizioDelGiaVersato) {
            if ($rigaDaScrivere === false) {
                $rigaDaScrivere = $this->vociDellaRigaVuota($questo, $gestione);
            }
            $impegnate = array_values(array_unique([...$impegnate, ...($rigaDaScrivere ?? [])]));
        }

        return ['chiesto' => $this->chiestoDalPiano($altro, $voci, $impegnate), 'senzaVoci' => true];
    }

    /**
     * Quanto chiedono già le voci della gestione gli altri piani attivi dello stesso esercizio di `$questo`, o della sua stagione, o della straordinaria in ogni
     * anno (`altriPianiAttiviDelloStessoEsercizio`; non i piani delle fatture), come li prende il
     * motore (`chiestoDalPiano`): `conto_id => ['chiesto' => centesimi, 'piani' => [nome => centesimi]]`. Lo legge il tetto di ogni voce
     * (`TettoSulleVoci::chiestoDagliAltri`): la stessa voce non si chiede due volte per intero.
     *
     * @return array<int, array{chiesto: int, piani: array<string, int>}>
     */
    public function chiestoSulleVociDagliAltriPiani(PianoRate $questo, Gestione $gestione): array
    {
        $voci = $this->vociDellaGestione($gestione);
        if ($voci === []) {
            return [];
        }
        $esito = [];
        foreach ($this->altriPianiAttiviDelloStessoEsercizio($questo, $gestione)->reject(fn (PianoRate $p) => $p->eDegliAddebiti() || $p->eDiSoliSaldi()) as $altro) {
            // Un piano senza righe che non si ricalcola più (rate emesse, incassi, conguaglio) ha chiesto le voci che c'erano quando è stato generato: una voce
            // nata dopo di lui non la chiede, e non si ricalcola per prenderla.
            $senzaRighe = ! DB::table('piano_rate_capitoli')->where('piano_rate_id', $altro->id)->exists();
            $congelato = $senzaRighe && $altro->eImmutabile();
            // Un piano senza righe chiede le voci che nessun altro piano del suo esercizio aveva quando è stato calcolato: le righe di questo piano, scritte
            // adesso (il tetto si legge dopo la scrittura), non gliele tolgono. Un piano così che si ricalcola ancora ferma la creazione prima
            // (`PianoRateController::rifiutoPerIPianiSenzaVoci`).
            $chiesto = $senzaRighe
                ? $this->chiestoDalPiano($altro, $voci, DB::table('piano_rate_capitoli')
                    ->whereIn('piano_rate_id', $this->altriPianiAttiviDelloStessoEsercizio($altro, $gestione)->pluck('id')->reject(fn ($id) => (int) $id === (int) $questo->id)->all())
                    ->pluck('conto_id')->map(fn ($id) => (int) $id)->unique()->values()->all())
                : $this->chiestoDalPiano($altro, $voci);
            foreach ($chiesto as $contoId => [$importo]) {
                if ($importo <= 0 || ($congelato && isset($voci[$contoId]) && $voci[$contoId]->created_at >= $altro->created_at)) {
                    continue;
                }
                $esito[(int) $contoId]['chiesto'] = ($esito[(int) $contoId]['chiesto'] ?? 0) + (int) $importo;
                $esito[(int) $contoId]['piani'][(string) $altro->nome] = (int) $importo;
            }
        }

        return $esito;
    }

    /**
     * Quanto chiede questo piano su ogni voce della gestione, con la discesa del motore (`chiestoDalPiano`): `conto_id => [centesimi, riga]`, dove `riga`
     * è la voce della riga del piano da cui il motore ci arriva. Senza righe, le radici che nessun altro piano attivo del suo esercizio ha già, come le
     * prende il motore. Lo legge il tetto sulle voci dopo ogni scrittura che cambia che cosa chiede il piano o di quale esercizio è
     * (`TettoSulleVoci::primoSforo`).
     *
     * @return array<int, array{0: int, 1: int}>
     */
    public function chiestoDaQuestoPiano(PianoRate $piano, Gestione $gestione): array
    {
        $impegnate = DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->exists() ? [] : $this->vociImpegnateDagliAltri($piano, $gestione);

        return $this->chiestoDalPiano($piano, $this->vociDellaGestione($gestione), $impegnate);
    }

    /**
     * La frase che dice perché un piano senza voci associate chiede la voce (`chiestoDaUnAltroPiano`), in coda ai due messaggi della guardia; vuota se
     * nessuno dei piani nominati ha la riga vuota.
     *
     * @param list<array{piano: PianoRate, importo: int, capitolo: ?int, senzaVoci: bool}> $altri
     */
    private function frasiDeiPianiSenzaVoci(array $altri): string
    {
        $senza = collect($altri)->filter(fn (array $a) => $a['senzaVoci'])->pluck('piano')->values();
        if ($senza->isEmpty()) {
            return '';
        }

        return $senza->count() > 1
            ? sprintf(' I piani %s non hanno voci associate: prendono le voci che nessun altro piano del loro esercizio ha già, compresa questa.', $this->nomiDeiPiani($senza))
            : sprintf(' Il piano %s non ha voci associate: prende le voci che nessun altro piano del suo esercizio ha già, compresa questa.', $this->nomiDeiPiani($senza));
    }

    /**
     * Quanto chiede un piano su una voce, in centesimi e in valore assoluto, come lo chiederà il motore (Code 486 e 487): per ogni riga del piano, se
     * è la voce il suo importo o, senza importo, quello della voce; se è un capitolo sopra la voce, la parte del suo importo che il motore le passa
     * (`ripartoFraIFigli`, con le sottovoci nate fino alla creazione di quel piano); altrimenti niente. Un piano con la riga delle voci vuota la chiede se
     * il motore gliela farà prendere: le radici che nessun altro piano attivo del suo esercizio ha già. La guardia del già versato conta così anche gli
     * altri piani con la riga vuota, in qualunque esercizio (`chiestoDaUnAltroPiano`).
     */
    public function quantoChiedeSullaVoce(PianoRate $piano, Conto $voce): int
    {
        $voci = $this->vociDellaGestione($piano->gestione);
        $impegnate = DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->exists() ? [] : $this->vociImpegnateDagliAltri($piano, $piano->gestione);

        return $this->chiestoDalPiano($piano, $voci, $impegnate)[(int) $voce->id][0] ?? 0;
    }

    /**
     * Coda 489 (decisione 685 (3)): le voci da scrivere nella riga vuota di un piano perché il motore, con la riga scritta, chieda le stesse voci con gli
     * stessi importi. Sono le voci che il motore prende senza righe (`calcolaPerGestione`): le radici visibili del piano dei conti che nessun altro piano attivo
     * dello stesso esercizio ha già e, sotto una radice con una voce già presa, le sue sottovoci libere, a ogni livello. Null se la riga non si può
     * scrivere uguale: un capitolo con un importo suo e una sottovoce già presa (la sua riga prenderebbe anche quella, e senza la riga il suo importo si
     * perderebbe). Il ricalcolo le scrive senza importo (`GeneratePianoRateAction`, con `scriviLaRigaVuota`): il motore le legge con l'importo della voce, come prima.
     *
     * @return list<int>|null
     */
    public function vociDellaRigaVuota(PianoRate $pianoRate, Gestione $gestione): ?array
    {
        $voci = $this->vociDellaGestione($gestione);
        $impegnate = $this->vociImpegnateDagliAltri($pianoRate, $gestione);
        $scritte = [];
        foreach ($voci as $voce) {
            // Le radici visibili, come il motore senza righe (rilievo 2 dello scettico della tappa 6): il capitolo tecnico non si scrive nella riga.
            if ($voce->parent_id === null && ! $voce->is_tecnico && ! $this->sottovociLibere($voce, $impegnate, $scritte)) {
                return null;
            }
        }

        return $scritte;
    }

    /**
     * La discesa di `vociDellaRigaVuota` sotto una voce: se nessuna voce sotto di lei è già presa la voce intera, altrimenti le sue sottovoci libere; falso
     * se la voce ha un importo suo e una sottovoce già presa.
     *
     * @param list<int> $impegnate
     * @param list<int> $scritte
     */
    private function sottovociLibere(Conto $voce, array $impegnate, array &$scritte): bool
    {
        if (in_array((int) $voce->id, $impegnate, true)) {
            return true;
        }
        if (! $this->haVociPreseSotto($voce, $impegnate)) {
            $scritte[] = (int) $voce->id;

            return true;
        }
        if ((int) $voce->importo !== 0) {
            return false;
        }
        foreach ($voce->sottoconti as $figlio) {
            if (! $this->sottovociLibere($figlio, $impegnate, $scritte)) {
                return false;
            }
        }

        return true;
    }

    /**
     * La voce è negli altri piani, lei o tutte le sue sottovoci (fino in fondo): per il fermo delle voci già nei piani (`fermaPerLeVociGiaNeiPiani`).
     *
     * @param list<int> $impegnate
     */
    private function tuttaImpegnata(Conto $voce, array $impegnate): bool
    {
        if (in_array((int) $voce->id, $impegnate, true)) {
            return true;
        }
        $figli = $voce->sottoconti ?? collect();

        return $figli->isNotEmpty() && $figli->every(fn (Conto $figlio) => $this->tuttaImpegnata($figlio, $impegnate));
    }

    /** L'id della voce e quelli delle sue sottovoci caricate. @return list<int> */
    private function conLeSottovoci(Conto $voce): array
    {
        $ids = [(int) $voce->id];
        foreach ($voce->sottoconti ?? [] as $figlio) {
            $ids = [...$ids, ...$this->conLeSottovoci($figlio)];
        }

        return $ids;
    }

    /** @param list<int> $impegnate */
    private function haVociPreseSotto(Conto $voce, array $impegnate): bool
    {
        foreach ($voce->sottoconti as $figlio) {
            if (in_array((int) $figlio->id, $impegnate, true) || $this->haVociPreseSotto($figlio, $impegnate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Le voci impegnate per un piano senza righe: quelle nelle righe degli altri piani attivi dello stesso esercizio, che il motore salta (Coda 438,
     * decisione 183.2).
     *
     * @return list<int>
     */
    private function vociImpegnateDagliAltri(PianoRate $pianoRate, Gestione $gestione): array
    {
        return DB::table('piano_rate_capitoli')
            ->whereIn('piano_rate_id', $this->altriPianiAttiviDelloStessoEsercizio($pianoRate, $gestione)->pluck('id')->all())
            ->pluck('conto_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Le voci del piano dei conti della gestione, `id => Conto` in ordine di id, ognuna con le sue sottovoci (`sottoconti`, nello stesso ordine) e il
     * numero delle sue tabelle: una lettura sola per la guardia, che scende nei piani come il motore senza ricaricarle.
     *
     * @return array<int, Conto>
     */
    private function vociDellaGestione(?Gestione $gestione): array
    {
        $pianoConto = $gestione?->pianoConto;
        if ($pianoConto === null) {
            return [];
        }
        $voci = Conto::where('piano_conto_id', $pianoConto->id)->withCount('tabelleMillesimali')->orderBy('id')->get();
        $figli = $voci->groupBy(fn (Conto $c) => (int) $c->parent_id);
        foreach ($voci as $voce) {
            $voce->setRelation('sottoconti', new \Illuminate\Database\Eloquent\Collection(($figli[(int) $voce->id] ?? collect())->values()->all()));
        }

        return $voci->keyBy('id')->all();
    }

    /**
     * Una cifra su una voce come il motore la porta alle voci che la dividono sulle loro tabelle: la voce stessa se ha tabelle (o non ha sottovoci), le sue
     * sottovoci se è un capitolo senza tabelle, con le quote di `ripartoFraIFigli` (le sottovoci nate fino alla creazione del piano), a ogni livello:
     * `conto_id => centesimi`. La legge il tetto sulle voci per quello che un piano ha ricevuto su un capitolo con «Sposta spesa»
     * (`TettoSulleVoci::ricevutoConSpostaSpesa`): il ricevuto sta sulle sottovoci, dove il motore lo chiede.
     *
     * @return array<int, int>
     */
    public function comeLaDivideIlMotore(PianoRate $piano, int $contoId, int $importo): array
    {
        $voci = $this->vociDellaGestione($piano->gestione);
        $esito = [];
        $prima = $this->pianoRateCreatedAt;
        $esercizioDiPrima = $this->esercizioDegliImporti;
        $tabelleDiPrima = $this->tabelleDelleVociNelPiano;
        $this->pianoRateCreatedAt = $piano->created_at;
        $this->esercizioDegliImporti = $this->esercizioDi($piano)?->id;
        $this->tabelleDelleVociNelPiano = $this->tabelleNellEsercizioDelPiano($voci, $this->esercizioDegliImporti, (int) $piano->gestione_id);
        try {
            $scendi = function (int $id, int $cifra) use (&$scendi, $voci, &$esito): void {
                $voce = $voci[$id] ?? null;
                if ($voce === null || ($this->tabelleDelleVociNelPiano[$id] ?? (int) $voce->tabelle_millesimali_count) > 0 || $voce->sottoconti->isEmpty()) {
                    $esito[$id] = ($esito[$id] ?? 0) + $cifra;

                    return;
                }
                [, $quote] = $this->ripartoFraIFigli($voce, $cifra);
                if ($quote === []) {
                    $esito[$id] = ($esito[$id] ?? 0) + $cifra;

                    return;
                }
                foreach ($quote as $figlioId => $quota) {
                    $scendi((int) $figlioId, (int) $quota);
                }
            };
            $scendi($contoId, $importo);
        } finally {
            $this->pianoRateCreatedAt = $prima;
            $this->esercizioDegliImporti = $esercizioDiPrima;
            $this->tabelleDelleVociNelPiano = $tabelleDiPrima;
        }

        return $esito;
    }

    /**
     * Quante tabelle aveva ogni voce nell'esercizio del piano, per le voci che quell'esercizio ha fotografato (Coda 956); vuoto se non ne ha, o senza esercizio.
     *
     * @param array<int, Conto> $voci `vociDellaGestione`
     * @return array<int, int>
     */
    private function tabelleNellEsercizioDelPiano(array $voci, ?int $esercizioId, int $gestioneId): array
    {
        if ($esercizioId === null) {
            return [];
        }
        $millesimi = \App\Services\Gestionale\MillesimiDellEsercizio::per($esercizioId, $gestioneId);
        if (! $millesimi->haLaFotografia()) {
            return [];
        }
        $fotografate = array_values(array_filter(array_map('intval', array_keys($voci)), fn (int $id) => $millesimi->haLaVoce($id)));

        return array_map('count', $millesimi->legami($fotografate));
    }

    /**
     * Quanto chiede un piano su ogni voce che divide sulle sue tabelle, con la discesa del motore (`processaConti`): `conto_id => [centesimi, riga]`,
     * dove `riga` è la voce della riga del piano da cui il motore ci arriva (la voce stessa, o un capitolo sopra di lei). Le righe con il loro importo,
     * o senza con l'importo della voce; un capitolo senza tabelle divide il suo importo fra le sottovoci nate fino alla creazione del piano
     * (`ripartoFraIFigli`, la stessa funzione del motore); senza righe, le radici visibili, saltando le voci `$impegnate`.
     *
     * @param array<int, Conto> $voci `vociDellaGestione`
     * @param list<int> $impegnate
     * @return array<int, array{0: int, 1: int}>
     */
    private function chiestoDalPiano(PianoRate $piano, array $voci, array $impegnate = []): array
    {
        $righe = DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->get(['conto_id', 'importo']);
        $importi = [];
        foreach ($righe as $riga) {
            if ($riga->importo !== null) {
                $importi[(int) $riga->conto_id] = (int) $riga->importo;
            }
        }
        $nelleRighe = $righe->pluck('conto_id')->map(fn ($id) => (int) $id)->all();
        // Senza righe, le radici che il motore prende: le visibili (`calcolaPerGestione`, rilievo 2 dello scettico della tappa 6).
        $partenza = array_values(array_filter($voci, fn (Conto $v) => $righe->isEmpty() ? $v->parent_id === null && ! $v->is_tecnico : in_array((int) $v->id, $nelleRighe, true)));

        $chiesto = [];
        $fatte = [];
        $prima = $this->pianoRateCreatedAt;
        $esercizioDiPrima = $this->esercizioDegliImporti;
        $tabelleDiPrima = $this->tabelleDelleVociNelPiano;
        $this->pianoRateCreatedAt = $piano->created_at;
        $this->esercizioDegliImporti = $this->esercizioDi($piano)?->id;
        $this->tabelleDelleVociNelPiano = $this->tabelleNellEsercizioDelPiano($voci, $this->esercizioDegliImporti, (int) $piano->gestione_id);
        try {
            $this->scendiComeIlMotore($partenza, $importi, $righe->isEmpty() ? $impegnate : [], $fatte, $chiesto, null);
        } finally {
            $this->pianoRateCreatedAt = $prima;
            $this->esercizioDegliImporti = $esercizioDiPrima;
            $this->tabelleDelleVociNelPiano = $tabelleDiPrima;
        }

        return $chiesto;
    }

    /**
     * Il cammino di `processaConti` senza dividere niente fra le persone: una voce con l'importo del piano e le sue tabelle lo chiede; un capitolo senza
     * tabelle lo passa alle sottovoci (`ripartoFraIFigli`) e scende; una voce senza l'importo del piano chiede il suo e scende nelle sottovoci.
     *
     * @param iterable<Conto> $conti
     * @param array<int,int> $importi gli importi del piano per voce, come `pivotOverrides`
     * @param list<int> $impegnate
     * @param array<int,bool> $fatte come `processatiIds`
     * @param array<int, array{0: int, 1: int}> $chiesto
     */
    private function scendiComeIlMotore(iterable $conti, array &$importi, array $impegnate, array &$fatte, array &$chiesto, ?int $riga): void
    {
        foreach ($conti as $conto) {
            $id = (int) $conto->id;
            if (in_array($id, $impegnate, true) || isset($fatte[$id])) {
                continue;
            }
            $fatte[$id] = true;
            $daRiga = $riga ?? $id;

            if (isset($importi[$id])) {
                if (($this->tabelleDelleVociNelPiano[$id] ?? (int) $conto->tabelle_millesimali_count) > 0) {
                    $chiesto[$id] = [abs($importi[$id]), $daRiga];
                } elseif ($conto->sottoconti->isNotEmpty()) {
                    [$figli, $quote] = $this->ripartoFraIFigli($conto, $importi[$id]);
                    foreach ($quote as $figlioId => $quota) {
                        $importi[(int) $figlioId] = $quota;
                    }
                    $this->scendiComeIlMotore($figli, $importi, $impegnate, $fatte, $chiesto, $daRiga);
                }
                continue;
            }

            if ((int) $conto->importo !== 0) {
                $chiesto[$id] = [abs((int) $conto->importo), $daRiga];
            }
            if ($conto->sottoconti->isNotEmpty()) {
                $this->scendiComeIlMotore($conto->sottoconti, $importi, $impegnate, $fatte, $chiesto, $daRiga);
            }
        }
    }

    /**
     * Code 487: la frase che dice con quale capitolo i piani chiedono la voce, quando la chiedono attraverso un capitolo sopra di lei; vuota se nessuno.
     * « La voce è chiesta con il capitolo «Manutenzione» dal piano «Preventivo 2026».», «… da questo piano e dal piano «M27».».
     *
     * @param array<int, Conto> $voci
     * @param int|null $capitoloMio il capitolo della riga di questo piano, se la chiede attraverso un capitolo
     * @param list<array{piano: PianoRate, importo: int, capitolo: ?int}> $altri
     */
    private function frasiDelCapitolo(array $voci, ?int $capitoloMio, array $altri): string
    {
        $perCapitolo = [];
        if ($capitoloMio !== null) {
            $perCapitolo[$capitoloMio][] = null;
        }
        foreach ($altri as $a) {
            if ($a['capitolo'] !== null) {
                $perCapitolo[$a['capitolo']][] = $a['piano'];
            }
        }
        if ($perCapitolo === []) {
            return '';
        }

        $parti = [];
        foreach ($perCapitolo as $capitoloId => $chi) {
            $piani = collect(array_values(array_filter($chi)));
            $da = [];
            if (in_array(null, $chi, true)) {
                $da[] = 'da questo piano';
            }
            if ($piani->isNotEmpty()) {
                $da[] = ($piani->count() > 1 ? 'dai piani ' : 'dal piano ') . $this->nomiDeiPiani($piani);
            }
            $parti[] = 'con il capitolo «' . ($voci[$capitoloId]->nome ?? '') . '» ' . implode(' e ', $da);
        }

        return ' La voce è chiesta ' . implode(', e ', $parti) . '.';
    }

    /** Coda 438: dove l'amministratore dice per quale esercizio vale il già versato di una voce. */
    private const DOVE_SI_INDICA_L_ESERCIZIO = 'Se il già versato è di un esercizio solo, indicalo nella pagina «Già versato» della voce:';

    // =========================================================================
    // MOTORE STRAORDINARIO
    // =========================================================================

    /**
     * Calcola le quote per una rateizzazione di fatture straordinarie.
     *
     * @param PianoRate $pianoRate Il piano rate contenente le fatture straordinarie
     * @return array Quote calcolate, raggruppate per anagrafica_id e immobile_id
     */
    public function calcolaDaFattureStraordinarie(PianoRate $pianoRate, PeriodoCompetenza|EsitoCompetenza|null $periodo = null, bool $soloLettura = false, bool $conNoteCollegate = true): array
    {
        // Coda 571: in sola lettura il motore non scrive nel registro, come nel consuntivo.
        if ($soloLettura && ! $this->inSilenzio) {
            return $this->inSilenzio(fn () => $this->calcolaDaFattureStraordinarie($pianoRate, $periodo, $soloLettura, $conNoteCollegate));
        }
        // La natura della gestione del piano, per l'addebito diretto di un'unità in usufrutto (`ordinariaAllUsufruttuario`).
        $this->tipoGestioneDelleFatture = $pianoRate->gestione?->tipo;
        $this->impostaCompetenzaBase($periodo, NaturaGestione::Straordinaria);
        $this->competenzaNonRisolta = false;
        $this->competenzaRisoltaPerFattura = false;
        $this->nominaleMinimoPerConto = [];
        // Nello straordinario la competenza è **per fattura** (dichiarata, o la delibera): si decide qui
        // sotto, fattura per fattura, e `distribuisciSuTabelle()` non deve raffinarla per capitolo.
        $this->competenzaPerConto = false;
        $this->pivotCapitoloIds = [];
        $this->destinatariCambiati = [];
        $this->esercizioDelGiaVersato = $this->esercizioDi($pianoRate)?->id;
        $this->esercizioDegliImporti = $this->esercizioDelGiaVersato;
        $this->millesimi = $this->esercizioDegliImporti === null ? null : \App\Services\Gestionale\MillesimiDellEsercizio::per($this->esercizioDegliImporti, (int) $pianoRate->gestione_id);
        $this->pianoDelGiaVersato = null;
        $this->scopertiAccumulati = [];
        $this->millesimiNonCompilati = [];
        $this->eccedenzeCopertura = [];
        $this->importiRipartiti = [];
        $this->nettingApplicato = [];
        $this->addebitiDiretti  = [];
        $this->righeDettaglio   = [];
        $this->zeriRegistrati   = [];
        $this->radiciCache      = [];

        // Carichiamo le fatture col pivot: importo_collegato è la quota della
        // fattura effettivamente finanziata da QUESTO piano (residuo/split).
        $fatture = $pianoRate->fattureStraordinarie()->get();
        // A chi va la spesa di un'unità con la data fuori dal periodo del piano: la scelta scritta per la riga (`AChiVaLaSpesaVecchia`).
        $this->scelteSpese = \App\Models\Gestionale\SceltaSpesaSenzaPeriodo::perRighe(DB::table('righe_fattura')->whereIn('fattura_passiva_id', $fatture->pluck('id')->all())
            ->whereNotNull('immobile_id')->pluck('id')->map(fn ($id) => (int) $id)->all());
        // E dopo un passaggio, come l'amministratore ha scelto che vada la spesa data a una persona (`SpeseAssegnateNelPassaggio::perRighe`).
        $personali = array_keys(array_filter($this->scelteSpese, fn ($s) => $s->scelta === \App\Models\Gestionale\SceltaSpesaSenzaPeriodo::PERSONA));
        $conPassaggi = \App\Services\Subentro\SpeseAssegnateNelPassaggio::conPassaggi($personali);
        $this->spesePerPersona = $conPassaggi === [] ? [] : array_intersect_key(\App\Services\Subentro\SpeseAssegnateNelPassaggio::perRighe(array_keys($conPassaggi)), $conPassaggi);
        $this->scelteNonValide = [];

        if ($fatture->isEmpty()) {
            throw new \RuntimeException(
                "Piano straordinario ID {$pianoRate->id} non ha fatture collegate. Impossibile calcolare le quote."
            );
        }

        $totali             = [];
        $righeElaborate     = 0;
        $copertureElaborate = 0;

        // Coda 165 (1.11.0-beta.36): le note di credito del fornitore collegate alle fatture del piano. Una query per
        // tutto il piano; chi non ha note non compare e si ripartisce come prima. `$conNoteCollegate = false` lo chiede
        // solo la stampa **ricostruita** di un piano che ha già le quote (`DettaglioRiparto`): deve spiegare le quote che
        // esistono, e una nota collegata dopo — con incassi le rate restano, per decisione — spostava l'addebito da
        // un'unità all'altra sulla carta (R6 della Fase 1-bis).
        $netti = $conNoteCollegate
            ? \App\Services\Gestionale\NettoNoteCollegate::perFatture($fatture->pluck('id')->all())
            : [];

        // Accumulatore per conto: più fatture (o più componenti della stessa
        // fattura) possono puntare allo STESSO conto imprevisto — due sopravvenienze
        // pregresse sul medesimo capitolo, ad esempio. Il netting del già-versato
        // (dentro distribuisciSuTabelle) va applicato UNA sola volta per conto per
        // chiamata: chiamarlo una volta per componente lo sottrarrebbe più volte
        // nella stessa esecuzione, anche a monte di qualunque split fra piani.
        $importiPerConto = [];
        /** @var array<string, EsitoCompetenza> la competenza per (conto, competenza): due fatture sullo stesso conto con competenze diverse sono due chiamate */
        $competenzePerConto = [];

        foreach ($fatture as $fattura) {
            // Decisioni 11 e 12: competenza dichiarata sulla fattura → data della delibera → **stop**.
            // Senza competenza e senza delibera il motore non scende al periodo della gestione: si ferma
            // e chiede la data, che è un fatto dell'assemblea e non del programma. In sola lettura
            // (l'anteprima di `DettaglioRiparto`) non si ferma: quella fattura va atemporale e lo dice
            // con `competenza_non_risolta`, mentre le fatture con la competenza dichiarata restano
            // temporali come alla generazione (verifica S4: prima l'anteprima azzerava tutto). Vale per
            // la natura **straordinaria** (che decide la gestione, decisione 11). Su una gestione ordinaria
            // la competenza dichiarata sulla fattura **prevale** anche qui (decisione 26, 1.11.0-beta.35:
            // fino alla beta.34 la si ignorava e la pregressa del 2025 si divideva sui giorni del 2026);
            // senza, il piano da fatture va pro rata sulla base come ogni ordinario.
            $esitoFattura = null;
            if ($this->competenzaBase !== null) {
                if ($this->competenzaBase->natura === NaturaGestione::Straordinaria) {
                    $esitoFattura = (new RisolutoreCompetenza())->perStraordinaria(
                        $fattura->competenza_dal,
                        $fattura->competenza_al,
                        $pianoRate->data_delibera_assemblea,
                        divergenzaTipoPiano: $this->competenzaBase->divergenzaTipoPiano,
                    );
                    // Coda 688: nel piano dei lavori urgenti la fattura senza periodo prende il giorno dei lavori del piano, che arriva come base dalla
                    // competenza del piano (`CompetenzaDelPiano`, lo stesso punto delle voci); quella con il suo periodo l'ha già preso qui sopra.
                    if ($esitoFattura->richiedeDelibera && $pianoRate->tipo_autorizzazione === 'urgenza' && ! $this->competenzaBase->richiedeDelibera) {
                        $esitoFattura = $this->competenzaBase;
                    }
                    if ($esitoFattura->richiedeDelibera) {
                        if (! $soloLettura) {
                            throw new RichiedeDeliberaException($pianoRate, $fattura);
                        }
                        $esitoFattura = null;
                        $this->competenzaNonRisolta = true;
                    } else {
                        $this->competenzaRisoltaPerFattura = true;
                    }
                } else {
                    $esitoFattura = (new RisolutoreCompetenza())->perFattura($fattura->competenza_dal, $fattura->competenza_al, $this->competenzaBase);
                }
            }
            $this->impostaCompetenzaCorrente($esitoFattura);

            // -----------------------------------------------------------------
            // 1. COMPONENTI STRAORDINARI DELLA FATTURA
            //    - Fattura corrente: SOLO righe imprevisto/ad personam
            //      (is_sopravvenienza OR immobile_id). Le righe ordinarie
            //      (capitolo a preventivo) NON fanno parte dello straordinario.
            //      Stesso filtro usato dal carrello (FetchFattureStraordinarie 1a)
            //      e dalla marcatura is_rateizzata nel PianoRateController.
            //    - Fattura pregressa: nessuna riga_fattura → si usa la copertura
            //      'sopravvenienza' (fattura_coperture), agganciata a un Conto
            //      con tabelle millesimali (FetchFattureStraordinarie 1b).
            // -----------------------------------------------------------------
            $componenti = [];

            if ($fattura->is_pregresso) {
                // Una copertura «sopravvenienza» senza voce (un dato delle versioni di prima: oggi la registrazione la rifiuta) non ha tabelle: con le
                // altre la pagava la tabella della parte con la voce. Ci si ferma e si dice che cosa si può fare: la pregressa non si modifica
                // (`FatturaPassivaService::motivoBloccoModifica`): si storna e si registra di nuovo con la voce (la stornata non occupa più il suo
                // numero nell'indice unico, `chiave_storno`), oppure il piano si fa senza di lei.
                $senzaVoce = (int) DB::table('fattura_coperture')->where('fattura_passiva_id', $fattura->id)->where('tipo_copertura', 'sopravvenienza')
                    ->whereNull('conto_id')->sum('importo');
                if ($senzaVoce !== 0) {
                    throw new \RuntimeException(sprintf('Impossibile generare: la fattura pregressa n. %s ha una copertura «Fuori preventivo» di € %s senza voce, e il '
                        . 'piano non sa su quali tabelle chiederla. Una pregressa non si modifica: stornala e registrala di nuovo con la voce della '
                        . 'copertura, oppure crea il piano senza di lei.',
                        $fattura->numero_documento ?? 'S/N', number_format(abs($senzaVoce) / 100, 2, ',', '.')));
                }
                $coperture = DB::table('fattura_coperture')
                    ->where('fattura_passiva_id', $fattura->id)
                    ->where('tipo_copertura', 'sopravvenienza')
                    ->whereNotNull('conto_id')
                    ->get();
                // Coda 743 (1.12.0-beta.14): la copertura di un ripianamento del debito ereditato è del piano che l'ha scritta (il suo segno). Il piano del
                // ripianamento riparte la sua, con la sua voce e la sua tabella; gli altri piani non la toccano. Con due ripianamenti sulla stessa pregressa,
                // uno sulla proprietà e uno sulle scale, il motore mescolava le due voci in ogni piano.
                $segno = \App\Services\Gestionale\RipianamentoDelDeficit::segno($pianoRate);
                $diQuesto = $coperture->filter(fn ($c) => $c->nota_amministratore === $segno);
                $coperture = $diQuesto->isNotEmpty() ? $diQuesto
                    : $coperture->reject(fn ($c) => \App\Services\Gestionale\RipianamentoDelDeficit::eDiUnRipianamento($c->nota_amministratore));

                foreach ($coperture as $cop) {
                    // La copertura «Fuori preventivo» di una fattura ha il segno positivo; una negativa nasce solo su una nota di credito
                    // (`FatturaPassivaService`), che non entra in un piano: il carrello offre solo fatture e la richiesta rifiuta il resto. Se
                    // arriva lo stesso, il piano non la chiede come una spesa: si ferma e dice quale fattura.
                    $imp = (int) $cop->importo;
                    if ($imp < 0) {
                        throw new \RuntimeException(sprintf('Impossibile generare: la fattura pregressa n. %s ha una copertura «Fuori preventivo» negativa (%s): '
                            . 'è una nota di credito, e una nota non si chiede ai condòmini con un piano. Togli il documento dal piano e collega la nota alla '
                            . 'fattura che rettifica, dall\'elenco delle fatture.',
                            $fattura->numero_documento ?? 'S/N', MoneyHelper::format(abs($imp))));
                    }
                    if ($imp === 0) continue;

                    $componenti[] = ['immobile_id' => null, 'conto_id' => (int) $cop->conto_id, 'importo' => $imp];
                    $copertureElaborate++;
                }
            } else {
                $righe = DB::table('righe_fattura')
                    ->where('fattura_passiva_id', $fattura->id)
                    ->where(function ($q) use ($pianoRate) {
                        $q->where('is_sopravvenienza', true)
                          ->orWhereNotNull('immobile_id')
                          // Coda 742: la riga su una voce che nel preventivo vale € 0, come la offre il carrello, o quella che questo piano ha già preso
                          // (resta sua anche se la voce ha preso poi una cifra in un altro piano).
                          ->orWhere(fn ($z) => \App\Services\Gestionale\VoceFuoriDalPreventivo::righeOPrese($z, 'righe_fattura', (int) $pianoRate->id));
                    })
                    ->get();

                foreach ($righe as $riga) {
                    // ⚠️ **Il segno si tiene: qui si generano le quote VERE che i condòmini
                    // pagano** (Fase 1-bis della beta.18, rilievo 5). Con `abs()` una rettifica
                    // in diminuzione veniva ADDEBITATA invece che accreditata: righe di
                    // sopravvenienza +€ 1.200,00 e −€ 200,00 sullo stesso capitolo davano un
                    // naturale di € 1.400,00 invece di € 1.000,00, e il piano rate chiedeva
                    // € 400,00 più del documento — due volte lo storno, la stessa firma
                    // aritmetica del difetto corretto nel motore contabile.
                    //
                    // Il valore negativo non ha bisogno di trattamento speciale a valle:
                    // l'accumulo per conto qui sotto somma già con il segno
                    // (`$importiPerConto[...] += $importoComp`), la guardia `$naturale <= 0`
                    // ferma il caso in cui gli storni superano gli addebiti, e la
                    // distribuzione proporzionale è indifferente al segno del singolo peso.
                    $imp = (int) ($riga->importo_imponibile + $riga->importo_iva);
                    if ($imp === 0) continue;

                    if (is_null($riga->immobile_id) && is_null($riga->conto_id)) {
                        Log::warning("calcolaDaFattureStraordinarie: riga senza conto_id e senza immobile_id, saltata.", [
                            'riga_id'            => $riga->id,
                            'fattura_passiva_id' => $riga->fattura_passiva_id,
                        ]);
                        continue;
                    }

                    $componenti[] = [
                        'immobile_id' => is_null($riga->immobile_id) ? null : (int) $riga->immobile_id,
                        'conto_id'    => is_null($riga->conto_id) ? null : (int) $riga->conto_id,
                        'importo'     => $imp,
                        'riga_id'     => (int) $riga->id,
                        'descrizione' => $riga->descrizione ?? null,
                        // La voce scelta sulla riga di un'unità (la voce comune resta vuota): l'ordine dell'addebito la segue (`ordineDellAddebito`).
                        'voce_addebito' => is_null($riga->immobile_id) || empty($riga->conto_addebito_id) ? null : (int) $riga->conto_addebito_id,
                    ];
                    $righeElaborate++;
                }
            }

            // Coda 165: la nota collegata toglie dalla parte che il piano finanzia ciò che le sue righe dicono — l'unità
            // di una riga ad personam, la voce di una riga fuori preventivo. Prima dello scaling su importo_collegato:
            // con il pivot a zero il piano chiede così il netto, e con la nota su un'unità è quell'unità a non pagare
            // più, non tutti in proporzione.
            if (isset($netti[$fattura->id])) {
                $componenti = \App\Services\Gestionale\NettoNoteCollegate::applicaAiComponenti($componenti, $netti[$fattura->id]['componenti']);
            }

            if (empty($componenti)) continue;

            // -----------------------------------------------------------------
            // 2. IMPORTO EFFETTIVO DA RIPARTIRE (rispetta importo_collegato)
            //    Un piano può finanziare solo una parte della fattura (residuo,
            //    split su più piani): importo_collegato è la quota reale a carico
            //    di QUESTO piano. Fallback difensivo al totale naturale se il
            //    pivot è mancante/0 (dati storici o piani ante-colonna) → in quel
            //    caso si distribuisce l'intero, esattamente come prima.
            // -----------------------------------------------------------------
            $naturale = array_sum(array_column($componenti, 'importo'));
            if ($naturale <= 0) continue;

            // Decisione 26, punto 3: una pregressa registrata senza periodo è un costo di un esercizio passato che il
            // motore può ripartire solo sui giorni della base (o sul giorno della delibera). Il programma non sa se in
            // quell'anno l'unità era di qualcun altro, quindi non indovina: lo dice al cancello (2), che chiede la nota
            // anche quando nessun titolare cambia nell'anno. Solo se la fattura qui ripartisce qualcosa: una pregressa
            // che non contribuisce (una copertura senza conto, scartata sopra) non ha giorni da dichiarare (R4 della
            // Fase 1-bis).
            if ($fattura->is_pregresso && ($fattura->competenza_dal === null || $fattura->competenza_al === null)
                && $esitoFattura !== null && $esitoFattura->risolto()) {
                $this->registraCambiamento([
                    'immobile_id'    => null,
                    'tipologia'      => '',
                    'conto_id'       => null,
                    'motivo'         => 'pregressa_senza_periodo',
                    'fattura_id'     => (int) $fattura->id,
                    'fattura_numero' => (string) $fattura->numero_documento,
                    'gradino'        => $esitoFattura->gradino?->value,
                    'periodo'        => $esitoFattura->periodi?->toArray(),
                ]);
            }

            $collegato = (int) ($fattura->pivot->importo_collegato ?? 0);
            $target    = $collegato > 0 ? $collegato : $naturale;
            // Coda 165: con il pivot a zero («tutto») il piano chiede la fattura al netto delle note collegate. Le note
            // sulla parte del piano le ha già tolte `NettoNoteCollegate::applicaAiComponenti`; qui morde il tetto del documento, cioè una
            // nota non attribuibile che la parte a preventivo non basta ad assorbire. `FatturaPassiva::chiestoDaiPiani`
            // legge lo stesso numero (R2 della Fase 1-bis).
            if ($collegato === 0 && isset($netti[$fattura->id])) {
                $target = min($naturale, $netti[$fattura->id]['netto']);
                if ($target <= 0) {
                    continue;
                }
            }

            // Finanziamento intero (target == naturale): ogni componente mantiene
            // il suo importo esatto → identico alla distribuzione riga-per-riga.
            // Solo il finanziamento parziale attiva lo scaling penny-perfect.
            if ($target === $naturale) {
                $importiComponenti = array_column($componenti, 'importo');
            } else {
                $pesi = [];
                foreach ($componenti as $i => $c) {
                    $pesi[$i] = $c['importo'] / $naturale;
                }
                $importiComponenti = MoneyHelper::distribuisciPesiNormalizzati($pesi, $target);
            }

            // -----------------------------------------------------------------
            // 3. ACCUMULO PER CONTO (l'addebito diretto invece resta immediato:
            //    non passa dal netting, ogni immobile ha la sua riga_fattura)
            // -----------------------------------------------------------------
            foreach ($componenti as $i => $c) {
                $importoComp = (int) ($importiComponenti[$i] ?? 0);
                if ($importoComp === 0) continue;

                if (!is_null($c['immobile_id'])) {
                    // La spesa data a una persona nel piano, dopo un passaggio in cui l'amministratore l'ha divisa: una parte per persona, ognuna
                    // sul tratto in cui era titolare dell'unità (`divisioneNelPassaggio`).
                    $divisa = $this->divisioneNelPassaggio($fattura, $esitoFattura, (int) $c['immobile_id'], $c['riga_id'] ?? null, $importoComp, $soloLettura);
                    if ($divisa !== null) {
                        foreach ($divisa as [$competenzaDellaParte, $persona, $parte]) {
                            $this->impostaCompetenzaCorrente($competenzaDellaParte);
                            $this->addebitaDiretto($c['immobile_id'], $parte, $totali, $c['riga_id'] ?? null, $c['conto_id'], $c['descrizione'] ?? null, $c['voce_addebito'] ?? null, $persona);
                        }
                        $this->impostaCompetenzaCorrente($esitoFattura);
                        continue;
                    }
                    // La spesa di una sola unità senza competenza scritta, su una gestione ordinaria, è di chi era titolare il giorno della
                    // fattura: lo stesso giorno del consuntivo per persona (`ConsuntivoPerPersona::personali`). Prima si divideva sui giorni del
                    // piano, e il conguaglio spostava la differenza fra chi vende e chi compra. La spesa con la data fuori dal periodo del piano va
                    // come l'amministratore ha scelto nel carrello (`giornoDellaSpesaPersonale`): sui giorni del piano, se non ha scelto altro.
                    [$giorno, $soloPersona] = $this->giornoDellaSpesaPersonale($fattura, $esitoFattura, (int) $c['immobile_id'], $c['riga_id'] ?? null, $soloLettura);
                    if ($giorno !== null) {
                        $this->impostaCompetenzaCorrente($giorno);
                    }
                    $this->addebitaDiretto($c['immobile_id'], $importoComp, $totali, $c['riga_id'] ?? null, $c['conto_id'], $c['descrizione'] ?? null, $c['voce_addebito'] ?? null, $soloPersona);
                    if ($giorno !== null) {
                        $this->impostaCompetenzaCorrente($esitoFattura);
                    }
                    continue;
                }

                // B2: l'accumulo è per (conto, competenza). Due fatture sullo stesso conto imprevisto con
                // competenze diverse — una dichiarata, una alla delibera — non si fondono in un periodo che
                // non è di nessuna delle due: sono due chiamate di `distribuisciSuTabelle()` sullo stesso
                // conto, che il netting regge già (è proporzionale alla quota di ogni chiamata sul
                // nominale: acconto e saldo). Senza competenza la chiave è il solo conto, come prima.
                $chiave = $c['conto_id'] . '|' . ($esitoFattura === null ? '' : json_encode($esitoFattura->toArray()));
                $importiPerConto[$chiave] = ($importiPerConto[$chiave] ?? 0) + $importoComp;
                $competenzePerConto[$chiave] = $esitoFattura;
            }
        }

        // Il totale per conto su tutte le competenze: è il nominale minimo del netting (vedi la proprietà).
        foreach ($importiPerConto as $chiave => $importoComp) {
            $cid = (int) explode('|', (string) $chiave, 2)[0];
            $this->nominaleMinimoPerConto[$cid] = ($this->nominaleMinimoPerConto[$cid] ?? 0) + abs($importoComp);
        }

        // Distribuzione: UNA sola chiamata per conto **e competenza** su tutto il piano, sul totale
        // accumulato da tutte le fatture/componenti che lo riguardano.
        foreach ($importiPerConto as $chiave => $importoComp) {
            if ($importoComp === 0) continue;

            $contoId = (int) explode('|', (string) $chiave, 2)[0];
            $this->impostaCompetenzaCorrente($competenzePerConto[$chiave] ?? null);

            $conto = Conto::with([
                'tabelleMillesimali.tabella.quote.immobile.anagrafiche',
                'tabelleMillesimali.ripartizioni',
            ])->find($contoId);

            if (!$conto) {
                Log::warning("calcolaDaFattureStraordinarie: conto_id={$contoId} non trovato, componente saltato.", [
                    'piano_rate_id' => $pianoRate->id,
                ]);
                continue;
            }
            $this->millesimi?->sovrapponiAlPiano([$conto]);

            $importoConto = in_array($conto->tipo, ['spesa', 'uscita'])
                ? $importoComp
                : -$importoComp;

            $this->distribuisciSuTabelle($conto, $importoConto, $totali);
        }

        Log::info("=== CALCOLO STRAORDINARIO COMPLETATO ===", [
            'piano_rate_id'       => $pianoRate->id,
            'fatture'             => $fatture->count(),
            'righe_elaborate'     => $righeElaborate,
            'coperture_pregresse' => $copertureElaborate,
            'soggetti_trovati'    => count($totali),
        ]);

        return $totali;
    }

    // =========================================================================
    // CONSUNTIVO
    // =========================================================================

    /**
     * La spesa dell'esercizio divisa fra le persone con la regola del preventivo: le stesse tabelle, gli stessi titolari, gli stessi giorni.
     *
     * **Ordinaria**: `$cifre` è `conto_id => centesimi con il segno` (lo speso per voce del giornale; una voce di entrata è negativa e
     * si divide così, senza rifare la regola del tipo). Ogni voce si divide sul conto su cui la divide il piano dell'esercizio che la
     * tiene (`capitoli`, `conto_id => id della riga del piano`): dalla riga del piano, la voce stessa o un suo capitolo, si scende verso
     * la voce come `processaConti` con l'importo forzato, e divide il primo conto che ha delle tabelle; se nessuno ne ha, la voce resta
     * non attribuita. Senza un piano che la tenga, la voce si divide sulle sue tabelle. Le voci che finiscono sullo stesso conto si
     * sommano e si dividono una volta, al centesimo sull'intera voce; una spesa scritta su un capitolo senza tabelle si divide fra le
     * sottovoci come nel preventivo. `diviso_su` dice dove è finita ogni voce (`voce => [conto => centesimi]`), e `uscite`, le persone e
     * `non_attribuite` hanno le chiavi del conto diviso. Il periodo è quello del preventivo: i tratti del capitolo, poi la gestione
     * chiusa, poi l'esercizio.
     *
     * **Straordinaria**: `$cifre` è una lista di righe `['conto_id', 'importo', 'competenza_dal', 'competenza_al']`, una per riga di
     * fattura; ogni riga ha la competenza dichiarata, altrimenti il giorno della delibera (`delibere`, le date dei piani della gestione;
     * `data_delibera` per una sola); le righe dello stesso conto con la stessa competenza si dividono insieme, sul conto della riga, come
     * nel piano da fatture. Se una riga non dichiara la competenza e la delibera non c'è, o i piani ne hanno più d'una con date diverse,
     * la gestione **non si calcola** e lo dice: sotto la delibera non si scende, e il programma non sceglie fra due delibere. Una riga può dire la sua
     * delibera (`delibera`, e `delibere_diverse` se il suo esercizio ne ha più d'una): l'opera su più esercizi, ogni spesa con i piani del suo esercizio.
     * `divisioni` dice quante volte ogni conto è stato diviso (una per competenza): ogni divisione ha il suo resto del centesimo.
     *
     * Legge e basta: niente righe salvate, niente guardia, niente già versato tolto, il registro taciuto. Le righe di spiegazione si
     * tengono solo per le persone di `righe_per`. Il resto del centesimo si dà sull'intera voce, fra tutte le chiavi. Alla fine il
     * motore non tiene niente della lettura: i registri e il periodo tornano vuoti. Con `per_tabella` la risposta ha anche la spesa per persona,
     * unità e tabella di tutte le persone (`per_tabella`: le righe, le tabelle, i millesimi, i ruoli), sommata dalle stesse righe del dettaglio.
     *
     * **La competenza scritta sulla fattura di un'ordinaria** (`competenze_scritte`, le righe per fattura delle voci con la competenza dichiarata): dove
     * la fattura la dice, la sua spesa va a chi era titolare in quei giorni, tagliati sull'esercizio; altrimenti il capitolo e i giorni (vedi
     * `lavoriOrdinari`). La risposta dice per ogni unità e conto la spesa con la competenza scritta, sommata, il primo e l'ultimo giorno, quante spese e la
     * parte di ognuno (`competenze_scritte`).
     *
     * **Le letture di fine anno** (`LettureDiFineAnno`): una voce che le ha per l'esercizio si divide con le loro percentuali al posto dei coefficienti
     * della voce; `letture` dice per voce i coefficienti del preventivo e le percentuali del consuntivo, tabella per tabella.
     *
     * @param array<int,int>|list<array{conto_id:int, importo:int, competenza_dal?:mixed, competenza_al?:mixed}> $cifre
     * @param array{data_delibera?:mixed, delibere?:list<string>, righe_per?:list<int>, capitoli?:array<int,int>, per_tabella?:bool, competenze_scritte?:list<array<string,mixed>>} $opzioni
     * @return array{persone: array<int, array<int, array<int,int>>>, uscite: array<int,int>, diviso_su: array<int, array<int,int>>, non_attribuite: array<int,int>, motivi: array<int, array<string,int>>, righe: list<array<string,mixed>>, non_calcolabile: ?string, per_tabella: ?array, competenze_scritte: array<int, array<int, array<string,mixed>>>, divisioni: array<int,int>, letture: array<int, array{voce: string, al: string, nomi: array<int,string>, preventivo: array<int,float>, consuntivo: array<int,float>}>}
     */
    public function consuntivoPerGestione(Gestione $gestione, \App\Models\Esercizio $esercizio, array $cifre, array $opzioni = []): array
    {
        $esito = ['persone' => [], 'uscite' => [], 'diviso_su' => [], 'non_attribuite' => [], 'motivi' => [], 'righe' => [], 'non_calcolabile' => null, 'per_tabella' => null,
            'competenze_scritte' => [], 'divisioni' => [], 'letture' => []];
        $natura = NaturaGestione::daStringa($gestione->tipo);

        return $this->inSilenzio(function () use ($gestione, $esercizio, $cifre, $opzioni, $esito, $natura) {
            return $this->calcolaConsuntivo($gestione, $esercizio, $cifre, $opzioni, $esito, $natura);
        });
    }

    /**
     * Le letture del motore (la stampa, la ricostruzione, il consuntivo) non scrivono nel registro: si spegne e si rimette com'era, anche se il calcolo
     * si ferma con un'eccezione (Coda 571).
     */
    private function inSilenzio(callable $fai): mixed
    {
        $registro = Log::getFacadeRoot();
        $prima = $this->inSilenzio;
        Log::swap(new \Psr\Log\NullLogger());
        $this->inSilenzio = true;

        try {
            return $fai();
        } finally {
            Log::swap($registro);
            $this->inSilenzio = $prima;
        }
    }

    /** Il corpo del consuntivo di una gestione ({@see consuntivoPerGestione}), con il registro spento. */
    private function calcolaConsuntivo(Gestione $gestione, \App\Models\Esercizio $esercizio, array $cifre, array $opzioni, array $esito, NaturaGestione $natura): array
    {
        try {
            $this->preparaConsuntivo($gestione, $esercizio, $natura, $opzioni);

            $lavori = $natura === NaturaGestione::Straordinaria
                ? $this->lavoriStraordinari($cifre, $this->delibereDi($opzioni))
                : $this->lavoriOrdinari($gestione, $cifre, $opzioni['competenze_scritte'] ?? [],
                    $this->stagione !== null ? new PeriodoCompetenza($this->stagione['dal'], $this->stagione['al']) : PeriodoCompetenza::daEsercizio($esercizio));

            if (is_string($lavori)) {
                $esito['non_calcolabile'] = $lavori;

                return $esito;
            }
            foreach ($lavori as $lavoro) {
                foreach ($lavoro['voci'] as $voceId => $centesimi) {
                    $esito['diviso_su'][$voceId][(int) $lavoro['conto_id']] = ($esito['diviso_su'][$voceId][(int) $lavoro['conto_id']] ?? 0) + $centesimi;
                }
                $esito['uscite'][(int) $lavoro['conto_id']] = ($esito['uscite'][(int) $lavoro['conto_id']] ?? 0) + (int) $lavoro['importo'];
            }

            $conti = Conto::with(['tabelleMillesimali.ripartizioni', 'tabelleMillesimali.tabella'])
                ->whereIn('id', array_unique(array_column($lavori, 'conto_id')))->get()->keyBy('id');
            // I legami e le percentuali di quell'anno (Coda 956): le voci fotografate dividono con le tabelle di allora, non con quelle di oggi.
            $this->millesimi?->sovrapponiLeVoci($conti);
            // Le letture di fine anno: dove la voce le ha per l'esercizio, il consuntivo la divide con le loro percentuali al posto dei coefficienti
            // della voce (solo in memoria: la voce e il preventivo restano come sono).
            // La stagione finita legge le letture scritte nell'esercizio in cui finisce, anche per la parte dell'anno prima (Coda 984, M1): il contatore si
            // legge una volta sola, dall'inizio alla fine.
            $dellaLettura = isset($opzioni['letture_di']) ? \App\Models\Esercizio::find((int) $opzioni['letture_di']) ?? $esercizio : $esercizio;
            foreach (\App\Services\Gestionale\LettureDiFineAnno::coefficienti($conti->keys()->map(fn ($id) => (int) $id)->all(), (int) $dellaLettura->id, $this->millesimi) as $cid => $perTabella) {
                $esito['letture'][$cid] = ['voce' => (string) $conti[$cid]->nome, 'al' => substr((string) $dellaLettura->data_fine, 0, 10), 'nomi' => [], 'preventivo' => [], 'consuntivo' => []];
                foreach ($conti[$cid]->tabelleMillesimali as $ctm) {
                    if (isset($perTabella[(int) $ctm->tabella_id])) {
                        $esito['letture'][$cid]['nomi'][(int) $ctm->tabella_id] = (string) ($ctm->tabella->nome ?? '');
                        $esito['letture'][$cid]['preventivo'][(int) $ctm->tabella_id] = (float) $ctm->coefficiente;
                        $esito['letture'][$cid]['consuntivo'][(int) $ctm->tabella_id] = $perTabella[(int) $ctm->tabella_id];
                        $ctm->coefficiente = $perTabella[(int) $ctm->tabella_id];
                    }
                }
            }

            // Le voci con le stesse tabelle una dopo l'altra: i pesi si calcolano una volta (`pesiDellaVoceRiusati`).
            foreach ($lavori as $i => $lavoro) {
                $lavori[$i]['ordine'] = $this->firmaDelleTabelle($conti[$lavoro['conto_id']] ?? null) . '#' . json_encode($lavoro['competenza']?->toArray());
            }
            usort($lavori, fn (array $a, array $b) => strcmp($a['ordine'], $b['ordine']));

            $immobili = [];
            foreach ($lavori as $i => $lavoro) {
                $conto = $conti[$lavoro['conto_id']] ?? null;
                $contoId = (int) $lavoro['conto_id'];
                $importo = (int) $lavoro['importo'];
                $diviso = 0;

                if ($conto !== null) {
                    // La competenza scritta sulla fattura di un'ordinaria vale per la sua spesa: il capitolo non la cambia.
                    $scritta = $lavoro['scritta'] ?? null;
                    $this->competenzaPerConto = $natura !== NaturaGestione::Straordinaria && $scritta === null;
                    if ($natura === NaturaGestione::Straordinaria || $scritta !== null) {
                        $this->impostaCompetenzaCorrente($lavoro['competenza']);
                    }
                    $this->caricaQuoteDelleTabelle($conto, $immobili);
                    $parziali = [];
                    $this->distribuisciSuTabelle($conto, $importo, $parziali);
                    $esito['divisioni'][$contoId] = ($esito['divisioni'][$contoId] ?? 0) + 1;
                    $perUnita = [];
                    foreach ($parziali as $aid => $perImmobile) {
                        foreach ($perImmobile as $iid => $centesimi) {
                            $esito['persone'][$aid][$iid][$contoId] = ($esito['persone'][$aid][$iid][$contoId] ?? 0) + $centesimi;
                            $diviso += $centesimi;
                            $perUnita[$iid][$aid] = ($perUnita[$iid][$aid] ?? 0) + $centesimi;
                        }
                    }
                    // Per ogni unità e conto la spesa con la competenza scritta e la parte di ognuno, sommate: la riga della persona la dice. Una voce
                    // sola per unità e conto, con il primo e l'ultimo giorno e quante spese: cento fatture datate su tremila unità non stanno in memoria
                    // una per una.
                    if ($scritta !== null) {
                        foreach ($perUnita as $iid => $persone) {
                            $c = &$esito['competenze_scritte'][$iid][$contoId];
                            $c ??= ['conto_id' => $contoId, 'dal' => $scritta['dal'], 'al' => $scritta['al'], 'spese' => 0, 'unita' => 0, 'persone' => []];
                            $c['dal'] = min($c['dal'], $scritta['dal']);
                            $c['al'] = max($c['al'], $scritta['al']);
                            $c['spese']++;
                            $c['unita'] += (int) array_sum($persone);
                            foreach ($persone as $aid => $centesimi) {
                                $c['persone'][$aid] = ($c['persone'][$aid] ?? 0) + $centesimi;
                            }
                            unset($c);
                        }
                    }
                    $this->liberaQuote($conto, $conti[$lavori[$i + 1]['conto_id'] ?? 0] ?? null);
                }

                if ($importo - $diviso !== 0) {
                    $esito['non_attribuite'][$contoId] = ($esito['non_attribuite'][$contoId] ?? 0) + $importo - $diviso;
                }
            }

            foreach ($this->scopertiAccumulati as $s) {
                $motivo = (string) ($s['motivo'] ?? 'senza_titolare');
                $esito['motivi'][(int) $s['conto_id']][$motivo] = ($esito['motivi'][(int) $s['conto_id']][$motivo] ?? 0) + (int) $s['importo'];
            }
            if ($conti->count() < count(array_unique(array_column($lavori, 'conto_id')))) {
                foreach ($lavori as $lavoro) {
                    if (! isset($conti[$lavoro['conto_id']])) {
                        $esito['motivi'][(int) $lavoro['conto_id']]['voce_non_trovata'] = abs((int) $lavoro['importo']);
                    }
                }
            }
            $esito['righe'] = $this->righeDettaglio;
            $esito['per_tabella'] = $this->perTabella;
        } finally {
            $this->dimenticaLaLettura();
        }

        return $esito;
    }

    /** Dopo il consuntivo il motore torna com'era prima: l'interruttore spento, i riusi, i registri, il periodo e la gestione vuoti. */
    private function dimenticaLaLettura(): void
    {
        $this->consuntivo = false;
        $this->righeSoloPer = null;
        $this->perTabella = null;
        $this->stagione = null;
        $this->usufruttoDelPassaggio = null;
        $this->giorniDiCambio = null;
        $this->firmaPeriodoRiusi = null;
        $this->firmaPesi = null;
        $this->pesiRiusabili = [];
        $this->attiviRiusati = [];
        $this->giorniRiusati = [];
        $this->giorniDiCambioPerUnita = null;
        $this->firmaPesiPerUnita = null;
        $this->pesiPerUnita = [];
        $this->gestioneCorrente = null;
        $this->periodo = null;
        $this->gradinoCorrente = null;
        $this->competenzaBase = null;
        $this->competenzaPerConto = true;
        $this->pivotCapitoloIds = [];
        $this->esercizioDelGiaVersato = null;
        $this->esercizioDegliImporti = null;
        $this->millesimi = null;
        $this->pianoDelGiaVersato = null;
        $this->scopertiAccumulati = [];
        $this->millesimiNonCompilati = [];
        $this->destinatariCambiati = [];
        $this->importiRipartiti = [];
        $this->righeDettaglio = [];
        $this->zeriRegistrati = [];
        $this->radiciCache = [];
    }

    /** Le date della delibera dei piani della gestione, senza doppi. @return list<string> */
    private function delibereDi(array $opzioni): array
    {
        $delibere = array_key_exists('delibere', $opzioni) ? (array) $opzioni['delibere'] : [$opzioni['data_delibera'] ?? null];
        $date = [];
        foreach ($delibere as $d) {
            if ($d !== null && $d !== '') {
                $date[] = substr($d instanceof \DateTimeInterface ? $d->format('Y-m-d') : (string) $d, 0, 10);
            }
        }

        return array_values(array_unique($date));
    }

    /** Lo stato del motore per una lettura del consuntivo: lo stesso azzeramento di `calcolaPerGestione`, e la competenza di base. */
    private function preparaConsuntivo(Gestione $gestione, \App\Models\Esercizio $esercizio, NaturaGestione $natura, array $opzioni): void
    {
        $this->gestioneCorrente = $gestione;
        $this->consuntivo = true;
        $this->righeSoloPer = array_fill_keys(array_map('intval', $opzioni['righe_per'] ?? []), true);
        $this->perTabella = ($opzioni['per_tabella'] ?? false) ? ['righe' => [], 'tabelle' => [], 'millesimi' => [], 'ruoli' => []] : null;
        $this->firmaPesi = null;
        $this->pesiRiusabili = [];
        $this->attiviRiusati = [];
        $this->giorniRiusati = [];
        $this->firmaPesiPerUnita = null;
        $this->pesiPerUnita = [];
        $this->pivotOverrides = [];
        $this->pianoRateCreatedAt = null;
        $this->esercizioDelGiaVersato = (int) $esercizio->id;
        $this->esercizioDegliImporti = (int) $esercizio->id;
        // I millesimi di quell'anno (Coda 956): la fotografia se c'è, e la gestione di una stagione vince sulla riga di tutte.
        // La fattura arrivata dopo la fine della stagione si divide con i millesimi dell'esercizio in cui la stagione è finita (`millesimi_di`, scettico M9).
        $this->millesimi = \App\Services\Gestionale\MillesimiDellEsercizio::per(isset($opzioni['millesimi_di']) ? (int) $opzioni['millesimi_di'] : $esercizio, (int) $gestione->id);
        $this->stagione = isset($opzioni['stagione']) ? ['dal' => (string) $opzioni['stagione']['dal'], 'al' => (string) $opzioni['stagione']['al'],
            'tagli' => array_values((array) ($opzioni['stagione']['tagli'] ?? []))] : null;
        $this->competenzaNonRisolta = false;
        $this->competenzaRisoltaPerFattura = false;
        $this->nominaleMinimoPerConto = [];
        $this->competenzaPerConto = $natura !== NaturaGestione::Straordinaria;
        $this->pivotCapitoloIds = $natura === NaturaGestione::Straordinaria ? [] : array_map('intval', $opzioni['capitoli'] ?? []);
        $this->destinatariCambiati = [];
        $this->scopertiAccumulati = [];
        $this->millesimiNonCompilati = [];
        $this->eccedenzeCopertura = [];
        $this->importiRipartiti = [];
        $this->nettingApplicato = [];
        $this->addebitiDiretti = [];
        $this->righeDettaglio = [];
        $this->zeriRegistrati = [];
        $this->radiciCache = [];

        $risolutore = new RisolutoreCompetenza();
        if ($natura === NaturaGestione::Straordinaria) {
            $delibere = $this->delibereDi($opzioni);
            $this->impostaCompetenzaBase($risolutore->perStraordinaria(null, null, count($delibere) === 1 ? $delibere[0] : null), $natura);

            return;
        }
        $periodoEsercizio = PeriodoCompetenza::daEsercizio($esercizio);
        // Una stagione si divide sui giorni dell'intera stagione, non sul taglio dell'esercizio (Coda 984, decisione 1282): i giorni dei titolari si contano
        // sul periodo intero, qualunque sia l'anno della spesa.
        $periodoGestione = $this->stagione !== null ? new PeriodoCompetenza($this->stagione['dal'], $this->stagione['al'])
            : PeriodoCompetenza::daGestione($gestione)?->intersezione($periodoEsercizio);
        $this->impostaCompetenzaBase($risolutore->perOrdinaria(null, $periodoGestione, $periodoEsercizio), $natura);
        $this->usufruttoDelPassaggio = UsufruttoDelPassaggio::nelConsuntivo($gestione, $esercizio, $this->stagione);
    }

    /**
     * Ordinaria: le cifre per voce raccolte sul conto su cui le divide il piano dell'esercizio. Dalla riga del piano che tiene la voce
     * (la voce stessa, o il capitolo più vicino che ha una riga) si scende verso la voce come `processaConti` con l'importo forzato: il
     * primo conto con tabelle divide; se fino alla voce nessuno ne ha e la voce ha delle sottovoci (una spesa scritta sul capitolo), la
     * cifra si divide fra le sottovoci con la regola del preventivo (`ripartoFraIFigli`) e ogni parte continua a scendere; un conto senza
     * tabelle e senza sottovoci resta non attribuito. Senza una riga del piano, la voce stessa.
     *
     * **La competenza scritta sulla fattura** (`$scritte`, righe `conto_id, importo, competenza_dal, competenza_al` delle fatture che la dicono): la
     * sua spesa esce dalla cifra della voce e si divide da sola, sullo stesso conto, fra chi era titolare in quei giorni, come nel piano da fatture
     * (`RisolutoreCompetenza::perFattura`); il capitolo non la cambia. I giorni si tagliano sull'esercizio; una competenza tutta fuori
     * dall'esercizio resta com'è scritta. Il resto della voce va con il capitolo e i giorni.
     *
     * @param list<array{conto_id:int, importo:int, competenza_dal:?string, competenza_al:?string}> $scritte
     * @return list<array{conto_id:int, importo:int, competenza:?EsitoCompetenza, voci:array<int,int>, scritta?:array{dal:string, al:string}}>
     */
    private function lavoriOrdinari(Gestione $gestione, array $cifre, array $scritte = [], ?PeriodoCompetenza $esercizio = null): array
    {
        $padri = DB::table('conti')->where('piano_conto_id', $gestione->pianoConto?->id)->pluck('parent_id', 'id')->all();
        $conTabelle = array_flip(DB::table('conto_tabella_millesimale')->whereIn('conto_id', array_keys($padri))->distinct()->pluck('conto_id')->all());
        // Le voci fotografate hanno le tabelle di quell'anno (Coda 956): anche la voce che oggi non ne ha più, o ne ha una in più.
        if ($this->millesimi !== null) {
            $conTabelle = $this->millesimi->conTabelle(array_keys($padri), $conTabelle);
        }

        $perScritta = [];
        $risolutore = new RisolutoreCompetenza();
        foreach ($scritte as $riga) {
            $voceId = (int) $riga['conto_id'];
            $importo = (int) $riga['importo'];
            if ($importo === 0 || ! isset($cifre[$voceId]) || $this->competenzaBase === null) {
                continue;
            }
            $dichiarata = new PeriodoCompetenza((string) $riga['competenza_dal'], (string) $riga['competenza_al']);
            $periodo = ($esercizio === null ? null : $dichiarata->intersezione($esercizio)) ?? $dichiarata;
            $dal = $periodo->dal->format('Y-m-d');
            $al = $periodo->al->format('Y-m-d');
            $competenza = $risolutore->perFattura($dal, $al, $this->competenzaBase);
            $cifre[$voceId] -= $importo;
            foreach ($this->partiDellaVoce($voceId, $importo, $padri, $conTabelle) as $contoId => $parte) {
                $k = $contoId . '|' . $dal . '|' . $al;
                $perScritta[$k] ??= ['conto_id' => (int) $contoId, 'importo' => 0, 'competenza' => $competenza, 'voci' => [], 'scritta' => ['dal' => $dal, 'al' => $al]];
                $perScritta[$k]['importo'] += $parte;
                $perScritta[$k]['voci'][$voceId] = ($perScritta[$k]['voci'][$voceId] ?? 0) + $parte;
            }
        }

        $perConto = [];
        foreach ($cifre as $voceId => $importo) {
            foreach ($this->partiDellaVoce((int) $voceId, (int) $importo, $padri, $conTabelle) as $contoId => $parte) {
                $perConto[$contoId] ??= ['importo' => 0, 'voci' => []];
                $perConto[$contoId]['importo'] += $parte;
                $perConto[$contoId]['voci'][(int) $voceId] = ($perConto[$contoId]['voci'][(int) $voceId] ?? 0) + $parte;
            }
        }

        $lavori = [];
        foreach ($perConto as $contoId => $parte) {
            if ($parte['importo'] !== 0) {
                $lavori[] = ['conto_id' => $contoId, 'importo' => $parte['importo'], 'competenza' => $this->competenzaBase, 'voci' => $parte['voci']];
            }
        }
        foreach ($perScritta as $lavoro) {
            if ($lavoro['importo'] !== 0) {
                $lavori[] = $lavoro;
            }
        }

        return $lavori;
    }

    /**
     * Su quale conto (o quali) si divide la cifra di una voce: `conto_id => centesimi`.
     *
     * @param array<int,?int> $padri
     * @param array<int,mixed> $conTabelle
     * @return array<int,int>
     */
    private function partiDellaVoce(int $voceId, int $importo, array $padri, array $conTabelle): array
    {
        $catena = [];
        for ($id = $voceId; $id !== 0 && ! in_array($id, $catena, true); $id = (int) ($padri[$id] ?? 0)) {
            $catena[] = $id;
        }
        foreach ($catena as $posizione => $id) {
            if (! isset($this->pivotCapitoloIds[$id])) {
                continue;
            }
            for ($giu = $posizione; $giu >= 0; $giu--) {
                if (isset($conTabelle[$catena[$giu]])) {
                    return [$catena[$giu] => $importo];
                }
            }
            $creato = DB::table('piano_rate_capitoli as prc')->join('piani_rate as pr', 'pr.id', '=', 'prc.piano_rate_id')
                ->where('prc.id', $this->pivotCapitoloIds[$id])->value('pr.created_at');

            return $this->scendiNelleSottovoci($voceId, $importo, $creato === null ? null : \Carbon\Carbon::parse($creato), $conTabelle);
        }

        return [$voceId => $importo];
    }

    /**
     * La discesa di `processaConti` sotto un conto senza tabelle: fra le sottovoci con `ripartoFraIFigli`, nella fotografia del piano.
     *
     * @param array<int,mixed> $conTabelle
     * @return array<int,int>
     */
    private function scendiNelleSottovoci(int $contoId, int $importo, ?\Carbon\Carbon $pianoNato, array $conTabelle): array
    {
        if (isset($conTabelle[$contoId])) {
            return [$contoId => $importo];
        }
        $conto = Conto::with('sottoconti')->find($contoId);
        if ($conto === null || $conto->sottoconti->isEmpty()) {
            return [$contoId => $importo];
        }

        $this->pianoRateCreatedAt = $pianoNato;
        try {
            [$figli, $quote] = $this->ripartoFraIFigli($conto, $importo);
        } finally {
            $this->pianoRateCreatedAt = null;
        }
        if ($figli->isEmpty()) {
            return [$contoId => $importo];
        }

        $parti = [];
        foreach ($quote as $figlioId => $quota) {
            foreach ($this->scendiNelleSottovoci((int) $figlioId, $quota, $pianoNato, $conTabelle) as $id => $centesimi) {
                $parti[$id] = ($parti[$id] ?? 0) + $centesimi;
            }
        }

        return $parti;
    }

    /**
     * Straordinaria: le righe di fattura raccolte per conto e competenza: la competenza scritta prevale, sotto la delibera non si scende. Una riga senza competenza scritta va alla
     * delibera, se i piani ne hanno una sola; altrimenti la risposta è il perché la gestione non si calcola.
     *
     * @param list<string> $delibere
     * @return list<array{conto_id:int, importo:int, competenza:?EsitoCompetenza, voci:array<int,int>}>|string
     */
    private function lavoriStraordinari(array $righe, array $delibere): array|string
    {
        $risolutore = new RisolutoreCompetenza();
        $delibera = count($delibere) === 1 ? $delibere[0] : null;
        $perChiave = [];
        foreach ($righe as $riga) {
            $importo = (int) ($riga['importo'] ?? 0);
            if ($importo === 0) {
                continue;
            }
            // La delibera della riga, se chi chiama la dice (l'opera su più esercizi: quella dei piani del suo esercizio); altrimenti quella della gestione.
            $competenza = $risolutore->perStraordinaria($riga['competenza_dal'] ?? null, $riga['competenza_al'] ?? null,
                array_key_exists('delibera', $riga) ? $riga['delibera'] : $delibera);
            if ($competenza->richiedeDelibera) {
                return ($riga['delibere_diverse'] ?? count($delibere) > 1)
                    ? 'I piani della gestione hanno delibere con date diverse: una spesa straordinaria senza competenza scritta sulla fattura si divide fra chi era titolare il giorno della delibera, e il programma non sceglie quale vale. Scrivi la competenza sulla fattura.'
                    : 'Manca la data della delibera: una spesa straordinaria senza competenza scritta sulla fattura si divide fra chi era titolare il giorno della delibera. '
                        .'Scrivi la data della delibera nel piano, o la competenza sulla fattura.';
            }
            $chiave = (int) $riga['conto_id'] . '|' . json_encode($competenza->toArray());
            $perChiave[$chiave] ??= ['conto_id' => (int) $riga['conto_id'], 'importo' => 0, 'competenza' => $competenza, 'voci' => [(int) $riga['conto_id'] => 0]];
            $perChiave[$chiave]['importo'] += $importo;
            $perChiave[$chiave]['voci'][(int) $riga['conto_id']] += $importo;
        }

        return array_values(array_filter($perChiave, fn (array $l) => $l['importo'] !== 0));
    }

    /** Le tabelle di una voce, con i coefficienti e le ripartizioni per ruolo, nell'ordine in cui il motore le legge. */
    private function firmaDelleTabelle(?Conto $conto): string
    {
        if ($conto === null) {
            return '';
        }

        return (string) json_encode($conto->tabelleMillesimali->map(fn ($ctm) => [
            (int) $ctm->tabella_id,
            (string) $ctm->coefficiente,
            $ctm->ripartizioni->map(fn ($r) => [(string) $r->soggetto, (string) $r->percentuale])->values()->all(),
            $this->usufruttoDelPassaggio?->unita((int) $conto->id, (int) $ctm->tabella_id) ?? [],
        ])->values()->all());
    }

    /**
     * Nel consuntivo, i pesi della voce precedente se la voce ha le stesse tabelle nello stesso periodo: i pesi non dipendono
     * dalla cifra, e il resto del centesimo si calcola dopo, voce per voce, sull'intera voce.
     */
    private function pesiDellaVoceRiusati(Conto $conto): array
    {
        $periodo = $this->firmaDelPeriodo();
        // I titolari e i giorni riusati valgono per un periodo: quando il periodo cambia escono dalla memoria (cento fatture straordinarie con cento
        // competenze diverse ne terrebbero cento copie).
        if ($periodo !== $this->firmaPeriodoRiusi) {
            $this->attiviRiusati = [];
            $this->giorniRiusati = [];
            $this->firmaPeriodoRiusi = $periodo;
        }
        $tabelle = $this->firmaDelleTabelle($conto);
        $firma = $tabelle . '#' . $periodo;
        if ($firma !== $this->firmaPesi) {
            // Un giorno solo: i pesi di ogni unità restano finché i suoi titolari non cambiano, per le voci con le stesse tabelle.
            $perUnita = str_starts_with($periodo, 'giorno#');
            if (! $perUnita || $tabelle !== $this->firmaPesiPerUnita) {
                $this->pesiPerUnita = [];
                $this->firmaPesiPerUnita = $perUnita ? $tabelle : null;
            }
            $this->pesiRiusabili = [];
            $this->pesiRiusabili = $this->pesiDellaVoce($conto, $perUnita);
            $this->firmaPesi = $firma;
        }

        return $this->pesiRiusabili;
    }

    /**
     * La firma del periodo per i riusi del consuntivo: il periodo stesso; per un periodo di un giorno solo (la competenza scritta su una fattura
     * straordinaria, o la delibera), i cambi fra i titolari fino a quel giorno, così due fatture di giorni diversi senza un passaggio in mezzo
     * riusano gli stessi pesi. Non quando si tengono le righe di spiegazione: quelle dicono il giorno della spesa.
     */
    private function firmaDelPeriodo(): string
    {
        $periodo = $this->periodo;
        if ($periodo === null || $periodo->giorni() !== 1 || $this->righeSoloPer !== [] || $this->gestioneCorrente === null) {
            return (string) json_encode($periodo?->toArray());
        }
        if ($this->giorniDiCambio === null) {
            $giorni = [];
            $perUnita = [];
            foreach (DB::table('anagrafica_immobile as ai')->join('immobili as i', 'i.id', '=', 'ai.immobile_id')
                ->where('i.condominio_id', $this->gestioneCorrente->condominio_id)->get(['ai.immobile_id', 'ai.data_inizio', 'ai.data_fine']) as $r) {
                if ($r->data_inizio !== null) {
                    $giorni[substr((string) $r->data_inizio, 0, 10)] = true;
                    $perUnita[(int) $r->immobile_id][substr((string) $r->data_inizio, 0, 10)] = true;
                }
                if ($r->data_fine !== null) {
                    $dopo = \Carbon\CarbonImmutable::parse(substr((string) $r->data_fine, 0, 10))->addDay()->format('Y-m-d');
                    $giorni[$dopo] = true;
                    $perUnita[(int) $r->immobile_id][$dopo] = true;
                }
            }
            $this->giorniDiCambio = array_keys($giorni);
            sort($this->giorniDiCambio);
            $this->giorniDiCambioPerUnita = [];
            foreach ($perUnita as $iid => $suoi) {
                $suoi = array_keys($suoi);
                sort($suoi);
                $this->giorniDiCambioPerUnita[$iid] = $suoi;
            }
        }
        $giorno = ($periodo instanceof PeriodoCompetenza ? $periodo->dal : $periodo->dal())->format('Y-m-d');
        $prima = 0;
        foreach ($this->giorniDiCambio as $cambio) {
            if ($cambio > $giorno) {
                break;
            }
            $prima++;
        }

        return 'giorno#' . $prima;
    }

    /** Per un periodo di un giorno solo: quanti cambi fra i titolari dell'unità ci sono fino a quel giorno. Due giorni con lo stesso numero hanno gli stessi titolari. */
    private function trattoDellUnita(int $immobileId, string $giorno): int
    {
        $prima = 0;
        foreach ($this->giorniDiCambioPerUnita[$immobileId] ?? [] as $cambio) {
            if ($cambio > $giorno) {
                break;
            }
            $prima++;
        }

        return $prima;
    }

    /**
     * Le quote delle tabelle di una voce, caricate quando servono, con le unità e i loro titolari letti una volta per tutto il
     * consuntivo: la stessa lettura di `tabelleMillesimali.tabella.quote.immobile.anagrafiche`, senza tenere in memoria le quote di
     * tutte le tabelle insieme.
     *
     * @param array<int, \App\Models\Immobile> $immobili
     */
    private function caricaQuoteDelleTabelle(Conto $conto, array &$immobili): void
    {
        $tabelle = $conto->tabelleMillesimali->map(fn ($ctm) => $ctm->tabella)->filter(fn ($t) => $t !== null && ! $t->relationLoaded('quote'))->unique('id')->values();
        if ($tabelle->isEmpty()) {
            return;
        }

        // Le tabelle fotografate danno le righe di quell'anno (Coda 956); le altre si leggono come prima.
        if ($this->millesimi !== null) {
            $this->millesimi->caricaLeQuote($tabelle->all());
        } else {
            (new \Illuminate\Database\Eloquent\Collection($tabelle->all()))->load('quote');
        }
        $mancanti = [];
        foreach ($tabelle as $tabella) {
            foreach ($tabella->quote as $quota) {
                if (! array_key_exists((int) $quota->immobile_id, $immobili)) {
                    $mancanti[(int) $quota->immobile_id] = true;
                }
            }
        }
        if ($mancanti !== []) {
            foreach (array_chunk(array_keys($mancanti), 1000) as $ids) {
                foreach (\App\Models\Immobile::with('anagrafiche')->whereIn('id', $ids)->get() as $immobile) {
                    $immobili[(int) $immobile->id] = $immobile;
                }
            }
            foreach (array_keys($mancanti) as $id) {
                $immobili[$id] ??= null;
            }
        }
        foreach ($tabelle as $tabella) {
            foreach ($tabella->quote as $quota) {
                $quota->setRelation('immobile', $immobili[(int) $quota->immobile_id] ?? null);
            }
        }
    }

    /** Le quote delle tabelle che la voce dopo non usa escono dalla memoria. */
    private function liberaQuote(Conto $conto, ?Conto $prossimo): void
    {
        $servono = $prossimo === null ? [] : $prossimo->tabelleMillesimali->pluck('tabella_id')->map(fn ($id) => (int) $id)->flip()->all();
        foreach ($conto->tabelleMillesimali as $ctm) {
            if ($ctm->tabella !== null && ! isset($servono[(int) $ctm->tabella_id])) {
                $ctm->tabella->unsetRelation('quote');
            }
        }
    }

    /**
     * Nel consuntivo le righe di spiegazione si tengono solo per le persone che si mostrano; nel preventivo tutte. Con `per_tabella` i componenti
     * servono per tutti (la spesa per tabella si somma da loro), e le righe si tengono lo stesso solo per chi si mostra.
     */
    private function righeDi(int|string $anagraficaId): bool
    {
        return $this->righeSoloPer === null || $this->perTabella !== null || isset($this->righeSoloPer[(int) $anagraficaId]);
    }

    /** Nel consuntivo con `per_tabella`: la parte di un componente sulla sua tabella, per persona e unità; la tabella, il millesimo e il ruolo. */
    private function sommaPerTabella(int $aid, int $iid, array $c, int $importo): void
    {
        $tid = (int) ($c['tabella_id'] ?? 0);
        $this->perTabella['righe'][$aid][$iid][$tid] = ($this->perTabella['righe'][$aid][$iid][$tid] ?? 0) + $importo;
        $this->perTabella['tabelle'][$tid] ??= ['nome' => (string) ($c['tabella_nome'] ?? ''), 'quota' => $c['tabella_quota'] ?? null, 'somma_valori' => $c['somma_valori'] ?? null];
        $this->perTabella['millesimi'][$tid][$iid] ??= $c['valore_millesimo'] ?? null;
        $this->perTabella['ruoli'][$aid][$iid] ??= (string) ($c['ruolo_risolto'] ?? '');
    }

    /**
     * @return array Dati relativi agli importi scoperti durante il calcolo.
     */
    public function getScoperti(): array
    {
        return $this->scopertiAccumulati;
    }

    /**
     * Le righe senza millesimo incontrate durante il calcolo, senza ripetizioni.
     *
     * @return list<array{immobile_id:int, tabella_id:int, conto_id:int}>
     */
    public function getMillesimiNonCompilati(): array
    {
        $viste = [];
        $unici = [];

        foreach ($this->millesimiNonCompilati as $riga) {
            $chiave = $riga['tabella_id'].':'.$riga['immobile_id'];

            if (isset($viste[$chiave])) {
                continue;
            }

            $viste[$chiave] = true;
            $unici[] = $riga;
        }

        return $unici;
    }

    /**
     * Quanto è stato davvero portato a riparto, per capitolo: `conto_id => centesimi con segno`.
     *
     * **Già al netto della decurtazione degli scoperti, ancora al lordo del netting** del
     * già-versato. La distinzione non è pedanteria: la colonna di una tabella deve continuare a
     * valere il budget deliberato, mentre lo sconto a un'unità che aveva già versato è una
     * grandezza per immobile e vive in una colonna sua — vedi `getNettingApplicato()`, costruito nella
     * beta.76 dopo essere stato citato da qui, senza esistere, dalla beta.49.
     *
     * Vuoto finché non si è chiamato `calcolaPerGestione()` o `calcolaDaFattureStraordinarie()`.
     *
     * @return array<int,int>
     */
    public function getImportiPerConto(): array
    {
        return $this->importiRipartiti;
    }

    /**
     * Gli addebiti ad personam, che non appartengono a nessuna tabella millesimale.
     *
     * @return array<int,array{immobile_id:int,anagrafica_id:int,importo:int}>
     */
    public function getAddebitiDiretti(): array
    {
        return $this->addebitiDiretti;
    }

    /**
     * Il dettaglio del riparto, una riga per componente (vedi `$righeDettaglio`).
     *
     * @return list<array<string,mixed>>
     */
    public function getRigheDettaglio(): array
    {
        return $this->righeDettaglio;
    }

    /**
     * Una riga del dettaglio con tutte le chiavi, così chi la scrive o la legge non deve
     * chiedersi quali manchino.
     *
     * @param array<string,mixed> $campi
     * @return array<string,mixed>
     */
    private function rigaDettaglio(string $tipo, array $campi): array
    {
        return array_merge([
            'tipo'              => $tipo,
            'anagrafica_id'     => null,
            'immobile_id'       => null,
            // Decisione 55 (1.11.0-beta.43): la riga di titolarità da cui viene la riga; nulla dove non ce n'è una sola.
            'anagrafica_immobile_id' => null,
            'conto_id'          => null,
            'conto_nome'        => null,
            'conto_radice_id'   => null,
            'conto_radice_nome' => null,
            'tabella_id'        => null,
            'tabella_nome'      => null,
            'tabella_quota'     => null,
            'coefficiente'      => null,
            'valore_millesimo'  => null,
            'somma_valori'      => null,
            'ruolo_richiesto'   => null,
            'ruolo_risolto'     => null,
            'quota_possesso'    => null,
            'riga_fattura_id'   => null,
            'riga_descrizione'  => null,
            'importo'           => 0,
            // B2 (decisione 15): il congelato temporale, per riga. Nulli sulle righe atemporali.
            'competenza_dal'    => null,
            'competenza_al'     => null,
            'gradino_competenza' => null,
            'giorni_titolarita' => null,
            'titolarita_dal'    => null,
            'titolarita_al'     => null,
        ], $campi);
    }

    // =========================================================================
    // B2 — la competenza temporale: base, raffinamento per conto, pesi per giorni
    // =========================================================================

    /** Il chiamante può passare un periodo nudo (i test) o l'esito della cascata: qui diventano una cosa sola. */
    private function impostaCompetenzaBase(PeriodoCompetenza|EsitoCompetenza|null $periodo, NaturaGestione $natura): void
    {
        $this->competenzaBase = match (true) {
            $periodo === null => null,
            $periodo instanceof EsitoCompetenza => $periodo,
            default => new EsitoCompetenza($natura, InsiemePeriodi::uno($periodo), GradinoCompetenza::Dichiarata),
        };
        $this->impostaCompetenzaCorrente($this->competenzaBase);
    }

    private function impostaCompetenzaCorrente(?EsitoCompetenza $esito): void
    {
        $this->periodo = $esito?->periodi;
        $this->gradinoCorrente = $esito?->gradino?->value;
    }

    /**
     * La competenza del capitolo che si sta ripartendo (decisione 20): se la riga di `piano_rate_capitoli`
     * del conto — o della sua radice — dichiara dei tratti in `competenze_capitolo`, valgono quelli
     * (gradino «capitolo»); altrimenti la base che il chiamante ha passato (gestione o esercizio).
     * Con la base a `null` il calcolo resta atemporale e non si legge nulla.
     */
    private function impostaCompetenzaPerConto(Conto $conto): void
    {
        if ($this->competenzaBase === null || ! $this->competenzaPerConto) {
            return;
        }

        $pivotId = $this->pivotCapitoloIds[$conto->id] ?? $this->pivotCapitoloIds[$this->radiceDi($conto)->id] ?? null;
        $tratti = $pivotId !== null ? CompetenzaCapitolo::insiemePer($pivotId) : null;
        // Il tratto scritto sul piano di un esercizio si ferma alla fine di quell'esercizio (il modulo del piano lo chiedeva dentro l'anno): per una stagione
        // vale fino alla fine della stagione, se si ferma esattamente al confine di un esercizio che la stagione attraversa (Coda 984, scettico M5).
        if ($tratti !== null && $this->stagione !== null) {
            $tratti = $this->trattiFinoAllaFineDellaStagione($tratti);
        }

        $this->impostaCompetenzaCorrente($tratti !== null
            ? new EsitoCompetenza($this->competenzaBase->natura, $tratti, GradinoCompetenza::Capitolo, divergenzaTipoPiano: $this->competenzaBase->divergenzaTipoPiano)
            : $this->competenzaBase);
    }

    /**
     * I tratti di un capitolo con l'ultimo portato fino alla fine della stagione, se finisce esattamente al confine di un esercizio che la stagione attraversa.
     * Un tratto che si ferma dove l'amministratore l'ha fermato, dentro l'esercizio, resta com'è.
     */
    private function trattiFinoAllaFineDellaStagione(InsiemePeriodi $tratti): InsiemePeriodi
    {
        $ultimo = $tratti->periodi()[count($tratti->periodi()) - 1];
        $fine = $ultimo->al->toDateString();
        if ($fine >= $this->stagione['al'] || ! in_array($fine, $this->stagione['tagli'], true)) {
            return $tratti;
        }
        $nuovi = array_slice($tratti->periodi(), 0, -1);
        $nuovi[] = new PeriodoCompetenza($ultimo->dal, $this->stagione['al']);

        return new InsiemePeriodi(...$nuovi);
    }

    /**
     * I pesi per giorni di una coppia (immobile, tipologia) — D8 del progetto — o `null` quando il motore
     * deve eseguire **letteralmente** `quota / somma_quote`.
     *
     * Ritorna `null` in due casi, entrambi «niente pro rata»: calcolo atemporale; nessun titolare della
     * coppia entra o esce nel periodo (l'uscita anticipata di D8, che è la garanzia d'identità in
     * virgola mobile con la beta.30). Altrimenti la mappa `id riga → [peso, giorni]` con la somma dei
     * pesi — che può essere **zero** se nessuno copre un giorno dei tratti: in quel caso chi chiama
     * registra uno scoperto, non ripiega sulle quote — e la coppia finisce fra i destinatari cambiati
     * (cancello 2).
     *
     * @param Collection<int, object> $righeCoppia   tutte le righe **attive** della coppia, anche fuori periodo
     * @param Collection<int, object> $righeInPeriodo quelle che il risolutore ha lasciato passare
     * @return array{pesi: array<int,float>, giorni: array<int,int>, somma: float}|null
     */
    private function pesiPerGiorni(Collection $righeCoppia, Collection $righeInPeriodo, int $immobileId, string $tipologia, ?int $contoId): ?array
    {
        if ($this->periodo === null) {
            return null;
        }
        if (! $this->titolari->cambiaTitolaritaNelPeriodo($righeCoppia, $this->periodo)) {
            return null;
        }

        $pesi = [];
        $giorni = [];
        $tratti = [];
        foreach ($righeInPeriodo as $riga) {
            $g = $this->titolari->giorniDiTitolarita($riga, $this->periodo, $righeCoppia);
            $giorni[(int) $riga->id] = $g;
            $pesi[(int) $riga->id] = (float) $riga->quota * $g;
            // Il tratto che quei giorni coprono (migrazione 11): il conguaglio del passaggio divide su questo.
            $tratti[(int) $riga->id] = $this->titolari->trattoEffettivo($riga, $this->periodo, $righeCoppia);
        }
        $somma = array_sum($pesi);
        // Decisione 22 (S8-8): i giorni del periodo in cui nessuno della coppia è in vigore — chi esce senza un
        // successore. Non si spalmano su chi c'era (pagherebbe giorni in cui non era titolare): chi chiama li
        // manda all'anello successivo della cascata su quei giorni, o li registra come scoperto.
        $scoperto = $this->titolari->giorniScoperti($righeCoppia, $this->periodo);
        $giorniScoperti = $scoperto?->giorni() ?? 0;
        // Tutti a zero giorni: i titolari passano il filtro del periodo ma nessuno copre un giorno dei
        // tratti (unità posseduta solo nel buco fra due tratti di riscaldamento). Non si ripiega sulle
        // quote — sarebbe chiedere una spesa a chi non l'ha maturata — e si torna con la somma a zero:
        // chi chiama la registra come scoperto, con il suo motivo.
        $this->registraCambiamento([
            'immobile_id' => $immobileId,
            'tipologia'   => $tipologia,
            'conto_id'    => $contoId,
            'motivo'      => 'pro_rata_giorni',
            'gradino'     => $this->gradinoCorrente,
            'periodo'     => $this->periodo->toArray(),
            'giorni_periodo'  => $this->periodo->giorni(),
            'giorni_scoperti' => $giorniScoperti,
            'righe'       => array_map(fn ($id) => ['riga_id' => $id, 'giorni' => $giorni[$id]], array_keys($pesi)),
        ]);

        return ['pesi' => $pesi, 'giorni' => $giorni, 'tratti' => $tratti, 'somma' => $somma, 'giorni_scoperti' => $giorniScoperti, 'scoperto' => $scoperto, 'giorni_periodo' => $this->periodo->giorni()];
    }

    /**
     * Decisione 22 (S8-8): a chi vanno i giorni in cui nessun titolare del ruolo risolto è in vigore. Agli anelli
     * successivi della cascata, **valutati su quei giorni** (inquilino → usufruttuario → proprietario → nudo;
     * proprietario → nudo e viceversa: sono lo stesso soggetto economico con l'usufrutto staccato o attaccato,
     * e dopo una costituzione o un'estinzione la persona continua sull'anello gemello — verifica S8-bis, L2-1).
     * La cascata **avanza sul residuo** (L2-3): ciò che il primo anello non copre passa al successivo, e solo
     * ciò che nessun anello copre resta **scoperto** (`giorni_senza_titolare`) — chi esce senza nessun successore
     * lascia giorni di nessuno, e la generazione si ferma con il suo motivo: non si tira a indovinare chi paga.
     *
     * I pesi delle righe sono normalizzati **per anello sui giorni che l'anello copre** (quota × giorni / somma
     * dell'anello × giorni coperti): fra anelli la spesa si divide per giorni, non per quote, e con un anello solo
     * i rapporti sono quelli di prima. `somma` è il totale dei giorni coperti.
     *
     * @param Collection<int, object> $righeUnita tutte le righe della pivot dell'unità (`attivo`, `tipologia`, `quota`, `data_inizio`, `data_fine`, `id`, `anagrafica_id`)
     * @return array{ruolo: ?string, righe: list<array{riga: object, anagrafica_id: int, ruolo: string, giorni: int, peso: float, tratto: ?PeriodoCompetenza}>, somma: float, residuo_giorni: int}
     */
    private function ripiegoGiorniScoperti(Collection $righeUnita, string $ruoloRisolto, InsiemePeriodi $scoperto): array
    {
        $residuo = $scoperto;
        $righe = [];
        $somma = 0.0;
        $primo = null;
        foreach (RuoloAnagraficaImmobile::catenaRipiego($ruoloRisolto) as $ruolo) {
            $righeCoppia = $righeUnita->filter(fn ($r) => ($r->tipologia ?? null) === $ruolo->value && (bool) ($r->attivo ?? false))->values();
            $anello = [];
            $sommaAnello = 0.0;
            $aggiungi = function (object $riga, string $tipologia, Collection $stessaCoppia) use (&$anello, &$sommaAnello, $residuo): void {
                if ((float) ($riga->quota ?? 0) <= 0.0) {
                    return;
                }
                $g = $this->titolari->giorniDiTitolarita($riga, $residuo, $stessaCoppia);
                if ($g <= 0) {
                    return;
                }
                $anello[] = ['riga' => $riga, 'anagrafica_id' => (int) $riga->anagrafica_id, 'ruolo' => $tipologia, 'giorni' => $g, 'peso' => (float) $riga->quota * $g, 'tratto' => $this->titolari->trattoEffettivo($riga, $residuo, $stessaCoppia)];
                $sommaAnello += (float) $riga->quota * $g;
            };
            foreach ($righeCoppia as $riga) {
                $aggiungi($riga, $ruolo->value, $righeCoppia);
            }
            if ($anello === []) {
                continue;
            }
            // Coda 170 (decisione 31.2): anche l'anello che copre i giorni scoperti, su un'unità mista, si divide con il
            // ruolo gemello — l'inquilino che esce il 30/06 lascia i suoi giorni a usufruttuario e proprietaria piena per
            // le loro quote, non al solo usufruttuario.
            $gemelle = $this->unitaMista->righeGemelle($righeUnita, collect($anello)->pluck('riga'), $ruolo->value, $residuo);
            if ($gemelle->isNotEmpty()) {
                $tipologiaGemella = (string) $gemelle->first()->tipologia;
                $coppiaGemella = $righeUnita->filter(fn ($r) => ($r->tipologia ?? null) === $tipologiaGemella && (bool) ($r->attivo ?? false))->values();
                foreach ($gemelle as $riga) {
                    $aggiungi($riga, $tipologiaGemella, $coppiaGemella);
                }
                $righeCoppia = $righeCoppia->concat($coppiaGemella)->values();
            }
            $primo ??= $ruolo->value;
            $dopo = $this->titolari->giorniScoperti($righeCoppia, $residuo);
            $copertiAnello = $residuo->giorni() - ($dopo?->giorni() ?? 0);
            foreach ($anello as $r) {
                $r['peso'] = $sommaAnello > 0 ? $r['peso'] / $sommaAnello * $copertiAnello : 0.0;
                $righe[] = $r;
            }
            $somma += $copertiAnello;
            if ($dopo === null) {
                $residuo = null;
                break;
            }
            $residuo = $dopo;
        }

        return ['ruolo' => $primo, 'righe' => $righe, 'somma' => $somma, 'residuo_giorni' => $residuo?->giorni() ?? 0];
    }

    /** Annota nel cancello (2) dove sono andati i giorni scoperti della coppia (decisione 22). */
    private function annotaRipiego(int $immobileId, string $tipologia, ?int $contoId, array $ripiego): void
    {
        $chiave = $this->chiaveCambiamento(['immobile_id' => $immobileId, 'tipologia' => $tipologia, 'conto_id' => $contoId, 'motivo' => 'pro_rata_giorni', 'periodo' => $this->periodo?->toArray()]);
        if (! isset($this->destinatariCambiati[$chiave])) {
            return;
        }
        $this->destinatariCambiati[$chiave]['ripiego'] = [
            'ruolo'  => $ripiego['ruolo'],
            'righe'  => array_map(fn ($r) => ['riga_id' => (int) $r['riga']->id, 'giorni' => $r['giorni'], 'ruolo' => $r['ruolo']], $ripiego['righe']),
            'giorni_residui' => $ripiego['residuo_giorni'],
        ];
    }

    /**
     * Il congelato temporale da scrivere sulla riga del dettaglio (decisione 15); vuoto se il calcolo è atemporale.
     * Con il tratto (migrazione 11) la riga dice anche **quali** giorni copre, non solo quanti.
     */
    private function congelatoTemporale(?int $giorni, ?PeriodoCompetenza $tratto = null): array
    {
        if ($this->periodo === null) {
            return [];
        }

        return [
            'competenza_dal'     => $this->periodo->dal()->toDateString(),
            'competenza_al'      => $this->periodo->al()->toDateString(),
            'gradino_competenza' => $this->gradinoCorrente,
            'giorni_titolarita'  => $giorni,
            'titolarita_dal'     => $tratto?->dal->toDateString(),
            'titolarita_al'      => $tratto?->al->toDateString(),
        ];
    }

    /** Registra un titolare che il periodo ha escluso e che il calcolo atemporale avrebbe pagato (cancello 2). */
    private function registraEsclusiDalPeriodo(Collection $attiviSenzaPeriodo, Collection $attiviNelPeriodo, int $immobileId, string $tipologia, ?int $contoId): void
    {
        if ($this->periodo === null) {
            return;
        }
        $esclusi = $attiviSenzaPeriodo->pluck('id')->diff($attiviNelPeriodo->pluck('id'))->values();
        if ($esclusi->isEmpty()) {
            return;
        }
        $this->registraCambiamento([
            'immobile_id' => $immobileId,
            'tipologia'   => $tipologia,
            'conto_id'    => $contoId,
            'motivo'      => 'fuori_periodo',
            'gradino'     => $this->gradinoCorrente,
            'periodo'     => $this->periodo->toArray(),
            'anagrafiche_escluse' => $esclusi->all(),
        ]);
    }

    /**
     * Gli esclusi dal periodo misurati sulla **cascata** (`distribuisciSuTabelle`): la stessa cascata dei
     * ruoli, rifatta senza periodo, dice chi il calcolo atemporale avrebbe pagato; la differenza con chi
     * il periodo ha lasciato è ciò che il cancello (2) deve mostrare. Registra sul ruolo risolto (o su
     * quello atemporale, se il periodo ha esaurito la cascata).
     *
     * @param Collection<int, \App\Models\Anagrafica> $nelPeriodo i destinatari trovati con il periodo (può essere vuota)
     */
    private function registraEsclusiDopoCascata(\App\Models\Immobile $immobile, string $ruoloRichiesto, string $ruoloRisolto, Collection $nelPeriodo, int $contoId): void
    {
        // Nel consuntivo non c'è una generazione da fermare: chi il periodo esclude non si registra.
        if ($this->periodo === null || $this->consuntivo) {
            return;
        }
        $senzaPeriodo = collect();
        $ruoloAtemporale = $ruoloRichiesto;
        $candidati = [$ruoloRichiesto, ...array_map(fn ($r) => $r->value, RuoloAnagraficaImmobile::catenaRipiego($ruoloRichiesto))];
        foreach ($candidati as $ruolo) {
            $senzaPeriodo = $this->titolari->attiviAlla($immobile->anagrafiche)
                ->where('pivot.tipologia', $ruolo)
                ->filter(fn ($a) => (float) $a->pivot->quota > 0.0);
            if ($senzaPeriodo->isNotEmpty()) {
                $ruoloAtemporale = $ruolo;
                break;
            }
        }
        // Stesso ruolo: la differenza sono i singoli esclusi. Ruolo diverso: il periodo ha spostato la
        // spesa a un altro anello della catena — tutti quelli dell'anello atemporale sono «fuori periodo».
        $tipologia = $nelPeriodo->isEmpty() ? $ruoloAtemporale : $ruoloRisolto;
        $confronto = $ruoloAtemporale === $ruoloRisolto && $nelPeriodo->isNotEmpty() ? $nelPeriodo : collect();
        $this->registraEsclusiDalPeriodo($senzaPeriodo, $confronto, (int) $immobile->id, $tipologia, $contoId);
    }

    /**
     * Una voce sola per (unità, ruolo, conto, motivo, **periodo**): `distribuisciSuTabelle` passa per ogni tabella e
     * per ogni ripartizione dello stesso conto, e senza questa chiave il pannello del cancello (2)
     * mostrava la stessa coppia due volte e `coppie` la contava due volte (verifica S4). Il periodo è nella chiave
     * dalla 1.11.0-beta.35: due fatture sullo stesso conto con competenze diverse sono due divisioni, e senza il
     * periodo la seconda sovrascriveva la prima (latente sulla straordinaria dalla beta.31, raggiungibile
     * sull'ordinaria con la decisione 26). La pregressa senza periodo porta anche la sua fattura.
     */
    private function registraCambiamento(array $voce): void
    {
        $this->destinatariCambiati[$this->chiaveCambiamento($voce)] = $voce;
    }

    private function chiaveCambiamento(array $voce): string
    {
        return implode('|', [
            $voce['immobile_id'] ?? '', $voce['tipologia'] ?? '', $voce['conto_id'] ?? '', $voce['motivo'],
            isset($voce['periodo']) ? json_encode($voce['periodo']) : '', $voce['fattura_id'] ?? '',
        ]);
    }

    /**
     * Dove la risoluzione temporale ha cambiato destinatari o pesi rispetto a quella atemporale, più le
     * pregresse registrate senza periodo (decisione 26, motivo `pregressa_senza_periodo`). Vuoto con il
     * calcolo atemporale, e quando nessun titolare cambia nel periodo e non c'è nessuna di quelle
     * pregresse: è la condizione del cancello (2) della decisione 14.
     *
     * `competenza_non_risolta` è vero solo in sola lettura, quando una parte del calcolo è andata
     * atemporale perché la competenza non era risolvibile (straordinario senza delibera, decisione 12).
     *
     * @return array{temporale: bool, destinatari_cambiati: list<array<string,mixed>>, competenza_non_risolta: bool}
     */
    public function getRisoluzioneTemporale(): array
    {
        return [
            // Una base non risolta (straordinario senza delibera) conta come temporale solo se almeno una
            // fattura ha portato la sua competenza dichiarata.
            'temporale'            => $this->competenzaBase !== null
                && (! $this->competenzaBase->richiedeDelibera || $this->competenzaRisoltaPerFattura),
            'destinatari_cambiati' => array_values($this->destinatariCambiati),
            'competenza_non_risolta' => $this->competenzaNonRisolta,
        ];
    }

    /**
     * La radice del conto **al momento della generazione**: la stampa per capitolo aggrega sulla
     * radice, e spostare un sottoconto dopo l'assemblea non deve spostare una colonna di un
     * documento registrato — per questo la riga porta `conto_radice_id` (1.11.0-beta.29). Sale per `parent` con una guardia sui cicli.
     */
    private function radiceDi(Conto $conto): Conto
    {
        if (isset($this->radiciCache[$conto->id])) {
            return $this->radiciCache[$conto->id];
        }

        $radice = $conto;
        $visti  = [$conto->id => true];
        while ($radice->parent_id) {
            $padre = $radice->parent;
            if (!$padre || isset($visti[$padre->id])) break;
            $visti[$padre->id] = true;
            $radice = $padre;
        }

        return $this->radiciCache[$conto->id] = $radice;
    }

    /** Lo zero documentato di un'unità in una tabella: una riga per (tabella, immobile), qualunque sia il numero dei conti. */
    private function registraZero(object $tabella, object $immobile, ?float $valore): void
    {
        $chiave = $tabella->id.'|'.$immobile->id;
        if (isset($this->zeriRegistrati[$chiave]) || $this->righeSoloPer !== null) return;
        $this->zeriRegistrati[$chiave] = true;

        $this->righeDettaglio[] = $this->rigaDettaglio('quota_zero', [
            'immobile_id'      => (int) $immobile->id,
            'tabella_id'       => (int) $tabella->id,
            'tabella_nome'     => $tabella->nome,
            'tabella_quota'    => self::etichettaQuota($tabella),
            'valore_millesimo' => $valore,
        ]);
    }

    private static function etichettaQuota(object $tabella): ?string
    {
        $quota = $tabella->quota ?? null;

        return $quota instanceof \BackedEnum ? (string) $quota->value : ($quota === null ? null : (string) $quota);
    }

    // =========================================================================
    // METODI PRIVATI
    // =========================================================================

    /**
     * La competenza della spesa di una sola unità, quando la fattura non ne scrive una e la gestione è ordinaria: `[esito, persona]`, con `[null, null]`
     * se la fattura ha la sua competenza (vale quella), se la gestione è straordinaria (vale la delibera) o se il calcolo è senza periodo.
     *
     * - La fattura con la data dentro il periodo del piano: il giorno della fattura, chi era titolare quel giorno.
     * - La fattura con la data fuori dal periodo (prima del suo inizio, o dopo la sua fine): il programma non indovina chi era titolare quando il costo
     *   è maturato, e vale la scelta dell'amministratore nel carrello (`SceltaSpesaSenzaPeriodo`): sui giorni del periodo (`[null, null]`, come la
     *   base: la scelta già proposta, e quella di chi non ha scelto), sul giorno della fattura, o sulla persona indicata, nel tratto in cui era titolare
     *   dell'unità fra il giorno della fattura e il periodo (`AChiVaLaSpesaVecchia::trattoDellaPersona`). Se non lo è più (un passaggio annullato) la
     *   generazione si ferma con la frase; in sola lettura si va sui giorni del periodo e la frase si legge con `getScelteNonValide()`.
     *
     * @return array{0: ?EsitoCompetenza, 1: ?int}
     */
    private function giornoDellaSpesaPersonale(object $fattura, ?EsitoCompetenza $esitoFattura, ?int $immobileId = null, ?int $rigaId = null, bool $soloLettura = false): array
    {
        if ($esitoFattura === null || $this->competenzaBase === null || $this->competenzaBase->natura === NaturaGestione::Straordinaria
            || $esitoFattura->gradino === GradinoCompetenza::Dichiarata || empty($fattura->data_documento) || ! empty($fattura->is_pregresso)) {
            return [null, null];
        }
        $giorno = $fattura->data_documento instanceof \DateTimeInterface ? $fattura->data_documento->format('Y-m-d') : substr((string) $fattura->data_documento, 0, 10);
        $base = $this->competenzaBase->periodi;
        $fuori = $base !== null && ($giorno < $base->dal()->format('Y-m-d') || $giorno > $base->al()->format('Y-m-d'));
        if (! $fuori) {
            return [(new RisolutoreCompetenza())->perFattura($giorno, $giorno, $this->competenzaBase), null];
        }

        $scelta = $rigaId !== null ? ($this->scelteSpese[$rigaId] ?? null) : null;
        if ($scelta?->scelta === \App\Models\Gestionale\SceltaSpesaSenzaPeriodo::GIORNO_DELLA_FATTURA) {
            return [(new RisolutoreCompetenza())->perFattura($giorno, $giorno, $this->competenzaBase), null];
        }
        if ($scelta?->scelta === \App\Models\Gestionale\SceltaSpesaSenzaPeriodo::PERSONA && $immobileId !== null) {
            $tratto = $scelta->anagrafica_id === null ? null
                : \App\Services\Gestionale\AChiVaLaSpesaVecchia::trattoDellaPersona($immobileId, (int) $scelta->anagrafica_id, $giorno, $base);
            if ($tratto === null) {
                $frase = \App\Services\Gestionale\AChiVaLaSpesaVecchia::fraseNonPiuTitolare($fattura, $immobileId, $scelta->anagrafica_id === null ? null : (int) $scelta->anagrafica_id);
                if (! $soloLettura) {
                    throw new \RuntimeException($frase);
                }
                $this->scelteNonValide[] = ['riga_fattura_id' => (int) $rigaId, 'frase' => $frase];

                return [null, null];
            }

            return [(new RisolutoreCompetenza())->perFattura($tratto->dal->toDateString(), $tratto->al->toDateString(), $this->competenzaBase), (int) $scelta->anagrafica_id];
        }

        return [null, null];
    }

    /**
     * La spesa data a una persona nel piano («chi indico io») dopo un passaggio in cui l'amministratore ha scelto come va (`SpeseAssegnateNelPassaggio`):
     * `list<[competenza, persona, centesimi]>`, l'importo del piano diviso nello stesso rapporto delle cifre scelte (resti maggiori), ognuna sul tratto in
     * cui la persona era titolare dell'unità fra il giorno della fattura e il periodo. Null se la riga non ha scelte di passaggi, o se la scelta del
     * carrello non vale qui (la data della fattura dentro il periodo): allora vale la strada di sempre (`giornoDellaSpesaPersonale`).
     *
     * @return list<array{0: EsitoCompetenza, 1: int, 2: int}>|null
     */
    private function divisioneNelPassaggio(object $fattura, ?EsitoCompetenza $esitoFattura, int $immobileId, ?int $rigaId, int $importo, bool $soloLettura): ?array
    {
        if ($rigaId === null || ! isset($this->spesePerPersona[$rigaId])) {
            return null;
        }
        [, $persona] = $this->giornoDellaSpesaPersonale($fattura, $esitoFattura, $immobileId, $rigaId, $soloLettura);
        if ($persona === null) {
            return null;
        }
        $parti = $this->spesePerPersona[$rigaId];
        $importi = MoneyHelper::ripartisciPerQuote($importo, array_map(fn (int $c) => (float) abs($c), $parti));
        $giorno = $fattura->data_documento instanceof \DateTimeInterface ? $fattura->data_documento->format('Y-m-d') : substr((string) $fattura->data_documento, 0, 10);
        $base = $this->competenzaBase->periodi;
        $esito = [];
        foreach (array_keys($parti) as $aid) {
            $cents = (int) ($importi[$aid] ?? 0);
            if ($cents === 0) {
                continue;
            }
            $tratto = \App\Services\Gestionale\AChiVaLaSpesaVecchia::trattoDellaPersona($immobileId, (int) $aid, $giorno, $base);
            if ($tratto === null) {
                $frase = \App\Services\Gestionale\AChiVaLaSpesaVecchia::fraseNonPiuTitolare($fattura, $immobileId, (int) $aid);
                if (! $soloLettura) {
                    throw new \RuntimeException($frase);
                }
                $this->scelteNonValide[] = ['riga_fattura_id' => (int) $rigaId, 'frase' => $frase];

                return null;
            }
            $esito[] = [(new RisolutoreCompetenza())->perFattura($tratto->dal->toDateString(), $tratto->al->toDateString(), $this->competenzaBase), (int) $aid, $cents];
        }

        return $esito === [] ? null : $esito;
    }

    /**
     * Le scelte «chi indico io» la cui persona non è più titolare dell'unità, trovate dall'ultimo calcolo in sola lettura del piano da fatture: lì il
     * calcolo è andato sui giorni del periodo; «Ricalcola» si ferma con la stessa frase.
     *
     * @return list<array{riga_fattura_id: int, frase: string}>
     */
    public function getScelteNonValide(): array
    {
        return $this->scelteNonValide;
    }

    /**
     * Come il motore divide la spesa di una sola unità con una competenza data, senza un piano: le righe del dettaglio dell'addebito diretto
     * (persona, importo, giorni) e lo scoperto. La legge l'anteprima del carrello (`AChiVaLaSpesaVecchia`), così le cifre prima di creare il piano
     * sono quelle che il piano chiede.
     *
     * @return array{righe: list<array<string, mixed>>, scoperto: int}
     */
    public function anteprimaDellaSpesaDiUnUnita(Gestione $gestione, int $immobileId, int $importo, ?EsitoCompetenza $competenza, ?int $voceDellAddebito = null, ?int $soloPersona = null): array
    {
        $this->tipoGestioneDelleFatture = $gestione->tipo;
        $this->competenzaBase = $competenza;
        $this->impostaCompetenzaCorrente($competenza);
        $this->scopertiAccumulati = [];
        $this->addebitiDiretti = [];
        $this->righeDettaglio = [];
        $this->destinatariCambiati = [];
        $totali = [];
        try {
            $this->addebitaDiretto($immobileId, $importo, $totali, null, null, null, $voceDellAddebito, $soloPersona);

            return [
                'righe' => array_values(array_filter($this->righeDettaglio, fn (array $r) => ($r['tipo'] ?? null) === 'ad_personam')),
                'scoperto' => (int) array_sum(array_column($this->scopertiAccumulati, 'importo')),
            ];
        } finally {
            $this->tipoGestioneDelleFatture = null;
        }
    }

    /**
     * Esegue un addebito diretto forzato su un singolo immobile (es. addebito personale).
     *
     * @param int $immobileId L'ID dell'immobile
     * @param int $importoCents L'importo in centesimi
     * @param array &$totali Array in cui accumulare la quota
     */
    private function addebitaDiretto(int $immobileId, int $importoCents, array &$totali, ?int $rigaFatturaId = null, ?int $contoId = null, ?string $descrizione = null, ?int $voceDellAddebito = null, ?int $soloPersona = null): void
    {
        $occupanti = $this->titolari->vincolaQuery(
            DB::table('anagrafica_immobile')->where('immobile_id', $immobileId),
            $this->periodo
        )->get();
        // Tutte le righe attive dell'unità, anche fuori periodo: servono a D7 (il predecessore) e a D8.
        $occupantiSenzaPeriodo = $this->periodo === null
            ? $occupanti
            : $this->titolari->vincolaQuery(DB::table('anagrafica_immobile')->where('immobile_id', $immobileId))->get();
        // La spesa che l'amministratore ha dato a una persona («chi indico io»): solo le sue righe, con il ruolo che aveva sull'unità.
        if ($soloPersona !== null) {
            $occupanti = $occupanti->where('anagrafica_id', $soloPersona)->values();
            $occupantiSenzaPeriodo = $occupantiSenzaPeriodo->where('anagrafica_id', $soloPersona)->values();
        }

        // Il ripiego di prima era **piatto**: non trovando un proprietario prendeva qualunque
        // occupante attivo, quindi anche l'inquilino — che verso il condominio non è debitore.
        // È lo stesso difetto del riparto dei saldi solidali, un grado più mite perché qui
        // serve che il proprietario non sia censito; la regola ora è una sola per entrambi.
        // `titolariDiDirittoReale()` è già in ordine di preferenza: proprietario, nudo
        // proprietario, usufruttuario.
        // L'addebito segue la voce su cui è scritto (`RuoloDellaVoce`): sul solo «Usufruttuario» prima l'usufruttuario, poi il proprietario e il
        // nudo; sul solo «Proprietario» l'ordine di sempre, anche con un usufrutto nato da un passaggio che ha scelto «l'ordinaria
        // all'usufruttuario» (la voce tenuta sul «Proprietario» togliendo la spunta). La riga senza voce, o su una voce che non dice un ruolo
        // solo: su una gestione ordinaria, con un usufrutto nato da un passaggio con «l'ordinaria all'usufruttuario», dal giorno dell'atto la
        // spesa è dell'usufruttuario, come le voci spostate; altrimenti l'ordine di sempre.
        // La voce è quella della riga (`conto_id`, sulle righe scritte prima della 1.9.0), altrimenti la voce dell'addebito (`conto_addebito_id`).
        $ordineDeiTitolari = $this->ordineDellAddebito($occupanti, $immobileId, $contoId ?? $voceDellAddebito);
        $destinatari = collect();
        foreach ($ordineDeiTitolari as $ruolo) {
            $destinatari = $occupanti->where('tipologia', $ruolo->value)->values();

            if ($destinatari->isNotEmpty()) {
                break;
            }
        }

        if ($destinatari->isEmpty()) {
            Log::warning("addebitaDiretto: nessun titolare di diritto reale attivo per immobile_id={$immobileId}. Importo {$importoCents} centesimi registrato come scoperto.", [
                'ruoli_attivi' => $occupanti->pluck('tipologia')->unique()->values()->all(),
            ]);

            // ⚠️ Fino alla beta.28 qui c'era solo il warning e l'importo **spariva dal piano**: la
            // riparazione del balcone di un'unità senza proprietario censito non veniva chiesta a
            // nessuno, e la generazione passava. È la stessa forma delle beta.32 e .47 (denaro che
            // se ne va con un log): ora è uno scoperto con il suo motivo, la generazione si ferma e
            // chiede la motivazione come per gli altri (1.11.0-beta.29).
            $this->scopertiAccumulati[] = [
                'immobile_id'     => $immobileId,
                'conto_id'        => $contoId,
                'tabella_id'      => null,
                'ruolo_richiesto' => null,
                'importo'         => abs($importoCents),
                'motivo'          => 'ad_personam_senza_titolare',
                // La riga con l'immobile non porta il conto (`FatturaPassivaService` lo azzera):
                // a video la spesa si riconosce dalla sua descrizione, non da «Conto #».
                'riga_descrizione' => $descrizione,
            ];

            return;
        }

        // B2: chi il periodo ha escluso, e i pesi per giorni se qualcuno della coppia cambia (D7, D8).
        // Gli esclusi si misurano sulla cascata: chi la stessa cascata avrebbe scelto SENZA periodo e
        // qui non c'è più — non solo sul ruolo risolto nel periodo, altrimenti il proprietario uscito
        // prima del periodo con il solo usufruttuario in corso non viene registrato (verifica S4).
        $ruoloDestinatari = (string) $destinatari->first()->tipologia;
        $righeCoppia = $occupantiSenzaPeriodo->where('tipologia', $ruoloDestinatari)->values();
        $destinatariSenzaPeriodo = collect();
        foreach ($ordineDeiTitolari as $ruolo) {
            $destinatariSenzaPeriodo = $occupantiSenzaPeriodo->where('tipologia', $ruolo->value)->values();
            if ($destinatariSenzaPeriodo->isNotEmpty()) {
                break;
            }
        }
        $this->registraEsclusiDalPeriodo(
            $destinatariSenzaPeriodo->map(fn ($r) => (object) ['id' => (int) $r->anagrafica_id]),
            $destinatari->map(fn ($r) => (object) ['id' => (int) $r->anagrafica_id]),
            $immobileId, $ruoloDestinatari, $contoId,
        );
        // Coda 170 (decisione 31.2): su un'unità mista la spesa di quella sola unità la pagano il proprietario pieno e il
        // nudo proprietario dell'altra parte, per le loro quote — non il primo ruolo trovato, che dava tutto a chi aveva la
        // piena proprietà di metà. Stessa classe e stesse condizioni del riparto delle voci.
        $gemelle = $this->unitaMista->righeGemelle($occupantiSenzaPeriodo, $destinatari, $ruoloDestinatari, $this->periodo);
        if ($gemelle->isNotEmpty()) {
            $idGemelle = $gemelle->map(fn ($r) => (int) $r->id)->flip()->all();
            $destinatari = $destinatari->concat($occupanti->filter(fn ($r) => isset($idGemelle[(int) $r->id])))->values();
            $tipologiaGemella = (string) $gemelle->first()->tipologia;
            $righeCoppia = $occupantiSenzaPeriodo->whereIn('tipologia', [$ruoloDestinatari, $tipologiaGemella])->values();
        }
        $perGiorni = $this->pesiPerGiorni($righeCoppia, $destinatari, $immobileId, $ruoloDestinatari, $contoId);
        // Tutti a zero giorni sui tratti (l'unico titolare del ruolo sta nel buco fra due tratti): il vuoto è l'intero
        // periodo e passa per il ripiego della decisione 22 come ogni altro vuoto (S8-bis, L2-4); scoperto
        // «titolari_fuori_competenza» solo se neanche la cascata copre nulla.

        // Il conto e la sua radice dipendono dalla riga, non dal destinatario: si risolvono una volta.
        $conto  = $contoId ? Conto::find($contoId) : null;
        $radice = $conto ? $this->radiceDi($conto) : null;
        $scrivi = function (object $destinatario, int $quotaDaPagare, array $congelato, ?int $rigaTitolarita = null) use (&$totali, $immobileId, $conto, $radice, $rigaFatturaId, $descrizione): void {
            if ($quotaDaPagare === 0) {
                return;
            }
            $aid = (int) $destinatario->anagrafica_id;
            if (!isset($totali[$aid])) $totali[$aid] = [];
            if (!isset($totali[$aid][$immobileId])) $totali[$aid][$immobileId] = 0;
            $totali[$aid][$immobileId] += $quotaDaPagare;

            // Registro degli addebiti diretti: questa spesa è di una sola unità e non passa da nessuna
            // tabella millesimale. La stampa la escludeva del tutto (documento vuoto quando la
            // fattura era tutta ad personam) oppure, se la riga aveva anche un conto, la
            // spalmava sulla tabella — cioè la riparazione del balcone dell'interno 4 risultava
            // ripartita su tutti. Vive in una colonna sua, fuori dalle tabelle.
            $this->addebitiDiretti[] = [
                'immobile_id'   => $immobileId,
                'anagrafica_id' => $aid,
                'importo'       => $quotaDaPagare,
            ];

            $this->righeDettaglio[] = $this->rigaDettaglio('ad_personam', [
                'anagrafica_id'     => $aid,
                'immobile_id'       => $immobileId,
                'conto_id'          => $conto?->id,
                'conto_nome'        => $conto?->nome,
                'conto_radice_id'   => $radice?->id,
                'conto_radice_nome' => $radice?->nome,
                'ruolo_risolto'     => (string) $destinatario->tipologia,
                'quota_possesso'    => (float) $destinatario->quota,
                'anagrafica_immobile_id' => $rigaTitolarita,
                'riga_fattura_id'   => $rigaFatturaId,
                'riga_descrizione'  => $descrizione,
                'importo'           => $quotaDaPagare,
            ] + $congelato);
        };

        if ($perGiorni === null) {
            // Atemporale (beta.30, letterale): pesi per persona, sommati se la stessa persona ha due periodi
            // sull'unità; una riga del dettaglio per persona. Stessa primitiva del riparto dei saldi: resti
            // maggiori, somma esatta — prima l'arrotondamento lo assorbiva «l'ultimo», cioè chi capitava ultimo
            // nell'ordine di ritorno del database, una regola che non si sa spiegare a chi la paga.
            $pesi = [];
            foreach ($destinatari as $d) {
                $pesi[(int) $d->anagrafica_id] = ($pesi[(int) $d->anagrafica_id] ?? 0.0) + (float) $d->quota;
            }
            $quote = MoneyHelper::ripartisciPerQuote($importoCents, $pesi);
            foreach ($destinatari->unique('anagrafica_id')->values() as $destinatario) {
                // Decisione 55: la riga del dettaglio è per persona; il legame c'è solo se la persona ha una riga sola qui.
                $unaSola = $destinatari->where('anagrafica_id', $destinatario->anagrafica_id)->count() === 1;
                $scrivi($destinatario, (int) ($quote[(int) $destinatario->anagrafica_id] ?? 0), $this->congelatoTemporale(null), $unaSola ? (int) $destinatario->id : null);
            }

            return;
        }

        // Temporale: **una riga del dettaglio per riga della pivot** (migrazione 11: ogni riga porta il suo tratto —
        // la stessa persona con due periodi sull'unità ha due tratti, non una somma di giorni). Decisione 22: i
        // giorni senza nessuno del ruolo vanno agli anelli successivi su quei giorni; il resto è scoperto.
        $pesiRiga = [];
        foreach ($destinatari as $d) {
            $pesiRiga[(int) $d->id] = $perGiorni['pesi'][(int) $d->id] ?? 0.0;
        }
        $importoCoperto = $importoCents;
        $quoteRipiego = [];
        $righeRipiego = [];
        if ($perGiorni['giorni_scoperti'] > 0) {
            $importoScoperto = (int) round($importoCents * $perGiorni['giorni_scoperti'] / $perGiorni['giorni_periodo']);
            $importoCoperto = $importoCents - $importoScoperto;
            $ripiego = $this->ripiegoGiorniScoperti($occupantiSenzaPeriodo, $ruoloDestinatari, $perGiorni['scoperto']);
            $importoResiduo = (int) round($importoCents * $ripiego['residuo_giorni'] / $perGiorni['giorni_periodo']);
            if ($ripiego['righe'] !== []) {
                $pesiRipiego = [];
                foreach ($ripiego['righe'] as $r) {
                    $pesiRipiego[(int) $r['riga']->id] = ($pesiRipiego[(int) $r['riga']->id] ?? 0.0) + $r['peso'];
                    $righeRipiego[(int) $r['riga']->id] = $r;
                }
                $quoteRipiego = MoneyHelper::ripartisciPerQuote($importoScoperto - $importoResiduo, $pesiRipiego);
            }
            if ($importoResiduo !== 0) {
                $this->scopertiAccumulati[] = [
                    'immobile_id'     => $immobileId,
                    'conto_id'        => $contoId,
                    'tabella_id'      => null,
                    'ruolo_richiesto' => $ruoloDestinatari,
                    'importo'         => abs($importoResiduo),
                    'motivo'          => $perGiorni['somma'] <= 0.0 && $ripiego['righe'] === [] ? 'titolari_fuori_competenza' : 'giorni_senza_titolare',
                    'giorni'          => $ripiego['residuo_giorni'],
                    'riga_descrizione' => $descrizione,
                ];
            }
            $this->annotaRipiego($immobileId, $ruoloDestinatari, $contoId, $ripiego);
        }

        $quote = MoneyHelper::ripartisciPerQuote($importoCoperto, $pesiRiga);
        foreach ($destinatari as $d) {
            $rid = (int) $d->id;
            $scrivi($d, (int) ($quote[$rid] ?? 0), $this->congelatoTemporale($perGiorni['giorni'][$rid] ?? 0, $perGiorni['tratti'][$rid] ?? null), $rid);
        }
        foreach ($righeRipiego as $rid => $r) {
            $scrivi($r['riga'], (int) ($quoteRipiego[$rid] ?? 0), $this->congelatoTemporale($r['giorni'], $r['tratto']), (int) $r['riga']->id);
        }
    }

    /**
     * L'ordine dei titolari per l'addebito diretto di quest'unità: dalla voce della riga se dice un ruolo solo (`RuoloDellaVoce`), altrimenti
     * dalla regola dell'unità (`ordinariaAllUsufruttuario`).
     *
     * @return list<RuoloAnagraficaImmobile>
     */
    private function ordineDellAddebito(Collection $occupanti, int $immobileId, ?int $contoId): array
    {
        $allUsufruttuario = [RuoloAnagraficaImmobile::USUFRUTTUARIO, RuoloAnagraficaImmobile::PROPRIETARIO, RuoloAnagraficaImmobile::NUDA_PROPRIETA];

        // Il ruolo della voce com'era nell'esercizio del calcolo (Coda 956): la fotografia delle percentuali, se c'è.
        return match (RuoloDellaVoce::di($contoId, $this->millesimi)) {
            RuoloAnagraficaImmobile::USUFRUTTUARIO => $allUsufruttuario,
            RuoloAnagraficaImmobile::PROPRIETARIO => RuoloAnagraficaImmobile::titolariDiDirittoReale(),
            default => $this->ordinariaAllUsufruttuario($occupanti, $immobileId) ? $allUsufruttuario : RuoloAnagraficaImmobile::titolariDiDirittoReale(),
        };
    }

    /**
     * L'addebito diretto di quest'unità, su una riga senza una voce che dica un ruolo solo, va prima all'usufruttuario? Sì su una gestione ordinaria (fa fede la natura della gestione del piano),
     * quando nel periodo l'unità ha delle righe d'usufrutto e ognuna è nata da un passaggio registrato (costituzione o vendita con riserva) che
     * non ha scelto «come dice ogni voce»: per la legge (art. 1004 c.c.) l'ordinaria è dell'usufruttuario, ed è la scelta proposta. Una riga
     * d'usufrutto scritta a mano, o un usufrutto «come dice ogni voce», lasciano la regola di sempre (il nudo proprietario).
     */
    private function ordinariaAllUsufruttuario(Collection $occupanti, int $immobileId): bool
    {
        if (($this->tipoGestioneDelleFatture ?? $this->gestioneCorrente?->tipo) !== 'ordinaria') {
            return false;
        }
        $usufrutti = $occupanti->where('tipologia', RuoloAnagraficaImmobile::USUFRUTTUARIO->value);

        return $usufrutti->isNotEmpty() && $usufrutti->every(function ($riga) use ($immobileId) {
            $origine = \App\Models\Gestionale\Subentro::origineDellUsufrutto((int) $riga->id, $immobileId);

            return $origine !== null && ! $origine->ordinariaComeLaVoce();
        });
    }

    /**
     * Processa iterativamente una collezione di conti e calcola la ripartizione su ognuno.
     *
     * @param Collection $conti La collezione di conti da elaborare
     * @param array &$totali Array in cui accumulare i risultati
     */
    private function processaConti(Collection $conti, array &$totali, array $contiImpegnatiIds = [], array &$processatiIds = []): void
    {
        foreach ($conti as $conto) {
            if (in_array($conto->id, $contiImpegnatiIds)) continue;
            if (in_array($conto->id, $processatiIds)) continue;
            $processatiIds[] = $conto->id;

            $hasOverride = isset($this->pivotOverrides[$conto->id]);

            if ($hasOverride) {
                $importoOverride = $this->pivotOverrides[$conto->id];

                if ($conto->tabelleMillesimali->isNotEmpty()) {
                    $importoConto = in_array($conto->tipo, ['spesa', 'uscita'])
                        ? abs($importoOverride)
                        : -abs($importoOverride);

                    $this->distribuisciSuTabelle($conto, $importoConto, $totali);
                    continue;
                }

                elseif ($conto->sottoconti->isNotEmpty()) {

                    [$sottocontiFiltrati, $quoteFigli] = $this->ripartoFraIFigli($conto, $importoOverride);

                    if ($sottocontiFiltrati->isEmpty()) continue;

                    foreach ($quoteFigli as $figlioId => $quotaFiglio) {
                        $this->pivotOverrides[$figlioId] = $quotaFiglio;
                    }

                    $this->processaConti($sottocontiFiltrati, $totali, $contiImpegnatiIds, $processatiIds);
                    continue;
                }

                // Capitolo con importo forzato dal piano, senza tabelle millesimali e senza
                // sottoconti: quell'importo non è assegnabile a nessuno.
                //
                // Fino alla beta.47 qui c'era un `continue` con un Log::warning. L'importo
                // spariva dal piano e il prodotto non lo diceva: il cruscotto chiedeva un
                // ricalcolo, «Ricalcola» rispondeva «Operazione Completata» e non cambiava
                // niente — per sempre, perché nessun numero di clic poteva risolverlo.
                //
                // La guardia della beta.32 esisteva già ma vive DENTRO distribuisciSuTabelle
                // (vedi il ramo `tabelleMillesimali->isEmpty()`), e questo ramo lì non ci
                // arriva mai. Era la stessa guardia, corretta in un verso solo — e il verso
                // scoperto era quello di *tutti* i piani rate, perché un piano forza sempre
                // l'importo dei suoi capitoli.
                //
                // Stesso bucket, stesso motivo, stessa richiesta di motivazione scritta.
                Log::warning("processaConti: conto ID={$conto->id} ('{$conto->nome}') ha override ma nessuna tabella millesimale e nessun sottoconto. Importo registrato come scoperto.", [
                    'importo_override_cents' => $importoOverride,
                    'conto_tipo'  => $conto->tipo,
                    'conto_nome'  => $conto->nome,
                ]);

                if ($importoOverride != 0) {
                    $this->scopertiAccumulati[] = [
                        'immobile_id'     => null,   // l'intero capitolo, non la quota di qualcuno
                        'conto_id'        => $conto->id,
                        'tabella_id'      => null,
                        'ruolo_richiesto' => null,
                        'importo'         => abs($importoOverride),
                        'motivo'          => 'conto_senza_tabella',
                    ];
                }

                continue;
            }

            // Branch senza override: usa importo live del conto
            $importoLordo = (int) $conto->importo;

            if ($importoLordo !== 0) {
                $tipo = $conto->tipo ?? 'spesa';
                $importoConto = in_array($tipo, ['spesa', 'uscita'])
                    ? abs($importoLordo)
                    : -abs($importoLordo);

                $this->distribuisciSuTabelle($conto, $importoConto, $totali);
            }

            if ($conto->sottoconti && $conto->sottoconti->count() > 0) {
                $this->processaConti($conto->sottoconti, $totali, $contiImpegnatiIds, $processatiIds);
            }
        }
    }

    /**
     * I pesi di una voce sulle sue tabelle e sui suoi titolari: `[pesi per chiave «aid|iid», pesi scoperti, componenti per chiave]`.
     * È la prima metà di `distribuisciSuTabelle()`, separata dalla seconda (la cifra divisa al centesimo) perché il consuntivo
     * divide più voci con gli stessi pesi; il preventivo la chiama una volta per conto, come prima.
     *
     * `$riusaPerUnita`, solo dal consuntivo con un periodo di un giorno: la parte di ogni unità su ogni tabella si tiene e si riusa nei giorni in cui
     * i titolari dell'unità sono gli stessi (`trattoDellUnita`), sommata nello stesso ordine; si rifà solo per le unità con un passaggio in mezzo.
     * Il preventivo non lo passa.
     *
     * @return array{0: array<string,float>, 1: list<array<string,mixed>>, 2: array<string,list<array<string,mixed>>>}
     */
    private function pesiDellaVoce(Conto $conto, bool $riusaPerUnita = false): array
    {
        $weights      = [];
        $pesiScoperti = [];
        /** @var array<string,list<array<string,mixed>>> i componenti di ogni chiave «aid|iid», per il dettaglio */
        $componenti   = [];

        /**
         * La quota di spesa che i coefficienti delle tabelle collegate **dichiarano** di coprire.
         *
         * Serve alla guardia in fondo al metodo: `AssociaTabellaController` impedisce che la somma
         * superi il 100, ma sotto non guarda nessuno — e la rinormalizzazione finale
         * (`$w / $pesoSoggetti`) distribuisce comunque tutto, quindi la parte non dichiarata
         * finiva addosso ai partecipanti delle tabelle che c'erano.
         */
        $quotaDichiarata = 0.0;
        $giornoDelPeriodo = $riusaPerUnita && $this->periodo !== null
            ? ($this->periodo instanceof PeriodoCompetenza ? $this->periodo->dal : $this->periodo->dal())->format('Y-m-d')
            : null;

        foreach ($conto->tabelleMillesimali as $posizione => $ctm) {
            $tabella = $ctm->tabella ?? null;

            if (!$tabella) {
                Log::warning("distribuisciSuTabelle: conto_tabella_millesimale ID={$ctm->id} non ha una tabella collegata.", [
                    'conto_id' => $conto->id,
                ]);
                continue;
            }

            $coeff = (float) $ctm->coefficiente;
            if ($coeff <= 0) {
                Log::debug("distribuisciSuTabelle: coefficiente <= 0 per tabella ID={$tabella->id}, conto ID={$conto->id}. Saltata.");
                continue;
            }

            $weightCoeff = $coeff / 100.0;
            $quotaDichiarata += $weightCoeff;
            $quote = $tabella->quote;

            // Tabella collegata al capitolo ma inutilizzabile: nessun immobile assegnato,
            // oppure tutti i millesimi a zero. In entrambi i casi la sua fetta di spesa non
            // è ripartibile su nessuno.
            //
            // Fino alla beta.47 erano due `continue` con un Log::warning, e il danno
            // dipendeva da quante tabelle avesse il capitolo:
            //
            //  - tabella unica → il peso restava vuoto e :765 usciva con un `return` nudo:
            //    l'importo spariva dal piano;
            //  - più tabelle → il peso della tabella saltata non entrava né in $weights né
            //    in $pesiScoperti, quindi la rinormalizzazione finale (`$w / $pesoSoggetti`)
            //    faceva pagare la sua fetta ai partecipanti delle ALTRE tabelle. Peggio che
            //    perderla: la pagava chi non c'entrava.
            //
            // Registrandola fra i pesi scoperti si ottengono entrambe le cose giuste: la
            // generazione si ferma e chiede la motivazione, e se l'amministratore forza,
            // l'aritmetica esistente decurta la fetta invece di scaricarla sugli altri.
            $sommaValori = (float) $quote->sum('valore');
            $tabellaInutilizzabile = $quote->isEmpty() || $sommaValori <= 0.0;

            if ($tabellaInutilizzabile) {
                Log::warning("distribuisciSuTabelle: tabella ID={$tabella->id} ('{$tabella->nome}') non ha millesimi utilizzabili. Fetta del conto ID={$conto->id} registrata come scoperto.", [
                    'conto_nome'   => $conto->nome,
                    'tabella_nome' => $tabella->nome,
                    'num_quote'    => $quote->count(),
                    'somma_valori' => $sommaValori,
                ]);

                $pesiScoperti[] = [
                    'immobile_id'     => null,   // l'intera fetta della tabella
                    'tabella_id'      => $tabella->id,
                    'ruolo_richiesto' => null,
                    'peso'            => $weightCoeff,
                    'motivo'          => 'tabella_senza_millesimi',
                ];

                continue;
            }

            foreach ($quote as $quota) {
                $immobile = $quota->immobile ?? null;

                if (!$immobile) {
                    Log::debug("distribuisciSuTabelle: quota ID={$quota->id} in tabella ID={$tabella->id} non ha immobile associato. Saltata.");
                    continue;
                }

                // ⚠️ **NULL e zero non sono la stessa cosa, da questa beta.** Il valore assente
                // significa «non ancora compilato» e va detto; lo zero significa «non partecipa»
                // ed è legittimo. Sotto, l'aritmetica li tratta identici come ha sempre fatto:
                // qui si annota soltanto, senza toccare nessun peso.
                if ($quota->valore === null) {
                    Log::warning("distribuisciSuTabelle: immobile ID={$immobile->id} non ha ancora un millesimo nella tabella ID={$tabella->id} ('{$tabella->nome}'). La sua quota verrebbe ripartita fra le altre unità.", [
                        'conto_id'     => $conto->id,
                        'tabella_nome' => $tabella->nome,
                    ]);

                    $this->millesimiNonCompilati[] = [
                        'immobile_id' => $immobile->id,
                        'tabella_id'  => $tabella->id,
                        'conto_id'    => $conto->id,
                    ];
                    $this->registraZero($tabella, $immobile, null);

                    continue;
                }

                $valore = (float) $quota->valore;

                // [DIAG] Valore millesimale zero per immobile specifico
                if ($valore <= 0.0) {
                    Log::debug("distribuisciSuTabelle: immobile ID={$immobile->id} ha valore millesimale zero nella tabella ID={$tabella->id}. Saltato.");
                    $this->registraZero($tabella, $immobile, 0.0);
                    continue;
                }

                $weightImmobile = $weightCoeff * ($valore / $sommaValori);

                // Il consuntivo di un giorno: la parte dell'unità su questa tabella, se i suoi titolari sono quelli di un giorno già letto, si
                // ripete com'era, addizione per addizione; altrimenti si calcola e si tiene.
                $registro = null;
                $chiaveUnita = null;
                if ($giornoDelPeriodo !== null) {
                    $chiaveUnita = $posizione . '#' . $immobile->id . '#' . $this->trattoDellUnita((int) $immobile->id, $giornoDelPeriodo);
                    if (isset($this->pesiPerUnita[$chiaveUnita])) {
                        [$pesiUnita, $scopertiUnita, $componentiUnita] = $this->pesiPerUnita[$chiaveUnita];
                        foreach ($pesiUnita as [$k, $w]) {
                            $weights[$k] = ($weights[$k] ?? 0.0) + $w;
                        }
                        foreach ($scopertiUnita as $sc) {
                            $pesiScoperti[] = $sc;
                        }
                        foreach ($componentiUnita as [$k, $c]) {
                            $componenti[$k][] = $c;
                        }
                        continue;
                    }
                    $registro = [[], [], []];
                }

                $ripartizioni = $ctm->ripartizioni->isNotEmpty()
                    ? $ctm->ripartizioni
                    : collect([(object) ['soggetto' => 'proprietario', 'percentuale' => 100.0]]);
                if ($this->usufruttoDelPassaggio?->vale((int) $immobile->id, (int) $conto->id, (int) $tabella->id)) {
                    $ripartizioni = UsufruttoDelPassaggio::allUsufruttuario($ripartizioni);
                }

                /*
                 * ## ⚠️ Anello 3 — la parte che le ripartizioni per ruolo non dichiarano
                 *
                 * **Chiuso nella beta.69, ed è la stessa forma dell'anello 1.** Le ripartizioni
                 * dicono quanta parte della quota dell'unità tocca al proprietario, quanta
                 * all'inquilino, quanta all'usufruttuario. Se sommano a meno di 100, una parte non
                 * è attribuita a nessun ruolo — e fino alla beta.68 veniva **assorbita** dalla
                 * rinormalizzazione finale e spalmata su chi c'era.
                 *
                 * Misurato con una sonda il 22/08/2026: due unità da 500 millesimi, spesa
                 * € 1.000,00, ripartizioni che dichiarano il **60%** → addebitati **€ 1.000,00**,
                 * cioè il 100%. Nessun controllo contabile aveva niente da segnalare, perché il
                 * totale del piano coincideva col preventivo.
                 *
                 * ⚠️ **La correzione sta qui e non solo nella porta che scriveva male.** Le porte
                 * che scrivono le ripartizioni sono quattro, tre avevano il controllo sulla somma e
                 * una no (`ContoController@update`, corretta anch'essa nella beta.69). Ma una porta
                 * nuova domani rifarebbe lo stesso buco, e i dati scritti prima di oggi restano.
                 * Il motore non deve mai far quadrare una base incompleta.
                 */
                $percentualeDichiarata = (float) $ripartizioni->sum(fn ($r) => max(0.0, (float) $r->percentuale));
                $puntiRipartizioneMancanti = round(100.0 - $percentualeDichiarata, 2);

                if ($puntiRipartizioneMancanti > self::TOLLERANZA_COEFFICIENTI_PUNTI) {
                    $pesoNonAttribuito = $weightImmobile * ($puntiRipartizioneMancanti / 100.0);

                    Log::warning("distribuisciSuTabelle: le ripartizioni per ruolo del conto ID={$conto->id} "
                        . "sulla tabella ID={$tabella->id} dichiarano solo il {$percentualeDichiarata}%. "
                        . "Il resto è registrato come scoperto.", [
                        'conto_id'    => $conto->id,
                        'tabella_id'  => $tabella->id,
                        'immobile_id' => $immobile->id,
                    ]);

                    $pesiScoperti[] = [
                        'immobile_id'     => $immobile->id,
                        'tabella_id'      => $tabella->id,
                        'ruolo_richiesto' => null,
                        'peso'            => $pesoNonAttribuito,
                        'motivo'          => 'ripartizioni_sotto_il_cento',
                    ];
                    if ($registro !== null) {
                        $registro[1][] = end($pesiScoperti);
                    }
                }

                foreach ($ripartizioni as $rip) {
                    $percent = (float) $rip->percentuale;
                    if ($percent <= 0.0) continue;

                    $weightRip = $weightImmobile * ($percent / 100.0);

                    /*
                     * ## ⚠️ Anello 4 — `quota > 0`, e non è un dettaglio (beta.69)
                     *
                     * Un intestatario con quota **zero** è registrato ma non paga: più sotto il
                     * ciclo lo salta con `if ($quotaAnag <= 0.0) continue`. Finché il filtro non
                     * lo escludeva **anche qui**, una riga a quota zero rendeva `$anagrafiche` non
                     * vuoto, quindi:
                     *
                     * - la **cascata** non scattava (il ruolo «c'è»),
                     * - il ramo dello **scoperto** nemmeno (la collezione non è vuota),
                     * - e il peso di quel ruolo **evaporava**, per poi essere ridistribuito dalla
                     *   rinormalizzazione finale — su **altre unità**.
                     *
                     * Misurato il 22/08/2026: due unità da 500 millesimi, spesa € 1.000,00,
                     * ripartizioni 50/50 fra proprietario e inquilino, e sull'unità 2 un inquilino
                     * a quota zero → **unità 1 € 666,67, unità 2 € 333,33**. Cioè € 166,67 spostati
                     * da un'unità all'altra, con il totale del piano perfettamente esatto.
                     *
                     * ⚠️ **La prova che ha deciso la forma della correzione** è il confronto con lo
                     * stesso caso senza nessun inquilino: là la cascata risolve sul proprietario e
                     * l'unità 2 paga € 500,00, che è il comportamento voluto. Le due situazioni
                     * sono la stessa cosa — nessuno che paghi quella metà — e devono dare lo stesso
                     * risultato. Da qui: **un ruolo le cui quote sono tutte a zero è un ruolo
                     * assente**, e prende la stessa strada.
                     *
                     * Il presidio è `tests/Feature/Riparto/CatenaProporzioniAnelli34Test.php`.
                     */
                    $anagrafiche = $this->attiviNelPeriodo($immobile->anagrafiche)
                        ->where('pivot.tipologia', $rip->soggetto)
                        ->filter(fn ($a) => (float) $a->pivot->quota > 0.0);
                    $ruoloRisolto = (string) $rip->soggetto;

                    // Rule Engine Livello 3: Risoluzione a cascata del ruolo (catena per natura).
                    // La catena vive in RuoloAnagraficaImmobile::catenaRiparto() — unico posto
                    // in cui è scritta — e include il ruolo richiesto in testa, quindi qui si
                    // parte dal secondo. Il vecchio `&& $rip->soggetto !== 'proprietario'` è
                    // caduto con la beta.43: da quando `nuda_proprietario` è registrabile,
                    // anche un coefficiente sul proprietario ha un ripiego da cercare.
                    if ($anagrafiche->isEmpty()) {
                        // `catenaRipiego` e non `array_slice(catenaRiparto(), 1)`: su un soggetto
                        // fuori catalogo la catena non comincia con il ruolo richiesto, e tagliare
                        // la testa buttava via `proprietario` — il terminale che l'enum dichiara
                        // di garantire proprio per i dati sporchi. Vedi la nota sul metodo.
                        $candidati = RuoloAnagraficaImmobile::catenaRipiego($rip->soggetto);

                        foreach ($candidati as $ruoloFallback) {
                            // Stesso filtro sulla quota: un ripiego su un ruolo che non paga non
                            // è un ripiego, e la cascata deve poter proseguire fino al prossimo.
                            $anagrafiche = $this->attiviNelPeriodo($immobile->anagrafiche)
                                ->where('pivot.tipologia', $ruoloFallback->value)
                                ->filter(fn ($a) => (float) $a->pivot->quota > 0.0);

                            if ($anagrafiche->isNotEmpty()) {
                                Log::debug("distribuisciSuTabelle: ruolo '{$rip->soggetto}' assente su immobile "
                                    . "ID={$immobile->id}, risolto a cascata su '{$ruoloFallback->value}'.");
                                $ruoloRisolto = $ruoloFallback->value;
                                break;
                            }
                        }
                    }

                    // B2, cancello (2): chi il periodo ha escluso si registra DOPO la cascata, sul ruolo che il
                    // periodo ha risolto, confrontandolo con chi la stessa cascata avrebbe trovato senza periodo.
                    // Registrarlo prima, sul ruolo richiesto, taceva il caso comune: spesa «inquilino» senza
                    // inquilino, cascata sul proprietario, e il proprietario uscito prima del periodo sparisce
                    // dai destinatari senza che nessuno lo dica (verifica indipendente S4, 19/09).
                    $this->registraEsclusiDopoCascata($immobile, (string) $rip->soggetto, $ruoloRisolto, $anagrafiche, (int) $conto->id);

                    // Tracciamento e bucket dello scoperto se cascata esaurita
                    if ($anagrafiche->isEmpty()) {
                        $pesiScoperti[] = [
                            'immobile_id'     => $immobile->id,
                            'tabella_id'      => $tabella->id,
                            'ruolo_richiesto' => $rip->soggetto,
                            'peso'            => $weightRip,
                        ];
                        if ($registro !== null) {
                            $registro[1][] = end($pesiScoperti);
                        }
                        Log::warning("distribuisciSuTabelle: cascata esaurita — nessun soggetto "
                            . "per ruolo '{$rip->soggetto}' su immobile ID={$immobile->id}. "
                            . "Peso {$weightRip} tracciato come scoperto.", [
                            'conto_id'    => $conto->id,
                            'tabella_id'  => $tabella->id,
                            'immobile_id' => $immobile->id,
                        ]);
                        continue;
                    }

                    /*
                     * Coda 170, decisione 31.1 (1.11.0-beta.41): l'unità **mista**. Se il ruolo che paga copre solo una
                     * parte dell'unità — Bice proprietaria piena al 50 %, e l'altra metà in nuda proprietà più usufrutto —
                     * la voce si divide anche sul ruolo gemello (il nudo proprietario per il capitale, il proprietario pieno
                     * per il godimento), per le quote di ciascuno. Fino alla beta.40 il 50 % di Bice diventava il 100 %
                     * dell'unità. Si aggiunge chi `UnitaMista` dice di aggiungere, e il resto del calcolo è quello di
                     * sempre: un'unità che non è mista non passa da qui.
                     */
                    $tipologieCoppia = [$ruoloRisolto];
                    $righeGemelle = $this->unitaMista->righeGemelle(
                        $immobile->anagrafiche->map(fn ($a) => $a->pivot)->values(),
                        $anagrafiche->map(fn ($a) => $a->pivot)->values(),
                        $ruoloRisolto, $this->periodo,
                    );
                    if ($righeGemelle->isNotEmpty()) {
                        $idGemelle = $righeGemelle->map(fn ($r) => (int) $r->id)->flip()->all();
                        $anagrafiche = $anagrafiche->concat(
                            $this->attiviNelPeriodo($immobile->anagrafiche)->filter(fn ($a) => isset($idGemelle[(int) $a->pivot->id]))
                        )->values();
                        $tipologieCoppia[] = (string) $righeGemelle->first()->tipologia;
                    }

                    $sommaQuote = (float) $anagrafiche->sum('pivot.quota');
                    if ($sommaQuote <= 0.0) $sommaQuote = 1.0;

                    /*
                     * B2 — il tempo entra nei pesi (D8). Se nel periodo del capitolo qualcuno di questa
                     * coppia (immobile, ruolo risolto) entra o esce, il peso di ogni titolare è
                     * `quota × giorni` normalizzato sulla somma della coppia. Se **nessuno cambia**,
                     * `$perGiorni` è nullo e l'espressione eseguita è **letteralmente** quella della
                     * beta.30, `quota / somma_quote`: è la garanzia d'identità in virgola mobile che
                     * l'invariante 1 pretende, e per questo è un `if` e non una formula unica con
                     * i giorni a 1.
                     */
                    $perGiorni = $this->pesiPerGiorniRiusati(
                        $this->titolari->attiviAlla($immobile->anagrafiche)->whereIn('pivot.tipologia', $tipologieCoppia)->map(fn ($a) => $a->pivot)->values(),
                        $anagrafiche->map(fn ($a) => $a->pivot)->values(),
                        (int) $immobile->id, $ruoloRisolto, (int) $conto->id,
                    );
                    // Tutti a zero giorni sui tratti: il vuoto è l'intero periodo e passa per il ripiego qui sotto (L2-4).
                    // Decisione 22: la fetta dei giorni in cui nessuno della coppia è in vigore va all'anello successivo
                    // della cascata su quei giorni; ciò che neanche la cascata copre è scoperto, con il suo motivo.
                    $weightCoperto = $weightRip;
                    if ($perGiorni !== null && $perGiorni['giorni_scoperti'] > 0) {
                        $weightScoperto = $weightRip * $perGiorni['giorni_scoperti'] / $perGiorni['giorni_periodo'];
                        $weightCoperto = $weightRip - $weightScoperto;
                        $ripiego = $this->ripiegoGiorniScoperti(
                            $immobile->anagrafiche->map(fn ($a) => $a->pivot)->values(),
                            $ruoloRisolto, $perGiorni['scoperto'],
                        );
                        $weightResiduo = $weightRip * $ripiego['residuo_giorni'] / $perGiorni['giorni_periodo'];
                        $weightRipiego = $weightScoperto - $weightResiduo;
                        foreach ($ripiego['righe'] as $r) {
                            $w = $weightRipiego * $r['peso'] / $ripiego['somma'];
                            if ($w <= 0.0) continue;
                            $key = $r['anagrafica_id'] . '|' . $immobile->id;
                            $weights[$key] = ($weights[$key] ?? 0.0) + $w;
                            if ($registro !== null) {
                                $registro[0][] = [$key, $w];
                            }
                            if (! $this->righeDi($r['anagrafica_id'])) continue;
                            $componenti[$key][] = [
                                'tabella_id'       => (int) $tabella->id,
                                'tabella_nome'     => $tabella->nome,
                                'tabella_quota'    => self::etichettaQuota($tabella),
                                'coefficiente'     => $coeff,
                                'valore_millesimo' => $valore,
                                'somma_valori'     => $sommaValori,
                                'ruolo_richiesto'  => (string) $rip->soggetto,
                                'ruolo_risolto'    => $r['ruolo'],
                                'quota_possesso'   => (float) $r['riga']->quota,
                                'anagrafica_immobile_id' => (int) $r['riga']->id,
                                'peso'             => $w,
                            ] + $this->congelatoTemporale($r['giorni'], $r['tratto']);
                            if ($registro !== null) {
                                $registro[2][] = [$key, end($componenti[$key])];
                            }
                        }
                        if ($weightResiduo > 0.0) {
                            $pesiScoperti[] = [
                                'immobile_id'     => $immobile->id,
                                'tabella_id'      => $tabella->id,
                                'ruolo_richiesto' => $rip->soggetto,
                                'peso'            => $weightResiduo,
                                // Nessun titolare del ruolo copre un giorno dei tratti e neanche la cascata: era il motivo di S4.
                                'motivo'          => $perGiorni['somma'] <= 0.0 && $ripiego['righe'] === [] ? 'titolari_fuori_competenza' : 'giorni_senza_titolare',
                                'giorni'          => $ripiego['residuo_giorni'],
                            ];
                            if ($registro !== null) {
                                $registro[1][] = end($pesiScoperti);
                            }
                        }
                        $this->annotaRipiego((int) $immobile->id, $ruoloRisolto, (int) $conto->id, $ripiego);
                    }

                    foreach ($anagrafiche as $anag) {
                        $quotaAnag = (float) $anag->pivot->quota;
                        if ($quotaAnag <= 0.0) continue;

                        $giorniRiga = null;
                        $trattoRiga = null;
                        if ($perGiorni === null) {
                            $weightAnagrafica = $weightRip * ($quotaAnag / $sommaQuote);
                        } else {
                            $rigaId = (int) $anag->pivot->id;
                            $giorniRiga = $perGiorni['giorni'][$rigaId] ?? 0;
                            $trattoRiga = $perGiorni['tratti'][$rigaId] ?? null;
                            $weightAnagrafica = $perGiorni['somma'] > 0.0 ? $weightCoperto * (($perGiorni['pesi'][$rigaId] ?? 0.0) / $perGiorni['somma']) : 0.0;
                            if ($weightAnagrafica <= 0.0) continue; // zero giorni: presente ma non paga questo tratto
                        }
                        $key = $anag->id . '|' . $immobile->id;
                        $weights[$key] = ($weights[$key] ?? 0.0) + $weightAnagrafica;
                        if ($registro !== null) {
                            $registro[0][] = [$key, $weightAnagrafica];
                        }
                        if (! $this->righeDi($anag->id)) continue;

                        // Il componente, con tutto ciò che il peso sta per dimenticare (beta.29).
                        $componenti[$key][] = [
                            'tabella_id'       => (int) $tabella->id,
                            'tabella_nome'     => $tabella->nome,
                            'tabella_quota'    => self::etichettaQuota($tabella),
                            'coefficiente'     => $coeff,
                            'valore_millesimo' => $valore,
                            'somma_valori'     => $sommaValori,
                            'ruolo_richiesto'  => (string) $rip->soggetto,
                            // Il ruolo della riga, non quello cercato: nell'unità mista sono due (Coda 170).
                            'ruolo_risolto'    => (string) $anag->pivot->tipologia,
                            'quota_possesso'   => $quotaAnag,
                            // Decisione 55: un componente per riga di titolarità, quindi il legame è esatto.
                            'anagrafica_immobile_id' => (int) $anag->pivot->id,
                            'peso'             => $weightAnagrafica,
                        ] + $this->congelatoTemporale($giorniRiga, $trattoRiga);
                        if ($registro !== null) {
                            $registro[2][] = [$key, end($componenti[$key])];
                        }
                    }
                }
                if ($registro !== null) {
                    $this->pesiPerUnita[$chiaveUnita] = $registro;
                }
            }
        }

        /*
         * La parte di spesa che **nessuna tabella dichiara di coprire**.
         *
         * ## Il difetto che questa guardia esiste per prendere
         *
         * Una voce di spesa si collega alle tabelle con un coefficiente percentuale: è la forma
         * con cui il gestionale rappresenta le ripartizioni a quote fisse fra platee diverse, e la
         * materia condominiale ne è piena — un terzo e due terzi dell'art. 1126, metà e metà
         * dell'art. 1124, l'art. 1125.
         *
         * `AssociaTabellaController:58` blocca la somma **sopra** il 100. Sotto non guardava
         * nessuno, e la rinormalizzazione qui sotto (`$w / $pesoSoggetti`) porta comunque i pesi a
         * 1: qualunque cosa i coefficienti sommino, veniva distribuito il **100%** della spesa
         * sulle sole unità delle tabelle collegate.
         *
         * Misurato sul caso più naturale: rifacimento del lastrico da € 9.000, la sola tabella
         * «uso esclusivo» collegata al 33,33% perché la seconda si aggiunge dopo. Il titolare
         * riceveva **€ 9.000 invece di € 3.000** — tre volte — e nessun controllo contabile aveva
         * niente da segnalare, perché il totale del piano quadrava col preventivo.
         *
         * ⚠️ **Era una guardia scritta in un verso solo**: *cosa succede se dichiaro più del
         * 100%* era stato chiesto, *cosa succede se dichiaro meno* no. È la famiglia della
         * beta.41 e della beta.45.
         *
         * ## Perché uno scoperto e non un blocco
         *
         * Il canale esiste già e fa esattamente le due cose che servono: **decurta** l'importo da
         * distribuire e **ferma** la generazione chiedendo una motivazione scritta, lasciando
         * all'amministratore l'ultima parola. È lo stesso trattamento del capitolo senza nessuna
         * tabella (`conto_senza_tabella`, beta.32): quello è il caso allo 0%, questo è il caso
         * fra l'1% e il 99%. Nessun meccanismo nuovo.
         *
         * ## La tolleranza, e perché non è zero
         *
         * `conto_tabella_millesimale.coefficiente` è `decimal(5,2)`: tre platee in parti uguali
         * sommano **99,99** e non c'è modo di scriverlo meglio. Una guardia severa segnalerebbe
         * ogni ripartizione in terzi, cioè griderebbe al lupo — la lezione della beta.60: *una
         * guardia che grida troppo si spegne, ed è peggio di una che non c'è*.
         *
         * La soglia è scelta sulla precisione della colonna, non a occhio: con due decimali, N
         * platee in parti uguali perdono al massimo N × 0,005 punti, quindi **0,05 punti**
         * coprono fino a dieci tabelle sullo stesso capitolo. Sopra quella soglia non è
         * arrotondamento: è una tabella che manca.
         *
         * ⚠️ **Il confronto si fa in punti percentuali arrotondati a due decimali, non in
         * frazione.** `$quotaDichiarata` è una somma di divisioni per 100 e porta con sé il
         * rumore: a esattamente 99,95 dichiarati, `1.0 - $quotaDichiarata` vale
         * `0.0005000000000000004` e supererebbe la soglia — cioè il caso limite che la costante
         * dichiara **accettabile** verrebbe segnalato, per una cifra binaria e non per una
         * decisione. Arrotondare alla precisione della colonna toglie di mezzo la questione.
         */
        $puntiMancanti = round(100.0 - ($quotaDichiarata * 100.0), 2);
        $nonDichiarato = 1.0 - $quotaDichiarata;

        if ($puntiMancanti > self::TOLLERANZA_COEFFICIENTI_PUNTI) {
            Log::warning("distribuisciSuTabelle: i coefficienti del conto ID={$conto->id} ('{$conto->nome}') dichiarano solo il ".round($quotaDichiarata * 100, 2)."% della spesa. Il resto è registrato come scoperto.", [
                'conto_id'          => $conto->id,
                'quota_dichiarata'  => $quotaDichiarata,
                'non_dichiarato'    => $nonDichiarato,
            ]);

            $pesiScoperti[] = [
                'immobile_id'     => null,   // non è di nessuna unità: è la fetta che nessuno copre
                'tabella_id'      => null,   // e non è di nessuna tabella: sono quelle che mancano
                'ruolo_richiesto' => null,
                'peso'            => $nonDichiarato,
                'motivo'          => 'coefficienti_sotto_il_cento',
            ];
        }

        return [$weights, $pesiScoperti, $componenti];
    }

    /**
     * I titolari attivi nel periodo corrente (`RisolutoreTitolari::attiviAlla`). Nel consuntivo la risposta per la stessa unità e lo
     * stesso periodo si riusa fra le voci: le unità e i loro titolari sono letti una volta, e la risposta non dipende dalla voce.
     */
    private function attiviNelPeriodo(Collection $anagrafiche): Collection
    {
        if (! $this->consuntivo) {
            return $this->titolari->attiviAlla($anagrafiche, $this->periodo);
        }
        $chiave = spl_object_id($anagrafiche) . '#' . json_encode($this->periodo?->toArray());

        return $this->attiviRiusati[$chiave] ??= $this->titolari->attiviAlla($anagrafiche, $this->periodo);
    }

    /** `pesiPerGiorni()`, che nel consuntivo si riusa fra le voci per la stessa unità, gli stessi titolari e lo stesso periodo. */
    private function pesiPerGiorniRiusati(Collection $righeCoppia, Collection $righeInPeriodo, int $immobileId, string $tipologia, ?int $contoId): ?array
    {
        if (! $this->consuntivo) {
            return $this->pesiPerGiorni($righeCoppia, $righeInPeriodo, $immobileId, $tipologia, $contoId);
        }
        $chiave = $immobileId . '#' . $tipologia . '#' . $righeCoppia->pluck('id')->implode(',') . '#' . $righeInPeriodo->pluck('id')->implode(',') . '#' . json_encode($this->periodo?->toArray());
        if (! array_key_exists($chiave, $this->giorniRiusati)) {
            $this->giorniRiusati[$chiave] = $this->pesiPerGiorni($righeCoppia, $righeInPeriodo, $immobileId, $tipologia, $contoId);
        }

        return $this->giorniRiusati[$chiave];
    }

    /**
     * L'importo forzato di un capitolo senza tabelle diviso fra le sue sottovoci: le sottovoci che c'erano quando il piano è nato
     * (`pianoRateCreatedAt`; se nessuna, e l'importo è positivo, tutte), in proporzione ai loro importi, o in parti uguali se gli importi
     * fanno zero; l'ultima prende il resto. La regola del preventivo (`processaConti`), che il consuntivo segue sulla spesa scritta sul capitolo.
     * Gli importi sono quelli dell'esercizio del piano o del consuntivo (`esercizioDegliImporti`, Coda 1001): dopo l'apertura del 2027 con «Parti
     * vuoto» le sottovoci valgono € 0,00 nel 2027, e il piano del 2026 divide ancora con quelli del 2026.
     *
     * @return array{0: Collection, 1: array<int,int>} le sottovoci e la quota di ognuna
     */
    private function ripartoFraIFigli(Conto $conto, int $importoOverride): array
    {
        $sottocontiFiltrati = $this->pianoRateCreatedAt
            ? $conto->sottoconti->filter(
                fn($s) => $s->created_at->lte($this->pianoRateCreatedAt)
            )
            : $conto->sottoconti;

        if ($sottocontiFiltrati->isEmpty() && $importoOverride > 0) {
            Log::warning("processaConti: snapshot vuoto per conto ID={$conto->id} ('{$conto->nome}'), fallback su tutti i sottoconti correnti.", [
                'importo_override' => $importoOverride,
            ]);
            $sottocontiFiltrati = $conto->sottoconti;
        }

        $quote = [];
        if ($sottocontiFiltrati->isEmpty()) {
            return [$sottocontiFiltrati, $quote];
        }

        $importiDeiFigli = \App\Services\Gestionale\ImportoDellaVoce::delleVoci($sottocontiFiltrati, $this->esercizioDegliImporti);
        $totaleOriginaleFigli = (int) array_sum($importiDeiFigli);
        $totaleFigli  = $sottocontiFiltrati->count();
        $sommaAssegnata = 0;
        $counter = 0;

        foreach ($sottocontiFiltrati as $figlio) {
            $counter++;
            if ($counter === $totaleFigli) {
                $quotaFiglio = $importoOverride - $sommaAssegnata;
            } elseif ($totaleOriginaleFigli > 0) {
                $quotaFiglio = (int) round($importoOverride * ($importiDeiFigli[(int) $figlio->id] / $totaleOriginaleFigli));
            } else {
                $quotaFiglio = (int) round($importoOverride / $totaleFigli);
            }
            $sommaAssegnata += $quotaFiglio;
            $quote[$figlio->id] = $quotaFiglio;
        }

        return [$sottocontiFiltrati, $quote];
    }

    /**
     * Algoritmo core: Ripartisce l'importo di un conto sugli immobili collegati alle tabelle,
     * risolvendo la cascata del ruolo e mantenendo traccia degli scoperti.
     *
     * @param Conto $conto Conto di spesa da ripartire
     * @param int $importoConto Importo in centesimi
     * @param array &$totali Array in cui accumulare i risultati
     */
    private function distribuisciSuTabelle(Conto $conto, int $importoConto, array &$totali): void
    {
        // B2: la competenza del capitolo (tratti dichiarati → gestione → esercizio), o niente se atemporale.
        $this->impostaCompetenzaPerConto($conto);

        // Nessuna tabella millesimale collegata al conto.
        //
        // Fino alla beta.32 qui c'era un `return` con un Log::warning: l'importo
        // spariva dal piano rate in silenzio — nessun errore, nessuno scoperto,
        // solo una riga nel file di log. I condòmini venivano addebitati di meno
        // e nessuno se ne accorgeva.
        //
        // Quell'importo è per definizione SCOPERTO: non è assegnabile a nessuno.
        // Va quindi nello stesso bucket delle quote senza destinatario, che già
        // blocca la generazione e chiede all'amministratore una motivazione
        // scritta per procedere. Nessun meccanismo nuovo: quello giusto esisteva
        // già venti righe più in basso.
        if ($conto->tabelleMillesimali->isEmpty()) {
            Log::warning("distribuisciSuTabelle: conto ID={$conto->id} ('{$conto->nome}') non ha tabelle millesimali collegate. Importo {$importoConto} registrato come scoperto.");

            if ($importoConto != 0) {
                $this->scopertiAccumulati[] = [
                    'immobile_id'     => null,   // l'intero capitolo, non una singola unità
                    'conto_id'        => $conto->id,
                    'tabella_id'      => null,
                    'ruolo_richiesto' => null,
                    'importo'         => abs($importoConto),
                    'motivo'          => 'conto_senza_tabella',
                ];
            }

            return;
        }

        [$weights, $pesiScoperti, $componenti] = $this->consuntivo ? $this->pesiDellaVoceRiusati($conto) : $this->pesiDellaVoce($conto);

        // Pesi finali vuoti: nessuna quota sarà generata per questo conto (se neanche pesiScoperti è popolato)
        if (empty($weights) && empty($pesiScoperti)) {
            Log::warning("distribuisciSuTabelle: nessun peso calcolato per conto ID={$conto->id} ('{$conto->nome}'). Importo {$importoConto} centesimi NON distribuito. Causa probabile: tabelle millesimali vuote o anagrafiche mancanti.", [
                'conto_id'    => $conto->id,
                'conto_nome'  => $conto->nome,
                'importo'     => $importoConto,
            ]);
            return;
        }

        $pesoSoggetti = array_sum($weights);
        $pesoScopertoTotale = array_sum(array_column($pesiScoperti, 'peso'));
        
        $pesoTotaleInclScoperto = $pesoSoggetti + $pesoScopertoTotale;
        
        if ($pesoTotaleInclScoperto <= 0.0) return;

        // Tracciatura degli importi scoperti
        if (!empty($pesiScoperti)) {
            foreach ($pesiScoperti as $ps) {
                $importoScoperto = (int) round(abs($importoConto) * ($ps['peso'] / $pesoTotaleInclScoperto));
                if ($importoScoperto > 0) {
                    $this->scopertiAccumulati[] = [
                        'immobile_id'     => $ps['immobile_id'],
                        'conto_id'        => $conto->id,
                        'tabella_id'      => $ps['tabella_id'],
                        'ruolo_richiesto' => $ps['ruolo_richiesto'],
                        'importo'         => $importoScoperto,
                        // La quota orfana storica non ha motivo e continua a non averlo:
                        // è il caso originale della v1.9.1, e cambiarlo qui cambierebbe
                        // il significato delle righe già in archivio.
                        'motivo'          => $ps['motivo'] ?? null,
                        // Decisione 22: i giorni senza nessun titolare, quando è quello il motivo.
                        'giorni'          => $ps['giorni'] ?? null,
                    ];
                }
            }
        }

        if (empty($weights)) return; // Se tutto è scoperto, non procediamo con la distribuzione penny-perfect

        // Peso normalizzato solo sui soggetti reali; l'importo da distribuire è già al netto dello scoperto,
        // garantendo che la somma dei pesi dia un risultato congruo con l'importo decurtato.
        
        $importoDaDistribuirePennyPerfect = abs($importoConto);
        if ($pesoScopertoTotale > 0.0) {
            $totaleScopertoInt = (int) round(abs($importoConto) * ($pesoScopertoTotale / $pesoTotaleInclScoperto));
            $importoDaDistribuirePennyPerfect = abs($importoConto) - $totaleScopertoInt;
        }

        $importoContoSegno = $importoConto < 0 ? -$importoDaDistribuirePennyPerfect : $importoDaDistribuirePennyPerfect;

        // ─── Il punto in cui «quanto va su questo conto» è deciso (beta.49, coda ⑩) ────────
        //
        // Fino alla 1.11.0-beta.28 `RipartoTabelleService` leggeva questo registro invece di
        // ricostruirselo da sé da `righe_fattura` — venti righe che erano un rimpiazzo ingenuo di
        // `calcolaDaFattureStraordinarie()` e sbagliavano quattro cose: prendevano anche le righe
        // ordinarie, ignoravano `importo_collegato`, non conoscevano le coperture delle pregresse
        // (documento bianco) e spalmavano su tutti gli addebiti ad personam. Dalla .29 le stampe
        // leggono le righe del dettaglio, e il registro resta la loro somma di controllo.
        //
        // ⚠️ **Il punto è qui e non prima della decurtazione**, ed è la correzione che la
        // revisione avversariale ha imposto al primo progetto: registrando `$importoConto` grezzo
        // la stampa avrebbe dovuto rifare per conto suo il calcolo degli scoperti — cioè
        // mantenere allineata una seconda copia, che è esattamente il difetto da cui nasce questa
        // voce. `$importoContoSegno` è già al netto: la stampa può cancellare la sua.
        if ($importoContoSegno !== 0) {
            $this->importiRipartiti[$conto->id] =
                ($this->importiRipartiti[$conto->id] ?? 0) + $importoContoSegno;
        }

        foreach ($weights as $key => $w) {
            $weights[$key] = $w / $pesoSoggetti; // Qui normalizziamo a 1 per il penny-perfect sull'importo decurtato
        }

        $importiDistributi = MoneyHelper::distribuisciPesiNormalizzati($weights, $importoContoSegno);

        // ─── Il dettaglio (beta.29): l'intero di ogni chiave, spaccato sui suoi componenti ─────
        //
        // Qui l'intero del Hare per (anagrafica, immobile) è deciso ed è quello che finirà nei
        // totali, al lordo del netting. Con un componente solo la riga vale l'intero; con più
        // componenti (conto su due tabelle, ripartizione per ruolo, cascata sulla stessa persona)
        // un secondo Hare sui pesi dei componenti spacca l'intero senza crearne né perderne un
        // centesimo: Σ righe = intero. La stampa per tabella fino alla 1.11.0-beta.28 lo faceva
        // dal vivo sui pesi **aggregati per tabella**: qui è per componente, quindi quando una
        // tabella porta più componenti sulla stessa chiave (una ripartizione per ruolo risolta a
        // cascata sulla stessa persona) e il conto ha più tabelle, la spaccatura fra le colonne
        // può differire di un centesimo dalla .28 — a totali per soggetto e per conto invariati,
        // anche nella ristampa «ricostruita» di un piano vecchio.
        $radice = $this->radiceDi($conto);
        foreach ($importiDistributi as $key => $importoChiave) {
            [$aid, $iid] = array_map('intval', explode('|', $key));
            $comp = $componenti[$key] ?? [];
            if ($comp === []) continue;

            if (count($comp) === 1) {
                $importiComponenti = [0 => $importoChiave];
            } else {
                $pesi = array_column($comp, 'peso');
                $sommaPesi = array_sum($pesi);
                $pesiNormalizzati = [];
                foreach ($pesi as $i => $peso) {
                    $pesiNormalizzati[$i] = $sommaPesi > 0 ? $peso / $sommaPesi : 1 / count($pesi);
                }
                $importiComponenti = MoneyHelper::distribuisciPesiNormalizzati($pesiNormalizzati, $importoChiave);
            }

            foreach ($comp as $i => $c) {
                unset($c['peso']);
                if ($this->perTabella !== null) {
                    $this->sommaPerTabella($aid, $iid, $c, (int) ($importiComponenti[$i] ?? 0));
                    if (! isset($this->righeSoloPer[$aid])) {
                        continue;
                    }
                }
                $this->righeDettaglio[] = $this->rigaDettaglio('riparto', $c + [
                    'anagrafica_id'     => $aid,
                    'immobile_id'       => $iid,
                    'conto_id'          => $conto->id,
                    'conto_nome'        => $conto->nome,
                    'conto_radice_id'   => $radice->id,
                    'conto_radice_nome' => $radice->nome,
                    'importo'           => (int) ($importiComponenti[$i] ?? 0),
                ]);
            }
        }

        // Sottrae quanto ciascuna unità ha GIÀ versato per questa voce: senza questo
        // passaggio una spesa già coperta in tutto o in parte verrebbe richiesta una
        // seconda volta (vedi docs/fondo_accantonato_e_quadratura_sp.md §4).
        /*
         * ⚠️ **Il fattore di copertura, e perché il netting non può ignorarlo.**
         *
         * `nettingGiaVersato()` applica la copertura storica in proporzione a quanto questa
         * chiamata rappresenta del budget del capitolo — serve per l'acconto e il saldo, che sono
         * due chiamate indipendenti sullo stesso conto. Ma il confronto lo faceva contro
         * `$conto->importo` **nominale**, mentre l'importo distribuito è già decurtato dagli
         * scoperti: la copertura veniva quindi scomputata solo per la frazione ripartita, e la
         * differenza **richiesta di nuovo a chi l'aveva già versata**.
         *
         * Uno scoperto non è una tranche che arriverà dopo: è una parte che non verrà chiesta a
         * nessuno, mai. Il denominatore giusto è quindi il budget *coperibile*, non quello
         * nominale. Senza scoperti il fattore vale 1 e non cambia niente.
         */
        $fattoreCopertura = abs($importoConto) > 0
            ? $importoDaDistribuirePennyPerfect / abs($importoConto)
            : 1.0;

        // Il consuntivo divide la spesa lorda: il già versato non si toglie qui, nel modo del preventivo (lo legge chi usa il consuntivo).
        if ($this->consuntivo) {
            $this->ultimoNettingPerChiave = [];
            $this->ultimoNettingPersonaPerChiave = [];
        } else {
            $importiDistributi = $this->nettingGiaVersato($conto, $importiDistributi, $fattoreCopertura);
        }

        // La riga del già versato: negativa, per conto e soggetto — la terza chiave che
        // `getNettingApplicato()` (per immobile) non ha: il già versato è una riga negativa per
        // (conto, soggetto), non una colonna sulla riga di riparto (1.11.0-beta.29).
        // Due righe quando il versato ha due nature (decisione 17): quella **della persona** (la riga di
        // `contributi_versati` con la sua anagrafica: è un suo pagamento, in un conguaglio resta suo) e quella
        // **dell'unità** (senza persona: abbassa la spesa dell'unità, D8). Si distinguono dalla descrizione,
        // che è ciò che `ConguaglioPassaggio::scomponiPerConto` rilegge; i lettori che sommano le righe
        // `netting` (stampe, invarianti) non cambiano.
        foreach ($this->ultimoNettingPerChiave as $key => $assorbitoChiave) {
            if ($assorbitoChiave <= 0) continue;
            [$aid, $iid] = array_map('intval', explode('|', $key));
            $persona = min($assorbitoChiave, (int) ($this->ultimoNettingPersonaPerChiave[$key] ?? 0));
            foreach ([[$persona, self::NETTING_DELLA_PERSONA], [$assorbitoChiave - $persona, self::NETTING_DELL_UNITA]] as [$importo, $descrizione]) {
                if ($importo <= 0) continue;
                $this->righeDettaglio[] = $this->rigaDettaglio('netting', [
                    'anagrafica_id'     => $aid,
                    'immobile_id'       => $iid,
                    'conto_id'          => $conto->id,
                    'conto_nome'        => $conto->nome,
                    'conto_radice_id'   => $radice->id,
                    'conto_radice_nome' => $radice->nome,
                    'importo'           => -$importo,
                    'riga_descrizione'  => $descrizione,
                ]);
            }
        }

        foreach ($importiDistributi as $key => $importoCentesimi) {
            [$aid, $iid] = array_map('intval', explode('|', $key));

            if (!isset($totali[$aid])) $totali[$aid] = [];
            if (!isset($totali[$aid][$iid])) $totali[$aid][$iid] = 0;

            $totali[$aid][$iid] += $importoCentesimi;
        }
    }

    /**
     * Netting del già-versato: da ogni quota lorda sottrae la copertura già versata verso questa voce
     * di spesa.
     *
     * **Per persona dove si sa chi ha versato, per unità altrove** (decisione 17 del progetto sul
     * subentro, 1.11.0-beta.31). Fino alla beta.30 la copertura era sempre dell'unità: dopo una vendita
     * lo sconto passava all'acquirente e il venditore che aveva anticipato i lavori restava a mani
     * vuote. Ora una riga con `anagrafica_id` sconta **la quota di quella persona**, con il tetto del suo
     * lordo; quel che avanza — o l'intero versato, se quella persona non è più fra i destinatari — è
     * un'eccedenza a suo nome (`getEccedenzeCopertura()`), da restituire o conguagliare, non uno sconto
     * a chi le è subentrato. Le righe senza `anagrafica_id` (quelle storiche, scritte per unità) si
     * comportano come prima: ripartite fra i comproprietari in proporzione alle quote lorde,
     * penny-perfect. L'ordine è quello del conguaglio del passaggio: prima la parte dell'unità sui
     * lordi, poi quella di ciascuna persona sulla sua riga già ridotta.
     *
     * La quota netta non scende mai sotto zero: l'eventuale eccedenza — l'unità ha
     * versato più di quanto le spetta — non viene inghiottita in silenzio ma
     * accumulata e resa leggibile da `getEccedenzeCopertura()`, perché è denaro dei
     * condòmini che va restituito o conguagliato.
     *
     * @param  array<string,int>  $importiDistributi  mappa "anagraficaId|immobileId" => centesimi lordi
     * @return array<string,int>  la stessa mappa, al netto delle coperture
     */
    private function nettingGiaVersato(Conto $conto, array $importiDistributi, float $fattoreCopertura = 1.0): array
    {
        $this->ultimoNettingPerChiave = [];
        $this->ultimoNettingPersonaPerChiave = [];
        // Coda 438: il già versato che vale nell'esercizio di questo piano (decisione 183.1).
        $copertureDettagliate = ContributoVersato::perImmobileESoggetto(Conto::class, $conto->id, $this->esercizioDelGiaVersato);
        // Il già versato si toglie una volta sola fra i piani della voce: quello che gli altri piani attivi hanno già tolto non si toglie di nuovo, e
        // la quota di questo piano si misura sulla parte della voce che gli altri non chiedono già (`QuotaDellaChiamata::dagliAltriPiani`).
        $dagliAltri = ['tolto' => [], 'lordo' => 0];
        if ($copertureDettagliate !== [] && $this->pianoDelGiaVersato !== null) {
            $dagliAltri = \App\Services\Riparto\QuotaDellaChiamata::dagliAltriPiani($this->pianoDelGiaVersato, (int) $conto->id, $this->esercizioDelGiaVersato);
            foreach ($copertureDettagliate as $immobileId => $parti) {
                $copertureDettagliate[$immobileId] = \App\Services\Riparto\QuotaDellaChiamata::cheResta($parti, $dagliAltri['tolto'][$immobileId] ?? []);
            }
        }
        // La lettura per unità (somma di tutte le righe, con e senza persona) resta la base dei log e
        // del caso storico; la parte per persona si applica dopo quella dell'unità, qui sotto.
        $coperture = collect($copertureDettagliate)->map(fn (array $parti) => array_sum($parti));

        if ($coperture->isEmpty()) {
            return $importiDistributi;
        }

        // D8 (docs/fondo_accantonato_e_quadratura_sp.md): la copertura SENZA persona è
        // dell'IMMOBILE. Su un conto con ripartizione mista (proprietario/inquilino)
        // viene sottratta dal lordo aggregato dell'unità PRIMA che questo venga spaccato
        // fra i soggetti — un versamento «dell'unità» sconta anche l'inquilino. Dalla
        // beta.31 (decisione 17) la riga con `anagrafica_id` sconta solo il lordo di quella
        // persona: l'avviso qui sotto riguarda le sole righe senza persona. Non bloccante:
        // la UI (ContributiEdit.vue, «Versato da») lo dice in fase di inserimento.
        $haRipartizioneMista = $conto->tabelleMillesimali->contains(function ($ctm) {
            $rip = $ctm->ripartizioni;
            return $rip->isNotEmpty() && !($rip->count() === 1
                && $rip->first()->soggetto === 'proprietario'
                && (float) $rip->first()->percentuale === 100.0);
        });
        if ($haRipartizioneMista) {
            Log::warning("nettingGiaVersato: conto con ripartizione per soggetto (proprietario/inquilino) e copertura già-versato registrata — la copertura è per immobile e viene sottratta dal lordo aggregato prima della spaccatura per soggetto (D8).", [
                'conto_id' => $conto->id,
            ]);
        }

        // QUOTA di questa chiamata sul budget nominale del conto.
        //
        // Un capitolo può essere finanziato da PIÙ chiamate indipendenti: due
        // piani rate sullo stesso conto (acconto + saldo), o più fatture
        // straordinarie collegate allo stesso conto imprevisto. La copertura
        // storica in `contributi_versati` è il totale versato per l'INTERA voce,
        // non per questa singola chiamata: applicarla per intero ad ogni chiamata
        // la sottrarrebbe più volte, lasciando un residuo mai richiesto a
        // nessuno — vedi BucoBGiaVersatoDoppioPianoRateTest. Qui se ne applica
        // solo la quota proporzionale a quanto QUESTA chiamata rappresenta del
        // budget totale (conto->importo). Con una sola chiamata (il caso comune,
        // nessuna rateizzazione in più tranche) la quota è 1 e il comportamento
        // resta identico a prima di questa correzione.
        //
        // floor(), mai round(): un pareggio fra chiamate indipendenti nel tempo
        // (l'acconto oggi, il saldo fra un mese) non può ridistribuire un resto
        // come fa distribuisciImporto() dentro la STESSA chiamata. floor() sbaglia
        // sempre per difetto sulla copertura applicata: nel peggiore dei casi si
        // richiede qualche centesimo IN PIÙ del dovuto, mai in meno.
        //
        // ⚠️ **Il nominale è scalato dal fattore di copertura (beta.63).** Quando una parte del
        // capitolo resta scoperta, l'importo distribuito è decurtato ma il budget del conto no:
        // il rapporto scendeva sotto 1 anche in assenza di altre tranche, e la copertura storica
        // veniva scomputata solo in parte. Vedi `GiaVersatoSottoDecurtazioneTest`.
        // B2: mai sotto il totale che il piano straordinario distribuisce su questo conto (più chiamate,
        // una per competenza): con `conti.importo` a zero la quota resta 1 solo se la chiamata è una.
        //
        // **Il già versato che resta, sulla parte della voce che resta da chiedere.** La proporzione su tutta la voce regge solo se tutti i piani
        // della voce sono calcolati sulla stessa voce: alzata da uno sforo fra il preventivo e l'integrativo, l'integrativo toglieva di nuovo una parte
        // del già versato che il preventivo aveva già tolto tutto (€ 240,98 che nessun piano chiedeva); abbassata fra l'acconto e il saldo, il saldo
        // ne toglieva meno del resto. Il nominale si riduce di quello che gli altri piani chiedono, e il già versato (qui sopra) di quello che hanno
        // tolto: il piano che chiede tutto quello che resta della voce toglie tutto quello che resta del già versato.
        $totaleNominale = max((int) round(abs((int) $conto->importo) * $fattoreCopertura), $this->nominaleMinimoPerConto[$conto->id] ?? 0);
        if ($dagliAltri['lordo'] > 0) {
            $totaleNominale = max(0, $totaleNominale - $dagliAltri['lordo']);
        }
        $totaleQuestaChiamata = abs(array_sum($importiDistributi));
        $quota = ($totaleNominale > 0 && $totaleQuestaChiamata < $totaleNominale)
            ? $totaleQuestaChiamata / $totaleNominale
            : 1.0;

        // Raggruppa le righe per immobile: la copertura è dell'unità, non del soggetto.
        $righePerImmobile = [];
        foreach ($importiDistributi as $key => $importo) {
            [, $iid] = array_map('intval', explode('|', $key));
            $righePerImmobile[$iid][$key] = $importo;
        }

        // Copertura orfana: un'unità con un già-versato registrato ma che non
        // compare fra le righe distribuite (tipicamente perché la cascata di
        // risoluzione soggetto/ruolo non trova nessuna anagrafica attiva e
        // l'unità finisce nel bucket "scoperto"). La copertura non viene persa —
        // resta nel ledger per la prossima volta — ma qui non ha nulla da
        // scontare: se ne resta traccia solo nei log, senza bloccare nulla.
        foreach ($coperture as $immobileId => $importo) {
            if ($importo > 0 && !isset($righePerImmobile[$immobileId])) {
                Log::warning("nettingGiaVersato: copertura registrata su un'unità che non compare fra le righe distribuite (probabile unità scoperta, senza anagrafiche attive).", [
                    'conto_id'      => $conto->id,
                    'immobile_id'   => $immobileId,
                    'importo_cents' => $importo,
                ]);
            }
        }

        foreach ($righePerImmobile as $immobileId => $righe) {
            $parti = $copertureDettagliate[$immobileId] ?? [];
            if (array_sum($parti) <= 0) {
                continue;
            }

            // Su una quota negativa (nota di credito) il netting non si applica.
            if (array_sum($righe) <= 0) {
                continue;
            }

            // ── Prima la parte **dell'unità** (righe senza persona): pro-lordo fra i comproprietari, sui lordi (D8: sottratta dal lordo
            // aggregato prima della divisione). Poi quella di ciascuna persona, sulla sua riga già ridotta: è la regola del conguaglio
            // del passaggio (`ConguaglioPassaggio`, «lordo − parte dell'unità», poi la parte della persona), così piano e conguaglio
            // danno la stessa cifra. Nel caso di Ugo ed Elsa (€ 350,00 a testa, € 200,00 dell'unità, € 300,00 di Ugo): € 250,00 a testa,
            // poi Ugo € 0,00 con € 50,00 di eccedenza a suo nome.
            $coperturaStorica = (int) ($parti[''] ?? 0);
            $lordoImmobile = array_sum($righe);
            if ($coperturaStorica <= 0) {
                // Nessuna parte dell'unità: si passa a quella delle persone.
            } elseif ($lordoImmobile <= 0) {
                if ($quota >= 1.0 ? $coperturaStorica : (int) floor($coperturaStorica * $quota)) {
                    $this->eccedenzeCopertura[] = [
                        'immobile_id' => $immobileId,
                        'conto_id'    => $conto->id,
                        'versato'     => $quota >= 1.0 ? $coperturaStorica : (int) floor($coperturaStorica * $quota),
                        'dovuto'      => 0,
                        'eccedenza'   => $quota >= 1.0 ? $coperturaStorica : (int) floor($coperturaStorica * $quota),
                    ];
                }
            } else {
                $copertura = $quota >= 1.0 ? $coperturaStorica : (int) floor($coperturaStorica * $quota);
                $applicata = min($copertura, $lordoImmobile);

                if ($copertura > $lordoImmobile) {
                    $this->eccedenzeCopertura[] = [
                        'immobile_id' => $immobileId,
                        'conto_id'    => $conto->id,
                        'versato'     => $copertura,
                        'dovuto'      => $lordoImmobile,
                        'eccedenza'   => $copertura - $lordoImmobile,
                    ];
                }

                // Ripartisce la copertura tra i comproprietari in proporzione al lordo.
                //
                // Scaricare il resto per intero sull'ULTIMA riga (come prima di questa
                // correzione) può assegnarle più copertura di quanta ne possa assorbire
                // il suo stesso lordo, se le quote sono molto sbilanciate: es. lordo
                // immobile 10.000, comproprietari 1%/1%/98% (100/100/9.800), copertura
                // applicata 9.999 — al comproprietario che finisce per ultimo in
                // iterazione, col vecchio schema, tocca 9.999 − 9.898 = 101, contro un
                // suo lordo di soli 100: 1 centesimo di copertura "evapora" nel clamp
                // max(0, ...) invece di finire su un altro comproprietario che ha
                // ancora capienza. Qui ogni riga riceve al più il proprio lordo, e il
                // resto (mai negativo: $applicata ≤ $lordoImmobile per costruzione) va
                // — un centesimo alla volta — a chi ha ancora capienza, iniziando da
                // chi ha il resto frazionario più alto (stesso principio di
                // distribuisciImporto(), qui vincolato dalla capienza di ogni riga).
                $quote = [];
                $assegnato = 0;
                foreach ($righe as $key => $lordoRiga) {
                    $base = (int) floor($applicata * $lordoRiga / $lordoImmobile);
                    $quote[$key] = min($base, $lordoRiga);
                    $assegnato += $quote[$key];
                }

                $resto = $applicata - $assegnato;
                if ($resto > 0) {
                    $chiaviOrdinate = array_keys($righe);
                    usort($chiaviOrdinate, function ($a, $b) use ($righe, $applicata, $lordoImmobile) {
                        $fracA = fmod($applicata * $righe[$a] / $lordoImmobile, 1);
                        $fracB = fmod($applicata * $righe[$b] / $lordoImmobile, 1);
                        return $fracB <=> $fracA;
                    });

                    foreach ($chiaviOrdinate as $key) {
                        if ($resto <= 0) break;
                        $capienza = $righe[$key] - $quote[$key];
                        if ($capienza <= 0) continue;
                        $incremento = min($capienza, $resto);
                        $quote[$key] += $incremento;
                        $resto -= $incremento;
                    }
                }

                // Il registro per immobile: quanto è stato assorbito da questa unità su questo
                // capitolo. Si somma invece di assegnare, perché un capitolo può essere finanziato
                // da più chiamate indipendenti (acconto e saldo) e ciascuna applica la sua quota.
                $assorbito = 0;
                foreach ($righe as $key => $lordoRiga) {
                    $importiDistributi[$key] = max(0, $lordoRiga - $quote[$key]);
                    // La riga ridotta è il lordo da cui poi si toglie la parte della persona.
                    $righe[$key] = $importiDistributi[$key];
                    $assorbito += min($quote[$key], $lordoRiga);
                    // Per chiave, non solo per immobile: è ciò che il dettaglio del riparto registra.
                    $this->ultimoNettingPerChiave[$key] = ($this->ultimoNettingPerChiave[$key] ?? 0) + min($quote[$key], $lordoRiga);
                }
                if ($assorbito > 0) {
                    $this->nettingApplicato[$conto->id][$immobileId] =
                        ($this->nettingApplicato[$conto->id][$immobileId] ?? 0) + $assorbito;
                }
            }

            // ── Decisione 17: poi la parte **di ciascuna persona**, sulla sua sola riga ──────────────
            foreach ($parti as $chiavePersona => $versatoPersona) {
                if ($chiavePersona === '' || $versatoPersona <= 0) {
                    continue;
                }
                $aid = (int) $chiavePersona;
                $key = "{$aid}|{$immobileId}";
                $coperturaPersona = $quota >= 1.0 ? (int) $versatoPersona : (int) floor($versatoPersona * $quota);
                $lordoPersona = (int) ($righe[$key] ?? 0);
                $applicataPersona = min($coperturaPersona, max(0, $lordoPersona));

                if ($applicataPersona > 0) {
                    $righe[$key] = $lordoPersona - $applicataPersona;
                    $importiDistributi[$key] = $righe[$key];
                    $this->ultimoNettingPerChiave[$key] = ($this->ultimoNettingPerChiave[$key] ?? 0) + $applicataPersona;
                    $this->ultimoNettingPersonaPerChiave[$key] = ($this->ultimoNettingPersonaPerChiave[$key] ?? 0) + $applicataPersona;
                    $this->nettingApplicato[$conto->id][$immobileId] = ($this->nettingApplicato[$conto->id][$immobileId] ?? 0) + $applicataPersona;
                }
                if ($coperturaPersona > $applicataPersona) {
                    // Ha versato più della sua quota, o non è più fra i destinatari (ha venduto prima
                    // della delibera): il resto è suo, non di chi gli è subentrato.
                    $this->eccedenzeCopertura[] = [
                        'immobile_id'   => $immobileId,
                        'anagrafica_id' => $aid,
                        'conto_id'      => $conto->id,
                        'versato'       => $coperturaPersona,
                        'dovuto'        => max(0, $lordoPersona),
                        'eccedenza'     => $coperturaPersona - $applicataPersona,
                    ];
                }
            }
        }

        return $importiDistributi;
    }

    /**
     * Unità che hanno versato PIÙ di quanto la spesa richiedeva loro.
     *
     * @return array<int,array{immobile_id:int,conto_id:int,versato:int,dovuto:int,eccedenza:int}>
     */
    public function getEccedenzeCopertura(): array
    {
        return $this->eccedenzeCopertura;
    }

    /**
     * Il netting del già-versato davvero applicato: `conto_id => [immobile_id => centesimi]`.
     *
     * Serve a chi stampa. La regola che questo motore si è dato — scritta nel docblock di
     * `getImportiPerConto()` e rimasta senza codice per ventisette beta — è che **la colonna di un
     * capitolo continua a valere il budget deliberato**, mentre lo sconto a un'unità che aveva già
     * versato è una grandezza per immobile e vive in una colonna sua. Questo accessore è quella
     * colonna.
     *
     * Vuoto finché non si è chiamato `calcolaPerGestione()` o `calcolaDaFattureStraordinarie()`,
     * e vuoto anche dopo se nessuna unità aveva coperture registrate.
     *
     * @return array<int,array<int,int>>
     */
    public function getNettingApplicato(): array
    {
        return $this->nettingApplicato;
    }

    /**
     * Coda 483: il messaggio con cui la guardia del già versato fermerebbe la generazione, letto dall'ultima `calcolaPerGestione()` chiamata con
     * `guardiaSenzaFermarsi`; null se la generazione non si fermerebbe per il già versato, o se non lo si è chiesto.
     */
    public function getNonSiGenera(): ?string
    {
        return $this->nonSiGenera;
    }

}
