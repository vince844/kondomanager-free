<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\TipoMovimentoContabile;
use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Services\Gestionale\Debiti\LetturaDebiti;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * La pagina Stato patrimoniale — punto 3 della sequenza di docs/registri_contabili.md — assemblata
 * in un posto solo, così schermo e stampa leggono la stessa struttura e non possono divergere.
 *
 * Tre sezioni, come il fac-simile e come D16–D20:
 *   3a  la SITUAZIONE PATRIMONIALE alla data — lo stock, voce per voce (StatoPatrimonialeService)
 *   3b  il RIEPILOGO FINANZIARIO dell'esercizio — i flussi per cassa (RiepilogoFinanziarioService)
 *   3c  i CONTROLLI, come equazioni con i numeri veri (D14, D20), ciascuno con un nome, un esito,
 *       e — quando è rosso — un rimedio e il posto dove si fa
 * più la vista «di cui» sulla liquidità (D11) e il risultato di gestione (D18).
 *
 * DUE PERIMETRI, UNO PER LO STOCK E UNO PER I FLUSSI. La fotografia taglia per data (D16); tutto
 * ciò che è «dell'esercizio» — risultato di gestione, raccordo, entrate e uscite per cassa —
 * taglia per `esercizio_id` senza le scritture di apertura, che è il perimetro del Libro Giornale e
 * del consuntivo. La revisione della beta.25 ha trovato che tagliare anche i flussi per data faceva
 * dire alla stessa fattura «costo 2025» qui e «costo 2026» nel giornale, e che l'apertura era
 * «iniziale» nel riepilogo ma «flusso» nel raccordo. Dove i due perimetri divergono — movimenti
 * datati fuori dal periodo del loro esercizio — lo dice il controllo delle registrazioni oltre il
 * confine ({@see AnnoACavallo}); R2 toglie dal suo confronto il denaro che attraversa la data di fine
 * e lo nomina, e resta rosso per tutto il resto (anche per le registrazioni fuori da ogni esercizio,
 * quando prevalgono su quelle nel periodo: lì il programma non sa quale confine sia quello giusto).
 *
 * ⚠️ **Questo servizio non fa somme proprie.** Ogni numero viene da uno dei tre servizi sotto; qui
 * si classifica, si etichetta e si confronta. Un'identità che non torna si espone come controllo
 * rosso, non si lancia: una pagina bianca in produzione è peggio di un numero segnalato.
 */
class StatoPatrimonialePaginaService
{
    /** Quando la liquidità torna con la cassa: il confronto con la banca resta da fare, e il programma non lo fa. */
    public const FRASE_BANCA = 'Il confronto con il saldo che dice la banca si fa nella nota sintetica, se lo scrivi come lo leggi sull\'estratto conto della banca: il programma dice la differenza.';

    /**
     * La parte libera di un conto sotto zero, con il conto (i fondi dentro) sopra zero: il conto è sempre stato coperto, ma un pagamento ha usato il denaro
     * di un fondo. Un avviso, non un errore.
     */
    public static function fraseLiberoSottoZero(string $cassa, string $minimo, string $giorno): string
    {
        return 'Il conto «'.$cassa.'» con i suoi fondi non è mai sceso sotto zero, ma la sua parte libera sì: '.$minimo.($giorno !== '' ? ' il '.$giorno : '')
            .'. Vuol dire che un pagamento ha usato il denaro di un fondo, che sta sullo stesso conto.';
    }

    /** Che cosa fare con una riga di cassa senza la sua cassa (o con la cassa di un altro conto). */
    public const RIMEDIO_RIGHE_SENZA_CASSA = 'Storna la registrazione e rifalla dalla sua pagina: la cassa la prende dal conto. Un versamento F24 si storna dalla scheda della delega e si versa di nuovo.';

    /** Che cosa fare quando la parte libera di un conto va sotto zero. */
    public const RIMEDIO_LIBERO_SOTTO_ZERO = 'Di solito è un pagamento fatto con il denaro di un fondo senza il giroconto prima. Se la spesa era del fondo, registra il '
        .'giroconto dal fondo al conto con la data del pagamento; se non lo era, il fondo va ricostituito con un giroconto dal conto, quando il conto lo permette.';

    /** Vincoli e casse fondo, per un esercizio finito: i vincoli dichiarati si leggono a oggi, e il confronto alla data di fine non si fa. */
    public const NOTA_VINCOLI_A_OGGI = 'I vincoli dichiarati si leggono a oggi: questo confronto vale per l\'esercizio aperto, non alla data di un esercizio finito. Il programma non dà il residuo vincolato di un fondo alla data di fine, perché i vincoli dichiarati non hanno una data: il saldo di ogni cassa fondo a quella data è nella situazione patrimoniale, e i suoi movimenti nel mastrino del suo conto. Il movimento dei fondi dice per ogni fondo l\'iniziale, l\'accantonato e l\'utilizzato dell\'esercizio; il residuo vincolato di un\'opera si legge anche con l\'importo votato dall\'assemblea, che questo prospetto non riporta.';

    /** Vincoli e casse fondo di un esercizio finito senza casse fondo e senza vincoli dichiarati (Coda 556): il controllo torna. */
    public const FRASE_NIENTE_VINCOLI = 'Nessuna cassa fondo e nessun vincolo dichiarato: non c\'è niente da confrontare.';

    /** Il movimento dei fondi: che cosa dice ogni colonna, e che cosa la tabella non dice. */
    public const FRASE_MOVIMENTO_FONDI = 'Per ogni fondo, le sue entrate e uscite per cassa dell\'esercizio: accantonato è quanto è entrato nel fondo, utilizzato quanto ne è uscito, '
        .'senza dire per quale opera (il denaro passato da un fondo a un altro, se c\'è, sta nelle colonne dei giroconti). Il vincolo è quello dichiarato nei contributi versati su quel fondo; lo scoperto è quanto manca al saldo del fondo alla data '
        .'per arrivare al vincolo, come nel controllo dei vincoli. Il residuo vincolato di un\'opera si legge con l\'importo votato dall\'assemblea, che questo prospetto non riporta.';

    /**
     * Le date delle cifre, per esteso: che cosa è alla data di fine e che cosa conta le registrazioni dell'esercizio. La stessa frase della Sintesi; nella
     * stampa sta in fondo alla pagina dei controlli (la prima pagina del fascicolo ne dice una più corta).
     */
    public static function fraseDelleDate(bool $finito, string $alla): string
    {
        return $finito
            ? 'Esercizio finito al '.Carbon::parse($alla)->format('d/m/Y').': sono alla data di fine la situazione patrimoniale, le fatture aperte, il pagato '
                .'e le quote dei piani; costi, quote registrate, risultato ed entrate e uscite per cassa contano le registrazioni dell\'esercizio, anche con la data dopo la fine; '
                .'i vincoli dei fondi sono a oggi.'
            : 'Esercizio aperto: i numeri sono a oggi e cambiano a ogni registrazione.';
    }

    /** Il movimento dei fondi di un esercizio finito: il vincolo è quello di oggi, e lo scoperto non si misura. */
    public const FRASE_FONDI_VINCOLI_A_OGGI = 'L\'esercizio è finito: il vincolo è quello dichiarato oggi, e lo scoperto non si misura, perché i vincoli dichiarati non hanno una data.';

    /**
     * Le etichette si prendono dal RUOLO del conto, non dalla categoria (D18): «Gestione Rate» ha
     * categoria `fondi` a database e non è un fondo. Chi non ha un ruolo noto cade nel gruppo della
     * sua natura, col suo nome.
     */
    private const GRUPPI_PER_RUOLO = [
        'crediti_condomini'      => ['gruppo' => 'Crediti verso i condòmini', 'ordine' => 20],
        'iva_acquisti'           => ['gruppo' => 'Altri crediti', 'ordine' => 30],
        'debiti_fornitori'       => ['gruppo' => 'Debiti verso fornitori', 'ordine' => 10],
        'debiti_erario_ritenute' => ['gruppo' => "Debiti verso l'Erario", 'ordine' => 20],
        'anticipi_condomini'     => ['gruppo' => 'Anticipi ricevuti dai condòmini', 'ordine' => 30],
        'accessori_da_incassare' => ['gruppo' => 'Interessi e spese addebitati ai condòmini, da incassare', 'ordine' => 35],
        'gestione_rate'          => ['gruppo' => 'Quote emesse ai condòmini', 'ordine' => 40],
        'passate_gestioni'       => ['gruppo' => 'Riporti da esercizi precedenti', 'ordine' => 50],
    ];

    public function __construct(
        private readonly StatoPatrimonialeService $statoPatrimoniale,
        private readonly RiepilogoFinanziarioService $riepilogo,
        private readonly LiquiditaVincolataService $liquidita,
        private readonly PagatoAllaData $pagato,
        private readonly LetturaDebiti $letturaDebiti,
        private readonly SpesaPerVoceService $spese,
        private readonly AnnoACavallo $annoACavallo,
    ) {}

    /** Il titolo dei costi: «Costi non ancora conguagliati», o con la chiusura registrata «Costi conguagliati con la chiusura del 15/04/2027». */
    private function etichettaDeiCosti(Esercizio $esercizio, bool $conLaChiusura): string
    {
        $stato = $conLaChiusura ? \App\Services\Gestionale\Esercizi\StatoDelConguaglio::per($esercizio) : null;

        return $stato !== null && $stato['caso'] === \App\Services\Gestionale\Esercizi\StatoDelConguaglio::PORTATO
            ? 'Costi conguagliati con la chiusura del '.$stato['data'] : 'Costi non ancora conguagliati';
    }

    /**
     * @param  bool  $conLaChiusura  la pagina «Stato patrimoniale» mostra la situazione di oggi, con le scritture di chiusura dell'esercizio; il rendiconto, il fascicolo e
     *                               i controlli la leggono senza, com'era quando l'assemblea l'ha votato (tappa 4b). Costi, quote, risultato e raccordo sono sempre senza.
     */
    public function costruisci(Condominio $condominio, Esercizio $esercizio, ?string $oggi = null, bool $conLaChiusura = false): array
    {
        $oggi = $oggi ?? DateHelper::oggiUtente();
        $dal = $esercizio->data_inizio->format('Y-m-d');
        $fine = $esercizio->data_fine->format('Y-m-d');
        $stato = $dal > $oggi ? 'futuro' : ($fine < $oggi ? 'chiuso' : 'aperto');
        $al = $stato === 'chiuso' ? $fine : $oggi;

        $senza = $conLaChiusura ? null : (int) $esercizio->id;
        $foto = $this->statoPatrimoniale->calcola($condominio, allaData: $al, senzaLaChiusuraDi: $senza);
        $flussi = $this->flussi($condominio, $esercizio);
        $riepilogo = $this->riepilogo->perEsercizio($esercizio, $oggi);
        $liquidita = $this->liquidita->allaData($condominio, $foto['attivo']['voci'], $foto['liquidita_non_contabilizzata'], $stato);

        $tardi = $this->statoPatrimoniale->quoteDiAltreChiusure($condominio, $esercizio);
        $risultatoGestione = $this->risultatoGestione($foto, $flussi, $this->rettifica($condominio, $esercizio), $tardi);
        $raccordo = $this->raccordo($flussi, $risultatoGestione['risultato'], $tardi);
        $debiti = $this->debiti($condominio, $foto, $al);
        $oltreIlConfine = $this->annoACavallo->perLaCassa($condominio, $esercizio, $al);
        $controlli = $this->controlli($foto, $riepilogo, $liquidita, $raccordo, $stato, $oltreIlConfine, $this->righeSenzaLaLoroCassa($condominio, $esercizio));

        $vociPerRuolo = fn (array $voci, string $ruolo) => (int) collect($voci)->where('ruolo', $ruolo)->sum('saldo');

        return [
            'data' => $al,
            'dal' => $dal,
            'stato_esercizio' => $stato,
            'situazione' => [
                'attivo' => ['gruppi' => $this->raggruppa($foto['attivo']['voci'], 'attivo'), 'totale' => $foto['attivo']['totale']],
                'passivo' => ['gruppi' => $this->raggruppa($foto['passivo']['voci'], 'passivo'), 'totale' => $foto['passivo']['totale']],
                'costi_voci' => $foto['costi_voci'],
                // Con il conguaglio già portato nel nuovo esercizio i costi sono conguagliati con la chiusura (Coda 1050); altrimenti non ancora.
                'costi_etichetta' => $this->etichettaDeiCosti($esercizio, $conLaChiusura),
                'ricavi_voci' => $foto['ricavi_voci'],
                'liquidita_non_contabilizzata' => $foto['liquidita_non_contabilizzata'],
                'costi' => $foto['costi'],
                'ricavi' => $foto['ricavi'],
                'risultato_motore' => $foto['risultato_esercizio'],
                'sbilancio' => $foto['sbilancio'],
                'quadra' => $foto['quadra'],
            ],
            'sintesi' => [
                'liquidita' => $liquidita['liquidita_totale'],
                'in_fondi' => $liquidita['in_fondi'],
                'crediti_condomini' => self::creditiNelleVoci($foto['attivo']['voci']),
                'debiti_fornitori' => $vociPerRuolo($foto['passivo']['voci'], 'debiti_fornitori'),
                'debiti_erario' => $vociPerRuolo($foto['passivo']['voci'], 'debiti_erario_ritenute'),
                // Dentro i crediti verso i condòmini: le righe del conto senza una persona, cioè le spese anticipate per singole unità e non ancora
                // chieste a nessuno (art. 63), il complemento delle righe che la lettura dei debiti per persona legge.
                'spese_anticipate' => $this->letturaDebiti->senzaPersona((int) $condominio->id, $al, $senza)['totale'],
            ],
            'prima_della_chiusura' => $conLaChiusura ? $this->primaDellaChiusura($condominio, $esercizio, $al) : null,
            'risultato_gestione' => $risultatoGestione,
            'riepilogo' => $riepilogo,
            'liquidita' => $liquidita,
            'movimento_fondi' => $this->movimentoFondi($riepilogo, $liquidita, $stato, $al),
            'raccordo' => $raccordo,
            'debiti' => $debiti,
            'per_gestione' => $this->perGestione($condominio, $esercizio, $al, $risultatoGestione, $foto, $debiti, self::creditiNelleVoci($foto['attivo']['voci']), $conLaChiusura),
            'controlli' => $controlli,
        ];
    }

    /**
     * La situazione per i controlli (Coda 1105, scelta delegata): senza la chiusura dell'esercizio, com'era quando l'assemblea l'ha votata, come la legge
     * la scheda «Controlli» ({@see ControlliDelRendiconto::perEsercizio()}). La stampa della situazione mostra i § 1–4 con la chiusura, come la pagina, e
     * prima dava la stessa lettura ai controlli: dopo «Approva il …» «Partita doppia» e «Quadratura patrimoniale» su carta avevano cifre diverse da
     * quelle a video. Un esercizio senza una chiusura ha le due letture uguali, e la situazione non si rilegge.
     *
     * @param  array<string,mixed>  $conLaChiusura  la situazione già letta con la chiusura
     * @return array<string,mixed>
     */
    public function perIControlli(Condominio $condominio, Esercizio $esercizio, array $conLaChiusura): array
    {
        return $this->haUnaChiusura($esercizio) ? $this->costruisci($condominio, $esercizio) : $conLaChiusura;
    }

    /** Se l'esercizio ha una chiusura registrata: allora i controlli leggono una seconda pagina, senza (`perIControlli`), e la stampa la conta nel suo tetto. */
    public function haUnaChiusura(Esercizio $esercizio): bool
    {
        return DB::table('chiusure_degli_esercizi')->where('esercizio_id', $esercizio->id)->exists();
    }

    /**
     * I crediti verso i condòmini com'erano nel rendiconto votato, se la situazione alla data ha dentro la chiusura dell'esercizio: la pagina lo dice, perché la scheda
     * «Condòmini» mostra quelli. Null senza una chiusura con le sue scritture.
     *
     * Coda 1105: la cifra si legge dalla versione approvata che la chiusura ha preso (`cifre.situazione.crediti_condomini`), non si ricalcola: una
     * registrazione fatta fra il voto e «Approva il …» cambiava la lettura senza la chiusura, e la frase «nel rendiconto votato» diceva una cifra che
     * l'assemblea non aveva visto. Se la versione non ha la cifra, la pagina la dice con altre parole: «senza la chiusura» (`versione` null). Una versione
     * si ferma anche prima della fine dell'esercizio: allora `al` è il giorno della sua situazione, e la pagina lo dice (scettico della Coda 1105).
     *
     * @return array{crediti_condomini:int, versione:?int, al:?string}|null
     */
    private function primaDellaChiusura(Condominio $condominio, Esercizio $esercizio, string $al): ?array
    {
        $chiusura = DB::table('scritture_contabili as sc')->join('chiusure_degli_esercizi as ch', 'ch.id', '=', 'sc.chiusura_id')
            ->where('ch.esercizio_id', $esercizio->id)->where('ch.stato', ChiusuraEsercizio::APPROVATA)->whereNull('sc.deleted_at')
            ->where('sc.data_competenza', '<', Carbon::parse($al)->addDay()->format('Y-m-d'))->select('ch.versione_id')->first();

        if ($chiusura === null) {
            return null;
        }

        $versione = $chiusura->versione_id === null ? null : \App\Models\Gestionale\RendicontoVersione::find($chiusura->versione_id);
        $votati = $versione?->cifre['situazione']['crediti_condomini'] ?? null;
        $delVoto = substr((string) ($versione?->cifre['situazione']['data'] ?? ''), 0, 10);

        return $votati !== null
            ? ['crediti_condomini' => (int) $votati, 'versione' => (int) $versione->numero, 'al' => $delVoto !== '' && $delVoto !== substr($al, 0, 10) ? $delVoto : null]
            : ['crediti_condomini' => $this->creditiVersoICondomini($condominio, $al, (int) $esercizio->id), 'versione' => null, 'al' => null];
    }

    /**
     * I crediti verso i condòmini alla data, come li dice la situazione: la voce «Crediti verso i condòmini» della fotografia del giornale. La legge il
     * secondo momento del conguaglio ({@see ConguaglioDelRendiconto::secondoMomento()}): una fonte sola. Con `$senzaLaChiusuraDi`, come il rendiconto.
     */
    public function creditiVersoICondomini(Condominio $condominio, string $al, ?int $senzaLaChiusuraDi = null): int
    {
        return self::creditiNelleVoci($this->statoPatrimoniale->calcola($condominio, allaData: $al, senzaLaChiusuraDi: $senzaLaChiusuraDi)['attivo']['voci']);
    }

    /** La somma delle voci dell'attivo con il ruolo dei crediti verso i condòmini. */
    private static function creditiNelleVoci(array $voci): int
    {
        return (int) collect($voci)->where('ruolo', 'crediti_condomini')->sum('saldo');
    }

    /**
     * Il risultato di gestione dell'esercizio, con i suoi due termini letti dal giornale: lo stesso calcolo della pagina (`risultatoGestione`, sulla
     * fotografia e sui flussi dell'esercizio senza le aperture), per chi lo mostra fuori dalla pagina, come il riepilogo per competenza.
     *
     * @return array{quote_emesse:int, rettifica_esercizi_precedenti:int, costi:int, risultato:int, cumulato:int}
     */
    public function risultatoDi(Condominio $condominio, Esercizio $esercizio, ?string $oggi = null): array
    {
        $oggi = $oggi ?? DateHelper::oggiUtente();
        $fine = $esercizio->data_fine->format('Y-m-d');
        $al = $fine < $oggi ? $fine : $oggi;

        return $this->risultatoGestione($this->statoPatrimoniale->calcola($condominio, allaData: $al, senzaLaChiusuraDi: (int) $esercizio->id), $this->flussi($condominio, $esercizio),
            $this->rettifica($condominio, $esercizio), $this->statoPatrimoniale->quoteDiAltreChiusure($condominio, $esercizio));
    }

    /** La rettifica di esercizi precedenti dell'esercizio, tutte le gestioni insieme ({@see StatoPatrimonialeService::rettificaDiEserciziPrecedenti()}). */
    private function rettifica(Condominio $condominio, Esercizio $esercizio): int
    {
        return (int) array_sum($this->statoPatrimoniale->rettificaDiEserciziPrecedenti($condominio, $esercizio));
    }

    /** I flussi dell'esercizio: per esercizio_id, senza le aperture e senza la sua chiusura. Stesso perimetro del prospetto per cassa e del risultato, da un posto solo. */
    private function flussi(Condominio $condominio, Esercizio $esercizio): array
    {
        return $this->statoPatrimoniale->calcola($condominio, $esercizio, escludiAperture: true, senzaLaChiusuraDi: (int) $esercizio->id);
    }

    /**
     * D18 — il risultato di gestione è `quote registrate in questo esercizio − costi`: l'avanzo o il
     * disavanzo rispetto a quanto chiesto ai condòmini; che cosa farne lo decide l'assemblea. Il
     * risultato del motore (`ricavi − costi`, con ricavi sempre zero) resta quello che è e serve a R6.
     *
     * La rettifica di esercizi precedenti (la spesa ad personam contata due volte da un'emissione di un esercizio chiuso, tolta in questo)
     * è una riga sua, fuori dalle quote registrate in questo esercizio: il risultato la conta, quindi resta lo stesso.
     *
     * `$tardi` ({@see StatoPatrimonialeService::quoteDiAltreChiusure()}) non sta né fra le quote né nel risultato: nel raccordo è con i riporti.
     */
    private function risultatoGestione(array $foto, array $flussi, int $rettifica, int $tardi): array
    {
        $quote = $this->saldoPerRuolo($flussi['passivo']['voci'], 'gestione_rate') - $rettifica - $tardi;
        $costi = $flussi['costi'];

        return [
            'quote_emesse' => $quote,
            'rettifica_esercizi_precedenti' => $rettifica,
            'costi' => $costi,
            'risultato' => $quote + $rettifica - $costi,
            // Senza chiusura, quote e costi si accumulano dal primo esercizio: per il primo esercizio
            // il cumulato coincide con il risultato.
            'cumulato' => $this->saldoPerRuolo($foto['passivo']['voci'], 'gestione_rate') - $foto['costi'],
        ];
    }

    /**
     * D20/R7 — il raccordo cassa ↔ competenza, derivato dall'identità dare = avere delle scritture
     * dell'esercizio (stesso perimetro del riepilogo):
     *
     *   Δ liquidità = risultato di gestione − Δ crediti + Δ debiti + Δ riporti ± altre poste
     *
     * Dice perché la cassa si è mossa diversamente dal risultato: la variazione dei crediti verso i
     * condòmini (quote emesse, incassi), quella dei debiti verso i fornitori (fatture, pagamenti) e,
     * quando c'è, quella dei debiti verso l'Erario (ritenute maturate, F24). Ogni riga ha il nome della sua
     * posta, non un nome generico, ed è una variazione dell'esercizio: non il residuo a fine anno.
     */
    private function raccordo(array $flussi, int $risultatoGestione, int $tardi): array
    {
        $att = $flussi['attivo']['voci'];
        $pas = $flussi['passivo']['voci'];
        $ruolo = fn (array $voci, string $r) => $this->saldoPerRuolo($voci, $r);

        $liquidita = $this->sommaSe($att, fn ($v) => $v['categoria'] === 'liquidita');
        $creditiCondomini = $ruolo($att, 'crediti_condomini');
        $altriAttivi = $this->sommaSe($att, fn ($v) => $v['categoria'] !== 'liquidita' && $v['ruolo'] !== 'crediti_condomini');
        $debitiFornitori = $ruolo($pas, 'debiti_fornitori');
        $debitiErario = $ruolo($pas, 'debiti_erario_ritenute');
        $anticipi = $ruolo($pas, 'anticipi_condomini');
        $riporti = $ruolo($pas, 'passate_gestioni') + $tardi;
        $accessori = $ruolo($pas, 'accessori_da_incassare');
        $altriPassivi = $this->sommaSe($pas, fn ($v) => ! in_array($v['ruolo'], ['gestione_rate', 'passate_gestioni', 'debiti_fornitori', 'debiti_erario_ritenute', 'anticipi_condomini',
            'accessori_da_incassare'], true));

        $righe = [
            ['voce' => 'Risultato di gestione dell\'esercizio', 'natura' => 'quote registrate in questo esercizio − costi', 'effetto' => $risultatoGestione],
            // Le variazioni dell'esercizio, non i residui: dal secondo esercizio il credito o il debito di prima, incassato o pagato adesso, le muove senza
            // che nulla sia emesso o registrato (Coda 565). Una variazione può scendere: il titolo resta vero in tutti e due i versi, e la natura dice che cosa
            // fa alla cassa.
            ['voce' => 'Variazione dei crediti verso i condòmini', 'natura' => 'più crediti, meno cassa; meno crediti, più cassa', 'effetto' => -$creditiCondomini],
            ['voce' => 'Variazione dei debiti verso i fornitori', 'natura' => 'più debiti, più cassa; meno debiti, meno cassa', 'effetto' => $debitiFornitori],
        ];
        $facoltative = [
            ['voce' => 'Variazione dei debiti verso l\'Erario', 'natura' => 'più ritenute da versare, più cassa; ritenute versate, meno cassa', 'effetto' => $debitiErario],
            ['voce' => 'Anticipi ricevuti dai condòmini', 'natura' => 'incassati prima dell\'emissione', 'effetto' => $anticipi],
            ['voce' => 'Riporti da esercizi precedenti', 'natura' => 'pregresso portato a giornale', 'effetto' => $riporti],
            // Gli interessi e le spese addebitati senza fattura: il credito verso la persona e la sua contropartita si muovono insieme, e la cassa no.
            ['voce' => 'Interessi e spese addebitati ai condòmini', 'natura' => 'addebitati e non ancora versati', 'effetto' => $accessori],
            ['voce' => 'Altri crediti', 'natura' => 'IVA e crediti verso terzi', 'effetto' => -$altriAttivi],
            ['voce' => 'Altre passività', 'natura' => 'poste senza un ruolo dichiarato', 'effetto' => $altriPassivi],
            ['voce' => 'Ricavi contabilizzati', 'natura' => 'conti di tipo ricavo', 'effetto' => $flussi['ricavi']],
        ];
        foreach ($facoltative as $r) {
            if ($r['effetto'] !== 0) {
                $righe[] = $r;
            }
        }

        $somma = array_sum(array_column($righe, 'effetto'));

        return [
            'righe' => $righe,
            'somma' => $somma,
            'variazione_liquidita' => $liquidita,
            'scarto' => $liquidita - $somma,
            'quadra' => $liquidita === $somma,
        ];
    }

    /**
     * «A chi devo soldi» alla data della pagina: le fatture aperte alla data, per l'esercizio aperto (oggi) e per quello finito (la data di fine), di
     * qualunque esercizio. È la funzione del pagato alla data del riepilogo ({@see PagatoAllaData}) con il perimetro di tutte le fatture aperte: il
     * residuo verso il fornitore è il netto a pagare (al netto della ritenuta, che sta sull'Erario dalla registrazione) meno i pagamenti e le
     * compensazioni datati entro la data. Una fattura stornata entro la data e la sua nota si annullano e non si elencano.
     *
     * La riga «fatture aperte + differenza = debiti verso fornitori a giornale», con i nomi della differenza: un pagamento oltre il netto di una
     * fattura (il «pagato in più»), una nota di credito usata oltre il suo importo, e le registrazioni sui debiti verso fornitori che non sono di una
     * fattura aperta. Sotto l'Erario, le ritenute delle fatture non ancora pagate (la ritenuta della parte ancora aperta di ogni documento, con il
     * segno: una nota di credito aperta con la sua ritenuta la toglie): fino al pagamento sono un debito verso il fornitore. I debiti per gestione
     * seguono la scrittura di competenza della fattura (la testata).
     */
    /**
     * Le fatture da non elencare fra le aperte: una nota nata da uno storno annulla la sua fattura, e la coppia, entro la data, non è un debito né un credito.
     * Fino alla beta.20 la nota restava fra le aperte e la fattura no, con una «differenza» col conto che non esiste («Via delle Acacie», 12/09/2026).
     *
     * @param  array<int, array<string,mixed>>  $tutte  {@see PagatoAllaData::perFatture()}
     * @return array<int, true>  gli id della nota e della sua fattura
     */
    public static function coppieDiStorno(array $tutte): array
    {
        $fuori = [];
        $note = array_keys(array_filter($tutte, fn ($f) => $f['nota_credito']));
        if ($note !== []) {
            $nateDaStorno = FatturaPassiva::whereIn('id', $note)->get()->filter(fn ($f) => $f->eNataDaStorno())->pluck('id')->map(fn ($id) => (int) $id)->all();
            $fuori = array_fill_keys($nateDaStorno, true);
            $stornate = array_keys(array_filter($tutte, fn ($f) => $f['stato_pagamento'] === 'stornata'));
            foreach ($stornate === [] ? [] : FatturaPassiva::whereIn('id', $stornate)->get(['id', 'dati_extra']) as $f) {
                if (isset($fuori[(int) ($f->dati_extra['stornata_da_id'] ?? 0)])) {
                    $fuori[(int) $f->id] = true;
                }
            }
        }

        return $fuori;
    }

    private function debiti(Condominio $condominio, array $foto, string $al): array
    {
        $saldoFornitori = $this->saldoPerRuolo($foto['passivo']['voci'], 'debiti_fornitori');
        $saldoErario = $this->saldoPerRuolo($foto['passivo']['voci'], 'debiti_erario_ritenute');
        $tutte = $this->pagato->perFatture((int) $condominio->id, $al, null, true);

        $fuori = self::coppieDiStorno($tutte);

        $fatture = [];
        $pagatoInPiu = [];
        $noteOltre = [];
        $suNonPagate = 0;
        $perGestione = [];
        foreach ($tutte as $id => $f) {
            if (isset($fuori[$id])) {
                continue;
            }
            // Al più le ritenute ancora da versare della fattura: dopo lo storno di un pagamento con la ritenuta già versata il residuo torna
            // intero, ma l'Erario quella ritenuta l'ha già (la ritenuta di una fattura si versa una volta).
            $suNonPagate += $f['segno'] > 0 ? min($f['ritenuta_del_residuo'], $f['ritenute_da_versare']) : $f['ritenuta_del_residuo'];
            if ($f['residuo'] < 0) {
                $f['nota_credito'] ? $noteOltre[] = $f : $pagatoInPiu[] = $f;

                continue;
            }
            $fatture[] = [
                'id' => $id,
                'fornitore' => $f['fornitore'] ?? '—',
                'numero' => $f['numero'],
                'data' => $f['documento'],
                'scadenza' => $f['scadenza'],
                'residuo' => $f['residuo'],
                'nota_credito' => $f['nota_credito'],
                'contestata' => $f['contestata'],
                'pregressa' => $f['pregressa'],
                'esercizio_id' => $f['esercizio_id'],
                'gestione_id' => $f['gestione_id'],
            ];
            $perGestione[(int) $f['gestione_id']] = ($perGestione[(int) $f['gestione_id']] ?? 0) + ($f['nota_credito'] ? -$f['residuo'] : $f['residuo']);
        }
        usort($fatture, fn ($a, $b) => [$a['scadenza'] ?? '9999-12-31', $a['numero'], $a['id']] <=> [$b['scadenza'] ?? '9999-12-31', $b['numero'], $b['id']]);

        $totaleResidui = (int) array_sum(array_map(fn ($f) => $f['nota_credito'] ? -$f['residuo'] : $f['residuo'], $fatture));
        $scarto = $saldoFornitori - $totaleResidui;
        $voci = [];
        if ($pagatoInPiu !== []) {
            $voci[] = ['voce' => 'pagato in più a un fornitore', 'importo' => (int) array_sum(array_column($pagatoInPiu, 'residuo')), 'fatture' => array_column($pagatoInPiu, 'numero')];
        }
        if ($noteOltre !== []) {
            $voci[] = ['voce' => 'note di credito usate oltre il loro importo', 'importo' => -(int) array_sum(array_column($noteOltre, 'residuo')), 'fatture' => array_column($noteOltre, 'numero')];
        }
        $resto = $scarto - (int) array_sum(array_column($voci, 'importo'));
        if ($resto !== 0) {
            $voci[] = ['voce' => 'registrazioni sui debiti verso fornitori che non sono di una fattura aperta alla data', 'importo' => $resto, 'fatture' => []];
        }

        return [
            'alla' => $al,
            'fatture' => $fatture,
            'totale_residui' => $totaleResidui,
            'saldo_fornitori' => $saldoFornitori,
            'saldo_erario' => $saldoErario,
            'erario_su_fatture_non_pagate' => $suNonPagate,
            // Le ritenute rimaste sui debiti verso l'Erario da una compensazione con una nota di credito senza ritenuta: nessun F24 le verserà.
            'erario_da_compensazioni' => $this->ritenuteRimasteDalleCompensazioni((int) $condominio->id, $al),
            // Le ritenute segnate versate fuori dal programma senza l'uscita: versate, ma ancora sui debiti verso l'Erario finché non le chiude la
            // registrazione che l'amministratore aveva fatto. Si nominano qui, perché il saldo del conto non sembri un debito da versare.
            'erario_versate_fuori' => $this->versateFuoriSenzaScrittura((int) $condominio->id, $al, $saldoErario),
            'scarto' => $scarto,
            'scarto_voci' => $voci,
            'per_gestione' => $perGestione,
        ];
    }

    /**
     * Le righe delle scritture dell'esercizio sul conto contabile di una cassa con la cassa vuota o con un'altra cassa: il registro e le entrate e
     * uscite per cassa le contano sulla cassa scritta nella riga, la situazione sul conto. Un versamento F24 scritto da una richiesta senza la cassa
     * lo faceva (€ 800,00 di differenza fra i due riporti dell'esercizio dopo). Una riga per registrazione, con il numero e l'importo.
     *
     * @return list<array{scrittura_id:int, protocollo:?string, data:string, cassa:string, importo:int}>
     */
    private function righeSenzaLaLoroCassa(Condominio $condominio, Esercizio $esercizio): array
    {
        return DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', fn ($j) => $j->on('sc.id', '=', 'rs.scrittura_id')->whereNull('sc.deleted_at'))
            ->join('casse as c', 'c.conto_contabile_id', '=', 'rs.conto_contabile_id')
            ->where('sc.condominio_id', $condominio->id)
            ->where('sc.esercizio_id', $esercizio->id)
            ->where('c.condominio_id', $condominio->id)
            ->where(fn ($q) => $q->whereNull('rs.cassa_id')->orWhereColumn('rs.cassa_id', '!=', 'c.id'))
            ->groupBy('sc.id', 'sc.numero_protocollo', 'sc.data_competenza', 'c.nome')
            ->orderBy('sc.data_competenza')->orderBy('sc.id')
            ->selectRaw('sc.id, sc.numero_protocollo, sc.data_competenza, c.nome, SUM(rs.importo) as importo')
            ->get()
            ->map(fn ($r) => ['scrittura_id' => (int) $r->id, 'protocollo' => $r->numero_protocollo, 'data' => substr((string) $r->data_competenza, 0, 10),
                'cassa' => (string) $r->nome, 'importo' => (int) $r->importo])
            ->all();
    }

    /** La frase delle righe di cassa senza la loro cassa: quante, la somma, e le prime registrazioni per numero. */
    private static function fraseRigheSenzaCassa(array $righe, callable $fmt): string
    {
        $n = count($righe);
        $elenco = implode(', ', array_map(fn ($r) => ($r['protocollo'] ?? '#'.$r['scrittura_id']).' del '.Carbon::parse($r['data'])->format('d/m/Y').' su «'.$r['cassa'].'»',
            array_slice($righe, 0, 5))).($n > 5 ? ' e altre '.($n - 5) : '');

        return ($n === 1 ? 'Una registrazione ha una riga' : $n.' registrazioni hanno righe').' sul conto di una cassa senza la sua cassa, o con la cassa di un altro conto ('
            .$fmt((int) array_sum(array_column($righe, 'importo'))).'): '.$elenco.'. Il registro e le entrate e uscite per cassa le contano altrove.';
    }

    /**
     * Le deleghe delle ritenute segnate versate fuori dal programma con «È già nel programma» (nessuna scrittura), versate entro la data, per la
     * sola parte che i debiti verso l'Erario portano ancora: nessun F24 la chiederà. Una segnatura annullata (la delega stornata) non conta.
     *
     * «È già nel programma» è la scelta di chi l'uscita l'aveva già registrata: se quella registrazione ha chiuso il debito (DARE 2202 / AVERE
     * banca), la cifra non è più sul conto, e dirla «ancora fra i debiti» toglierebbe due volte la stessa ritenuta. La parte ancora sul conto è la
     * cifra segnata meno le registrazioni in dare sul conto delle ritenute che non vengono dai documenti e dalle deleghe del programma (fatture,
     * note, pagamenti, versamenti F24 e i loro storni), entro la data e non stornate. Non si ricava dal saldo: sul conto possono stare altre cifre
     * scritte a mano, come le ritenute del programma di prima, e non sono le ritenute segnate fuori. La parte si dà alle segnature più recenti.
     *
     * @return list<array{delega_id:int, importo:int, data_versamento:string, frase:string, frase_per_la_stampa:string}>
     */
    private function versateFuoriSenzaScrittura(int $condominioId, string $al, int $saldoErario): array
    {
        $dopo = Carbon::parse($al)->addDay()->format('Y-m-d');

        $deleghe = DB::table('deleghe_f24')
            ->where('condominio_id', $condominioId)
            ->where('origine', \App\Models\Gestionale\DelegaF24::ORIGINE_FUORI)
            ->where('stato', \App\Enums\Fiscale\StatoDelegaF24::VERSATA->value)
            ->whereNull('scrittura_contabile_id')
            ->where('data_versamento', '<', $dopo)
            ->orderBy('data_versamento')->orderBy('id')
            ->get(['id', 'totale_debito', 'data_versamento']);
        if ($deleghe->isEmpty()) {
            return [];
        }

        $inPiu = min(max(0, (int) $deleghe->sum('totale_debito') - $this->chiuseAManoSulContoDelleRitenute($condominioId, $dopo)), max(0, $saldoErario));

        $esito = [];
        foreach ($deleghe->reverse() as $d) {
            if ($inPiu <= 0) {
                break;
            }
            $importo = min($inPiu, (int) $d->totale_debito);
            $inPiu -= $importo;
            $data = substr((string) $d->data_versamento, 0, 10);
            $cifra = '€ '.number_format($importo / 100, 2, ',', '.');
            array_unshift($esito, ['delega_id' => (int) $d->id, 'importo' => $importo, 'data_versamento' => $data,
                'frase' => $cifra.' versati fuori dal programma il '.Carbon::parse($data)->format('d/m/Y')
                    .' senza registrazioni: restano sui debiti verso l\'Erario finché non li chiude la registrazione già fatta',
                // La stampa la leggono i condòmini: senza le parole del programma.
                // Quando di quel versamento resta solo una parte, la frase non dice che quella è la cifra versata.
                'frase_per_la_stampa' => $cifra.($importo < (int) $d->totale_debito ? ' di ritenute del versamento del ' : ' di ritenute risultano versati il ')
                    .Carbon::parse($data)->format('d/m/Y')
                    .($importo < (int) $d->totale_debito ? ' con un altro F24 non sono ancora registrati nei conti' : ' con un altro F24; il versamento non è ancora registrato nei conti')
                    .', per questo restano fra i debiti verso l\'Erario.']);
        }

        return $esito;
    }

    /**
     * Quanto il conto delle ritenute ha in dare, prima di `$dopo`, da registrazioni che non sono di una fattura, di una nota, di un pagamento o di un
     * versamento F24 (né dei loro storni): le chiusure scritte a mano, come il versamento già registrato di chi sceglie «È già nel programma».
     * Una registrazione stornata prima di `$dopo` non conta.
     */
    private function chiuseAManoSulContoDelleRitenute(int $condominioId, string $dopo): int
    {
        $delProgramma = array_map(fn (TipoMovimentoContabile $t) => $t->value, [
            TipoMovimentoContabile::FATTURA_ACQUISTO, TipoMovimentoContabile::NOTA_CREDITO_FORNITORE, TipoMovimentoContabile::STORNO_FATTURA,
            TipoMovimentoContabile::PAGAMENTO_FORNITORE, TipoMovimentoContabile::STORNO_PAGAMENTO_FORNITORE,
            TipoMovimentoContabile::PAGAMENTO_F24, TipoMovimentoContabile::STORNO_PAGAMENTO_F24,
        ]);

        return (int) DB::table('righe_scritture as r')
            ->join('scritture_contabili as s', fn ($j) => $j->on('s.id', '=', 'r.scrittura_id')->whereNull('s.deleted_at'))
            ->join('conti_contabili as c', 'c.id', '=', 'r.conto_contabile_id')
            ->where('s.condominio_id', $condominioId)
            ->where('c.condominio_id', $condominioId)
            ->where('c.ruolo', 'debiti_erario_ritenute')
            ->where('r.tipo_riga', 'dare')
            ->where('s.data_competenza', '<', $dopo)
            ->whereNotIn('s.tipo_movimento', $delProgramma)
            ->whereNotExists(fn ($q) => $q->from('scritture_contabili as st')->whereColumn('st.scrittura_padre_id', 's.id')->whereNull('st.deleted_at')
                ->where('st.data_competenza', '<', $dopo))
            ->sum('r.importo');
    }

    /**
     * Le fatture con la ritenuta compensate, entro la data, con una nota di credito dello stesso fornitore **senza** ritenuta: la ritenuta della
     * parte compensata è rimasta sui debiti verso l'Erario alla registrazione della fattura, e nessun pagamento la porterà in un F24 (il pagamento
     * trattiene la ritenuta solo sulla parte pagata dal conto). La cifra è la ritenuta della fattura meno quella della parte non compensata
     * (`PagamentoFornitoreService::ritenutaDellaQuota`): con la fattura € 1.000,00 + IVA, ritenuta € 40,00, e la nota € 200,00 + IVA senza
     * ritenuta, € 40,00 − € 31,73 = € 8,27. Le compensazioni di un pagamento stornato entro la data non contano.
     *
     * @return list<array{fattura_id:int, fattura:string, note:list<string>, fornitore:?string, importo:int, frase:string}>
     */
    private function ritenuteRimasteDalleCompensazioni(int $condominioId, string $al): array
    {
        $dopo = Carbon::parse($al)->addDay()->format('Y-m-d');
        $righe = DB::table('fattura_scrittura as ff')
            ->join('fatture_passive as f', 'f.id', '=', 'ff.fattura_passiva_id')
            ->join('scritture_contabili as sc', fn ($j) => $j->on('sc.id', '=', 'ff.scrittura_contabile_id')->whereNull('sc.deleted_at'))
            ->join('pagamenti_fornitori as pf', 'pf.scrittura_contabile_id', '=', 'sc.id')
            ->join('fattura_scrittura as fn', fn ($j) => $j->on('fn.scrittura_contabile_id', '=', 'sc.id')->where('fn.tipo', 'compensazione'))
            ->join('fatture_passive as n', fn ($j) => $j->on('n.id', '=', 'fn.fattura_passiva_id')->on('n.fornitore_id', '=', 'f.fornitore_id'))
            ->leftJoin('fornitori as fo', 'fo.id', '=', 'f.fornitore_id')
            ->where('sc.condominio_id', $condominioId)
            ->where('sc.data_competenza', '<', $dopo)
            ->whereNull('pf.pagamento_padre_id')
            ->where('ff.tipo', 'compensazione')->where('ff.importo_allocato', '>', 0)
            ->where('f.importo_ritenuta', '>', 0)->where('f.netto_a_pagare', '>', 0)
            ->where('n.netto_a_pagare', '<', 0)->where('n.importo_ritenuta', 0)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('scritture_contabili as st')->whereColumn('st.scrittura_padre_id', 'sc.id')
                ->where('st.tipo_movimento', 'storno_pagamento_fornitore')->whereNull('st.deleted_at')->where('st.data_competenza', '<', $dopo))
            ->orderBy('f.id')->orderBy('sc.id')->orderBy('n.id')
            ->get(['f.id', 'f.numero_documento', 'f.importo_ritenuta', 'f.netto_a_pagare', 'fo.ragione_sociale', 'sc.id as scrittura_id', 'ff.importo_allocato',
                'n.numero_documento as nota', 'fn.importo_allocato as alla_nota']);

        $esito = [];
        foreach ($righe->groupBy('id') as $id => $perFattura) {
            $f = $perFattura->first();
            // Per ogni pagamento, la parte della fattura compensata con le note senza ritenuta (al più quanto quelle note danno).
            $compensato = 0;
            foreach ($perFattura->groupBy('scrittura_id') as $perPagamento) {
                $compensato += min((int) $perPagamento->first()->importo_allocato, (int) $perPagamento->sum(fn ($r) => abs((int) $r->alla_nota)));
            }
            $ritenuta = (int) $f->importo_ritenuta;
            $netto = (int) $f->netto_a_pagare;
            $rimasta = $ritenuta - PagamentoFornitoreService::ritenutaDellaQuota($ritenuta, $netto, max(0, $netto - $compensato));
            if ($rimasta <= 0) {
                continue;
            }
            $numero = (string) ($f->numero_documento ?? 'FT#'.$id);
            $note = $perFattura->pluck('nota')->map(fn ($n) => (string) $n)->unique()->values()->all();
            $esito[] = ['fattura_id' => (int) $id, 'fattura' => $numero, 'note' => $note, 'fornitore' => $f->ragione_sociale, 'importo' => $rimasta,
                'frase' => '€ '.number_format($rimasta / 100, 2, ',', '.').' restano da una compensazione con una nota senza ritenuta ('.$numero.' con '.implode(', ', $note).')'];
        }

        return $esito;
    }

    /**
     * Un blocco per gestione, con il totale del condominio in fondo: i costi dell'esercizio per la gestione della voce, le quote emesse
     * nell'esercizio, i crediti verso i condòmini e i debiti verso fornitori alla data. Per una gestione straordinaria il cumulato dell'opera dal suo
     * inizio, accanto alla parte dell'esercizio. Una fattura con voci di un'altra gestione ha il costo nel blocco della voce e il debito nel blocco
     * della testata: le fatture così si dicono per numero. La liquidità e i fondi non si dividono.
     *
     * @param  array{quote_emesse:int, rettifica_esercizi_precedenti:int, costi:int}  $risultato
     */
    private function perGestione(Condominio $condominio, Esercizio $esercizio, string $al, array $risultato, array $foto, array $debiti, int $crediti, bool $conLaChiusura): array
    {
        $somme = $this->statoPatrimoniale->perGestione($condominio, $esercizio, $al, $conLaChiusura);
        $collegate = DB::table('esercizio_gestione')->where('esercizio_id', $esercizio->id)->pluck('gestione_id')->map(fn ($id) => (int) $id)->all();
        $ids = array_values(array_unique(array_filter([...$collegate, ...array_keys($somme['costi']), ...array_keys($somme['quote_emesse']), ...array_keys($somme['rettifica_esercizi_precedenti']),
            ...array_keys($somme['crediti']), ...array_keys($debiti['per_gestione'])])));
        sort($ids);
        $gestioni = DB::table('gestioni')->whereIn('id', $ids ?: [0])->get(['id', 'nome', 'tipo'])->keyBy('id');
        $dal = $esercizio->data_inizio->format('Y-m-d');

        $righe = [];
        foreach ($ids as $id) {
            $g = $gestioni->get($id);
            if ($g === null) {
                continue;
            }
            $righe[] = [
                'gestione' => ['id' => $id, 'nome' => $g->nome, 'tipo' => $g->tipo],
                'costi' => $somme['costi'][$id] ?? 0,
                'quote_emesse' => $somme['quote_emesse'][$id] ?? 0,
                'rettifica_esercizi_precedenti' => $somme['rettifica_esercizi_precedenti'][$id] ?? 0,
                'crediti' => $somme['crediti'][$id] ?? 0,
                'debiti' => $debiti['per_gestione'][$id] ?? 0,
                'cumulato_opera' => $g->tipo === 'straordinaria' ? $this->spese->cumulatoDellaGestione($id, $dal) : $this->spese->cumulatoDellaStagione($id, $esercizio),
            ];
        }

        // Le fatture dell'esercizio con una voce di un'altra gestione rispetto alla testata della loro scrittura di competenza.
        $altraGestione = DB::table('fattura_scrittura as fs')
            ->join('scritture_contabili as sc', fn ($j) => $j->on('sc.id', '=', 'fs.scrittura_contabile_id')->whereNull('sc.deleted_at'))
            ->join('fatture_passive as fp', 'fp.id', '=', 'fs.fattura_passiva_id')
            ->join('righe_scritture as rs', 'rs.scrittura_id', '=', 'sc.id')
            ->join('conti as v', 'v.id', '=', 'rs.voce_spesa_id')
            ->join('piani_conti as pc', 'pc.id', '=', 'v.piano_conto_id')
            ->where('fs.tipo', 'competenza')->where('sc.esercizio_id', $esercizio->id)
            ->whereColumn('pc.gestione_id', '<>', 'sc.gestione_id')
            ->distinct()->orderBy('fp.numero_documento')->pluck('fp.numero_documento')->map(fn ($n) => (string) $n)->all();

        return [
            'righe' => $righe,
            'senza_voce' => $somme['costi'][0] ?? 0,
            'senza_gestione' => ['quote_emesse' => $somme['quote_emesse'][0] ?? 0, 'rettifica_esercizi_precedenti' => $somme['rettifica_esercizi_precedenti'][0] ?? 0, 'crediti' => $somme['crediti'][0] ?? 0, 'debiti' => $debiti['per_gestione'][0] ?? 0],
            'differenza_debiti' => $debiti['scarto'],
            'totale' => ['costi' => $risultato['costi'], 'quote_emesse' => $risultato['quote_emesse'], 'rettifica_esercizi_precedenti' => $risultato['rettifica_esercizi_precedenti'], 'crediti' => $crediti, 'debiti' => $debiti['saldo_fornitori']],
            'fatture_altra_gestione' => $altraGestione,
            'nota_altra_gestione' => $altraGestione === [] ? null
                : (count($altraGestione) === 1 ? 'Una fattura ha' : count($altraGestione).' fatture hanno').' voci di un\'altra gestione ('.implode(', ', $altraGestione).'): il costo sta nel blocco della voce, il debito e il pagato nel blocco della gestione della fattura.',
            'nota_liquidita' => 'La liquidità e i fondi non si dividono per gestione: la liquidità è del condominio.',
        ];
    }

    /**
     * Il movimento dei fondi dell'esercizio, sotto la liquidità: per ogni cassa fondo l'iniziale, l'accantonato (le entrate), l'utilizzato (le uscite) e il finale,
     * cioè la sua riga nelle entrate e uscite per cassa ({@see RiepilogoFinanziarioService::perEsercizio}, per esercizio); il vincolo dichiarato su quel fondo, il saldo
     * alla data e lo scoperto dalla vista sulla liquidità ({@see LiquiditaVincolataService::allaData}, per data), gli stessi del controllo dei vincoli. Le due letture
     * prendono le stesse casse; qui si mettono accanto per cassa, e in fondo si sommano le righe. Nessuna cifra nuova.
     *
     * Per un esercizio finito lo scoperto non si misura (null), come nel controllo: il vincolo è quello di oggi. Quando il finale e il saldo alla data di un fondo non
     * coincidono (il finale conta anche il saldo di apertura non ancora a giornale; le registrazioni oltre il confine dell'esercizio stanno in una sola delle due
     * letture), la nota nomina il fondo e il suo saldo.
     */
    private function movimentoFondi(array $riepilogo, array $liquidita, string $stato, string $al): array
    {
        $vincoli = collect($liquidita['fondi'])->keyBy('cassa_id');
        $chiuso = $stato === 'chiuso';
        $fmt = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');

        $righe = [];
        $diversi = [];
        foreach (collect($riepilogo['righe'])->where('tipo', 'fondo')->keyBy('cassa_id')->intersectByKeys($vincoli) as $id => $r) {
            $f = $vincoli[$id];
            // Il denaro passato da un fondo a un altro ha le sue colonne: accantonato e utilizzato sono quello entrato nei fondi da fuori e uscito verso fuori.
            $giro = $riepilogo['giroconti_dei_fondi'][(int) $r['conto_contabile_id']] ?? ['entrata' => 0, 'uscita' => 0];
            $righe[] = [
                'cassa_id' => (int) $id,
                'cassa' => $r['cassa'],
                'conto_contabile_id' => $r['conto_contabile_id'],
                'iniziale' => $r['iniziale'],
                'accantonato' => $r['entrate'] - $giro['entrata'],
                'giroconti_entrata' => $giro['entrata'],
                'giroconti_uscita' => $giro['uscita'],
                'utilizzato' => $r['uscite'] - $giro['uscita'],
                'finale' => $r['finale'],
                'saldo_alla_data' => $f['saldo'],
                'vincolo' => $f['vincolo_registrato'],
                'scoperto' => $chiuso ? null : $f['scoperto'],
            ];
            if ($r['finale'] !== $f['saldo']) {
                $diversi[] = '«'.$r['cassa'].'» ('.$fmt($f['saldo']).')';
            }
        }
        $somma = fn (string $colonna) => (int) array_sum(array_column($righe, $colonna));
        // I giroconti da un fondo a un altro: nelle loro colonne, che ci sono solo se ce n'è uno; la nota dice la cifra.
        $fraFondi = (int) array_sum(array_column($righe, 'giroconti_entrata'));
        $conGiroconti = $fraFondi !== 0 || (int) array_sum(array_column($righe, 'giroconti_uscita')) !== 0;
        if (! $conGiroconti) {
            $righe = array_map(fn (array $r) => array_diff_key($r, ['giroconti_entrata' => 0, 'giroconti_uscita' => 0]), $righe);
        }

        return [
            'righe' => $righe,
            'totale' => [
                'iniziale' => $somma('iniziale'), 'accantonato' => $somma('accantonato'),
            ] + ($conGiroconti ? ['giroconti_entrata' => $somma('giroconti_entrata'), 'giroconti_uscita' => $somma('giroconti_uscita')] : []) + [
                'utilizzato' => $somma('utilizzato'), 'finale' => $somma('finale'),
                'vincolo' => $somma('vincolo'), 'scoperto' => $chiuso ? null : $somma('scoperto'),
            ],
            'nota' => self::FRASE_MOVIMENTO_FONDI,
            'nota_vincoli' => $chiuso ? self::FRASE_FONDI_VINCOLI_A_OGGI : null,
            'con_giroconti' => $conGiroconti,
            'nota_giroconti' => $fraFondi === 0 ? null
                : 'I giroconti da un fondo a un altro, '.$fmt($fraFondi).', stanno nelle loro colonne: non sono denaro entrato nei fondi né speso.',
            'nota_saldo' => $diversi === [] ? null
                : 'Il saldo al '.Carbon::parse($al)->format('d/m/Y').' è diverso dal finale per '.implode(', ', $diversi).': il finale conta le scritture '
                    .'dell\'esercizio e il saldo di apertura non ancora registrato a giornale, il saldo alla data le registrazioni a giornale fino a quel giorno.',
        ];
    }

    /**
     * I controlli 3c: nome, equazione con i numeri veri, esito, e — se rosso — rimedio e dove si fa.
     *
     * @param  array{dopo_la_fine: array{netto:int, lordo:int, numero:int}, di_un_esercizio_dopo: array{netto:int, lordo:int, numero:int}, fuori_da_ogni_esercizio: array{fuori:int, nel_periodo:int, prevale:bool}}  $oltre
     */
    private function controlli(array $foto, array $riepilogo, array $liquidita, array $raccordo, string $stato, array $oltre, array $senzaCassa = []): array
    {
        $ricavi = $foto['ricavi'];
        $lnc = $foto['liquidita_non_contabilizzata'];

        // R2: la liquidità della fotografia (conti + saldi non registrati, per data) contro i finali del
        // prospetto per cassa (per esercizio). Le righe di cassa che attraversano la data di fine stanno in
        // una sola delle due letture: si tolgono dal confronto e si nominano, perché il controllo delle
        // registrazioni oltre il confine le elenca. Resta rosso per tutto il resto: un conto di liquidità
        // senza una cassa, una scrittura di cassa che non torna, le registrazioni fuori da ogni esercizio quando
        // prevalgono su quelle nel periodo (le date dell'esercizio sbagliate, o un esercizio che non c'è).
        $liquiditaFoto = $liquidita['liquidita_totale'];
        $finali = $riepilogo['totale']['finale'];
        $finaliAlGiorno = $finali - $oltre['dopo_la_fine']['netto'] + $oltre['di_un_esercizio_dopo']['netto'];
        // Le righe sul conto di una cassa senza la cassa, o con un'altra cassa: le entrate e uscite per cassa le contano altrove (o da nessuna parte),
        // anche quando i due totali coincidono. Il controllo non torna e le dice, con la registrazione.
        $r2Totali = $liquiditaFoto === $finaliAlGiorno;
        $r2Torna = $r2Totali && $senzaCassa === [];
        $contiSenzaCassa = collect($liquidita['altra_voci'])->filter(fn ($v) => str_contains($v['voce'], 'senza cassa'))->sum('saldo');
        $fuoriDaOgniEsercizio = $oltre['fuori_da_ogni_esercizio']['prevale'];
        $lordiOltre = array_values(array_filter([$oltre['dopo_la_fine']['lordo'], $oltre['di_un_esercizio_dopo']['lordo']]));

        $negative = $riepilogo['casse_reali_negative'];
        $liberi = $riepilogo['liberi_negativi'] ?? [];
        $cnSenzaApertura = $negative !== [] && ($negative[0]['iniziale'] ?? 0) === 0;
        $fmt = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $dataIt = fn (?string $d) => $d ? Carbon::parse($d)->format('d/m/Y') : '';
        // Il denaro oltre il confine, detto per quello che è: le scritture di questo esercizio con la data dopo la fine sono nella disponibilità finale, quelle
        // di un esercizio dopo con la data di questo no. Gli importi sono lordi, entrate e uscite insieme.
        $oltreNelProspetto = array_values(array_filter([
            $oltre['dopo_la_fine']['lordo'] !== 0 ? 'comprende '.$fmt($oltre['dopo_la_fine']['lordo']).' di registrazioni con la data dopo la fine' : null,
            $oltre['di_un_esercizio_dopo']['lordo'] !== 0 ? 'non comprende '.$fmt($oltre['di_un_esercizio_dopo']['lordo']).' di registrazioni scritte in un esercizio dopo con la data di questo' : null,
        ]));

        // PD: la partita doppia in sé — Σ dare = Σ avere su tutte le scritture dentro la fotografia.
        // È il numero che l'amministratore riconosce dal Libro Giornale («se lì torna, perché qui
        // non lo vedo?» — Vincenzo al test reale). Non è ridondante con R6: R6 somma anche i saldi
        // in colonna non ancora a giornale, PD no. PD rosso = una scrittura rotta; PD verde e R6
        // rosso = un'apertura non registrata. Le voci del motore portano dare e avere per conto.
        $tutteLeVoci = array_merge($foto['attivo']['voci'], $foto['passivo']['voci'], $foto['costi_voci'], $foto['ricavi_voci']);
        $dare = (int) array_sum(array_column($tutteLeVoci, 'dare'));
        $avere = (int) array_sum(array_column($tutteLeVoci, 'avere'));

        return [
            [
                'id' => 'PD',
                'nome' => 'Partita doppia',
                'titolo' => 'Totale dare = totale avere, su tutte le scritture fino alla data',
                'sinistra' => $dare,
                'destra' => $avere,
                'esito' => $dare === $avere ? 'quadra' : 'non_quadra',
                'nota' => $dare === $avere
                    ? 'Ogni scrittura ha dare uguale ad avere: è la base di tutto il resto. Somma le scritture di tutti gli esercizi fino alla data, senza la chiusura di questo esercizio: il Libro Giornale conta le scritture di un esercizio solo, compresa la sua chiusura, e il suo totale è un altro numero. È la somma dei movimenti, non dei saldi: per questo è più grande della quadratura patrimoniale qui sotto, che somma i saldi dei conti.'
                    : 'Almeno una scrittura non è bilanciata al suo interno: differenza '.$fmt(abs($dare - $avere)).'.',
                'rimedio' => $dare === $avere ? null : 'Nel Libro Giornale la diagnosi dello sbilancio elenca le scritture non bilanciate, con il link a ciascuna.',
                'azione' => $dare === $avere ? null : 'libro-giornale',
            ],
            [
                'id' => 'R6',
                'nome' => 'Quadratura patrimoniale',
                'titolo' => $ricavi !== 0 ? 'Attività + Costi = Passività + Ricavi' : 'Attività + Costi = Passività',
                'sinistra' => $foto['attivo']['totale'] + $foto['costi'],
                'destra' => $foto['passivo']['totale'] + $ricavi,
                'esito' => $foto['quadra'] ? 'quadra' : 'non_quadra',
                'nota' => $foto['quadra']
                    ? 'Ogni valore in questi conti ha una contropartita.'
                    : ($lnc !== 0 && $lnc === $foto['sbilancio']
                        ? 'Lo sbilancio è esattamente la somma dei saldi di apertura non ancora registrati a giornale.'
                        : ($lnc !== 0
                            ? 'Una parte dello sbilancio sono saldi di apertura non registrati ('.$fmt($lnc).'); il resto è valore senza contropartita.'
                            : 'C\'è valore senza contropartita: una scrittura non quadra, o un saldo è entrato senza la sua contropartita.')),
                'rimedio' => $foto['quadra'] ? null
                    : ($lnc !== 0 && $lnc === $foto['sbilancio']
                        ? 'Registra a giornale i saldi di apertura delle casse: il Libro Giornale ha il pulsante che lo fa.'
                        : 'Apri la diagnosi dello sbilancio nel Libro Giornale: dice quale scrittura o quale saldo non torna.'),
                'azione' => $foto['quadra'] ? null : 'libro-giornale',
            ],
            [
                'id' => 'R7',
                'nome' => 'Raccordo fra cassa e competenza',
                'titolo' => 'Variazione della liquidità = risultato di gestione ± partite del raccordo',
                'sinistra' => $raccordo['variazione_liquidita'],
                'destra' => $raccordo['somma'],
                'esito' => $raccordo['quadra'] ? 'quadra' : 'non_quadra',
                'nota' => $raccordo['quadra']
                    ? 'La cassa si è mossa esattamente di quanto spiegano risultato, crediti e debiti.'
                    : 'Una scrittura dell\'esercizio non quadra (dare diverso da avere), oppure un conto ha una natura diversa da quella dichiarata.',
                'rimedio' => $raccordo['quadra'] ? null : 'Apri la diagnosi dello sbilancio nel Libro Giornale: trova la scrittura che non quadra.',
                'azione' => $raccordo['quadra'] ? null : 'libro-giornale',
            ],
            [
                'id' => 'R8',
                'nome' => 'Vincoli e casse fondo',
                // La forma è quella del fac-simile: «residuo vincolato ≤ liquidità disponibile». Non è
                // un'uguaglianza, e un fondo con più di quanto gli è vincolato non è un'anomalia: il
                // segno fra i due numeri è quello vero (`segno`), l'esito invece è per fondo — un
                // totale che copre non assolve il singolo fondo scoperto, e la nota lo dice.
                'titolo' => 'Vincoli dichiarati ≤ liquidità accantonata nei fondi',
                'sinistra' => $liquidita['vincolo_registrato'],
                'destra' => $liquidita['in_fondi'],
                'segno' => $liquidita['vincolo_registrato'] <= $liquidita['in_fondi'] ? '≤' : '>',
                'esito' => match ($liquidita['esito_r8']) { 'quadra' => 'quadra', 'scoperto' => 'non_quadra', default => 'segnalazione' },
                'nota' => match ($liquidita['esito_r8']) {
                    'scoperto' => 'Un fondo ha meno di quanto gli è stato assegnato come vincolo: mancano '.$fmt($liquidita['scoperto_fondi']).'.',
                    'non_accantonato' => $fmt($liquidita['vincolo_non_accantonato']).' dichiarati vincolati stanno nella liquidità libera, non in un fondo: il vincolo esiste, l\'accantonamento no.',
                    'segnalazione' => self::NOTA_VINCOLI_A_OGGI,
                    default => ($liquidita['niente_da_confrontare'] ?? false) ? self::FRASE_NIENTE_VINCOLI : ($liquidita['vincolo_registrato'] === 0
                        ? 'Nessun contributo è dichiarato vincolato: i fondi tengono '.$fmt($liquidita['in_fondi']).' senza vincoli da coprire.'
                        : 'Ogni euro dichiarato vincolato ha una cassa fondo che lo tiene.'),
                },
                'rimedio' => match ($liquidita['esito_r8']) {
                    'scoperto' => 'Accantona nel fondo con un giroconto dalla banca, o correggi il vincolo dichiarato nei contributi versati.',
                    'non_accantonato' => 'Se vuoi che il vincolo sia anche nei conti, accantona in una cassa fondo con un giroconto.',
                    default => null,
                },
                'azione' => in_array($liquidita['esito_r8'], ['scoperto', 'non_accantonato'], true) ? 'giroconti' : null,
                // Il perché in poche parole, accanto all'esito nel frontespizio del fascicolo.
                'breve' => $liquidita['esito_r8'] === 'segnalazione' ? 'per un esercizio finito il confronto non si fa' : null,
            ],
            [
                'id' => 'R2',
                'nome' => 'Liquidità e cassa',
                'titolo' => $lordiOltre === []
                    ? 'Liquidità della situazione = disponibilità finale delle entrate e uscite per cassa'
                    : 'Liquidità della situazione = disponibilità finale delle entrate e uscite per cassa, con le registrazioni oltre il confine al giorno della loro data',
                'sinistra' => $liquiditaFoto,
                'destra' => $finaliAlGiorno,
                'finale_riepilogo' => $finali,
                'esito' => $r2Torna ? 'quadra' : 'non_quadra',
                // Le righe senza la loro cassa, e con i due totali uguali il segno fra le cifre resta «=».
                // Con i totali uguali ma il controllo rosso, le due cifre non dicono che cosa non va: la riga in grande lo dice (anche nella stampa).
                ...($senzaCassa === [] ? [] : ['righe_senza_cassa' => $senzaCassa] + ($r2Totali ? ['segno' => '=', 'cifra_testo' => count($senzaCassa) === 1
                    ? '1 registrazione sulla cassa sbagliata ('.$fmt((int) array_sum(array_column($senzaCassa, 'importo'))).')'
                    : count($senzaCassa).' registrazioni sulla cassa sbagliata ('.$fmt((int) array_sum(array_column($senzaCassa, 'importo'))).')'] : [])),
                'nota' => trim(($oltreNelProspetto === [] ? '' : 'La disponibilità finale delle entrate e uscite per cassa è '.$fmt($finali).'; '.implode(' e ', $oltreNelProspetto)
                        .', fra entrate e uscite: vedi il controllo «Registrazioni oltre il confine dell\'esercizio». ')
                    .($senzaCassa === [] ? '' : self::fraseRigheSenzaCassa($senzaCassa, $fmt).' ')
                    .($r2Totali
                        ? self::FRASE_BANCA
                        : ($contiSenzaCassa !== 0
                            ? 'Un conto di liquidità ha movimenti ma nessuna cassa che lo rappresenti: le entrate e uscite per cassa non lo vedono.'
                            : ($fuoriDaOgniEsercizio
                                ? 'La liquidità della situazione (per data) e la disponibilità finale delle entrate e uscite per cassa (per esercizio) non contano le stesse righe di '
                                    .'cassa: vedi il controllo «Registrazioni oltre il confine dell\'esercizio». '.ControlliDelRendiconto::fraseFuoriDaOgniEsercizio($oltre['fuori_da_ogni_esercizio'])
                                : 'La liquidità della situazione (per data) e la disponibilità finale delle entrate e uscite per cassa (per esercizio) non contano le stesse righe di cassa, e la differenza non viene dalle registrazioni oltre il confine: una scrittura di cassa non torna, o una registrazione di un esercizio successivo ha una data che non è dopo la fine di questo (un anno scritto male).')))),
                'rimedio' => $r2Torna ? null
                    : ($r2Totali
                        ? self::RIMEDIO_RIGHE_SENZA_CASSA
                        : ($senzaCassa !== [] ? self::RIMEDIO_RIGHE_SENZA_CASSA.' ' : '').($contiSenzaCassa !== 0
                        // Coda 754 (1): nessuna pagina riaggancia una cassa a un conto; l'eliminazione ora storna l'apertura.
                        ? 'Di solito il conto è di una cassa eliminata con la sua apertura ancora a giornale, da una versione che non la stornava: oggi, '
                            .'eliminando una risorsa, il programma storna anche la sua apertura. Chi gestisce l\'installazione trova questi conti, con il saldo, '
                            .'con il comando «php artisan kondomanager:verifica-aperture-casse»; come sistemarli lo decide l\'amministratore.'
                        : ($fuoriDaOgniEsercizio
                            ? AnnoACavallo::RIMEDIO_FUORI
                            : 'Apri il Libro Giornale: la diagnosi dello sbilancio trova una scrittura che non quadra, e il registro di contabilità una riga di cassa senza la sua cassa. Una registrazione di un esercizio successivo con la data sbagliata la trovi nel Libro Giornale di quell\'esercizio, cercandola per data.'))),
                'azione' => $r2Torna ? null : ($contiSenzaCassa !== 0 ? 'casse' : ($fuoriDaOgniEsercizio ? 'esercizio' : 'libro-giornale')),
            ],
            [
                'id' => 'CN',
                'nome' => 'Casse reali sotto zero',
                'titolo' => 'Nessuna banca (con i fondi dentro) o cassa contanti sotto zero, in nessun giorno dell\'esercizio',
                'sinistra' => count($negative),
                'destra' => 0,
                // La banca si guarda con i fondi dentro, che sono parte dello stesso conto; la sua parte libera sotto zero è un avviso a parte.
                'liberi' => count($liberi),
                'esito' => $negative !== [] ? 'non_quadra' : ($liberi === [] ? 'quadra' : 'segnalazione'),
                'nota' => ($negative === []
                    ? ($liberi === [] ? 'Banca e contanti non sono mai scesi sotto zero, giorno per giorno.' : '')
                    : implode('; ', array_map(fn ($n) => $n['cassa'].' a '.$fmt($n['minimo']).($n['data'] ? ' il '.$dataIt($n['data']) : ''), $negative)).'. '
                        // La diagnosi più precisa che i dati permettono («Via delle Acacie», 12/09/2026):
                        // senza apertura e senza incassi non c'è un movimento da cercare nel registro di contabilità.
                        . ($cnSenzaApertura
                            ? ($negative[0]['entrate'] === 0
                                ? 'Questa cassa non ha un saldo di apertura e nessun incasso nell\'esercizio: i pagamenti sono usciti da un conto che, nella contabilità, era vuoto.'
                                : 'Questa cassa non ha un saldo di apertura: i pagamenti sono usciti prima che gli incassi registrati bastassero.')
                            : 'Un conto reale non può contenere meno di niente: manca un\'entrata, o un movimento è sulla cassa sbagliata.'))
                    .($liberi === [] ? '' : ($negative === [] ? '' : ' ').implode(' ', array_map(fn ($l) => self::fraseLiberoSottoZero($l['cassa'], $fmt($l['minimo']), $dataIt($l['data'])), $liberi))),
                'rimedio' => $negative === [] ? ($liberi === [] ? null : self::RIMEDIO_LIBERO_SOTTO_ZERO)
                    : ($cnSenzaApertura
                        ? 'Se a inizio esercizio c\'erano soldi sul conto, registra il saldo iniziale della cassa: è quello che manca. Se i condòmini hanno versato, registra gli incassi delle rate. Se il conto era davvero a zero e nessuno ha versato, quel pagamento non può essere uscito da qui: nel registro di contabilità spostalo sulla cassa giusta.'
                        : 'Apri il registro di contabilità su quella cassa e cerca il movimento intorno a quella data: registra l\'entrata mancante o spostalo sulla cassa giusta.'),
                'azione' => $negative === [] ? ($liberi === [] ? null : 'giroconti') : ($cnSenzaApertura ? 'cassa' : 'prima-nota'),
                'azione_parametro' => $negative === [] ? null : ($cnSenzaApertura ? (string) $negative[0]['cassa_id'] : $negative[0]['cassa']),
            ],
        ];
    }

    private function raggruppa(array $voci, string $lato): array
    {
        $gruppi = [];
        foreach ($voci as $v) {
            if ($lato === 'attivo' && $v['categoria'] === 'liquidita') {
                $chiave = 'Liquidità'; $ordine = 10;
            } elseif (isset(self::GRUPPI_PER_RUOLO[$v['ruolo']])) {
                $chiave = self::GRUPPI_PER_RUOLO[$v['ruolo']]['gruppo']; $ordine = self::GRUPPI_PER_RUOLO[$v['ruolo']]['ordine'];
            } else {
                $chiave = $lato === 'attivo' ? 'Altre attività' : 'Altre passività'; $ordine = 90;
            }
            $gruppi[$chiave] ??= ['gruppo' => $chiave, 'ordine' => $ordine, 'voci' => [], 'totale' => 0];
            $gruppi[$chiave]['voci'][] = $v;
            $gruppi[$chiave]['totale'] += $v['saldo'];
        }
        usort($gruppi, fn ($a, $b) => $a['ordine'] <=> $b['ordine']);

        return array_values($gruppi);
    }

    private function saldoPerRuolo(array $voci, string $ruolo): int
    {
        return $this->sommaSe($voci, fn ($v) => $v['ruolo'] === $ruolo);
    }

    private function sommaSe(array $voci, callable $cond): int
    {
        $s = 0;
        foreach ($voci as $v) {
            if ($cond($v)) {
                $s += (int) $v['saldo'];
            }
        }

        return $s;
    }
}
