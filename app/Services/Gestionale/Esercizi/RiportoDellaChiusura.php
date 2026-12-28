<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Actions\PianoRate\GenerateSaldiAction;
use App\Enums\NaturaGestione;
use App\Enums\RuoloAnagraficaImmobile;
use App\Enums\StatoPianoRate;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\Gestionale\Subentro;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Services\Gestionale\Accessori\PropostaInteressi;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\CifreDelRendiconto;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\Debiti\AccordiRientro;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\RisolutoreTitolari;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Il riporto del conguaglio nel nuovo esercizio, persona per persona, **senza scrivere niente** (1.13.0-beta.3, tappa 4a). Lo scrive
 * {@see ChiusuraDellEsercizio}, e la pagina dei passi mostrerà lo stesso oggetto nel riepilogo.
 *
 * **La formula**, per persona, unità e gestione d'origine:
 *
 *     riporto = conguaglio approvato − (chiesto oggi − chiesto nella versione) − già portato da un'altra chiusura + quote mai emesse
 *               + quote emesse e non pagate (solo con «nel saldo»)
 *
 * - Il conguaglio è quello della versione approvata (`VersioniDelRendiconto::perLaChiusura`), mai la lettura di oggi.
 * - «Chiesto» sono le quote dei piani, il già versato della persona che un piano ha tolto, e le spese di una sola unità chieste con un piano o un
 *   addebito. Dopo la versione si può ancora chiedere denaro (un addebito, il piano a saldo di un'opera finita): senza la differenza si chiederebbe due
 *   volte. Le coppie dei passaggi e la parte regolata fra le parti restano fuori: spostano una cifra fra due persone, non la chiedono.
 * - Le quote mai emesse il conguaglio le conta come già chieste, quindi tornano per intero, con il segno (decisioni 1184 e 1261). Le emesse e non pagate
 *   seguono la decisione 1183: restano sulle rate, o vanno nel saldo.
 *
 * - **L'acconto dove non ci sono quote** (Coda 1078, decisioni 1354 e 1358): ciò che resta di un acconto in una gestione che finisce con la chiusura non è nel
 *   conguaglio della versione. L'amministratore sceglie per ogni persona: «Nel conguaglio» lo porta nel saldo del nuovo esercizio a credito (la componente
 *   `acconto` della riga, in `totale` e mai in `conguaglio`, così il risultato dell'anno e la versione approvata restano quelli), «Resta un acconto» lo passa
 *   all'ordinaria del nuovo esercizio, dove la prima emissione propone di scalarlo ({@see ScrittureDiChiusura::degliAcconti()}).
 *
 * - **Le unità della stessa persona compensate** (Coda 1057, decisioni 1383, 1385, 1387): con la scelta dell'amministratore, dopo `doveVanno`, il credito di un'unità
 *   paga il debito di un'altra della stessa persona, con lo stesso ruolo; con la casella anche fra gestioni. La componente `compensato` entra nel `totale` e mai in
 *   `conguaglio`, come l'acconto ({@see CompensazioneDelleUnita}).
 *
 * - **Il conguaglio già scritto a mano** (Coda 1227, decisioni 1678 e 1706): un saldo scritto nel nuovo esercizio prima di «Approva il …», per esempio per
 *   emettere le prime rate, con «È già questo conguaglio» si toglie dal `totale`, e il riporto porta solo la differenza. La componente `gia_scritto` non entra
 *   mai in `conguaglio`, come l'acconto.
 *
 * Ciò che non si può riportare con una cifra sicura resta **fuori**, con il nome e il perché, e le sue rate non si toccano: si porta dopo, con «Riporta il
 * conguaglio» (decisione 1271 (3)). Ciò che deve scegliere l'amministratore e non ha scelto sta in `mancano`: con un elenco non vuoto il clic si ferma.
 */
final class RiportoDellaChiusura
{
    /** Il conguaglio di una gestione finita, che il nuovo esercizio non ha (decisione 1301). */
    public const CON_L_ORDINARIA = 'ordinaria';

    public const SULLA_SUA_GESTIONE = 'sua';

    /** Il riparto di cui il verbale non parla (decisione 1313): la frase di ciò che manca, e di chi rifiuta il clic. */
    public const FRASE_DEL_RIPARTO_NON_DETTO = 'Il verbale approva il rendiconto e non parla del riparto: scegli se riportare il conguaglio adesso o aspettare il riparto.';

    /** Le righe scritte a mano sul nuovo esercizio (decisione 1262). */
    public const TIENI = 'tieni';

    public const SOSTITUISCI = 'sostituisci';

    /** «È già questo conguaglio» (Coda 1227): il saldo a mano resta, e il riporto aggiunge solo la differenza. Vale anche con il saldo già in un piano. */
    public const GIA_QUESTO = 'gia';

    /** Perché una riga resta fuori dal riporto. */
    public const SENZA_CIFRA = 'senza_cifra';

    public const SENZA_UNITA = 'senza_unita';

    public const CAMBIO_DI_PERSONA = 'cambio_di_persona';

    public const VERSIONE_DI_PRIMA = 'versione_di_prima';

    public const GESTIONE_CAMBIATA = 'gestione_cambiata';

    public const PROPRIETARIO_FUORI = 'proprietario_fuori';

    /** Perché un saldo non lo prende nessun piano: la stagione ha già il suo, dell'esercizio chiuso; o il piano del nuovo esercizio non è più in bozza. */
    public const STAGIONE = 'stagione';

    public const PIANO_FERMO = 'piano_fermo';

    /** Che cosa diventa un acconto alla chiusura (Coda 1078): nel saldo del nuovo esercizio, o un acconto dell'ordinaria nuova. */
    public const ACCONTO_NEL_CONGUAGLIO = 'conguaglio';

    public const ACCONTO_RESTA = 'acconto';

    /** Le regole di una gestione (specifica 3.2). */
    private const FINITA = 'finita';

    private const STAGIONE_IN_CORSO = 'stagione_in_corso';

    private const OPERA_IN_CORSO = 'opera_in_corso';

    /** Le parti a zero di chi, con «Riporta il conguaglio», prende o lascia la sola rata rimasta fuori. */
    private const SENZA_CONGUAGLIO = ['conguaglio' => 0, 'chiesto_dopo' => 0, 'gia_portate' => 0, 'mai_emesse' => 0, 'personali' => [], 'quote_mai_emesse' => [], 'di_defunti' => [], 'agli_eredi' => 0];

    /** @var list<array<string,mixed>> le righe del riporto, una per persona, unità e gestione d'origine */
    public array $righe = [];

    /** @var list<array<string,mixed>> ciò che resta fuori, con il perché */
    public array $fuori = [];

    /** @var array<int, array{riportato:int, emessa:bool, rata_id:int, anagrafica_id:int}> le quote da segnare */
    public array $quote = [];

    /**
     * @var list<array{anagrafica_id:int, nome:string, unita:string, gestione:string, numero:int, scadenza:?string, residuo:int}> le rate emesse e non pagate che il clic può portare,
     *      una riga per rata: «Chi sono» del passo «Rate non pagate»
     */
    public array $elencoNonPagate = [];

    /**
     * I crediti che restano su una rata emessa di quest'anno (la parte versata in più, o un credito emesso e non usato): non entrano nel saldo (Coda 1086).
     *
     * @var list<array{anagrafica_id:int, nome:string, numero:int, credito:int}>
     */
    public array $creditiSulleRate = [];

    /** @var list<array<string,mixed>> gli inquilini senza rate, con la scelta che vale */
    public array $inquilini = [];

    /**
     * @var list<array{gestione_id:int, gestione:string, anagrafica_id:int, nome:string, immobile_id:?int, importo:int, data:?string, data_formattata:?string, quanti:int,
     *      senza_quote:bool, nel_rendiconto:bool, scelta:?string, ordinaria:?array{id:int, nome:string}}> gli acconti rimasti nelle gestioni che finiscono, con la scelta
     */
    public array $acconti = [];

    /** @var list<array<string,mixed>> gli accordi di rientro che coprono una rata da portare */
    public array $accordi = [];

    /** @var list<array<string,mixed>> le gestioni con un riporto che il nuovo esercizio non ha */
    public array $gestioniFinite = [];

    /** @var list<array<string,mixed>> le righe scritte a mano sul nuovo esercizio, dove il riporto scrive */
    public array $aMano = [];

    /** @var list<array{gestione_id:int, nome:string, perche:string, importo:int, persone:int}> i saldi che nessun piano prenderà da sé */
    public array $senzaPiano = [];

    /** @var array<int, int> le gestioni che il nuovo esercizio ha già (id => qualunque valore) */
    private array $gestioniDelNuovo = [];

    /** @var \Illuminate\Support\Collection<int, Subentro>|null le successioni che chiudono la posizione del defunto, lette una volta */
    private ?\Illuminate\Support\Collection $successioni = null;

    /** @var list<array{saldo_id:int, unita:string, importo:int}> i saldi scritti a mano sull'intera unità che non si sa dividere fra le persone: un avviso, non una scelta */
    public array $dellUnita = [];

    /**
     * @var list<array{saldo_id:int, nome:?string, unita:string, importo:int, conguaglio:int}> i saldi scritti a mano dove il conguaglio non porta niente: un avviso, non una
     *      scelta. `nome` è nullo per il saldo dell'intera unità; `conguaglio` è quello dell'anno, diverso da zero se è già stato chiesto o portato
     */
    public array $senzaConguaglio = [];

    /** @var list<array{gestione_id:int, nome:string}> le opere in corso: nessuna loro cifra si tocca */
    public array $inCorso = [];

    /** @var list<array{chiave:string, frase:string, quali:list<mixed>}> le scelte che mancano */
    public array $mancano = [];

    /** Le unità della stessa persona che si possono compensare, e che cosa ha scelto l'amministratore (Coda 1057): la carta «Persone con un credito e un debito». */
    public ?CompensazioneDelleUnita $compensazione = null;

    /** @var array<string,int> */
    public array $totali = ['conguaglio' => 0, 'chiesto_dopo' => 0, 'gia_portate' => 0, 'mai_emesse' => 0, 'non_pagate' => 0, 'acconto' => 0, 'riporto' => 0, 'da_decidere_non_pagate' => 0];

    /** @var array<int, array{nome:string, tipo:string, regola:string}> */
    private array $gestioni = [];

    /** @var array<int, array<int, array<int, array<string,mixed>>>> gestione => persona => unità => le parti */
    private array $parti = [];

    /** @var array<int, array<int, array<int, array{perche:string, frase:string}>>> gestione => persona => unità */
    private array $escluse = [];

    /** @var array<int, array<int, array{perche:string, frase:string}>> gestione => unità: fuori per tutte le persone dell'unità */
    private array $unitaEscluse = [];

    /** @var array<int, array{perche:string, frase:string}> la gestione intera */
    private array $gestioniEscluse = [];

    /** @var array<string, array<int,float>> unità, giorno e natura della gestione => i titolari di quel giorno */
    private array $titolari = [];

    /** @var array<int, string> persona => nome */
    private array $nomi = [];

    /** @var array<int, string> i nomi delle gestioni che il riporto non legge (le ordinarie del nuovo esercizio) */
    private array $altreGestioni = [];

    /** @var array<int, string> unità => etichetta */
    private array $unita = [];

    private function __construct(
        private readonly Esercizio $approvato,
        private readonly Esercizio $nuovo,
        private readonly array $versione,
        private readonly array $letto,
        private readonly array $scelte,
        private readonly string $oggi,
        private readonly ?array $solo,
    ) {}

    /**
     * @param  array<string,mixed>  $versione  `VersioniDelRendiconto::perLaChiusura()`
     * @param  array<string,mixed>  $letto  la lettura di oggi dello stesso esercizio (`ConguaglioDelRendiconto::leggi()`)
     * @param  array<string,mixed>  $scelte  `rate_non_pagate`, `rate_mai_emesse`, `inquilini` (lista), `gestioni` (id => scelta), `accordi` (id => scelta),
     *                                       `saldi` (id => scelta)
     * @param  array<string,bool>|null  $solo  «Riporta il conguaglio» delle righe rimaste fuori: le sole chiavi `gestione|persona|unità` o `gestione|*|unità`;
     *                                         `false` per chi ha già il suo conguaglio nel primo riporto, e a cui è rimasta fuori la sola rata
     */
    public static function calcola(Esercizio $approvato, Esercizio $nuovo, array $versione, array $letto, array $scelte, string $oggi, ?array $solo = null): self
    {
        $r = new self($approvato, $nuovo, $versione, $letto, $scelte, $oggi, $solo);
        $r->leggiLaVersione();
        $r->leSpesePersonali();
        $r->gliInquiliniSenzaRate();
        $r->ilChiestoDopo();
        $r->leRate();
        $r->gliErediDopoLaVersione();
        $r->leRighe();
        $r->gliAcconti();
        $r->doveVanno();
        $r->scritteAMano();
        $r->iSaldiSenzaConguaglio();
        $r->leUnitaCompensate();
        $r->ilRipartoNonDetto();
        $r->iSaldiSenzaUnPiano();
        $r->leDescrizioni();

        return $r;
    }

    /** La lettura di oggi su cui il riporto è calcolato: la pagina «Approva il …» la riusa per i controlli e per il confronto. @return array<string,mixed> */
    public function lettura(): array
    {
        return $this->letto;
    }

    /** Le scelte ci sono tutte, e il riporto si può scrivere. */
    public function siPuoScrivere(): bool
    {
        return $this->mancano === [];
    }

    /** L'uguaglianza che deve sempre tornare (specifica 3.4): le righe sono i conguagli riportati, più ciò che le quote portano. */
    public function torna(): bool
    {
        return array_sum(array_column($this->righe, 'totale')) === $this->conguagliRiportati() + array_sum(array_column($this->quote, 'riportato')) + $this->accontiRiportati() - $this->giaScritti();
    }

    /**
     * Quante persone ricevono qualcosa dal riporto: chi ha già tutto il conguaglio nel saldo scritto a mano (Coda 1227) non riceve niente dal clic.
     *
     * @param  list<array<string,mixed>>  $righe
     */
    public static function quantePersone(array $righe): int
    {
        return count(array_unique(array_map(fn (array $r) => (int) $r['anagrafica_id'],
            array_filter($righe, fn (array $r) => (int) ($r['gia_scritto'] ?? 0) === 0 || (int) $r['totale'] !== 0))));
    }

    /** Ciò che il nuovo esercizio ha già in un saldo scritto a mano, con la scelta «È già questo conguaglio» (Coda 1227): la componente `gia_scritto` delle righe. */
    public function giaScritti(): int
    {
        return (int) array_sum(array_column($this->righe, 'gia_scritto'));
    }

    /** Gli acconti che entrano nei saldi del nuovo esercizio, a credito (negativi): la componente `acconto` delle righe. */
    public function accontiRiportati(): int
    {
        return (int) array_sum(array_column($this->righe, 'acconto'));
    }

    /** I conguagli delle righe, senza ciò che è già stato chiesto dopo la versione o portato da un'altra chiusura. */
    public function conguagliRiportati(): int
    {
        return (int) (array_sum(array_column($this->righe, 'conguaglio')) - array_sum(array_column($this->righe, 'chiesto_dopo')) - array_sum(array_column($this->righe, 'gia_portate')));
    }

    /** @return array<int, list<int>> gestione => i piani delle opere che questo riporto ha contato, anche nati dopo la versione ({@see PianiDellOpera}) */
    public function pianiContati(): array
    {
        $opere = array_filter($this->gestioni, fn (array $g, int $id) => $g['regola'] === self::FINITA && ! isset($this->gestioniEscluse[$id])
            && ! isset($this->letto['gestioni'][$id]['non_calcolabile'])
            && NaturaGestione::daStringa($g['tipo']) === NaturaGestione::Straordinaria, ARRAY_FILTER_USE_BOTH);

        return array_intersect_key(CifreDelRendiconto::pianiContati($this->letto), $opere);
    }

    /**
     * Le gestioni della lettura di oggi, per il risultato dell'anno ({@see ScrittureDiChiusura::ilRisultato()}): gli esercizi e i piani che il conguaglio ha
     * contato, così il risultato usa gli stessi, le spese che ha letto e le quote già emesse.
     *
     * @return array<int, array{nome:string, esercizi:list<int>, piani:list<int>, in_corso:bool, spese:int, emesse:int}>
     */
    public function gestioniLette(): array
    {
        $emesse = fn (int $g) => collect($this->letto['persone'][$g] ?? [])->flatten(1)->sum(fn (array $x) => (int) ($x['b']['quote'] ?? 0) - (int) ($x['b']['di_cui_non_emesse'] ?? 0));

        return collect($this->letto['gestioni'] ?? [])->map(fn (array $g, int $id) => ['nome' => (string) $g['nome'], 'esercizi' => array_map('intval', $g['esercizi'] ?? [(int) $this->approvato->id]),
            'piani' => array_map('intval', $g['piani'] ?? []), 'in_corso' => ($g['in_corso'] ?? null) !== null,
            'spese' => (int) (array_sum($g['uscite'] ?? []) + array_sum($g['voci_ferme'] ?? [])), 'emesse' => (int) $emesse($id)])->all();
    }

    /**
     * Le cifre di una gestione nella versione approvata, per dire perché il risultato non è zero: i costi che aveva, quelli che nessuno paga, il già versato che
     * i piani hanno tolto dalle rate, e ciò che le righe rimaste fuori avrebbero portato sulle quote.
     *
     * @return array{costi:?int, di_nessuno:int, gia_versato:int, fuori:int} `costi` null: una versione che non li ha
     */
    public function dellaVersione(int $g): array
    {
        $gestione = collect($this->versione['conguaglio']['gestioni'])->first(fn (array $x) => (int) $x['gestione_id'] === $g);
        $voci = $gestione['per_voce'] ?? null;
        $righe = collect($this->versione['conguaglio']['righe'])->filter(fn (array $r) => (int) $r['gestione_id'] === $g)
            ->keyBy(fn (array $r) => (int) $r['anagrafica_id'] . '|' . (int) $r['immobile_id']);
        $fuori = 0;
        foreach ($this->fuori as $f) {
            $r = $righe[$f['anagrafica_id'] . '|' . $f['immobile_id']] ?? null;
            if ($f['gestione_id'] === $g && $f['perche'] !== self::PROPRIETARIO_FUORI && $r !== null) {
                // Chi non ha una cifra non ha nemmeno il totale delle sue quote: si somma qui.
                $b = $r['b'] ?? [];
                $fuori += (int) ($r['a'] ?? 0) - (int) ($b['totale'] ?? ((int) ($b['quote'] ?? 0) + (int) ($b['coppie'] ?? 0) + (int) ($b['regolato'] ?? 0) + (int) ($b['gia_versato_persona'] ?? 0)));
            }
        }

        return ['costi' => $voci === null ? null : (int) (array_sum(array_column($voci, 'uscite')) + array_sum(array_column($voci, 'voci_ferme'))),
            'di_nessuno' => (int) array_sum(array_column($voci ?? [], 'non_attribuite')),
            // Il già versato dell'unità è tolto dalle spese delle persone, quello della persona conta come una sua quota.
            'gia_versato' => (int) ($gestione['gia_versato_unita'] ?? 0) + (int) $righe->sum(fn (array $r) => (int) ($r['b']['gia_versato_persona'] ?? 0)), 'fuori' => $fuori];
    }

    // --- La versione approvata -------------------------------------------------------------------------------------------------------

    private function leggiLaVersione(): void
    {
        $c = $this->versione['conguaglio'];
        foreach ($c['gestioni'] as $g) {
            $gid = (int) $g['gestione_id'];
            $opera = NaturaGestione::daStringa($g['tipo'] ?? null) === NaturaGestione::Straordinaria;
            $regola = ($g['in_corso'] ?? null) === null ? self::FINITA : ($opera ? self::OPERA_IN_CORSO : self::STAGIONE_IN_CORSO);
            $this->gestioni[$gid] = ['nome' => (string) $g['nome'], 'tipo' => (string) $g['tipo'], 'regola' => $regola];
            // L'opera votata senza un conguaglio, perché mancava la delibera, che oggi ce l'ha: le rate del piano scritto dopo il voto sono quelle di quel conguaglio,
            // e toglierle da una cifra che la versione non ha le renderebbe a chi deve pagarle.
            if ($opera && $regola === self::FINITA && ($g['non_calcolabile'] ?? null) !== null && isset($this->letto['gestioni'][$gid]) && ($this->letto['gestioni'][$gid]['non_calcolabile'] ?? null) === null) {
                $this->gestioniEscluse[$gid] = ['perche' => self::GESTIONE_CAMBIATA, 'frase' => 'Nel rendiconto approvato il conguaglio di «' . $g['nome'] . '» non c\'era, perché mancava la data della '
                    . 'delibera, e adesso c\'è. Ferma una versione nuova.'];
            }
            if ($regola === self::OPERA_IN_CORSO && ($this->letto['gestioni'][$gid]['in_corso'] ?? null) === null) {
                // L'opera che la versione dava in corso e oggi è finita: il suo conguaglio c'è, e la versione non lo ha. Resta fuori con le sue righe.
                $this->gestioni[$gid]['regola'] = self::FINITA;
                $this->gestioniEscluse[$gid] = $this->cambiata($gid);
            } elseif ($regola === self::OPERA_IN_CORSO) {
                $this->inCorso[] = ['gestione_id' => $gid, 'nome' => (string) $g['nome']];
            }
        }
        foreach ($c['righe'] as $r) {
            $g = (int) $r['gestione_id'];
            if (($this->gestioni[$g]['regola'] ?? null) === self::OPERA_IN_CORSO) {
                continue;
            }
            $aid = (int) $r['anagrafica_id'];
            $iid = (int) $r['immobile_id'];
            $this->nomi[$aid] = (string) ($r['nome'] ?? '');
            $this->unita[$iid] = (string) ($r['unita'] ?? '');
            $p = &$this->parte($g, $aid, $iid);
            $p['spesa'] = (int) ($r['a'] ?? 0);
            $p['quote_versione'] = (int) ($r['b']['quote'] ?? 0) + (int) ($r['b']['gia_versato_persona'] ?? 0);
            $p['passato_nella_versione'] = (int) ($r['b']['agli_eredi'] ?? 0);
            if (($r['non_disponibile'] ?? null) !== null || $r['conguaglio'] === null) {
                $this->escludi($g, $aid, $iid, self::SENZA_CIFRA, (string) ($r['non_disponibile'] ?? 'La versione approvata non ha il suo conguaglio.'));
            } else {
                $p['conguaglio'] = (int) $r['conguaglio'];
            }
            unset($p);
        }
        foreach ($this->gestioni as $g => $gestione) {
            if ($gestione['regola'] !== self::OPERA_IN_CORSO && ! isset($this->gestioniEscluse[$g]) && $this->eCambiata($g)) {
                $this->gestioniEscluse[$g] = $this->cambiata($g);
            }
        }
    }

    /** @return array{perche:string, frase:string} */
    private function cambiata(int $g): array
    {
        return ['perche' => self::GESTIONE_CAMBIATA, 'frase' => 'Dopo la versione la gestione «' . $this->gestioni[$g]['nome'] . '» è cambiata (la data di fine, o '
            . 'l\'esercizio in cui finisce): il suo conguaglio non è più quello approvato. Ferma una versione nuova.'];
    }

    /**
     * Se oggi la gestione si legge in un altro modo rispetto alla versione: una stagione che la versione dava in corso e oggi è finita (l'opera si guarda in
     * `leggiLaVersione()`), o il contrario, o una gestione che l'esercizio non ha più. Il chiesto di oggi e quello della versione non si confrontano: la differenza darebbe un riporto
     * falso per tutti.
     */
    private function eCambiata(int $g): bool
    {
        $oggi = $this->letto['gestioni'][$g] ?? null;
        if ($oggi === null) {
            return true;
        }
        $inCorsoOggi = ($oggi['in_corso'] ?? null) !== null;
        if ($inCorsoOggi !== ($this->gestioni[$g]['regola'] === self::STAGIONE_IN_CORSO)) {
            return true;
        }
        if (! isset($oggi['finita_prima'])) {
            return false;
        }
        // Un'opera finita prima può avere le quote dei piani nati dopo il suo conguaglio (Coda 1038): è un'altra cosa rispetto alla versione solo se un piano che
        // la versione contava c'è ancora e oggi non lo conta questo esercizio. Una versione senza i numeri dei piani non aveva quote di un'opera finita prima.
        $piani = $this->versione['piani'][$g] ?? null;
        if ($piani !== null) {
            $persi = array_diff(array_map('intval', $piani), array_map('intval', $oggi['piani'] ?? []));

            return $persi !== [] && PianoRate::query()->whereIn('id', $persi)->exists();
        }
        foreach ($this->parti[$g] ?? [] as $perUnita) {
            foreach ($perUnita as $p) {
                if ($p['quote_versione'] !== 0) {
                    return true;
                }
            }
        }

        return false;
    }

    // --- Le spese di una sola unità ----------------------------------------------------------------------------------------------------

    /**
     * Le spese personali riga di fattura per riga di fattura (specifica 3.8): quanto la versione aveva da chiedere e quanto da allora è stato chiesto. Le
     * righe `da_altre_gestioni` prendono la gestione da cui vengono, così la scelta della 1301 si fa gestione per gestione.
     */
    private function leSpesePersonali(): void
    {
        $oggi = $this->personaliDiOggi();
        $elenchi = [];
        foreach ($this->versione['conguaglio']['righe'] as $r) {
            if (($this->gestioni[(int) $r['gestione_id']]['regola'] ?? null) !== self::OPERA_IN_CORSO) {
                $elenchi[] = [(int) $r['gestione_id'], $r];
            }
        }
        foreach ($this->versione['conguaglio']['da_altre_gestioni'] as $r) {
            $this->nomi[(int) $r['anagrafica_id']] ??= (string) ($r['nome'] ?? '');
            $this->unita[(int) $r['immobile_id']] ??= (string) ($r['unita'] ?? '');
            $elenchi[] = [null, $r];
        }

        $diVersione = [];
        $chiesteAllora = [];
        $daRicostruire = null;
        foreach ($elenchi as [$g, $r]) {
            $aid = (int) $r['anagrafica_id'];
            $iid = (int) $r['immobile_id'];
            $righe = $r['personali_righe'] ?? null;
            $chieste = $r['personali_chieste'] ?? null;
            if ($righe === null || $chieste === null) {
                // Una versione fermata prima della 1.13.0-beta.3 ha il totale e non le righe: si ricostruiscono, e se la somma non torna la riga resta fuori.
                $daRicostruire ??= $this->ricostruite($oggi);
                $dentro = fn (array $v) => $g === null ? ! isset($this->gestioni[$v['gestione_id']]) : $v['gestione_id'] === $g;
                $righe = array_values(array_filter($daRicostruire['righe'][$aid][$iid] ?? [], $dentro));
                $chieste = array_values(array_filter($daRicostruire['chieste'][$aid][$iid] ?? [], $dentro));
                if ((int) array_sum(array_column($righe, 'importo')) !== (int) $r['personali']) {
                    $this->escludi($g ?? 0, $aid, $iid, self::VERSIONE_DI_PRIMA, 'Le spese della sola unità (' . MoneyHelper::format((int) $r['personali'])
                        . ') nella versione ci sono in tutto e non una per una, e oggi non tornano: ferma una versione nuova e falla approvare.');
                    $p = &$this->parte($g ?? 0, $aid, $iid);
                    $p['conguaglio'] = $g === null ? (int) $r['conguaglio'] : $p['conguaglio'];
                    unset($p);

                    continue;
                }
            }
            foreach ($righe as $v) {
                $gestione = $g ?? (int) $v['gestione_id'];
                $p = &$this->parte($gestione, $aid, $iid);
                $p['personali'][(int) $v['riga_fattura_id']] = ['gestione_id' => (int) $v['gestione_id'], 'importo' => ($p['personali'][(int) $v['riga_fattura_id']]['importo'] ?? 0) + (int) $v['importo']];
                if ($g === null) {
                    $p['conguaglio'] += (int) $v['importo'];
                }
                unset($p);
                $diVersione[(int) $v['riga_fattura_id']] ??= [$gestione, (int) $v['gestione_id']];
            }
            foreach ($chieste as $v) {
                $diVersione[(int) $v['riga_fattura_id']] ??= [$g ?? (int) $v['gestione_id'], (int) $v['gestione_id']];
                $chiesteAllora[(int) $v['riga_fattura_id']][$iid][$aid] = ($chiesteAllora[(int) $v['riga_fattura_id']][$iid][$aid] ?? 0) + (int) $v['importo'];
            }
        }

        // Quanto è stato chiesto dopo la versione, sulle righe di fattura che la versione aveva già. Una fattura registrata dopo non è nel conguaglio
        // approvato: ciò che se ne chiede è in più, e nel nuovo esercizio il consuntivo la conta da sé.
        $diVersione += $this->delloStessoDocumento($diVersione, array_keys($oggi['chieste']));
        $dopo = [];
        foreach ($oggi['chieste'] as $riga => $perUnita) {
            foreach ($perUnita as $iid => $perPersona) {
                foreach ($perPersona as $aid => $importo) {
                    $dopo[$riga][$iid][$aid] = $importo;
                }
            }
        }
        foreach ($chiesteAllora as $riga => $perUnita) {
            foreach ($perUnita as $iid => $perPersona) {
                foreach ($perPersona as $aid => $importo) {
                    $dopo[$riga][$iid][$aid] = ($dopo[$riga][$iid][$aid] ?? 0) - $importo;
                }
            }
        }
        foreach ($dopo as $riga => $perUnita) {
            if (! isset($diVersione[$riga])) {
                continue;
            }
            [$gestione, $origine] = $diVersione[$riga];
            foreach ($perUnita as $iid => $perPersona) {
                $perPersona = array_filter($perPersona, fn (int $c) => $c !== 0);
                if ($perPersona !== [] && min($perPersona) < 0 && max($perPersona) > 0) {
                    $this->escludiLUnita($gestione, $iid, array_keys($perPersona));
                }
                foreach ($perPersona as $aid => $importo) {
                    $p = &$this->parte($gestione, $aid, $iid);
                    $p['chiesto_dopo'] += $importo;
                    $p['personali'][$riga] = ['gestione_id' => $origine, 'importo' => ($p['personali'][$riga]['importo'] ?? 0) - $importo];
                    unset($p);
                }
            }
        }
        $this->leGiaPortate();
    }

    /**
     * Ciò che un'altra chiusura ha già portato della stessa spesa, unità e persona, e che la versione conta ancora: si toglie, come se fosse stato chiesto dopo
     * la versione. Succede quando il riporto del 2026 arriva dopo l'approvazione del 2027 (riparto deciso dopo, riga rimasta fuori), e quando la versione
     * del 2027 è stata fermata prima del riporto del 2026. Una versione fermata dopo il riporto di un anno prima la spesa non la ha già più.
     */
    private function leGiaPortate(): void
    {
        $il = $this->versione['calcolato_il'] ?? null;
        $anniDopo = Esercizio::query()->where('condominio_id', $this->approvato->condominio_id)->whereDate('data_inizio', '>', substr((string) $this->approvato->data_fine, 0, 10))
            ->pluck('id')->flip()->all();
        $portate = [];
        foreach (ChiusuraEsercizio::valide()->where('stato', ChiusuraEsercizio::APPROVATA)->where('condominio_id', $this->approvato->condominio_id)
            ->where('esercizio_id', '!=', $this->approvato->id)->orderBy('id')->get() as $chiusura) {
            foreach ((array) ($chiusura->righe['persone'] ?? []) as $r) {
                if (! isset($anniDopo[$chiusura->esercizio_id]) && ($il === null || ($r['portata_il'] ?? '') <= $il)) {
                    continue;
                }
                foreach ((array) ($r['personali'] ?? []) as $v) {
                    $k = (int) $r['anagrafica_id'] . '|' . (int) $r['immobile_id'] . '|' . (int) $v['riga_fattura_id'];
                    $portate[$k] = ($portate[$k] ?? 0) + (int) $v['importo'];
                }
            }
        }
        if ($portate === []) {
            return;
        }
        foreach ($this->parti as $g => $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $iid => $x) {
                    foreach ($x['personali'] as $riga => $v) {
                        $k = $aid . '|' . $iid . '|' . $riga;
                        // Non più di ciò che la versione ha ancora da chiedere, e con il suo segno: la stessa riga può essere stata portata solo in parte.
                        $togli = $v['importo'] > 0 ? min($v['importo'], max(0, $portate[$k] ?? 0)) : max($v['importo'], min(0, $portate[$k] ?? 0));
                        if ($togli === 0) {
                            continue;
                        }
                        $portate[$k] -= $togli;
                        $p = &$this->parte((int) $g, (int) $aid, (int) $iid);
                        $p['gia_portate'] += $togli;
                        $p['personali'][$riga]['importo'] -= $togli;
                        unset($p);
                    }
                }
            }
        }
    }

    /**
     * Le spese personali nella lettura di oggi: ciò che non è chiesto (`righe`, persona => unità => elenco) e ciò che lo è (`chieste`, riga di fattura =>
     * unità => persona => centesimi), di tutte le gestioni.
     *
     * @return array{righe: array<int, array<int, list<array<string,int>>>>, chieste: array<int, array<int, array<int, int>>>, gestione: array<int,int>}
     */
    private function personaliDiOggi(): array
    {
        $esito = ['righe' => [], 'chieste' => [], 'gestione' => []];
        $prendi = function (int $aid, int $iid, array $righe, array $chieste) use (&$esito) {
            foreach ($righe as $v) {
                $esito['righe'][$aid][$iid][] = ['riga_fattura_id' => (int) $v['riga_fattura_id'], 'gestione_id' => (int) ($v['gestione_id'] ?? 0), 'importo' => (int) $v['importo']];
            }
            foreach ($chieste as $v) {
                $riga = (int) $v['riga_fattura_id'];
                $esito['chieste'][$riga][$iid][$aid] = ($esito['chieste'][$riga][$iid][$aid] ?? 0) + (int) $v['importo'];
                $esito['gestione'][$riga] = (int) ($v['gestione_id'] ?? 0);
            }
        };
        foreach ([...array_values($this->letto['persone']), $this->letto['da_altre_gestioni']['persone'] ?? []] as $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $iid => $x) {
                    $prendi((int) $aid, (int) $iid, $x['personali']['righe'] ?? [], $x['personali']['chieste'] ?? []);
                }
            }
        }
        foreach ($this->letto['personali_chieste'] ?? [] as $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $iid => $chieste) {
                    $prendi((int) $aid, (int) $iid, [], $chieste);
                }
            }
        }

        return $esito;
    }

    /**
     * Le righe personali com'erano il giorno della versione, per una versione che ne tiene solo il totale: quelle non chieste oggi, di fatture già registrate
     * allora, più ciò che è stato chiesto dopo (le righe del riparto scritte da un piano o da un addebito nati dopo).
     *
     * @return array{righe: array<int, array<int, list<array<string,int>>>>, chieste: array<int, array<int, list<array<string,int>>>>}
     */
    private function ricostruite(array $oggi): array
    {
        $il = $this->versione['calcolato_il'] ?? null;
        $ids = array_keys($oggi['chieste']);
        foreach ($oggi['righe'] as $perUnita) {
            foreach ($perUnita as $righe) {
                $ids = [...$ids, ...array_column($righe, 'riga_fattura_id')];
            }
        }
        $registrate = [];
        $chiesteDopo = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $gruppo) {
            $registrate += DB::table('righe_fattura as rf')->join('fatture_passive as fp', 'fp.id', '=', 'rf.fattura_passiva_id')->whereIn('rf.id', $gruppo)
                ->when($il !== null, fn ($q) => $q->where('fp.created_at', '<=', $il))->pluck('rf.id', 'rf.id')->all();
            foreach (DB::table('righe_riparto')->whereIn('riga_fattura_id', $gruppo)->where('tipo', \App\Models\Gestionale\RigaRiparto::TIPO_AD_PERSONAM)
                ->when($il !== null, fn ($q) => $q->where('created_at', '>', $il), fn ($q) => $q->whereRaw('1 = 0'))->whereNotNull('anagrafica_id')->whereNotNull('immobile_id')
                ->groupBy('riga_fattura_id', 'immobile_id', 'anagrafica_id')->selectRaw('riga_fattura_id, immobile_id, anagrafica_id, SUM(importo) as importo')->get() as $r) {
                $chiesteDopo[(int) $r->riga_fattura_id][(int) $r->immobile_id][(int) $r->anagrafica_id] = (int) $r->importo;
            }
        }
        $esito = ['righe' => [], 'chieste' => []];
        $somme = [];
        $gestione = $oggi['gestione'];
        foreach ($oggi['righe'] as $aid => $perUnita) {
            foreach ($perUnita as $iid => $righe) {
                foreach ($righe as $v) {
                    $gestione[$v['riga_fattura_id']] = $v['gestione_id'];
                    if (isset($registrate[$v['riga_fattura_id']])) {
                        $somme[$aid][$iid][$v['riga_fattura_id']] = ($somme[$aid][$iid][$v['riga_fattura_id']] ?? 0) + $v['importo'];
                    }
                }
            }
        }
        foreach ($chiesteDopo as $riga => $perUnita) {
            foreach ($perUnita as $iid => $perPersona) {
                foreach ($perPersona as $aid => $importo) {
                    if (isset($registrate[$riga], $oggi['chieste'][$riga][$iid][$aid])) {
                        $somme[$aid][$iid][$riga] = ($somme[$aid][$iid][$riga] ?? 0) + $importo;
                    }
                }
            }
        }
        foreach ($somme as $aid => $perUnita) {
            foreach ($perUnita as $iid => $perRiga) {
                foreach (array_filter($perRiga, fn (int $c) => $c !== 0) as $riga => $importo) {
                    $esito['righe'][$aid][$iid][] = ['riga_fattura_id' => $riga, 'gestione_id' => $gestione[$riga] ?? 0, 'importo' => $importo];
                }
            }
        }
        foreach ($oggi['chieste'] as $riga => $perUnita) {
            foreach ($perUnita as $iid => $perPersona) {
                foreach ($perPersona as $aid => $importo) {
                    $allora = $importo - ($chiesteDopo[$riga][$iid][$aid] ?? 0);
                    if ($allora !== 0 && isset($registrate[$riga])) {
                        $esito['chieste'][$aid][$iid][] = ['riga_fattura_id' => $riga, 'gestione_id' => $gestione[$riga] ?? 0, 'importo' => $allora];
                    }
                }
            }
        }

        return $esito;
    }

    /**
     * Le righe chieste oggi che la versione non nomina ma che sono dello stesso documento di una che nomina (la nota di credito che con la sua fattura fa una
     * cifra sola), se erano già registrate quel giorno: anche il loro chiesto è chiesto dopo.
     *
     * @param  array<int, array{0:int, 1:int}>  $diVersione
     * @param  list<int>  $chieste
     * @return array<int, array{0:int, 1:int}>
     */
    private function delloStessoDocumento(array $diVersione, array $chieste): array
    {
        $altre = array_values(array_diff($chieste, array_keys($diVersione)));
        $il = $this->versione['calcolato_il'] ?? null;
        if ($altre === [] || $diVersione === [] || $il === null) {
            return [];
        }
        $documenti = fn (array $ids, bool $primaDi) => DB::table('righe_fattura as rf')->join('fatture_passive as fp', 'fp.id', '=', 'rf.fattura_passiva_id')->whereIn('rf.id', $ids)
            ->when($primaDi, fn ($q) => $q->where('fp.created_at', '<=', $il))->selectRaw('rf.id, COALESCE(fp.fattura_rettificata_id, fp.id) as documento')->pluck('documento', 'id')->all();
        $noti = [];
        foreach ($documenti(array_keys($diVersione), false) as $riga => $documento) {
            $noti[(int) $documento] = $diVersione[(int) $riga];
        }
        $esito = [];
        foreach ($documenti($altre, true) as $riga => $documento) {
            if (isset($noti[(int) $documento])) {
                $esito[(int) $riga] = $noti[(int) $documento];
            }
        }

        return $esito;
    }

    // --- L'inquilino senza rate ----------------------------------------------------------------------------------------------------------

    /**
     * La scelta dell'inquilino senza rate può cambiare al clic, e il riporto la segue (decisione 1271 (1)): si tolgono le parti come le aveva la versione e si
     * rimettono come le vuole la scelta nuova. Il totale dell'unità non cambia. Una riga ancora «proposta» ferma il clic (decisione 1260).
     */
    private function gliInquiliniSenzaRate(): void
    {
        $salvate = SceltaInquilinoSenzaRate::dellEsercizio((int) $this->approvato->id);
        $date = [];
        foreach ($this->solo === null ? (array) ($this->scelte['inquilini'] ?? []) : [] as $s) {
            $date[(int) $s['gestione_id']][(int) $s['immobile_id']][(int) $s['anagrafica_id']] = $s;
        }
        $daDecidere = [];
        $ferme = [];
        foreach ($this->conduttori() as $x) {
            [$g, $iid, $aid] = [$x['gestione_id'], $x['immobile_id'], $x['anagrafica_id']];
            if ((int) array_sum($x['voci']) === 0 || ! $this->nelSolo($g, $aid, $iid)) {
                continue;
            }
            $salvata = $salvate[$g][$iid][$aid] ?? null;
            $data = $date[$g][$iid][$aid] ?? null;
            // Una scelta mandata che non è fra quelle possibili vale come nessuna: si chiede di nuovo, invece di prendere in silenzio quella salvata.
            $valida = $data !== null && in_array($data['scelta'] ?? null, SceltaInquilinoSenzaRate::SCELTE, true);
            $vale = $data !== null ? (! $valida ? null : ['scelta' => (string) $data['scelta'], 'importo' => isset($data['importo_inquilino']) ? (int) $data['importo_inquilino'] : null, 'nota' => $data['nota'] ?? null])
                : ($salvata !== null ? ['scelta' => (string) $salvata->scelta, 'importo' => $salvata->importo_inquilino, 'nota' => $salvata->nota] : null);
            // «Due importi» ha il segno della parte e non va oltre (Coda 1220). Un importo che non ci sta vale come non scritto: la scelta resta da fare. Con «Riporta il
            // conguaglio» delle sole righe rimaste fuori la scelta è quella già riportata, e non si tocca.
            $scritto = $vale['importo'] ?? null;
            if ($this->solo === null && $scritto !== null && $vale['scelta'] === SceltaInquilinoSenzaRate::DUE_IMPORTI) {
                $vale['importo'] = SceltaInquilinoSenzaRate::importoNellaParte((int) $scritto, (int) array_sum($x['voci']));
            }
            $this->inquilini[] = ['gestione_id' => $g, 'immobile_id' => $iid, 'anagrafica_id' => $aid, 'nome' => $this->nome($aid), 'unita' => $this->etichetta($iid),
                'parte' => (int) array_sum($x['voci']), 'della_versione' => $x['scelta'], 'si_cambia' => $x['si_cambia'], 'vale' => $vale,
                // Anche una scelta già salvata si riscrive, se il segno non era quello della parte: il consuntivo la rilegge da lì, e deve dire i saldi del riporto.
                'da_salvare' => $data !== null || ($vale['importo'] ?? null) !== $scritto,
                'a_chi' => array_map(fn (int $id) => $this->nome($id), array_map('intval', array_keys($x['pesi'])))];
            if ($vale === null) {
                $daDecidere[] = [$g, $aid, $iid];

                continue;
            }
            if ($vale['scelta'] === SceltaInquilinoSenzaRate::DUE_IMPORTI && $vale['importo'] === null) {
                $daDecidere[] = [$g, $aid, $iid];

                continue;
            }
            $prima = $x['di_allora'];
            $dopo = self::sommaLeParti(ConsuntivoPerPersona::dividiInquilinoSenzaRate($x['voci'], $x['pesi'], $vale['scelta'], $vale['importo']));
            // Quando la versione non dice com'era divisa la parte, si può solo tenere la scelta con cui il consuntivo si legge oggi.
            if ($prima === null ? $vale['scelta'] === $x['scelta'] && $dopo['inquilino'] === $x['importo'] : $prima == $dopo) {
                continue;
            }
            if (! $x['si_cambia']) {
                $ferme[] = [$g, $aid, $iid];

                continue;
            }
            foreach (array_unique([$aid, ...array_keys($prima['a_chi']), ...array_keys($dopo['a_chi'])]) as $chi) {
                $sposta = $chi === $aid ? $dopo['inquilino'] - $prima['inquilino'] : 0;
                $sposta += ($dopo['a_chi'][$chi] ?? 0) - ($prima['a_chi'][$chi] ?? 0);
                if ($sposta !== 0) {
                    $p = &$this->parte($g, (int) $chi, $iid);
                    $p['conguaglio'] += $sposta;
                    unset($p);
                }
            }
        }
        if ($daDecidere !== []) {
            $this->manca('inquilini', 'Scegli a chi si chiede la parte di chi è senza rate: ' . $this->elenco($daDecidere) . '.', $daDecidere);
        }
        if ($ferme !== []) {
            $this->manca('inquilini_fermi', 'La scelta di ' . $this->elenco($ferme) . ' non si può cambiare adesso, perché la versione approvata non dice come era divisa la sua parte '
                . 'o l\'unità ha un contributo già versato: lascia la scelta della versione, o ferma una versione nuova.', $ferme);
        }
    }

    /**
     * Gli inquilini senza rate com'erano divisi nella versione. Una versione di prima della 1.13.0-beta.3 non lo dice: se oggi ognuno dell'unità ha il
     * conguaglio approvato vale la divisione di oggi; altrimenti la scelta non si cambia.
     *
     * @return list<array<string,mixed>>
     */
    private function conduttori(): array
    {
        $esito = [];
        $daVersione = [];
        foreach ($this->versione['conguaglio']['gestioni'] as $g) {
            $gid = (int) $g['gestione_id'];
            if (! is_array($g['conduttori_senza_rate'] ?? null) || isset($this->gestioniEscluse[$gid])) {
                continue;
            }
            $daVersione[$gid] = true;
            foreach ($g['conduttori_senza_rate'] as $x) {
                $iid = (int) $x['immobile_id'];
                $esito[] = ['gestione_id' => $gid, 'immobile_id' => $iid, 'anagrafica_id' => (int) $x['anagrafica_id'], 'voci' => array_map('intval', (array) $x['voci']),
                    'pesi' => array_map('floatval', (array) $x['pesi']), 'scelta' => (string) $x['scelta'], 'importo' => (int) $x['importo_inquilino'], 'si_cambia' => ! $this->haUnContributo($gid, $iid),
                    'di_allora' => ['inquilino' => (int) $x['importo_inquilino'], 'a_chi' => array_filter(array_map('intval', (array) $x['a_chi']), fn (int $c) => $c !== 0)]];
            }
        }
        foreach ($this->letto['gestioni'] as $gid => $g) {
            if (isset($daVersione[$gid]) || ! isset($this->gestioni[$gid]) || isset($this->gestioniEscluse[$gid])) {
                continue;
            }
            foreach ($g['conduttori_senza_rate'] ?? [] as $iid => $perPersona) {
                $uguale = $this->conguagliDiOggi((int) $gid, (int) $iid) === $this->conguagliDellaVersione((int) $gid, (int) $iid);
                foreach ($perPersona as $aid => $x) {
                    $esito[] = ['gestione_id' => (int) $gid, 'immobile_id' => (int) $iid, 'anagrafica_id' => (int) $aid, 'voci' => array_map('intval', $x['voci']),
                        'pesi' => array_map('floatval', $x['pesi'] ?? []), 'scelta' => (string) $x['scelta'], 'importo' => (int) $x['importo_inquilino'], 'si_cambia' => $uguale && ! $this->haUnContributo((int) $gid, (int) $iid),
                        'di_allora' => $uguale ? ['inquilino' => (int) $x['importo_inquilino'], 'a_chi' => array_filter(array_map('intval', $x['a_chi']), fn (int $c) => $c !== 0)] : null];
                }
            }
        }

        return $esito;
    }

    /** Il già versato dell'unità si toglie dalla spesa di chi paga la voce: cambiare la divisione lo sposterebbe, e il totale per persona non sarebbe più quello del consuntivo. */
    private function haUnContributo(int $g, int $iid): bool
    {
        foreach ($this->letto['persone'][$g] ?? [] as $perUnita) {
            if ((int) ($perUnita[$iid]['gia_versato_unita'] ?? 0) !== 0) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int,int>|null persona => il conguaglio approvato sull'unità, senza gli zeri; null se a qualcuno manca */
    private function conguagliDellaVersione(int $g, int $iid): ?array
    {
        $cifre = [];
        foreach ($this->parti[$g] ?? [] as $aid => $perUnita) {
            if (isset($this->escluse[$g][$aid][$iid])) {
                return null;
            }
            $cifre[(int) $aid] = (int) ($perUnita[$iid]['conguaglio'] ?? 0);
        }

        return self::inOrdine($cifre);
    }

    /** @return array<int,int>|false persona => il conguaglio di oggi sull'unità, senza gli zeri; false se a qualcuno manca */
    private function conguagliDiOggi(int $g, int $iid): array|false
    {
        $cifre = [];
        foreach ($this->letto['persone'][$g] ?? [] as $aid => $perUnita) {
            if (isset($perUnita[$iid]) && $perUnita[$iid]['conguaglio'] === null) {
                return false;
            }
            $cifre[(int) $aid] = (int) ($perUnita[$iid]['conguaglio'] ?? 0);
        }

        return self::inOrdine($cifre);
    }

    /** @param array<int,int> $cifre @return array<int,int> */
    private static function inOrdine(array $cifre): array
    {
        $cifre = array_filter($cifre, fn (int $c) => $c !== 0);
        ksort($cifre);

        return $cifre;
    }

    /** @param array{inquilino: array<int,int>, a_chi: array<int, array<int,int>>} $divisa */
    private static function sommaLeParti(array $divisa): array
    {
        return ['inquilino' => (int) array_sum($divisa['inquilino']),
            'a_chi' => array_filter(array_map(fn (array $perVoce) => (int) array_sum($perVoce), $divisa['a_chi']), fn (int $c) => $c !== 0)];
    }

    // --- Il chiesto dopo la versione --------------------------------------------------------------------------------------------------------

    private function ilChiestoDopo(): void
    {
        foreach ($this->gestioni as $g => $gestione) {
            if ($gestione['regola'] !== self::FINITA || isset($this->gestioniEscluse[$g])) {
                continue;
            }
            $perUnita = [];
            $chiavi = [];
            foreach ([$this->parti[$g] ?? [], $this->letto['persone'][$g] ?? []] as $fonte) {
                foreach ($fonte as $aid => $sue) {
                    foreach ($sue as $iid => $_) {
                        $chiavi[(int) $iid][(int) $aid] = true;
                    }
                }
            }
            foreach ($chiavi as $iid => $persone) {
                foreach (array_keys($persone) as $aid) {
                    $b = $this->letto['persone'][$g][$aid][$iid]['b'] ?? [];
                    $dopo = (int) ($b['quote'] ?? 0) + (int) ($b['gia_versato_persona'] ?? 0) - (int) ($this->parti[$g][$aid][$iid]['quote_versione'] ?? 0);
                    if ($dopo !== 0) {
                        $perUnita[$iid][$aid] = $dopo;
                    }
                }
            }
            foreach ($perUnita as $iid => $perPersona) {
                // Su un'unità il chiesto di uno scende e quello di un altro sale: un piano rifatto dopo un passaggio. Di chi sia il conguaglio approvato la
                // differenza non lo dice, e la lettura di oggi sì.
                if (min($perPersona) < 0 && max($perPersona) > 0) {
                    $this->escludiLUnita($g, $iid, array_keys($perPersona));
                }
                foreach ($perPersona as $aid => $importo) {
                    $p = &$this->parte($g, $aid, $iid);
                    $p['chiesto_dopo'] += $importo;
                    unset($p);
                }
            }
        }
    }

    // --- Le rate -------------------------------------------------------------------------------------------------------------------------

    /**
     * Le quote che il clic può portare (specifica 3.2). Delle gestioni finite qui, le mai emesse e le emesse non pagate dei piani che il consuntivo conta; di
     * una stagione in corso solo le emesse; di un'opera in corso niente; dei piani che il consuntivo non conta (gli addebiti) le sole emesse. Restano sempre
     * sulla rata gli accessori (la loro entrata arriva alla voce solo quando si pagano) e i piani di un esercizio dopo quello approvato.
     */
    private function leRate(): void
    {
        $competenza = app(CompetenzaDelPiano::class);
        $contati = [];
        foreach ($this->gestioni as $g => $gestione) {
            foreach ($this->letto['gestioni'][$g]['piani'] ?? [] as $id) {
                $contati[(int) $id] = $gestione['regola'];
            }
        }
        $fine = substr((string) $this->approvato->data_fine, 0, 10);
        $piani = [];
        foreach (PianoRate::query()->where('condominio_id', $this->approvato->condominio_id)->orderBy('id')->get() as $piano) {
            $esercizio = $competenza->esercizioDelPiano($piano);
            if ($esercizio === null || substr((string) $esercizio->data_inizio, 0, 10) > $fine) {
                continue;
            }
            $g = (int) $piano->gestione_id;
            $regola = $contati[(int) $piano->id] ?? null;
            if (($this->gestioni[$g]['regola'] ?? null) === self::OPERA_IN_CORSO || ($regola === null && (int) $esercizio->id !== (int) $this->approvato->id)) {
                continue;
            }
            $piani[(int) $piano->id] = ['gestione_id' => $g, 'mai_emesse' => $regola === self::FINITA];
        }
        if ($piani === []) {
            return;
        }
        $rate = DB::table('rate')->whereIn('piano_rate_id', array_keys($piani))->get(['id', 'piano_rate_id', 'data_scadenza', 'numero_rata', 'descrizione'])->keyBy('id');
        $emesse = collect();
        foreach ($rate->keys()->chunk(500) as $gruppo) {
            foreach (RataQuote::query()->whereIn('rata_id', $gruppo->all())->whereNotNull('anagrafica_id')->whereNull('chiusura_id')->where('stato', '!=', 'annullata')
                ->orderBy('id')->get(['id', 'rata_id', 'anagrafica_id', 'immobile_id', 'importo', 'importo_pagato', 'tipo', 'stato', 'data_scadenza', 'scrittura_contabile_id', 'regole_calcolo']) as $q) {
                $piano = $piani[(int) $rate[$q->rata_id]->piano_rate_id];
                $resta = (int) $q->importo - (int) $q->importo_pagato;
                $g = $piano['gestione_id'];
                $aid = (int) $q->anagrafica_id;
                $iid = (int) $q->immobile_id;
                if ($q->tipo === RataQuote::TIPO_ACCESSORIO || ! $this->nelSolo($g, $aid, $iid)) {
                    continue;
                }
                if ($q->scrittura_contabile_id !== null) {
                    if ($resta > 0) {
                        $emesse->push($q);
                        $p = &$this->parte($g, $aid, $iid);
                        $p['da_pagare'] += $resta;
                        unset($p);
                    } elseif ($resta < 0) {
                        $this->creditiSulleRate[] = ['anagrafica_id' => $aid, 'nome' => $this->nome($aid), 'numero' => (int) $rate[$q->rata_id]->numero_rata, 'credito' => -$resta];
                    }
                } elseif ($piano['mai_emesse']) {
                    $p = &$this->parte($g, $aid, $iid);
                    $p['mai_emesse'] += $resta;
                    $p['quote_mai_emesse'][(int) $q->id] = ['riportato' => $resta, 'rata_id' => (int) $q->rata_id];
                    unset($p);
                }
            }
        }
        $this->leRateNonPagate($emesse, $rate, $piani);
    }

    /**
     * Le rate emesse e non pagate (decisione 1183): con «nel saldo» ognuna va nella riga della persona, tranne la parte che un accordo di rientro tiene sulla
     * rata (decisione 1302) e quella di un inquilino, che va ai proprietari del giorno della scadenza (decisione 1085 (2)).
     *
     * @param  Collection<int, RataQuote>  $emesse
     * @param  Collection<int, object>  $rate
     * @param  array<int, array{gestione_id:int, mai_emesse:bool}>  $piani
     */
    private function leRateNonPagate(Collection $emesse, Collection $rate, array $piani): void
    {
        $emesse = $emesse->filter(fn (RataQuote $q) => $this->fuoriPer($piani[(int) $rate[$q->rata_id]->piano_rate_id]['gestione_id'], (int) $q->anagrafica_id, (int) $q->immobile_id) === null)->values();
        $this->totali['da_decidere_non_pagate'] = (int) $emesse->sum(fn (RataQuote $q) => (int) $q->importo - (int) $q->importo_pagato);
        if ($emesse->isEmpty()) {
            return;
        }
        foreach ($emesse as $q) {
            $rata = $rate[$q->rata_id];
            $this->elencoNonPagate[] = ['anagrafica_id' => (int) $q->anagrafica_id, 'nome' => $this->nome((int) $q->anagrafica_id), 'unita' => $this->etichetta((int) $q->immobile_id),
                'gestione' => $this->nomeGestione($piani[(int) $rata->piano_rate_id]['gestione_id']), 'numero' => (int) $rata->numero_rata,
                'scadenza' => $q->data_scadenza !== null ? substr((string) $q->data_scadenza, 0, 10) : ($rata->data_scadenza !== null ? substr((string) $rata->data_scadenza, 0, 10) : null),
                'residuo' => (int) $q->importo - (int) $q->importo_pagato];
        }
        $scelta = $this->scelte['rate_non_pagate'] ?? null;
        if (! in_array($scelta, ChiusuraEsercizio::RATE_NON_PAGATE, true)) {
            $this->manca('rate_non_pagate', 'Ci sono rate emesse e non pagate per ' . MoneyHelper::format($this->totali['da_decidere_non_pagate'])
                . ': scegli se restano sulle loro rate o vanno nel saldo del nuovo esercizio.', [$this->totali['da_decidere_non_pagate']]);

            return;
        }
        if ($scelta === ChiusuraEsercizio::RESTANO) {
            return;
        }
        $ruoli = app(PropostaInteressi::class)->ruoliDelRiparto($emesse, $rate);
        $restaInAccordo = $this->restaNegliAccordi($emesse, $rate, $ruoli, $piani);
        foreach ($emesse as $q) {
            $aid = (int) $q->anagrafica_id;
            $iid = (int) $q->immobile_id;
            $rata = $rate[$q->rata_id];
            $g = $piani[(int) $rata->piano_rate_id]['gestione_id'];
            $porta = (int) $q->importo - (int) $q->importo_pagato;
            $k = $aid . '|' . AccordiRientro::chiave($q->rata_id, $q->immobile_id);
            $ferma = min($porta, $restaInAccordo[$k] ?? 0);
            $restaInAccordo[$k] = ($restaInAccordo[$k] ?? 0) - $ferma;
            $porta -= $ferma;
            if ($porta === 0) {
                continue;
            }
            $voce = ['riportato' => $porta, 'rata_id' => (int) $q->rata_id];
            $proprietari = $this->proprietariDi($q, $rata, $g, $ruoli);
            if ($proprietari === null) {
                $p = &$this->parte($g, $aid, $iid);
                $p['non_pagate'] += $porta;
                $p['quote_non_pagate'][(int) $q->id] = $voce;
                unset($p);

                continue;
            }
            // Un proprietario rimasto fuori dal riporto: la rata resta all'inquilino, o i suoi soldi finirebbero in una riga che non si sa fare.
            $senza = array_values(array_filter(array_keys($proprietari), fn (int $chi) => $this->fuoriPer($g, $chi, $iid) !== null));
            if ($senza !== []) {
                $frase = 'La rata resta a ' . $this->nome($aid) . ': andrebbe a ' . $this->nomiDi($senza) . ', che è fuori dal riporto.';
                // Un accordo che copre anche solo una rata rimasta ferma resta in vigore: chiuderlo farebbe ripartire i solleciti su quella rata.
                foreach ($this->accordi as $i => $a) {
                    if ($a['si_chiude'] && in_array($k, $a['chiavi'], true)) {
                        $this->accordi[$i]['si_chiude'] = false;
                        $frase .= ' Il suo accordo di rientro resta in vigore.';
                    }
                }
                $this->fuori[] = $this->voceFuori($g, $aid, $iid, self::PROPRIETARIO_FUORI, $frase, ['non_pagate' => $porta]);

                continue;
            }
            foreach ($this->dividi($porta, $proprietari) as $chi => $parte) {
                $p = &$this->parte($g, $chi, $iid);
                $p['non_pagate'] += $parte;
                $p['di_inquilini'][$aid] = ($p['di_inquilini'][$aid] ?? 0) + $parte;
                unset($p);
            }
            $this->quote[(int) $q->id] = $voce + ['emessa' => true, 'anagrafica_id' => $aid];
        }
    }

    /**
     * I proprietari a cui va la quota non pagata di un inquilino, con la loro quota di possesso; null se la quota non è di un inquilino, o se quel giorno l'unità non
     * aveva un titolare (allora resta a lui). Che sia dell'inquilino lo dice il ruolo della quota nel riparto, non la scadenza: chi è uscito il 30/06 può
     * avere una rata che scade il 15/07. Senza il registro del riparto vale il ruolo di quel giorno, o di sempre.
     *
     * @param  array<string,string>  $ruoli
     * @return array<int,float>|null
     */
    private function proprietariDi(RataQuote $q, object $rata, int $g, array $ruoli): ?array
    {
        $aid = (int) $q->anagrafica_id;
        $iid = (int) $q->immobile_id;
        $giorno = substr((string) ($q->getRawOriginal('data_scadenza') ?? $rata->data_scadenza), 0, 10);
        $ruolo = $ruoli[$aid . '|' . (int) $q->rata_id . '|' . $iid] ?? null;
        if ($ruolo === null ? ! $this->eraInquilino($aid, $iid, $giorno) : $ruolo !== 'inquilino') {
            return null;
        }
        $tipo = $this->gestioni[$g]['tipo'] ?? (string) DB::table('gestioni')->where('id', $g)->value('tipo');
        $chiave = $iid . '|' . $giorno . '|' . $tipo;
        $pesi = $this->titolari[$chiave] ??= app(ConsuntivoPerPersona::class)->titolariDiDirittoReale(app(RisolutoreTitolari::class), $iid, $giorno, ConsuntivoPerPersona::ordineDeiTitolari($tipo));
        unset($pesi[$aid]);

        return $pesi === [] ? null : $pesi;
    }

    /** @param array<int,float> $pesi @return array<int,int> */
    private function dividi(int $importo, array $pesi): array
    {
        return array_map('intval', count($pesi) === 1 ? [array_key_first($pesi) => $importo] : MoneyHelper::ripartisciPerQuote($importo, $pesi));
    }

    /** Il ruolo di una persona su un'unità, senza il registro del riparto: quello del giorno; se quel giorno non c'era, inquilino chi non ha mai avuto un diritto reale. */
    private function eraInquilino(int $aid, int $iid, string $giorno): bool
    {
        $righe = DB::table('anagrafica_immobile')->where('immobile_id', $iid)->where('anagrafica_id', $aid)->get(['tipologia', 'data_inizio', 'data_fine']);
        $quelGiorno = $righe->filter(fn ($r) => ($r->data_inizio === null || substr((string) $r->data_inizio, 0, 10) <= $giorno) && ($r->data_fine === null || substr((string) $r->data_fine, 0, 10) >= $giorno));
        $diOra = $quelGiorno->isNotEmpty() ? $quelGiorno : $righe;

        return $diOra->isNotEmpty() && $diOra->every(fn ($r) => $r->tipologia === RuoloAnagraficaImmobile::INQUILINO->value);
    }

    /**
     * Gli accordi di rientro in corso che coprono una rata da portare (decisione 1302), e quanto di ogni rata ci resta: con «restano» la parte nell'accordo,
     * meno ciò che un accessorio della stessa rata tiene già; con «nel saldo» niente, e l'accordo si chiude.
     *
     * @param  Collection<int, RataQuote>  $emesse
     * @param  Collection<int, object>  $rate
     * @param  array<string,string>  $ruoli
     * @return array<string,int> `persona|rata|unità` => centesimi che restano sulla rata
     */
    private function restaNegliAccordi(Collection $emesse, Collection $rate, array $ruoli, array $piani): array
    {
        $accordi = app(AccordiRientro::class);
        $inCorso = $accordi->inCorso((int) $this->approvato->condominio_id, $this->oggi, $emesse->pluck('anagrafica_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $resta = [];
        $senzaScelta = [];
        foreach ($inCorso as $aid => $suoi) {
            $coperte = $suoi->flatMap(fn ($a) => $a->rate->pluck('rata_id'))->map(fn ($id) => (int) $id)->unique()->values()->all();
            $residui = [];
            $accessori = [];
            foreach (RataQuote::query()->where('anagrafica_id', $aid)->whereIn('rata_id', $coperte)->whereNotNull('scrittura_contabile_id')->get(['id', 'rata_id', 'immobile_id', 'importo', 'importo_pagato', 'tipo']) as $q) {
                $k = AccordiRientro::chiave($q->rata_id, $q->immobile_id);
                $residuo = max(0, (int) $q->importo - (int) $q->importo_pagato);
                $residui[$k] ??= ['rata_id' => (int) $q->rata_id, 'immobile_id' => $q->immobile_id, 'residuo' => 0];
                $residui[$k]['residuo'] += $residuo;
                if ($q->tipo === RataQuote::TIPO_ACCESSORIO) {
                    $accessori[$k] = ($accessori[$k] ?? 0) + $residuo;
                }
            }
            $parti = $accordi->parti($suoi, array_values($residui), $this->oggi);
            $daPortare = $emesse->where('anagrafica_id', $aid)->keyBy(fn (RataQuote $q) => AccordiRientro::chiave($q->rata_id, $q->immobile_id));
            foreach ($suoi as $a) {
                $sue = array_filter($parti, fn (array $p) => $p['accordo_id'] === (int) $a->id && $p['in_accordo'] > 0);
                $toccate = array_intersect_key($sue, $daPortare->all());
                if ($toccate === []) {
                    continue;
                }
                $scelta = $this->scelte['accordi'][(int) $a->id] ?? null;
                $valida = in_array($scelta, ChiusuraEsercizio::RATE_NON_PAGATE, true);
                $aChi = [];
                foreach (array_keys($toccate) as $k) {
                    $q = $daPortare[$k];
                    $aChi += $this->proprietariDi($q, $rate[$q->rata_id], $piani[(int) $rate[$q->rata_id]->piano_rate_id]['gestione_id'], $ruoli) ?? [];
                }
                $this->accordi[] = ['accordo_id' => (int) $a->id, 'anagrafica_id' => (int) $aid, 'nome' => $this->nome((int) $aid), 'data_accordo' => $a->data_accordo->format('Y-m-d'),
                    'fino_al' => $a->fino_al->format('Y-m-d'), 'in_accordo' => (int) array_sum(array_column($toccate, 'in_accordo')),
                    'rate' => array_map(fn (string $k) => (int) explode('|', $k)[0], array_keys($toccate)), 'altre_rate' => array_map(fn (string $k) => (int) explode('|', $k)[0], array_keys(array_diff_key($sue, $toccate))),
                    'passa_a' => array_map(fn (int $id) => $this->nome($id), array_keys($aChi)), 'scelta' => $valida ? $scelta : null,
                    'si_chiude' => $scelta === ChiusuraEsercizio::NEL_SALDO, 'chiavi' => array_map(fn (string $k) => $aid . '|' . $k, array_keys($toccate))];
                if (! $valida) {
                    $senzaScelta[] = $a;
                }
                foreach ($toccate as $k => $parte) {
                    if ($scelta !== ChiusuraEsercizio::NEL_SALDO) {
                        $resta[$aid . '|' . $k] = max(0, $parte['in_accordo'] - ($accessori[$k] ?? 0));
                    }
                }
            }
        }
        if ($senzaScelta !== []) {
            $this->manca('accordi', 'Scegli che cosa fare delle rate in un accordo di rientro: ' . implode(', ', array_map(fn ($a) => $this->nome((int) $a->anagrafica_id) . ', accordo del '
                . $a->data_accordo->format('d/m/Y'), $senzaScelta)) . '. Restano sulla rata, o vanno nel saldo e l\'accordo si chiude.', array_map(fn ($a) => (int) $a->id, $senzaScelta));
        }

        return $resta;
    }

    // --- Chi è morto dopo la versione ----------------------------------------------------------------------------------------------------

    /**
     * Una successione con «Arretrato agli eredi» registrata fra la versione approvata e il clic: la versione ha ancora il conguaglio a nome del defunto, e la
     * sua posizione è già degli eredi (decisione 1664). Il conguaglio, senza ciò che è già stato chiesto o portato, passa agli eredi per quota come quello
     * delle successioni che la versione conosceva ({@see ConsuntivoPerPersona}); le sue rate non pagate restano nella sua riga, dove le chiudono le righe
     * dell'arretrato. Se la riga del defunto o di un erede è fuori non si sposta niente.
     */
    private function gliErediDopoLaVersione(): void
    {
        $calcolato = substr((string) ($this->versione['calcolato_il'] ?? ''), 0, 19);
        if ($calcolato === '') {
            return;
        }
        $successioni = $this->lePosizioniAgliEredi()->filter(fn (Subentro $s) => $s->created_at?->format('Y-m-d H:i:s') > $calcolato);
        foreach ($successioni as $s) {
            $defunto = (int) $s->anagrafica_uscente_id;
            $pesi = $s->pesiDegliEredi();
            foreach ($this->parti as $g => $perPersona) {
                foreach (array_intersect($s->unitaDelPassaggio(), array_keys($perPersona[$defunto] ?? [])) as $iid) {
                    $p = $this->parti[$g][$defunto][$iid];
                    $passa = $p['conguaglio'] - $p['chiesto_dopo'] - $p['gia_portate'];
                    if ($passa === 0 || ! $this->nelSolo($g, $defunto, $iid) || collect([$defunto, ...array_keys($pesi)])->contains(fn (int $chi) => ! $this->nelSolo($g, $chi, $iid) || $this->fuoriPer($g, $chi, $iid) !== null)) {
                        continue;
                    }
                    $this->parti[$g][$defunto][$iid]['conguaglio'] -= $passa;
                    $this->parti[$g][$defunto][$iid]['agli_eredi'] += $passa;
                    foreach (MoneyHelper::ripartisciPerQuote($passa, $pesi) as $erede => $parte) {
                        $sua = &$this->parte($g, (int) $erede, $iid);
                        $sua['conguaglio'] += $parte;
                        $sua['di_defunti'][$defunto] = ($sua['di_defunti'][$defunto] ?? 0) + $parte;
                        unset($sua);
                    }
                }
            }
        }
    }

    // --- Le righe ------------------------------------------------------------------------------------------------------------------------

    private function leRighe(): void
    {
        $maiEmesse = 0;
        ksort($this->parti);
        foreach ($this->parti as $g => $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $iid => $p) {
                    if (! $this->nelSolo($g, $aid, $iid)) {
                        // «Riporta il conguaglio» delle righe rimaste fuori: un proprietario già riportato prende qui la sola rata del suo inquilino.
                        if ($p['di_inquilini'] === []) {
                            continue;
                        }
                        $p = ['quote_non_pagate' => []] + self::SENZA_CONGUAGLIO + $p;
                    } elseif ($this->soloLaRata($g, $aid, $iid)) {
                        $p = self::SENZA_CONGUAGLIO + $p;
                    }
                    $fuori = $this->fuoriPer($g, $aid, $iid);
                    if ($fuori !== null) {
                        // Una riga che non ha niente da riportare non è «fuori»: non c'è niente da fare dopo.
                        if ($fuori['perche'] === self::SENZA_CIFRA || $p['conguaglio'] !== 0 || $p['chiesto_dopo'] !== 0 || $p['mai_emesse'] !== 0 || $p['da_pagare'] !== 0) {
                            $this->fuori[] = $this->voceFuori($g, $aid, $iid, $fuori['perche'], $fuori['frase'], ['spesa' => $p['spesa'],
                                'conguaglio' => $fuori['perche'] === self::SENZA_CIFRA ? null : $p['conguaglio'], 'mai_emesse' => $p['mai_emesse'], 'non_pagate' => $p['da_pagare']]);
                        }

                        continue;
                    }
                    $personali = [];
                    foreach ($p['personali'] as $riga => $v) {
                        if ($v['importo'] !== 0) {
                            $personali[] = ['riga_fattura_id' => (int) $riga, 'gestione_id' => $v['gestione_id'], 'importo' => $v['importo']];
                        }
                    }
                    $maiEmesse += count($p['quote_mai_emesse']);
                    foreach ($p['quote_mai_emesse'] as $id => $v) {
                        $this->quote[$id] = $v + ['emessa' => false, 'anagrafica_id' => $aid];
                    }
                    foreach ($p['quote_non_pagate'] as $id => $v) {
                        $this->quote[$id] = $v + ['emessa' => true, 'anagrafica_id' => $aid];
                    }
                    $totale = $p['conguaglio'] - $p['chiesto_dopo'] - $p['gia_portate'] + $p['mai_emesse'] + $p['non_pagate'];
                    if ($totale === 0 && $p['conguaglio'] === 0 && $p['chiesto_dopo'] === 0 && $p['gia_portate'] === 0 && $p['mai_emesse'] === 0 && $p['non_pagate'] === 0 && $p['agli_eredi'] === 0 && $personali === []
                        // Una rata mai emessa ma già versata non porta niente nel saldo, e la sua emissione nel giornale manca lo stesso.
                        && $p['quote_mai_emesse'] === []) {
                        continue;
                    }
                    $this->righe[] = [
                        'anagrafica_id' => $aid, 'immobile_id' => $iid, 'gestione_id' => $g, 'nome' => $this->nome($aid), 'unita' => $this->etichetta($iid), 'gestione' => $this->nomeGestione($g),
                        'conguaglio' => $p['conguaglio'], 'chiesto_dopo' => $p['chiesto_dopo'], 'gia_portate' => $p['gia_portate'], 'mai_emesse' => $p['mai_emesse'], 'non_pagate' => $p['non_pagate'],
                        'di_inquilini' => array_map(fn (int $chi) => ['anagrafica_id' => $chi, 'nome' => $this->nome($chi), 'importo' => $p['di_inquilini'][$chi]], array_keys($p['di_inquilini'])),
                        'quote' => [...array_keys($p['quote_mai_emesse']), ...array_keys($p['quote_non_pagate'])],
                        'personali' => $personali, 'acconto' => 0, 'compensato' => 0, 'compensato_con' => [], 'totale' => $totale, 'gestione_di_arrivo' => null, 'descrizione' => null, 'saldo_id' => null,
                    // Il conguaglio di una successione registrata dopo la versione, già dentro (o fuori da) `conguaglio`: di chi era, e quanto è passato agli eredi.
                    ] + ($p['di_defunti'] === [] ? [] : ['di_defunti' => array_map(fn (int $chi) => ['anagrafica_id' => $chi, 'nome' => $this->nome($chi), 'importo' => $p['di_defunti'][$chi]], array_keys($p['di_defunti']))])
                      + ($p['agli_eredi'] === 0 ? [] : ['agli_eredi' => $p['agli_eredi']]);
                }
            }
        }
        $daDire = array_filter($this->quote, fn (array $q) => ! $q['emessa'] && $q['riportato'] !== 0);
        if ($maiEmesse > 0 && $daDire !== [] && ($this->scelte['rate_mai_emesse'] ?? null) !== ChiusuraEsercizio::NEL_CONGUAGLIO) {
            $this->manca('rate_mai_emesse', 'Ci sono rate mai emesse per ' . MoneyHelper::format((int) array_sum(array_column($daDire, 'riportato')))
                . ': conferma che vanno nel conguaglio, o emettile prima.', array_keys($daDire));
        }
    }

    /**
     * Gli acconti rimasti nelle gestioni che finiscono con la chiusura (Coda 1078): senza quote, e anche di chi ha quote ma non li ha scalati. Non la parte «per
     * l'anno dopo», che ha già la sua strada. Si guardano solo con il primo riporto: con «Riporta il conguaglio» delle righe rimaste fuori l'acconto non c'è,
     * perché si scrive una volta sola. Una gestione rimasta fuori (cambiata dopo la versione) lascia il suo acconto dov'è.
     *
     * Con «Nel conguaglio» la componente `acconto` (negativa: è un credito) entra nel `totale` della riga della persona, o in una riga sua se non ne ha; non entra
     * in `conguaglio`, quindi né il risultato dell'anno né la versione approvata si spostano. Con «Resta un acconto» non c'è una riga: lo scrive il giornale.
     */
    private function gliAcconti(): void
    {
        if ($this->solo === null) {
            $this->leggiGliAcconti();
        }
        foreach ($this->righe as $r) {
            foreach (['conguaglio', 'chiesto_dopo', 'gia_portate', 'mai_emesse', 'non_pagate', 'acconto'] as $k) {
                $this->totali[$k] += $r[$k];
            }
            $this->totali['riporto'] += $r['totale'];
        }
    }

    private function leggiGliAcconti(): void
    {
        $finite = array_keys(array_filter($this->gestioni, fn (array $g, int $id) => $g['regola'] === self::FINITA && ! isset($this->gestioniEscluse[$id]), ARRAY_FILTER_USE_BOTH));
        if ($finite === []) {
            return;
        }
        $condominioId = (int) $this->approvato->condominio_id;
        $acconti = app(AccontiDellePersone::class);
        $ordinaria = AperturaDellEsercizio::primaOrdinaria($this->nuovo);
        $date = $this->quandoERegistrato($condominioId);
        $scelte = [];
        foreach ((array) ($this->scelte['acconti'] ?? []) as $s) {
            if (is_array($s) && isset($s['gestione_id'], $s['anagrafica_id'], $s['scelta'])) {
                $scelte[(int) $s['gestione_id'] . '|' . (int) $s['anagrafica_id']] = (string) $s['scelta'];
            }
        }
        $senzaScelta = [];
        foreach ($acconti->saldi($condominioId, null) as $aid => $perGestione) {
            foreach ($perGestione as $g => $l) {
                $importo = (int) $l['saldo'] - (int) ($l['anno_dopo'] ?? 0);
                if (! in_array($g, $finite, true) || $importo <= 0) {
                    continue;
                }
                $scelta = $scelte[$g . '|' . $aid] ?? null;
                // «Resta un acconto» ha bisogno di un'ordinaria nel nuovo esercizio, e non vale se l'acconto è già lì.
                $scelta = $scelta === self::ACCONTO_NEL_CONGUAGLIO || ($scelta === self::ACCONTO_RESTA && $ordinaria !== null) ? $scelta : null;
                $immobile = $l['immobile_id'] ?? null;
                $this->acconti[] = ['gestione_id' => (int) $g, 'gestione' => $this->nomeGestione((int) $g), 'anagrafica_id' => (int) $aid, 'nome' => $this->nome((int) $aid),
                    'immobile_id' => $immobile === null ? null : (int) $immobile, 'importo' => $importo, 'data' => $l['data'] ?? null,
                    'data_formattata' => ($l['data'] ?? null) === null ? null : \Carbon\CarbonImmutable::parse($l['data'])->format('d/m/Y'), 'quanti' => (int) ($l['quanti'] ?? 0),
                    'senza_quote' => $acconti->senzaQuote($condominioId, (int) $aid, (int) $g), 'nel_rendiconto' => $this->giaNelSuoSaldo((int) $g, (int) $aid, $date[$g . '|' . $aid] ?? null),
                    'scelta' => $scelta, 'ordinaria' => $ordinaria === null ? null : ['id' => (int) $ordinaria->id, 'nome' => (string) $ordinaria->nome]];
                if ($scelta === null) {
                    $senzaScelta[] = $g . '|' . $aid;
                } elseif ($scelta === self::ACCONTO_NEL_CONGUAGLIO) {
                    $this->nelSaldo((int) $g, (int) $aid, $immobile === null ? 0 : (int) $immobile, $importo);
                }
            }
        }
        usort($this->acconti, fn (array $a, array $b) => [$a['gestione_id'], mb_strtolower($a['nome'])] <=> [$b['gestione_id'], mb_strtolower($b['nome'])]);
        if ($senzaScelta !== []) {
            $this->manca('acconti', 'Scegli che cosa diventa ' . (count($senzaScelta) === 1 ? 'l\'acconto' : 'ognuno degli acconti') . ' rimasto in una gestione che finisce: va nel conguaglio, o resta un acconto '
                . AperturaDellEsercizio::detto($this->nuovo, 'del') . '.', $senzaScelta);
        }
    }

    /** L'acconto nel saldo del nuovo esercizio: la componente della riga della persona e dell'unità, che nasce se non c'è (un'unità 0 è una persona con più unità). */
    private function nelSaldo(int $g, int $aid, int $iid, int $importo): void
    {
        foreach ($this->righe as $i => $r) {
            if ($r['gestione_id'] === $g && $r['anagrafica_id'] === $aid && $r['immobile_id'] === $iid) {
                $this->righe[$i]['acconto'] -= $importo;
                $this->righe[$i]['totale'] -= $importo;

                return;
            }
        }
        $this->righe[] = ['acconto' => -$importo, 'totale' => -$importo] + $this->rigaVuota($g, $aid, $iid);
    }

    /** La riga del riporto di chi non ne ha una: tutte le componenti a zero. @return array<string,mixed> */
    private function rigaVuota(int $g, int $aid, int $iid): array
    {
        return ['anagrafica_id' => $aid, 'immobile_id' => $iid, 'gestione_id' => $g, 'nome' => $this->nome($aid), 'unita' => $this->etichetta($iid), 'gestione' => $this->nomeGestione($g),
            'conguaglio' => 0, 'chiesto_dopo' => 0, 'gia_portate' => 0, 'mai_emesse' => 0, 'non_pagate' => 0, 'di_inquilini' => [], 'quote' => [], 'personali' => [],
            'acconto' => 0, 'compensato' => 0, 'compensato_con' => [], 'totale' => 0, 'gestione_di_arrivo' => null, 'descrizione' => null, 'saldo_id' => null];
    }

    /**
     * Se l'acconto è già nel saldo del rendiconto approvato: la persona ha una riga in quella gestione, e il suo acconto è stato registrato prima che la versione
     * fosse calcolata (`calcolato_il`). Un acconto registrato dopo non c'è nella cifra che l'assemblea ha visto, e la frase della pagina non lo dice.
     *
     * @param  ?string  $registrato  l'ultima registrazione dell'acconto della persona in quella gestione, `Y-m-d H:i:s`
     */
    private function giaNelSuoSaldo(int $g, int $aid, ?string $registrato): bool
    {
        $calcolato = $this->versione['calcolato_il'] ?? null;
        if ($registrato === null || $calcolato === null) {
            return false;
        }
        $haLaRiga = collect($this->versione['conguaglio']['righe'])->contains(fn (array $r) => (int) $r['gestione_id'] === $g && (int) $r['anagrafica_id'] === $aid);

        return $haLaRiga && substr($registrato, 0, 19) <= substr((string) $calcolato, 0, 19);
    }

    /** @return array<string,string> `gestione|persona` => il momento in cui è stata registrata l'ultima riga dell'acconto, senza le scritture di chiusura */
    private function quandoERegistrato(int $condominioId): array
    {
        $righe = DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')->where('sc.condominio_id', $condominioId)->where('cc.ruolo', AccontiDellePersone::RUOLO)->whereNotNull('rs.anagrafica_id')->whereNull('sc.chiusura_id')
            ->groupBy('rs.anagrafica_id', 'sc.gestione_id')->select('rs.anagrafica_id', 'sc.gestione_id')->selectRaw('MAX(sc.created_at) as quando')->get();
        $esito = [];
        foreach ($righe as $r) {
            $esito[(int) $r->gestione_id . '|' . (int) $r->anagrafica_id] = (string) $r->quando;
        }

        return $esito;
    }

    /**
     * Dove va ogni riga (specifica 3.5): la stessa gestione se il nuovo esercizio la ha; altrimenti lo sceglie l'amministratore, gestione per gestione (decisione
     * 1301), se le strade sono due.
     */
    private function doveVanno(): void
    {
        $delNuovo = $this->gestioniDelNuovo = DB::table('esercizio_gestione')->where('esercizio_id', $this->nuovo->id)->pluck('gestione_id')->map(fn ($id) => (int) $id)->flip()->all();
        $ordinaria = AperturaDellEsercizio::primaOrdinaria($this->nuovo);
        $finite = [];
        foreach ($this->righe as $i => $r) {
            if (isset($delNuovo[$r['gestione_id']])) {
                $this->righe[$i]['gestione_di_arrivo'] = $r['gestione_id'];
            } elseif ($r['totale'] !== 0) {
                $finite[$r['gestione_id']][] = $i;
            }
        }
        $senzaScelta = [];
        foreach ($finite as $g => $indici) {
            $possibili = array_values(array_filter([$ordinaria === null ? null : self::CON_L_ORDINARIA, $g === 0 ? null : self::SULLA_SUA_GESTIONE]));
            $scelta = $this->scelte['gestioni'][$g] ?? null;
            // Con una strada sola non c'è una scelta da fare: è quella, e la carta dice perché (Coda 1082).
            $scelta = in_array($scelta, $possibili, true) ? $scelta : (count($possibili) === 1 ? $possibili[0] : null);
            $this->gestioniFinite[] = ['gestione_id' => $g, 'nome' => $this->nomeGestione($g), 'importo' => (int) array_sum(array_map(fn (int $i) => $this->righe[$i]['totale'], $indici)),
                'persone' => self::quantePersone(array_map(fn (int $i) => $this->righe[$i], $indici)), 'ordinaria' => $ordinaria === null ? null : ['id' => (int) $ordinaria->id, 'nome' => (string) $ordinaria->nome], 'possibili' => $possibili, 'scelta' => $scelta];
            if ($scelta === null) {
                $senzaScelta[] = $g;

                continue;
            }
            foreach ($indici as $i) {
                $this->righe[$i]['gestione_di_arrivo'] = $scelta === self::CON_L_ORDINARIA ? (int) $ordinaria->id : $g;
            }
        }
        // Registrazioni senza una gestione, e nel nuovo esercizio nessuna ordinaria: non c'è un posto, e la frase dice che cosa serve.
        if (in_array(0, $senzaScelta, true) && $ordinaria === null) {
            $this->manca('gestioni', 'Il conguaglio delle registrazioni senza una gestione può andare solo su un\'ordinaria, e ' . AperturaDellEsercizio::detto($this->nuovo, 'il')
                . ' non ce l\'ha: crea prima la gestione ordinaria ' . AperturaDellEsercizio::detto($this->nuovo, 'del') . '.', [0]);
            $senzaScelta = array_values(array_diff($senzaScelta, [0]));
        }
        if ($senzaScelta !== []) {
            $this->manca('gestioni', 'Il ' . AggancioDellaGestione::anni($this->nuovo) . ' non ha ' . implode(', ', array_map(fn (int $g) => '«' . $this->nomeGestione($g) . '»', $senzaScelta))
                . ': scegli se il suo conguaglio va con l\'ordinaria o resta sulla sua gestione.', $senzaScelta);
        }
    }

    /**
     * Le unità della stessa persona compensate (Coda 1057): dopo `doveVanno`, perché serve la gestione di arrivo, e dopo `scritteAMano`: un credito che la persona
     * ha già in un saldo scritto a mano non è più nel riporto, e non paga l'altra unità. Una divisione scritta che non torna ferma il clic.
     */
    private function leUnitaCompensate(): void
    {
        $giorno = $this->approvato->data_fine->format('Y-m-d');
        $this->compensazione = CompensazioneDelleUnita::calcola($this->righe, $this->scelte,
            fn (int $aid, int $iid) => $this->eraInquilino($aid, $iid, $giorno),
            fn (int $g) => $this->nomeGestione($g),
            fn (int $g) => ($this->gestioni[$g]['tipo'] ?? null) === 'straordinaria' && ($this->gestioni[$g]['regola'] ?? null) === self::FINITA,
            AggancioDellaGestione::anni($this->nuovo));
        foreach ($this->compensazione->errori as $e) {
            $this->manca('compensa', $e['frase'], [$e['anagrafica_id']]);
        }
    }

    /**
     * Le righe scritte a mano sul nuovo esercizio, nel posto di una riga del riporto (decisione 1262): si chiede riga per riga, senza una scelta già fatta.
     *
     * Le scelte sono tre. «È già questo conguaglio» toglie il saldo dal riporto, che porta la differenza; «Tieni» lascia il saldo e aggiunge il riporto;
     * «Sostituiscilo» toglie il saldo, e non si può se un piano rate o una successione l'hanno già usato: `perche` lo dice alla carta.
     *
     * Si chiede prima della compensazione (Coda 1057): un box il cui credito pagherebbe l'appartamento chiede lo stesso che cosa fare del suo saldo, altrimenti
     * il credito si userebbe due volte. E anche di una riga a zero perché il conguaglio a credito copre le rate portate: il saldo a mano lo conterebbe di nuovo.
     */
    private function scritteAMano(): void
    {
        // Due gestioni d'origine possono andare sulla stessa d'arrivo (una finita, «Con l'ordinaria»): il posto è uno, le righe due.
        $posti = [];
        foreach ($this->righe as $i => $r) {
            if ($r['gestione_di_arrivo'] !== null && ($r['totale'] !== 0 || $r['conguaglio'] - $r['chiesto_dopo'] - $r['gia_portate'] !== 0)) {
                $posti[$r['gestione_di_arrivo'] . '|' . $r['immobile_id'] . '|' . $r['anagrafica_id']][] = $i;
            }
        }
        $unita = [];
        foreach ($posti as $indici) {
            $r = $this->righe[$indici[0]];
            $unita[$r['gestione_di_arrivo'] . '|' . $r['immobile_id']] ??= $r;
        }
        $passati = $this->conguagliPassatiAgliEredi();
        [$diChiEredita, $ereditato] = $this->saldiDiChiEredita($passati);
        $posti += array_map(fn (array $x) => $this->righeDelPosto($x), $diChiEredita);
        // Il conguaglio di ogni posto, letto prima che una risposta lo cambi: senza le rate non pagate e l'acconto, che la carta non confronta con il saldo a mano,
        // e senza la parte ereditata, che si chiede nel posto del defunto.
        $conguagli = [];
        foreach (array_keys($posti + $passati) as $posto) {
            $conguagli[$posto] = (int) array_sum(array_map(fn (int $i) => $this->righe[$i]['totale'] - $this->righe[$i]['non_pagate'] - $this->righe[$i]['acconto'], $posti[$posto] ?? []))
                + (int) array_sum(array_column($passati[$posto] ?? [], 'importo')) - ($ereditato[$posto] ?? 0);
        }
        $senzaScelta = [];
        foreach (array_keys($conguagli) as $posto) {
            $indici = $posti[$posto] ?? [];
            $r = $indici === [] ? $passati[$posto][0] ?? $diChiEredita[$posto] : $this->righe[$indici[0]];
            foreach (Saldo::query()->postoOccupato((int) $this->nuovo->id, $r['gestione_di_arrivo'], $r['immobile_id'], $r['anagrafica_id'])->where('saldo_iniziale', '!=', 0)->orderBy('id')->get() as $s) {
                $importo = (int) $s->saldo_iniziale;
                [$scelta, $perche] = $this->sceltaDelSaldo($s);
                $conguaglio = $conguagli[$posto];
                $this->aMano[] = ['saldo_id' => (int) $s->id, 'anagrafica_id' => $r['anagrafica_id'], 'immobile_id' => $r['immobile_id'], 'nome' => $r['nome'], 'unita' => $r['unita'],
                    'importo' => $importo, 'descrizione' => $s->descrizione, 'conguaglio' => $conguaglio, 'differenza' => $conguaglio - $importo, 'si_sostituisce' => $perche === null, 'perche' => $perche, 'scelta' => $scelta, 'agli_eredi' => isset($passati[$posto])];
                if ($scelta === self::GIA_QUESTO && isset($passati[$posto])) {
                    $this->togliAgliEredi($passati[$posto], (int) $s->id, $importo);
                } elseif ($scelta === self::GIA_QUESTO) {
                    $this->togliIlGiaScritto($indici !== [] ? $indici : [$this->rigaDi($r)], (int) $s->id, $importo);
                } elseif ($scelta === null) {
                    $senzaScelta[(int) $s->id] = $r['nome'] . ' (' . ApprovazioneDellEsercizio::euroConMeno($importo) . ')';
                }
            }
        }
        $senzaScelta += $this->iSaldiDellUnita($unita, $passati);
        if ($senzaScelta !== []) {
            $this->manca('saldi', 'Sul ' . AggancioDellaGestione::anni($this->nuovo) . ' c\'è già un saldo scritto a mano per ' . implode(', ', $senzaScelta)
                . ': scegli se è già questo conguaglio, se tenerlo insieme al riporto o sostituirlo.', array_keys($senzaScelta));
        }
    }

    /**
     * I conguagli passati agli eredi con «Arretrato agli eredi» (decisione 1664), nel posto del defunto. Il saldo scritto a mano a nome suo si confronta con
     * questi, anche se la sua riga del riporto è a zero o non c'è. Il caso: Sarti ha un conguaglio 2026 di € 112,55, scritto a mano nel 2027; muore a gennaio e
     * la successione passa i € 112,55 a Dolci. Il conguaglio approvato è già di Dolci: senza la domanda Dolci lo avrebbe due volte, € 225,10.
     *
     * Solo dove tutti gli eredi portano la loro parte in questo riporto: se la riga di uno è fuori, non si toglie metà cifra.
     *
     * @return array<string, list<array{anagrafica_id:int, immobile_id:int, gestione_id:int, nome:string, unita:?string, gestione_di_arrivo:int, importo:int, eredi:list<int>}>>
     */
    private function conguagliPassatiAgliEredi(): array
    {
        $posti = [];
        foreach ($this->lePosizioniAgliEredi() as $s) {
            $defunto = (int) $s->anagrafica_uscente_id;
            foreach ($this->parti as $g => $perPersona) {
                foreach (array_intersect($s->unitaDelPassaggio(), array_keys($perPersona[$defunto] ?? [])) as $iid) {
                    // Il suo, senza ciò che aveva ricevuto da un defunto prima di lui: quello si guarda nel posto di chi l'aveva.
                    $p = $perPersona[$defunto][$iid];
                    $suo = $p['passato_nella_versione'] + $p['agli_eredi'] - (int) array_sum($p['di_defunti']);
                    $eredi = array_keys($this->fraGliEredi($defunto, (int) $iid, $suo));
                    if ($suo === 0 || in_array($defunto, $eredi, true) || collect($eredi)->contains(fn (int $chi) => ! $this->nelSolo($g, $chi, $iid) || $this->fuoriPer($g, $chi, $iid) !== null)) {
                        continue;
                    }
                    $arrivo = collect($this->righe)->first(fn (array $r) => $r['gestione_id'] === $g && $r['immobile_id'] === $iid && in_array($r['anagrafica_id'], $eredi, true))['gestione_di_arrivo']
                        ?? (isset($this->gestioniDelNuovo[$g]) ? $g : null);
                    if ($arrivo !== null) {
                        $posti[$arrivo . '|' . $iid . '|' . $defunto][$g] = ['anagrafica_id' => $defunto, 'immobile_id' => $iid, 'gestione_id' => $g, 'nome' => $this->nome($defunto),
                            'unita' => $this->etichetta($iid), 'gestione_di_arrivo' => $arrivo, 'importo' => $suo, 'eredi' => $eredi];
                    }
                }
            }
        }

        return array_map('array_values', $posti);
    }

    /** @return \Illuminate\Support\Collection<int, Subentro> */
    private function lePosizioniAgliEredi(): \Illuminate\Support\Collection
    {
        return $this->successioni ??= Subentro::conLaPosizioneAgliEredi((int) $this->approvato->condominio_id);
    }

    /**
     * Una cifra del defunto divisa fra i suoi eredi, per quota; se un erede è morto a sua volta, fra i suoi.
     *
     * @return array<int, int>  persona => centesimi
     */
    private function fraGliEredi(int $defunto, int $iid, int $importo): array
    {
        $parti = [$defunto => $importo];
        foreach ($this->lePosizioniAgliEredi() as $s) {
            $chi = (int) $s->anagrafica_uscente_id;
            if (! isset($parti[$chi]) || ! in_array($iid, $s->unitaDelPassaggio(), true)) {
                continue;
            }
            $sua = $parti[$chi];
            unset($parti[$chi]);
            foreach (MoneyHelper::ripartisciPerQuote($sua, $s->pesiDegliEredi()) as $erede => $parte) {
                $parti[(int) $erede] = ($parti[(int) $erede] ?? 0) + $parte;
            }
        }

        return $parti;
    }

    /**
     * «È già questo conguaglio» su un saldo del defunto: il conguaglio è già degli eredi, e la cifra esce dalle loro righe, per quota.
     *
     * @param  list<array<string,mixed>>  $passati  i conguagli di quel posto ({@see conguagliPassatiAgliEredi()})
     */
    private function togliAgliEredi(array $passati, int $saldoId, int $importo): void
    {
        $resta = $importo;
        foreach ($passati as $n => $x) {
            $parte = $n === array_key_last($passati) ? $resta : ($importo > 0 ? min($resta, max(0, $x['importo'])) : max($resta, min(0, $x['importo'])));
            $resta -= $parte;
            foreach ($this->fraGliEredi($x['anagrafica_id'], $x['immobile_id'], $parte) as $erede => $sua) {
                $this->togliIlGiaScritto([$this->rigaDi(['anagrafica_id' => $erede] + $x)], $saldoId, $sua);
            }
        }
    }

    /**
     * I saldi scritti a mano a nome di chi eredita, nel posto del conguaglio che riceve. Si chiedono anche se la sua riga è a zero, o non c'è. Il caso: Sarti e
     * Dolci hanno l'interno 1 a metà, e le rate del 2026 sono state chieste tutte a Sarti: il conguaglio di Sarti è − € 337,65, quello di Dolci € 337,65, e sono
     * scritti a mano nel 2027. Alla morte di Sarti eredita Dolci, e il suo conguaglio approvato diventa € 0,00. Chiedendo del solo saldo di Sarti, a Dolci
     * restavano da pagare € 337,65.
     *
     * La seconda cifra è ciò che la persona ha ereditato e che si chiede già nel posto del defunto, perché lì c'è un saldo scritto a mano: la sua carta confronta
     * il suo saldo con il suo conguaglio.
     *
     * @param  array<string, list<array<string,mixed>>>  $passati  {@see conguagliPassatiAgliEredi()}
     * @return array{0: array<string, array<string,mixed>>, 1: array<string,int>}
     */
    private function saldiDiChiEredita(array $passati): array
    {
        $aMano = fn (array $x, int $chi) => Saldo::query()->postoOccupato((int) $this->nuovo->id, $x['gestione_di_arrivo'], $x['immobile_id'], $chi)->where('saldo_iniziale', '!=', 0)->exists();
        $posti = $ereditato = [];
        foreach ($passati as $lista) {
            $delDefunto = $aMano($lista[0], $lista[0]['anagrafica_id']);
            foreach ($lista as $x) {
                foreach ($this->fraGliEredi($x['anagrafica_id'], $x['immobile_id'], $x['importo']) as $erede => $sua) {
                    $posto = $x['gestione_di_arrivo'] . '|' . $x['immobile_id'] . '|' . $erede;
                    $ereditato[$posto] = ($ereditato[$posto] ?? 0) + ($delDefunto ? $sua : 0);
                    if (! isset($posti[$posto]) && $aMano($x, $erede)) {
                        $posti[$posto] = ['anagrafica_id' => $erede, 'nome' => $this->nome($erede)] + $x;
                    }
                }
            }
        }

        return [$posti, $ereditato];
    }

    /** Le righe del riporto che vanno in un posto. @param array<string,mixed> $x @return list<int> */
    private function righeDelPosto(array $x): array
    {
        return array_keys(array_filter($this->righe, fn (array $r) => $r['gestione_di_arrivo'] === $x['gestione_di_arrivo'] && $r['immobile_id'] === $x['immobile_id'] && $r['anagrafica_id'] === $x['anagrafica_id']));
    }

    /**
     * La riga del riporto di quella persona, su quell'unità e quella gestione; se non c'è, nasce a zero: ciò che la persona aveva di suo e ciò che ha ereditato
     * si compensavano.
     *
     * @param  array<string,mixed>  $x
     */
    private function rigaDi(array $x): int
    {
        $i = array_key_first(array_filter($this->righe, fn (array $r) => $r['gestione_id'] === $x['gestione_id'] && $r['immobile_id'] === $x['immobile_id'] && $r['anagrafica_id'] === $x['anagrafica_id']));
        if ($i !== null) {
            return $i;
        }
        $this->righe[] = ['gestione_di_arrivo' => $x['gestione_di_arrivo']] + $this->rigaVuota($x['gestione_id'], $x['anagrafica_id'], $x['immobile_id']);

        return array_key_last($this->righe);
    }

    /**
     * La scelta fatta su un saldo scritto a mano, se vale, e perché non si sostituisce (null se si può).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function sceltaDelSaldo(Saldo $s): array
    {
        $perche = match (true) {
            $s->eBloccato() => 'è già in un piano rate che non si modifica più',
            $s->piano_rate_id !== null || $s->is_applicato => 'è già in un piano rate',
            $s->fraseFonteDellArretrato() !== null => 'una successione l\'ha usato per l\'arretrato',
            default => null,
        };
        $scelta = $this->scelte['saldi'][(int) $s->id] ?? null;

        return [in_array($scelta, [self::GIA_QUESTO, self::TIENI], true) || ($scelta === self::SOSTITUISCI && $perche === null) ? $scelta : null, $perche];
    }

    /**
     * I saldi scritti a mano sull'intera unità («Intero immobile (solidale)»), dove il riporto porta una riga: la stessa domanda di {@see scritteAMano()}, una
     * volta per unità (Coda 1257). Il caso: Ada e Dario hanno l'interno 1 a metà, il conguaglio del 2026 è € 98,03 e lo studio l'ha già scritto nel 2027
     * sull'unità. Con «È già questo conguaglio» escono € 49,02 dalla riga di Ada e € 49,01 da quella di Dario: la divisione è quella del piano rate
     * ({@see GenerateSaldiAction::quoteDeiSaldiDellUnita()}). Senza la domanda lo dovrebbero due volte.
     *
     * Si legge dopo i saldi delle persone: se uno di quelli è già il conguaglio, qui si confronta ciò che ne resta. Dove la cifra non si sa dividere (nessun
     * titolare), o la riga di una delle persone resta fuori dal riporto, la domanda non c'è: il riepilogo lo dice prima del clic, e non ferma.
     *
     * @param  array<string, array<string,mixed>>  $unita  `gestione|unità` => una riga del riporto di quell'unità
     * @param  array<string, list<array<string,mixed>>>  $passati  {@see conguagliPassatiAgliEredi()}
     * @return array<int, string>  i saldi senza una scelta: saldo => di chi è e quanto
     */
    private function iSaldiDellUnita(array $unita, array $passati): array
    {
        $saldi = [];
        foreach ($unita as $posto => $r) {
            foreach (Saldo::query()->postoOccupato((int) $this->nuovo->id, $r['gestione_di_arrivo'], $r['immobile_id'], null)->where('saldo_iniziale', '!=', 0)->orderBy('id')->get() as $s) {
                $saldi[(int) $s->id] = [$s, $r, $posto];
            }
        }
        $quote = $saldi === [] ? [] : app(GenerateSaldiAction::class)->quoteDeiSaldiDellUnita(array_column($saldi, 0));
        $senzaScelta = [];
        foreach ($saldi as $id => [$s, $r, $posto]) {
            $parti = [];
            foreach ($quote[$id] as $chi => $sua) {
                // La parte del defunto è degli eredi, se il suo conguaglio è passato a loro.
                foreach (isset($passati[$posto . '|' . $chi]) ? $this->fraGliEredi($chi, $r['immobile_id'], $sua) : [$chi => $sua] as $persona => $parte) {
                    $parti[$persona] = ($parti[$persona] ?? 0) + $parte;
                }
            }
            $importo = (int) $s->saldo_iniziale;
            $delPosto = fn (int $chi) => ['anagrafica_id' => $chi] + $r;
            $fuori = fn (int $chi) => $this->righeDelPosto($delPosto($chi)) === []
                && (! $this->nelSolo($r['gestione_id'], $chi, $r['immobile_id']) || $this->fuoriPer($r['gestione_id'], $chi, $r['immobile_id']) !== null);
            if ($parti === [] || collect(array_keys($parti))->contains($fuori)) {
                $this->dellUnita[] = ['saldo_id' => $id, 'unita' => $r['unita'], 'importo' => $importo];

                continue;
            }
            $divisione = [];
            foreach ($parti as $chi => $parte) {
                $righe = array_map(fn (int $i) => $this->righe[$i], $this->righeDelPosto($delPosto($chi)));
                $resta = (int) array_sum(array_map(fn (array $x) => $x['totale'] - $x['non_pagate'] - $x['acconto'], $righe));
                $divisione[] = ['anagrafica_id' => $chi, 'nome' => $this->nome($chi), 'importo' => $parte,
                    'conguaglio' => $resta + (int) array_sum(array_map(fn (array $x) => $x['gia_scritto'] ?? 0, $righe)), 'differenza' => $resta - $parte];
            }
            [$scelta, $perche] = $this->sceltaDelSaldo($s);
            $this->aMano[] = ['saldo_id' => $id, 'anagrafica_id' => null, 'immobile_id' => $r['immobile_id'], 'nome' => 'tutta l\'unità ' . $r['unita'], 'unita' => $r['unita'], 'importo' => $importo,
                'descrizione' => $s->descrizione, 'conguaglio' => (int) array_sum(array_column($divisione, 'conguaglio')), 'differenza' => (int) array_sum(array_column($divisione, 'differenza')),
                'si_sostituisce' => $perche === null, 'perche' => $perche, 'scelta' => $scelta, 'agli_eredi' => false, 'divisione' => $divisione];
            if ($scelta === null) {
                $senzaScelta[$id] = 'tutta l\'unità ' . $r['unita'] . ' (' . ApprovazioneDellEsercizio::euroConMeno($importo) . ')';
            } elseif ($scelta === self::GIA_QUESTO) {
                foreach ($parti as $chi => $parte) {
                    $indici = $this->righeDelPosto($delPosto($chi));
                    $this->togliIlGiaScritto($indici !== [] ? $indici : [$this->rigaDi($delPosto($chi))], $id, $parte);
                }
            }
        }

        return $senzaScelta;
    }

    /**
     * I saldi scritti a mano di chi dal riporto non riceve niente, e di cui {@see scritteAMano()} non chiede (decisione 1751). Il caso: Ada ha sul 2027 un saldo di
     * € 98,03, «Conguaglio 2026», scritto prima dell'ultima fattura; il conguaglio approvato è € 0,00. Senza una parola resta con € 98,03 da pagare. Può essere
     * giusto, un debito di prima, o un errore: lo dice il riepilogo prima del clic, e non ferma.
     *
     * Solo dove la versione approvata ha il conguaglio di quel posto: la persona (o qualcuno dell'unità) con una riga in una gestione che va lì. Chi è in «Resta
     * fuori» ha già la sua riga. Di una gestione finita, finché manca la scelta di dove va, non si sa se il conguaglio arriva nell'ordinaria: niente riga.
     */
    private function iSaldiSenzaConguaglio(): void
    {
        $ordinaria = AperturaDellEsercizio::primaOrdinaria($this->nuovo);
        $scelte = array_column($this->gestioniFinite, 'scelta', 'gestione_id');
        // posto => il conguaglio dell'anno; `*` al posto della persona è l'intera unità; nullo se una riga è fuori.
        $conguagli = [];
        $fuori = array_fill_keys(array_map(fn (array $f) => $f['gestione_id'] . '|' . $f['anagrafica_id'] . '|' . $f['immobile_id'], $this->fuori), true);
        foreach ($this->parti as $g => $perPersona) {
            $arrivo = isset($this->gestioniDelNuovo[$g]) || ($scelte[$g] ?? null) === self::SULLA_SUA_GESTIONE ? $g : $ordinaria?->id;
            $daScegliere = array_key_exists($g, $scelte) && $scelte[$g] === null;
            if ($arrivo === null) {
                continue;
            }
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $iid => $p) {
                    if (! $this->nelSolo($g, $aid, $iid)) {
                        continue;
                    }
                    foreach ([$aid, '*'] as $chi) {
                        $posto = (int) $arrivo . '|' . $iid . '|' . $chi;
                        $conguagli[$posto] = isset($fuori[$g . '|' . $aid . '|' . $iid]) || ($daScegliere && $p['conguaglio'] !== 0) || (array_key_exists($posto, $conguagli) && $conguagli[$posto] === null) ? null
                            : ($conguagli[$posto] ?? 0) + $p['conguaglio'];
                    }
                }
            }
        }
        $chiesti = [...array_column($this->aMano, 'saldo_id'), ...array_column($this->dellUnita, 'saldo_id')];
        foreach (Saldo::query()->where('esercizio_id', $this->nuovo->id)->where('condominio_id', $this->nuovo->condominio_id)->whereNotNull('immobile_id')->whereNull('fornitore_id')
            ->whereNull('subentro_id')->whereNull('passaggio_id')->whereNull('chiusura_id')->where('saldo_iniziale', '!=', 0)->whereNotIn('id', $chiesti)->orderBy('id')->get() as $s) {
            $conguaglio = $conguagli[(int) $s->gestione_id . '|' . (int) $s->immobile_id . '|' . ($s->anagrafica_id === null ? '*' : (int) $s->anagrafica_id)] ?? null;
            if ($conguaglio !== null) {
                $this->senzaConguaglio[] = ['saldo_id' => (int) $s->id, 'nome' => $s->anagrafica_id === null ? null : $this->nome((int) $s->anagrafica_id),
                    'unita' => $this->etichetta((int) $s->immobile_id), 'importo' => (int) $s->saldo_iniziale, 'conguaglio' => $conguaglio,
                    // Con più gestioni la riga dice quale: Ada può avere € 0,00 nell'Ordinaria e € 82,50 nel Riscaldamento.
                    'gestione' => count($this->parti) > 1 ? $this->nomeGestione((int) $s->gestione_id) : null];
            }
        }
    }

    /**
     * «È già questo conguaglio»: il saldo a mano esce dalle righe del suo posto, da ognuna per ciò che porta e il resto dall'ultima, così il riporto è la differenza.
     *
     * @param  list<int>  $indici  le righe del riporto che vanno in quel posto
     */
    private function togliIlGiaScritto(array $indici, int $saldoId, int $importo): void
    {
        $resta = $importo;
        foreach ($indici as $n => $i) {
            $totale = $this->righe[$i]['totale'];
            $parte = $n === array_key_last($indici) ? $resta : ($importo > 0 ? min($resta, max(0, $totale)) : max($resta, min(0, $totale)));
            if ($parte === 0) {
                continue;
            }
            $this->righe[$i]['gia_scritto'] = ($this->righe[$i]['gia_scritto'] ?? 0) + $parte;
            $this->righe[$i]['gia_scritti'][] = ['saldo_id' => $saldoId, 'importo' => $parte];
            $this->righe[$i]['totale'] -= $parte;
            $resta -= $parte;
        }
        $this->totali['riporto'] -= $importo;
    }

    /**
     * Il riparto di cui il verbale non parla (decisione 1313): senza la scelta «riporta» o «aspetta» il clic si ferma. Con il riparto «no» non si chiede niente:
     * il conguaglio aspetta la delibera.
     */
    private function ilRipartoNonDetto(): void
    {
        if (ChiusuraDellEsercizio::ripartoDi($this->versione) !== 'non_detto' || $this->solo !== null) {
            return;
        }
        if (! in_array($this->scelte['riparto'] ?? null, [ChiusuraDellEsercizio::RIPARTA, ChiusuraDellEsercizio::ASPETTA], true)) {
            $this->manca('riparto', self::FRASE_DEL_RIPARTO_NON_DETTO, []);
        }
    }

    /**
     * I saldi che nessun piano prenderà da sé: il riepilogo lo dice prima del clic, con la strada «Rendi incassabili questi saldi» della pagina dei saldi. Senza
     * l'avviso il debito resterebbe fermo, scritto e mai chiesto.
     */
    private function iSaldiSenzaUnPiano(): void
    {
        $competenza = app(CompetenzaDelPiano::class);
        $perGestione = [];
        foreach ($this->righe as $r) {
            if ($r['totale'] !== 0 && $r['gestione_di_arrivo'] !== null) {
                $perGestione[$r['gestione_di_arrivo']][] = $r;
            }
        }
        foreach ($perGestione as $g => $righe) {
            $delNuovo = PianoRate::query()->where('gestione_id', $g)->orderBy('id')->get()->filter(fn (PianoRate $p) => (int) $competenza->esercizioDelPiano($p)?->id === (int) $this->nuovo->id);
            $perche = match (true) {
                $delNuovo->contains(fn (PianoRate $p) => $p->stato === StatoPianoRate::BOZZA) => null,
                $delNuovo->isNotEmpty() => self::PIANO_FERMO,
                ($this->gestioni[$g]['regola'] ?? null) === self::STAGIONE_IN_CORSO => self::STAGIONE,
                default => null,
            };
            if ($perche !== null) {
                $this->senzaPiano[] = ['gestione_id' => (int) $g, 'nome' => $this->nomeGestione((int) $g), 'perche' => $perche, 'importo' => (int) array_sum(array_column($righe, 'totale')),
                    'persone' => self::quantePersone($righe)];
            }
        }
    }

    /** «Dal 2026: conguaglio € 100,00, rate non pagate € 200,00»; un credito con il meno davanti, «− € 78,00», come nelle pagine. Tagliata a 255 caratteri: MySQL rifiuta la riga intera, non la taglia. */
    private function leDescrizioni(): void
    {
        $anni = AggancioDellaGestione::anni($this->approvato);
        foreach ($this->righe as $i => $r) {
            $pezzi = [];
            $diDefunti = (int) array_sum(array_column($r['di_defunti'] ?? [], 'importo'));
            if ($r['conguaglio'] - $diDefunti !== 0) {
                $pezzi[] = 'conguaglio ' . ApprovazioneDellEsercizio::euroConMeno($r['conguaglio'] - $diDefunti);
            }
            foreach ($r['di_defunti'] ?? [] as $x) {
                $pezzi[] = 'conguaglio di ' . $x['nome'] . ' ' . ApprovazioneDellEsercizio::euroConMeno($x['importo']);
            }
            if ($r['chiesto_dopo'] !== 0) {
                $pezzi[] = ($r['chiesto_dopo'] > 0 ? 'già chiesto dopo il rendiconto ' : 'non più chiesto dopo il rendiconto ') . ApprovazioneDellEsercizio::euroConMeno(-$r['chiesto_dopo']);
            }
            if ($r['gia_portate'] !== 0) {
                $pezzi[] = 'già riportato con un altro esercizio ' . ApprovazioneDellEsercizio::euroConMeno(-$r['gia_portate']);
            }
            if ($r['mai_emesse'] !== 0) {
                $pezzi[] = 'rate mai emesse ' . ApprovazioneDellEsercizio::euroConMeno($r['mai_emesse']);
            }
            $diInquilini = (int) array_sum(array_column($r['di_inquilini'], 'importo'));
            if ($r['non_pagate'] - $diInquilini !== 0) {
                $pezzi[] = 'rate non pagate ' . ApprovazioneDellEsercizio::euroConMeno($r['non_pagate'] - $diInquilini);
            }
            foreach ($r['di_inquilini'] as $x) {
                $pezzi[] = 'rate non pagate di ' . $x['nome'] . ' ' . ApprovazioneDellEsercizio::euroConMeno($x['importo']);
            }
            if ($r['acconto'] !== 0) {
                $pezzi[] = 'acconto versato ' . ApprovazioneDellEsercizio::euroConMeno($r['acconto']);
            }
            if (($r['gia_scritto'] ?? 0) !== 0) {
                $pezzi[] = 'già scritto a mano nel ' . AggancioDellaGestione::anni($this->nuovo) . ' ' . ApprovazioneDellEsercizio::euroConMeno(-$r['gia_scritto']);
            }
            // Coda 1057: «credito del Box 3 − € 50,00», fra gestioni «credito dell'Ordinaria (Box 3) − € 50,00»; sull'unità che dà, «passato all'Appartamento 2 € 50,00».
            foreach ($r['compensato_con'] ?? [] as $x) {
                $pezzi[] = $x['importo'] < 0
                    ? 'credito ' . ($x['fra'] ? CompensazioneDelleUnita::con('di', $x['gestione'], true) . ' (' . $x['unita'] . ')' : CompensazioneDelleUnita::con('di', $x['unita'])) . ' ' . ApprovazioneDellEsercizio::euroConMeno($x['importo'])
                    : 'passato ' . ($x['fra'] ? CompensazioneDelleUnita::con('a', $x['gestione'], true) . ' (' . $x['unita'] . ')' : CompensazioneDelleUnita::con('a', $x['unita'])) . ' ' . ApprovazioneDellEsercizio::euroConMeno($x['importo']);
            }
            $dove = $r['gestione_di_arrivo'] !== null && $r['gestione_di_arrivo'] !== $r['gestione_id'] && $r['gestione_id'] !== 0 ? ', ' . $r['gestione'] : '';
            $this->righe[$i]['descrizione'] = mb_substr('Dal ' . $anni . $dove . ': ' . implode(', ', $pezzi), 0, 255);
        }
    }

    // --- Di servizio ----------------------------------------------------------------------------------------------------------------------

    /** @return array<string,mixed> per riferimento: la riga nasce la prima volta che qualcuno la nomina */
    private function &parte(int $g, int $aid, int $iid): array
    {
        if (! isset($this->parti[$g][$aid][$iid])) {
            $this->parti[$g][$aid][$iid] = ['spesa' => 0, 'conguaglio' => 0, 'quote_versione' => 0, 'chiesto_dopo' => 0, 'gia_portate' => 0, 'personali' => [], 'mai_emesse' => 0, 'da_pagare' => 0, 'non_pagate' => 0,
                'quote_mai_emesse' => [], 'quote_non_pagate' => [], 'di_inquilini' => [], 'di_defunti' => [], 'agli_eredi' => 0, 'passato_nella_versione' => 0];
        }

        return $this->parti[$g][$aid][$iid];
    }

    private function escludi(int $g, int $aid, int $iid, string $perche, string $frase): void
    {
        $this->escluse[$g][$aid][$iid] ??= ['perche' => $perche, 'frase' => $frase];
    }

    /** @param list<int> $persone chi ha la cifra cambiata, per la frase */
    private function escludiLUnita(int $g, int $iid, array $persone): void
    {
        $this->unitaEscluse[$g][$iid] ??= ['perche' => self::CAMBIO_DI_PERSONA, 'frase' => 'Dopo la versione approvata le rate di questa unità sono passate da una persona all\'altra ('
            . $this->nomiDi($persone) . '): la cifra giusta di ognuno è quella di oggi, e si porta con «Riporta il conguaglio».'];
    }

    /** @return array{perche:string, frase:string}|null */
    private function fuoriPer(int $g, int $aid, int $iid): ?array
    {
        if ($this->soloLaRata($g, $aid, $iid)) {
            return null;
        }
        if ($iid === 0) {
            return ['perche' => self::SENZA_UNITA, 'frase' => 'La riga non ha un\'unità: il suo conguaglio e le sue rate restano dove sono.'];
        }

        // Una riga «da altre gestioni» che non si ricostruisce sta sulla gestione 0: la persona resta fuori lì, e non sulle sue altre gestioni.
        return $this->gestioniEscluse[$g] ?? $this->unitaEscluse[$g][$iid] ?? $this->escluse[$g][$aid][$iid] ?? null;
    }

    /**
     * Con «Riporta il conguaglio» delle righe rimaste fuori si guardano solo quelle. Una riga «da altre gestioni» rimasta fuori non aveva una gestione
     * (la chiave è 0): vale per la gestione dove ora finisce, se la versione non ce l'ha.
     */
    private function nelSolo(int $g, int $aid, int $iid): bool
    {
        if ($this->solo !== null && ! isset($this->gestioni[$g]) && isset($this->solo['0|' . $aid . '|' . $iid])) {
            return true;
        }

        return $this->solo === null || isset($this->solo[$g . '|' . $aid . '|' . $iid]) || isset($this->solo[$g . '|*|' . $iid]) || isset($this->solo[$g . '|*|*']);
    }

    /** Il suo conguaglio è già nel primo riporto: fuori era rimasta la sola rata, perché il proprietario a cui va non aveva la cifra. */
    private function soloLaRata(int $g, int $aid, int $iid): bool
    {
        return ($this->solo[$g . '|' . $aid . '|' . $iid] ?? null) === false;
    }

    private function voceFuori(int $g, int $aid, int $iid, string $perche, string $frase, array $cifre): array
    {
        return ['anagrafica_id' => $aid, 'immobile_id' => $iid, 'gestione_id' => $g, 'nome' => $this->nome($aid), 'unita' => $this->etichetta($iid), 'gestione' => $this->nomeGestione($g),
            'perche' => $perche, 'frase' => $frase] + $cifre + ['spesa' => 0, 'conguaglio' => null, 'mai_emesse' => 0, 'non_pagate' => 0];
    }

    /** @param list<mixed> $quali */
    private function manca(string $chiave, string $frase, array $quali): void
    {
        $this->mancano[] = ['chiave' => $chiave, 'frase' => $frase, 'quali' => array_values($quali)];
    }

    private function nome(int $aid): string
    {
        if (($this->nomi[$aid] ?? '') === '') {
            $this->nomi[$aid] = (string) (Anagrafica::whereKey($aid)->value('nome') ?? '');
        }

        return $this->nomi[$aid];
    }

    private function etichetta(int $iid): string
    {
        if (($this->unita[$iid] ?? '') === '') {
            $this->unita[$iid] = $iid === 0 ? '' : (string) (Immobile::find($iid)?->etichetta ?? '');
        }

        return $this->unita[$iid];
    }

    private function nomeGestione(int $g): string
    {
        return $this->gestioni[$g]['nome'] ?? ($g === 0 ? 'Altre gestioni' : ($this->altreGestioni[$g] ??= (string) (DB::table('gestioni')->where('id', $g)->value('nome') ?? '')));
    }

    /** @param list<int> $persone */
    private function nomiDi(array $persone): string
    {
        $nomi = array_map(fn (int $id) => $this->nome($id), array_values($persone));
        $ultimo = array_pop($nomi);

        return $nomi === [] ? (string) $ultimo : implode(', ', $nomi) . ' e ' . $ultimo;
    }

    /** @param list<array{0:int,1:int,2:int}> $chiavi gestione, persona, unità */
    private function elenco(array $chiavi): string
    {
        return implode(', ', array_map(fn (array $k) => $this->nome($k[1]) . ', ' . $this->etichetta($k[2]), $chiavi));
    }
}
