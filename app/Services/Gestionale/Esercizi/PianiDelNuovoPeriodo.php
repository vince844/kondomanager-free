<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use App\Services\CalcoloQuoteService;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\StagioneDelPiano;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * I piani rate al clic di «Apri il 2027» (decisione 1126). Un piano dell'esercizio uscente con **tutte le rate nel periodo del nuovo** passa nel nuovo
 * (`piani_rate.esercizio_id`), con le sue emissioni e le loro catene, nella stessa transazione e nello stesso gesto delle registrazioni
 * (`RegistrazioniDelNuovoPeriodo`), se:
 * 1. l'amministratore lo lascia fra quelli che passano al passo 5 (di partenza passano tutti);
 * 2. nessun motivo lo tiene nel vecchio (`motivo`, nell'ordine);
 * 3. il ricalcolo in prova con il periodo del nuovo dà le stesse quote, persona per persona e unità per unità (`ricalcolo`).
 * Altrimenti resta nel vecchio con le sue emissioni, e la pagina dice perché prima del clic.
 *
 * IL PIANO CANDIDATO. `piani_rate.condominio_id` = condominio, `esercizio_id` = uscente, almeno una rata, e ogni scadenza dentro il periodo del nuovo. Per
 * la pagina, che le date del nuovo le può cambiare, i candidati «larghi» sono quelli con tutte le scadenze dopo la fine dell'uscente. Il piano degli
 * addebiti a singole persone non è candidato: non si ricalcola, e nel dubbio resta.
 *
 * LA CATENA. Le registrazioni delle sue emissioni (`rate_quote.scrittura_contabile_id`) e quelle di competenza delle sue fatture (`piano_rate_fatture`), con
 * ciò che le lega (`RegistrazioniDelNuovoPeriodo::chiusura`): figlie, storni, fatture, note, deleghe. Gli incassi non ne fanno parte: seguono la loro data.
 * Due piani con un pezzo di catena in comune passano insieme o restano insieme.
 *
 * IL RICALCOLO IN PROVA. Lo stesso motore, in sola lettura, due volte, a parità di tutto il resto: con l'esercizio del piano e come se il piano fosse del
 * nuovo (`CompetenzaDelPiano::comeSeFosseIn`: anche il già versato e le voci impegnate dagli altri piani dipendono dall'esercizio del piano). Il confronto
 * è fra i due ricalcoli, non con le quote salvate: dice solo ciò che cambia spostando il piano (decisione 1108). Se il motore lancia, il piano resta.
 */
final class PianiDelNuovoPeriodo
{
    public const NON_SCELTO = 'non_scelto';

    public const INSIEME = 'insieme';

    public const QUOTE = 'quote';

    public const PASSAGGIO = 'passaggio';

    public const SALDI_SENZA_PIANO = 'saldi_senza_piano';

    public const CREDITI_RESIDUI = 'crediti_residui';

    /** Un piano della catena non è un candidato (una rata nel vecchio, o un'emissione di cui non si trova il piano): non passa, e questo con lui. */
    public const PIANO_CHE_RESTA = 'piano_che_resta';

    /** Il piano chiede voci tecniche (spese fuori preventivo, ripianamento): restano nel loro anno. */
    public const VOCI_TECNICHE = 'voci_tecniche';

    /** Nella gestione del piano c'è un altro piano senza le voci scritte: spostando questo, le sue quote cambierebbero. */
    public const SENZA_VOCI = 'senza_voci';

    /** Il piano è di una stagione a cavallo di due esercizi che non è finita: segue la sua gestione e resta dov'è (Coda 984, scettico M11). */
    public const STAGIONE_IN_CORSO = 'stagione_in_corso';

    /** Spostato nel nuovo, il piano sforerebbe il tetto di una voce. */
    public const TETTO = 'tetto';

    /** Con «Parti vuoto» le voci che il piano legge senza una cifra ripartirebbero da zero. */
    public const PREVENTIVO_VUOTO = 'preventivo_vuoto';

    private const BLOCCO = 400;

    /** I ricalcoli in prova già fatti in questa richiesta: `piano|uscente|dal|al` => esito. @var array<string, array{uguali: bool, frase: ?string}> */
    private array $memoria = [];

    /** Quante persone nomina la frase delle quote. */
    private const PERSONE_NELLA_FRASE = 3;

    public function __construct(private readonly RegistrazioniDelNuovoPeriodo $registrazioni)
    {
    }

    /** Il clic ricalcola sempre da capo: ciò che la pagina ha letto prima può essere cambiato. */
    public function svuotaLaMemoria(): void
    {
        $this->memoria = [];
    }

    // --- I candidati -------------------------------------------------------------------------------------------------------------------------

    /**
     * I piani che il clic può portare nel nuovo, per id: cifre, catena e motivo fisso (`prima`). Con `$largo` quelli con tutte le scadenze dopo la fine
     * dell'uscente (la pagina li filtra con le date scritte); altrimenti quelli con tutte le scadenze nel periodo del nuovo.
     *
     * @return array<int, array<string,mixed>>
     */
    public function candidati(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo, bool $largo = false): array
    {
        $dal = $nuovo->data_inizio->toDateString();
        $al = $nuovo->data_fine->toDateString();
        $fine = $uscente->data_fine->toDateString();
        $nuovoId = $nuovo->id ? (int) $nuovo->id : null;

        $piani = PianoRate::query()->where('condominio_id', $condominio->id)->where('esercizio_id', $uscente->id)
            ->where(fn ($q) => $q->whereNull('natura')->orWhere('natura', '!=', PianoRate::NATURA_ADDEBITI))->orderBy('id')->get();
        if ($piani->isEmpty()) {
            return [];
        }
        $ids = $piani->pluck('id')->map(fn ($i) => (int) $i)->all();
        $rate = DB::table('rate')->whereIn('piano_rate_id', $ids)->groupBy('piano_rate_id')
            ->selectRaw('piano_rate_id, COUNT(*) as numero, MIN(data_scadenza) as dal, MAX(data_scadenza) as al, COALESCE(SUM(importo_totale), 0) as totale')->get()->keyBy('piano_rate_id');
        $emesse = DB::table('rate')->whereIn('piano_rate_id', $ids)->whereExists(Rata::aGiornale('rate.id'))->groupBy('piano_rate_id')
            ->selectRaw('piano_rate_id, COUNT(*) as numero')->pluck('numero', 'piano_rate_id');
        $nonPagate = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->whereIn('rate.piano_rate_id', $ids)
            ->whereNotNull('rate_quote.scrittura_contabile_id')->whereRaw('rate_quote.importo - COALESCE(rate_quote.importo_pagato, 0) > 0')->groupBy('rate.piano_rate_id')
            ->selectRaw('rate.piano_rate_id as piano, COUNT(*) as numero, COALESCE(SUM(rate_quote.importo - COALESCE(rate_quote.importo_pagato, 0)), 0) as totale')->get()->keyBy('piano');

        $candidati = [];
        foreach ($piani as $piano) {
            $r = $rate->get($piano->id);
            if ($r === null || (int) $r->numero === 0) {
                continue;
            }
            [$primo, $ultimo] = [substr((string) $r->dal, 0, 10), substr((string) $r->al, 0, 10)];
            // Il piano di una stagione che continua nel nuovo esercizio non sparisce dall'elenco: resta, con il suo motivo scritto (M11).
            $dellaStagione = ($g = Gestione::find($piano->gestione_id)) !== null && StagioneDelPiano::inCorso($g, $uscente);
            if (! $dellaStagione && ($largo ? $primo <= $fine : ($primo < $dal || $ultimo > $al))) {
                continue;
            }
            $stato = $piano->stato instanceof \BackedEnum ? (string) $piano->stato->value : (string) $piano->stato;
            $candidati[(int) $piano->id] = [
                'id' => (int) $piano->id,
                'nome' => (string) $piano->nome,
                'gestione_id' => (int) $piano->gestione_id,
                'stato' => $stato,
                'stato_etichetta' => $stato === 'bozza' ? 'In bozza' : ucfirst($stato),
                'href' => route('admin.gestionale.esercizi.piani-rate.show', ['condominio' => $condominio->id, 'esercizio' => $uscente->id, 'pianoRate' => $piano->id], false),
                'rate' => ['numero' => (int) $r->numero, 'dal' => $primo, 'al' => $ultimo, 'emesse' => (int) ($emesse[$piano->id] ?? 0), 'totale_cents' => (int) $r->totale],
                'non_pagate' => ['numero' => (int) ($nonPagate[$piano->id]->numero ?? 0), 'totale_cents' => (int) ($nonPagate[$piano->id]->totale ?? 0)],
                'prima' => null,
                'frase_prima' => null,
                'vuoto_lo_azzera' => false,
                'annullabile' => false,
                'catena' => ['dal' => null, 'al' => null, 'storno' => false, 'maturato' => null, 'gestioni' => []],
                'insieme' => [],
                'ricalcolo' => ['dal' => $dal, 'al' => $al, 'uguali' => true, 'frase' => null],
                'della_stagione' => $dellaStagione,
                'ids' => ['scritture' => [], 'fatture' => [], 'deleghe' => []],
            ];
        }
        if ($candidati === []) {
            return [];
        }

        // La catena di ogni piano: le sue emissioni e le sue fatture. I piani della catena che non sono candidati tengono il piano nel vecchio.
        $subentri = Subentro::query()->where('condominio_id', $condominio->id)->whereNull('subentro_padre_id')->get()->reject(fn (Subentro $s) => $s->annullato());
        $modelli = $piani->keyBy('id');
        $perPiano = [];
        $emissioniDelPiano = [];
        foreach ($candidati as $id => $c) {
            $emissioni = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $id)
                ->whereNotNull('rate_quote.scrittura_contabile_id')->distinct()->pluck('rate_quote.scrittura_contabile_id')->map(fn ($i) => (int) $i)->all();
            $fatture = DB::table('piano_rate_fatture')->where('piano_rate_id', $id)->pluck('fattura_passiva_id')->map(fn ($i) => (int) $i)->all();
            $emissioniDelPiano[$id] = $emissioni;
            $perPiano[$id] = $this->registrazioni->catenaDi($condominio, $uscente, $nuovoId, $emissioni, $fatture);
        }
        [$vociTecniche, $vuotoLoAzzera, $senzaRighe] = $this->letturaDelleVoci($condominio, $piani, $uscente, $nuovoId);
        foreach ($candidati as $id => &$c) {
            $catena = $perPiano[$id];
            $altri = array_values(array_diff($catena['piani'], [$id]));
            $c['catena'] = ['dal' => $catena['dal'], 'al' => $catena['al'], 'storno' => $catena['storno'], 'maturato' => $catena['maturato'], 'gestioni' => $catena['gestioni']];
            $c['ids'] = ['scritture' => $catena['scritture'], 'fatture' => $catena['fatture'], 'deleghe' => $catena['deleghe']];
            $c['insieme'] = array_values(array_filter($altri, fn (int $p) => isset($candidati[$p])));
            $c['prima'] = $catena['prima'] ?? $this->primaDelPiano($modelli[$id], $uscente, $subentri);
            if ($c['prima'] === null && ($modelli[$id]->tipo ?? null) !== 'straordinario') {
                if (isset($vociTecniche[$id])) {
                    $c['prima'] = self::VOCI_TECNICHE;
                } elseif (($altro = $this->conSenzaVoci($modelli[$id], $senzaRighe)) !== null) {
                    $c['prima'] = self::SENZA_VOCI;
                    $c['frase_prima'] = 'nella sua gestione il piano «' . $altro . '» non ha le voci scritte: spostando questo, le quote di «' . $altro
                        . '» cambierebbero. Ricalcola «' . $altro . '» prima di aprire';
                }
            }
            $c['vuoto_lo_azzera'] = isset($vuotoLoAzzera[$id]);
            $c['annullabile'] = $c['catena']['dal'] !== null && $c['catena']['dal'] < $dal && $this->siPuoAnnullare($id, $c['ids'], $emissioniDelPiano[$id], $dal, $al);
            if ($c['prima'] === null && count($c['insieme']) !== count($altri)) {
                $c['prima'] = self::PIANO_CHE_RESTA;
            }
            // La stagione che non è finita resta con la sua gestione: il piano non passa e il motivo lo dice, qualunque altro fosse.
            if ($c['della_stagione']) {
                $c['prima'] = self::STAGIONE_IN_CORSO;
                $c['frase_prima'] = null;
            }
        }
        unset($c);

        return $candidati;
    }

    /**
     * Il piano passerebbe se se ne annullasse l'emissione (il consiglio dell'apertura): almeno una sua rata è stata emessa prima dell'inizio del nuovo, tutto
     * ciò che nella sua catena è datato fuori dal periodo del nuovo sono le emissioni delle sue rate (o le loro figlie), le sue fatture sono datate nel
     * periodo, e nessuna quota ha un importo pagato (la regola con cui l'annullamento dell'emissione rifiuta).
     *
     * @param  array{scritture: list<int>, fatture: list<int>, deleghe: list<int>}  $ids
     * @param  list<int>  $emissioni  le registrazioni delle emissioni del piano
     */
    private function siPuoAnnullare(int $piano, array $ids, array $emissioni, string $dal, string $al): bool
    {
        // La data dell'emissione è quella della sua registrazione: `rate.data_emissione` si scrive alla generazione del piano, non all'emissione.
        if ($emissioni === [] || ! DB::table('scritture_contabili')->whereIn('id', $emissioni)->whereDate('data_competenza', '<', $dal)->exists()) {
            return false;
        }
        if (DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano)
            ->whereNotNull('rate_quote.importo_pagato')->where('rate_quote.importo_pagato', '!=', 0)->exists()) {
            return false;
        }
        foreach (DB::table('scritture_contabili')->whereIn('id', $ids['scritture'] === [] ? [0] : $ids['scritture'])->get(['id', 'data_competenza', 'tipo_movimento', 'scrittura_padre_id']) as $r) {
            $giorno = substr((string) $r->data_competenza, 0, 10);
            if (($giorno < $dal || $giorno > $al) && ((string) $r->tipo_movimento !== 'emissione_rata'
                || (! in_array((int) $r->id, $emissioni, true) && ! in_array((int) $r->scrittura_padre_id, $emissioni, true)))) {
                return false;
            }
        }
        foreach (DB::table('fatture_passive')->whereIn('id', $ids['fatture'] === [] ? [0] : $ids['fatture'])->pluck('data_documento') as $data) {
            $giorno = substr((string) $data, 0, 10);
            if ($giorno < $dal || $giorno > $al) {
                return false;
            }
        }

        return true;
    }

    /**
     * Le righe dei piani rate sulle voci: per piano, se chiede voci tecniche (la voce, un suo antenato o un suo figlio è tecnico) e se ha righe senza cifra
     * su una gestione ordinaria (con «Parti vuoto» ripartirebbero da € 0,00); e i piani attivi non straordinari senza righe delle gestioni di questi piani,
     * nell'uscente o nel nuovo.
     *
     * @param  \Illuminate\Support\Collection<int, PianoRate>  $piani
     * @return array{0: array<int,bool>, 1: array<int,bool>, 2: array<int, list<array{id: int, nome: string}>>}
     */
    private function letturaDelleVoci(Condominio $condominio, $piani, Esercizio $uscente, ?int $nuovoId): array
    {
        $ids = $piani->pluck('id')->map(fn ($i) => (int) $i)->all();
        $gestioni = $piani->pluck('gestione_id')->unique()->filter()->map(fn ($i) => (int) $i)->values()->all();
        $righe = DB::table('piano_rate_capitoli')->whereIn('piano_rate_id', $ids)->get(['piano_rate_id', 'conto_id', 'importo'])->groupBy('piano_rate_id');
        $tipi = DB::table('gestioni')->whereIn('id', $gestioni === [] ? [0] : $gestioni)->pluck('tipo', 'id');
        $voci = \App\Models\Gestionale\Conto::query()->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->whereIn('piani_conti.gestione_id', $gestioni === [] ? [0] : $gestioni)
            ->get(['conti.id', 'conti.parent_id', 'conti.is_tecnico', 'conti.importo'])->keyBy('id');
        // Le voci tecniche, i loro figli e i loro antenati (un capitolo che le contiene le chiede insieme).
        $toccaLeTecniche = [];
        foreach ($voci as $v) {
            if (AperturaDellEsercizio::tecnica($v, $voci)) {
                for ($c = $v, $giri = 0; $c !== null && $giri < 10; $c = $c->parent_id === null ? null : $voci->get((int) $c->parent_id), $giri++) {
                    $toccaLeTecniche[(int) $c->id] = true;
                }
            }
        }
        $conFigli = [];
        foreach ($voci as $v) {
            if ($v->parent_id !== null) {
                $conFigli[(int) $v->parent_id] = true;
            }
        }
        $tecniche = [];
        $vuoto = [];
        foreach ($piani as $piano) {
            foreach ($righe->get($piano->id, collect()) as $r) {
                if (isset($toccaLeTecniche[(int) $r->conto_id])) {
                    $tecniche[(int) $piano->id] = true;
                }
                // Una riga senza cifra legge la voce; una riga con la cifra su un capitolo con sottovoci la divide in proporzione ai loro importi: con «Parti vuoto»
                // le sottovoci vanno a zero e la divisione cambia.
                if (($r->importo === null || isset($conFigli[(int) $r->conto_id])) && ($tipi[(int) $piano->gestione_id] ?? null) === 'ordinaria') {
                    $vuoto[(int) $piano->id] = true;
                }
            }
        }
        $senza = [];
        $esercizi = array_values(array_filter([(int) $uscente->id, $nuovoId]));
        foreach (PianoRate::query()->where('condominio_id', $condominio->id)->whereIn('gestione_id', $gestioni === [] ? [0] : $gestioni)->where('attivo', true)
            ->where('tipo', '!=', 'straordinario')->where(fn ($q) => $q->whereNull('natura')->orWhere('natura', '!=', PianoRate::NATURA_ADDEBITI))
            ->where(fn ($q) => $q->whereIn('esercizio_id', $esercizi)->orWhereNull('esercizio_id'))->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('piano_rate_capitoli')->whereColumn('piano_rate_capitoli.piano_rate_id', 'piani_rate.id'))
            ->orderBy('id')->get(['id', 'nome', 'gestione_id']) as $q) {
            $senza[(int) $q->gestione_id][] = ['id' => (int) $q->id, 'nome' => (string) $q->nome];
        }

        return [$tecniche, $vuoto, $senza];
    }

    /** Il nome di un altro piano senza le voci scritte nella gestione di questo, o null. @param array<int, list<array{id: int, nome: string}>> $senzaRighe */
    private function conSenzaVoci(PianoRate $piano, array $senzaRighe): ?string
    {
        foreach ($senzaRighe[(int) $piano->gestione_id] ?? [] as $altro) {
            if ($altro['id'] !== (int) $piano->id) {
                return $altro['nome'];
            }
        }

        return null;
    }

    /** Il motivo fisso che non dipende dalla catena: un passaggio che l'ha preso, i saldi senza il suo nome, i crediti residui. @param \Illuminate\Support\Collection<int, Subentro> $subentri */
    private function primaDelPiano(PianoRate $piano, Esercizio $uscente, $subentri): ?string
    {
        foreach ($subentri as $s) {
            if ($piano->presoNelConguaglioDa($s)) {
                return self::PASSAGGIO;
            }
        }
        if ($this->haPresoSaldiSenzaIlSuoNome($piano, $uscente)) {
            return self::SALDI_SENZA_PIANO;
        }
        if (DB::table('crediti_residui')->where('piano_rate_id', $piano->id)->exists()) {
            return self::CREDITI_RESIDUI;
        }

        return null;
    }

    /**
     * Le quote del piano usano saldi, e fra i saldi che il piano riconosce (`PianoRate::saldoAssorbito`, per esercizio) ce n'è uno senza `piano_rate_id`:
     * spostato in un altro esercizio, il piano non lo riconoscerebbe più. Con le quote senza il dettaglio del calcolo non si sa se hanno preso saldi: nel dubbio sì.
     */
    private function haPresoSaldiSenzaIlSuoNome(PianoRate $piano, Esercizio $uscente): bool
    {
        $liberi = Saldo::query()->where('esercizio_id', $uscente->id)->where('gestione_id', $piano->gestione_id)->whereNull('piano_rate_id')->get();
        if ($liberi->isEmpty()) {
            return false;
        }
        $quote = RataQuote::query()->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)->get(['rate_quote.*']);
        $usaSaldi = $quote->contains(fn (RataQuote $q) => ($c = $q->componenti())['riporto'] !== 0 || ! $c['dettaglio']);
        if (! $usaSaldi) {
            return false;
        }
        $nate = $quote->min('created_at');
        $nate = $nate === null ? null : (string) $nate;

        return $liberi->contains(fn (Saldo $s) => (int) $s->saldo_iniziale !== 0 && PianoRate::saldoAssorbito($s, (int) $piano->id, (int) $uscente->id, $nate));
    }

    // --- Il ricalcolo in prova ----------------------------------------------------------------------------------------------------------------

    /**
     * Le quote del piano ricalcolate con l'esercizio che ha e come se fosse del nuovo, a parità di tutto il resto, in sola lettura. `uguali` se sono le stesse,
     * persona per persona e unità per unità; altrimenti `frase` dice chi cambia. Se il motore lancia, `uguali` è falso e la frase dice che il ricalcolo non
     * riesce: nel dubbio il piano resta.
     *
     * @return array{uguali: bool, frase: ?string}
     */
    public function ricalcolo(PianoRate $piano, Esercizio $uscente, Esercizio $nuovo): array
    {
        // Un nuovo non ancora creato non ha un'identità (il transitorio dell'apertura ha l'id a zero): per il motore è un esercizio senza id.
        $chiave = implode('|', [(int) $piano->id, (int) $uscente->id, $nuovo->data_inizio->toDateString(), $nuovo->data_fine->toDateString()]);
        if (isset($this->memoria[$chiave])) {
            return $this->memoria[$chiave];
        }
        $dellaProva = $nuovo->id ? $nuovo : $nuovo->replicate();
        try {
            $prima = CompetenzaDelPiano::comeSeFosseIn($piano, $uscente, fn () => $this->quote($piano, $uscente));
            $dopo = CompetenzaDelPiano::comeSeFosseIn($piano, $dellaProva, fn () => $this->quote($piano, $dellaProva));
        } catch (\Throwable) {
            return $this->memoria[$chiave] = ['uguali' => false, 'frase' => 'il ricalcolo in prova non riesce'];
        }
        if ($prima === $dopo) {
            return $this->memoria[$chiave] = ['uguali' => true, 'frase' => null];
        }
        $sommePrima = $this->perPersona($prima);
        $sommeDopo = $this->perPersona($dopo);
        $nomi = Anagrafica::query()->whereIn('id', array_values(array_unique([...array_keys($sommePrima), ...array_keys($sommeDopo)])))->pluck('nome', 'id');
        $cambiano = [];
        foreach (array_unique([...array_keys($sommePrima), ...array_keys($sommeDopo)]) as $id) {
            $da = $sommePrima[$id] ?? 0;
            $a = $sommeDopo[$id] ?? 0;
            if ($da !== $a) {
                $nome = trim((string) ($nomi[$id] ?? ''));
                $cambiano[$nome === '' ? 'un condòmino senza nome' : $nome] = [$da, $a];
            }
        }
        $dice = $this->frase($cambiano);

        return $this->memoria[$chiave] = ['uguali' => false, 'frase' => 'ricalcolato con ' . AperturaDellEsercizio::detto($nuovo, 'il') . ' le quote cambiano'
            . ($dice === '' ? ' da un\'unità all\'altra' : ': ' . $dice)];
    }

    /**
     * Le persone che cambiano, in ordine di differenza assoluta, al più tre, e «e altre N»: «Mario Verdi da € 492,00 a € 0,00, Anna Bianchi da € 0,00 a € 492,00».
     *
     * @param  array<string, array{0: int, 1: int}>  $cambiano  nome => [prima, dopo], in centesimi
     */
    public function frase(array $cambiano): string
    {
        uksort($cambiano, fn (string $x, string $y) => [-abs($cambiano[$x][1] - $cambiano[$x][0]), $x] <=> [-abs($cambiano[$y][1] - $cambiano[$y][0]), $y]);
        $parti = [];
        foreach (array_slice($cambiano, 0, self::PERSONE_NELLA_FRASE, true) as $nome => [$da, $a]) {
            $parti[] = mb_strtoupper(mb_substr($nome, 0, 1)) . mb_substr($nome, 1) . ' da ' . MoneyHelper::format($da) . ' a ' . MoneyHelper::format($a);
        }
        $altre = count($cambiano) - count($parti);

        return implode(', ', $parti) . ($altre > 0 ? ' e altre ' . $altre : '');
    }

    /**
     * Le quote che il motore dà al piano, `[anagrafica_id][immobile_id] => centesimi`, senza le cifre a zero e con le chiavi in ordine. Un'istanza nuova del
     * motore per ogni calcolo: ha stato.
     *
     * @return array<int, array<int, int>>
     */
    public function quote(PianoRate $piano, Esercizio $esercizio): array
    {
        $motore = new CalcoloQuoteService();
        $competenza = app(CompetenzaDelPiano::class)->perPiano($piano, $esercizio);
        $totali = $piano->tipo === 'straordinario'
            ? $motore->calcolaDaFattureStraordinarie($piano, $competenza, soloLettura: true)
            : $motore->calcolaPerGestione($piano->gestione, $piano, true, $competenza, diSoliSaldi: $piano->eDiSoliSaldi());
        $esito = [];
        foreach ($totali as $persona => $perUnita) {
            foreach ((array) $perUnita as $unita => $cents) {
                if ((int) $cents !== 0) {
                    $esito[(int) $persona][(int) $unita] = (int) $cents;
                }
            }
            if (isset($esito[(int) $persona])) {
                ksort($esito[(int) $persona]);
            }
        }
        ksort($esito);

        return $esito;
    }

    /** @param array<int, array<int, int>> $quote @return array<int, int> */
    private function perPersona(array $quote): array
    {
        return array_map('array_sum', $quote);
    }

    // --- I motivi e le decisioni -------------------------------------------------------------------------------------------------------------

    /**
     * Perché il piano resta nel vecchio con le date `$dal`–`$al` e le gestioni che il nuovo ha, o null se passa: nell'ordine il motivo fisso, le date miste, lo
     * storno, il costo maturato, la gestione (del piano o della catena), «Parti vuoto» (`$vuoto`), le quote. Le stesse regole della pagina. `ricalcolo.uguali` lo dice il confronto.
     *
     * @param  array<string,mixed>  $p  un candidato
     * @param  list<int>  $gestioniChePassano
     */
    public function motivo(array $p, string $dal, string $al, array $gestioniChePassano, bool $vuoto = false): ?string
    {
        if ($p['prima'] !== null) {
            return $p['prima'];
        }
        $c = $p['catena'];
        if ($c['dal'] !== null && ($c['dal'] < $dal || $c['al'] > $al)) {
            return RegistrazioniDelNuovoPeriodo::DATE_MISTE;
        }
        if ($c['storno']) {
            return RegistrazioniDelNuovoPeriodo::STORNO_INCASSO;
        }
        if ($c['maturato'] !== null && $c['maturato'] < $dal) {
            return RegistrazioniDelNuovoPeriodo::COSTO_MATURATO;
        }
        if (array_diff([(int) $p['gestione_id'], ...$c['gestioni']], $gestioniChePassano) !== []) {
            return RegistrazioniDelNuovoPeriodo::GESTIONE;
        }
        if ($vuoto && ($p['vuoto_lo_azzera'] ?? false)) {
            return self::PREVENTIVO_VUOTO;
        }

        return ($p['ricalcolo']['uguali'] ?? true) ? null : self::QUOTE;
    }

    /**
     * Chi passa e chi resta, senza scrivere niente: i candidati del periodo del nuovo, ognuno con il suo motivo (il ricalcolo in prova solo per chi non ne ha
     * già uno), poi chi l'amministratore ha lasciato fuori (`$scelti`; null = tutti i candidati: la strada di chi non manda il campo) e chi è legato a un
     * piano che resta, finché la lista non cambia più. `$gestioniChePassano`: le gestioni che il nuovo avrà (senza, quelle già agganciate).
     *
     * @param  list<int>|null  $scelti
     * @param  list<int>|null  $gestioniChePassano
     * @return array{passano: list<int>, restano: array<int, array{motivo: string, frase: string}>, candidati: array<int, array<string,mixed>>}
     */
    public function decidi(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo, ?array $scelti, ?array $gestioniChePassano = null, bool $vuoto = false): array
    {
        $dal = $nuovo->data_inizio->toDateString();
        $al = $nuovo->data_fine->toDateString();
        $gestioniChePassano ??= $nuovo->id
            ? DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->pluck('gestione_id')->map(fn ($g) => (int) $g)->all() : [];
        $candidati = $this->candidati($condominio, $uscente, $nuovo);
        $modelli = $candidati === [] ? collect() : PianoRate::query()->whereIn('id', array_keys($candidati))->get()->keyBy('id');

        $motivi = [];
        foreach ($candidati as $id => &$p) {
            $motivo = $this->motivo($p, $dal, $al, $gestioniChePassano, $vuoto);
            if ($motivo === null) {
                $p['ricalcolo'] = ['dal' => $dal, 'al' => $al] + $this->ricalcolo($modelli[$id], $uscente, $nuovo);
                $motivo = $this->motivo($p, $dal, $al, $gestioniChePassano, $vuoto);
            }
            if ($motivo === null && $scelti !== null && ! in_array($id, $scelti, true)) {
                $motivo = self::NON_SCELTO;
            }
            if ($motivo !== null) {
                $motivi[$id] = $motivo;
            }
        }
        unset($p);

        // Chi è legato a un piano che resta resta (i piani insieme passano insieme o restano insieme), e il tetto sulle voci: i piani che passano chiedono nel
        // nuovo, e il nuovo può già avere altri piani sulle stesse voci. Un piano che resta non conta nel tetto degli altri: i due controlli si ripetono, il
        // legame prima, finché la lista non cambia più.
        $legati = [];
        do {
            $cambiato = false;
            foreach ($candidati as $id => $p) {
                if (isset($motivi[$id])) {
                    continue;
                }
                $chiResta = array_values(array_filter($p['insieme'], fn (int $altro) => isset($motivi[$altro])));
                if ($chiResta !== []) {
                    $motivi[$id] = self::INSIEME;
                    $legati[$id] = $chiResta[0];
                    $cambiato = true;
                }
            }
            if ($cambiato) {
                continue;
            }
            $chiPassa = array_values(array_diff(array_keys($candidati), array_keys($motivi)));
            foreach ($chiPassa === [] ? [] : $this->sfori($chiPassa, $uscente, $nuovo) as $id => $frase) {
                $candidati[$id]['prima'] = self::TETTO;
                $candidati[$id]['frase_prima'] = $frase;
                $motivi[$id] = self::TETTO;
                $cambiato = true;
            }
        } while ($cambiato);

        $restano = [];
        foreach ($motivi as $id => $motivo) {
            $restano[$id] = ['motivo' => $motivo, 'frase' => $this->fraseDelMotivo($motivo, $candidati[$id], $uscente, $nuovo, $gestioniChePassano, $candidati[$legati[$id] ?? 0] ?? null)];
        }

        return ['passano' => array_values(array_diff(array_keys($candidati), array_keys($motivi))), 'restano' => $restano, 'candidati' => $candidati];
    }

    /**
     * I piani, fra quelli dati, che spostati nel nuovo sforerebbero il tetto di una voce (`TettoSulleVoci::primoSforo`), con la frase. Tutti i piani dati
     * si leggono come se fossero del nuovo (anche gli uni per gli altri, `CompetenzaDelPiano::comeSeFosseIn`), come fa lo spostamento di un piano dalla
     * sua pagina. Se il controllo lancia, il piano resta, e la frase lo dice.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function sfori(array $ids, Esercizio $uscente, Esercizio $nuovo): array
    {
        $modelli = PianoRate::query()->whereIn('id', $ids)->orderBy('id')->get()->keyBy('id');
        $inProva = $nuovo->id ? $nuovo : $nuovo->replicate();
        $nelNuovo = AperturaDellEsercizio::detto($nuovo, 'nel');
        $guarda = function () use ($modelli, $inProva, $uscente, $nelNuovo): array {
            $esito = [];
            foreach ($modelli as $id => $piano) {
                if ($piano->tipo === 'straordinario') {
                    continue;
                }
                try {
                    $sforo = app(\App\Services\Gestionale\TettoSulleVoci::class)->primoSforo($piano, $inProva, null, $uscente);
                } catch (\Throwable) {
                    $esito[(int) $id] = 'il controllo del tetto sulle voci non riesce';

                    continue;
                }
                if ($sforo === null) {
                    continue;
                }
                $nomi = array_map(fn ($n) => '«' . $n . '»', array_keys($sforo['piani']));
                $esito[(int) $id] = 'la voce «' . $sforo['voce'] . '» ' . ($nomi === []
                    ? 'vale ' . $nelNuovo . ' meno di quanto chiede il piano'
                    : 'è già chiesta ' . $nelNuovo . ' ' . (count($nomi) === 1 ? 'dal piano ' . $nomi[0] : 'dai piani ' . implode(', ', array_slice($nomi, 0, -1)) . ' e ' . end($nomi)));
            }

            return $esito;
        };
        $catena = $guarda;
        foreach (array_reverse($modelli->all()) as $piano) {
            $dentro = $catena;
            $catena = fn () => CompetenzaDelPiano::comeSeFosseIn($piano, $inProva, $dentro);
        }

        return $catena();
    }

    /**
     * Il clic: per i piani che passano `piani_rate.esercizio_id` = nuovo (solo dove è l'uscente). Le registrazioni delle loro catene le ha già spostate
     * `RegistrazioniDelNuovoPeriodo::sposta`; qui un controllo: se un membro della catena di un piano spostato è ancora nell'uscente lo porta nel nuovo
     * (non deve succedere, e la prova dice che non succede). Restituisce gli id toccati, per il registro, e quanti.
     *
     * @param  array{passano: list<int>, restano: array<int, array<string,mixed>>, candidati: array<int, array<string,mixed>>}  $decisione
     * @return array{id: array<string, list<int>>, piani: int}
     */
    public function sposta(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo, array $decisione): array
    {
        $passano = $decisione['passano'];
        $toccati = [];
        foreach (array_chunk($passano, self::BLOCCO) as $blocco) {
            $questi = DB::table('piani_rate')->whereIn('id', $blocco)->where('esercizio_id', $uscente->id)->pluck('id')->map(fn ($i) => (int) $i)->all();
            DB::table('piani_rate')->whereIn('id', $questi)->update(['esercizio_id' => $nuovo->id]);
            $toccati = [...$toccati, ...$questi];
        }
        sort($toccati);

        $scritture = [];
        $fatture = [];
        $deleghe = [];
        foreach ($toccati as $id) {
            $ids = $decisione['candidati'][$id]['ids'] ?? ['scritture' => [], 'fatture' => [], 'deleghe' => []];
            $scritture = [...$scritture, ...$ids['scritture']];
            $fatture = [...$fatture, ...$ids['fatture']];
            $deleghe = [...$deleghe, ...$ids['deleghe']];
        }
        $rimaste = $this->registrazioni->scrivi($uscente, $nuovo, array_values(array_unique($scritture)), array_values(array_unique($fatture)), array_values(array_unique($deleghe)));

        return ['id' => array_filter(['piani_rate' => $toccati] + $rimaste), 'piani' => count($toccati)];
    }

    // --- Le frasi -----------------------------------------------------------------------------------------------------------------------------

    /**
     * Le frasi fisse dei motivi, dopo «resta nel 2026:». `date_miste`, `gestione`, `quote` e `insieme` le compone chi le mostra con le cifre del caso.
     *
     * @return array<string,string>
     */
    public static function frasiFisse(Esercizio $uscente, Esercizio $nuovo): array
    {
        $vecchio = AperturaDellEsercizio::detto($uscente, 'del');
        $nelVecchio = AperturaDellEsercizio::detto($uscente, 'nel');
        $nelNuovo = AperturaDellEsercizio::detto($nuovo, 'nel');

        return [
            RegistrazioniDelNuovoPeriodo::CHIUSO => AperturaDellEsercizio::detto($uscente, 'il') . ' è ' . Esercizio::statoInParole($uscente->stato) . ' e ciò che c\'è scritto non si sposta',
            RegistrazioniDelNuovoPeriodo::RENDICONTO => 'il rendiconto ' . $vecchio . ' è presentato o approvato: le sue cifre non cambiano',
            RegistrazioniDelNuovoPeriodo::ALTRO_ESERCIZIO => 'le sue registrazioni sono legate a registrazioni di un altro esercizio',
            RegistrazioniDelNuovoPeriodo::APERTURA => 'è legato all\'apertura di una cassa',
            self::PASSAGGIO => 'un passaggio l\'ha preso nel suo conguaglio',
            self::SALDI_SENZA_PIANO => 'ha preso saldi ' . $vecchio . ' che non portano il suo nome: spostato, non li riconoscerebbe più',
            self::CREDITI_RESIDUI => 'ha crediti residui legati ' . AperturaDellEsercizio::detto($uscente, 'al'),
            RegistrazioniDelNuovoPeriodo::STORNO_INCASSO => 'uno storno ha scritto sulle sue rate: resta con lo storno',
            RegistrazioniDelNuovoPeriodo::COSTO_MATURATO => 'una sua fattura ha il costo maturato ' . $nelVecchio,
            self::VOCI_TECNICHE => 'chiede voci tecniche ' . $vecchio . ' (spese fuori preventivo, ripianamento del deficit): restano nel loro anno',
            self::SENZA_VOCI => 'nella sua gestione c\'è un piano senza le voci scritte: spostando questo, le sue quote cambierebbero',
            self::TETTO => 'spostato ' . $nelNuovo . ', chiederebbe una voce oltre quello che vale',
            self::PREVENTIVO_VUOTO => 'con «Parti vuoto» le sue voci ripartirebbero da € 0,00: scegli «Parti dagli importi» al passo 4 per portarlo',
            self::NON_SCELTO => 'l\'hai lasciato ' . $nelVecchio . ' al passo 5',
            self::PIANO_CHE_RESTA => 'è legato a un piano rate che resta ' . $nelVecchio,
            self::STAGIONE_IN_CORSO => 'è il piano di una stagione che continua oltre ' . AperturaDellEsercizio::detto($uscente, 'il') . ': resta con la sua gestione fino alla fine della stagione',
        ];
    }

    /**
     * La frase di un motivo per un piano, dopo «resta nel 2026:».
     *
     * @param  array<string,mixed>  $p  il candidato
     * @param  list<int>  $gestioniChePassano
     * @param  array<string,mixed>|null  $chiResta  per `insieme`, il piano legato che resta
     */
    public function fraseDelMotivo(string $motivo, array $p, Esercizio $uscente, Esercizio $nuovo, array $gestioniChePassano, ?array $chiResta = null): string
    {
        $fisse = self::frasiFisse($uscente, $nuovo);
        if (($p['frase_prima'] ?? null) !== null && $motivo === ($p['prima'] ?? null)) {
            return (string) $p['frase_prima'];
        }
        if (isset($fisse[$motivo])) {
            return $fisse[$motivo];
        }
        $data = fn (string $giorno) => CarbonImmutable::parse($giorno)->format('d/m/Y');

        return match ($motivo) {
            RegistrazioniDelNuovoPeriodo::DATE_MISTE => 'ha registrazioni datate fuori dal periodo ' . AperturaDellEsercizio::detto($nuovo, 'del') . ': '
                . ($p['catena']['dal'] < $nuovo->data_inizio->toDateString() ? 'la prima il ' . $data($p['catena']['dal']) : 'l\'ultima il ' . $data($p['catena']['al']))
                . (($p['annullabile'] ?? false) ? '. Se le rate non sono incassate, annullane l\'emissione prima di aprire: allora passa ' . AperturaDellEsercizio::detto($nuovo, 'nel') . ', e le riemetti lì' : ''),
            RegistrazioniDelNuovoPeriodo::GESTIONE => $this->fraseDellaGestione($p, $uscente, $nuovo, $gestioniChePassano),
            self::QUOTE => (string) ($p['ricalcolo']['frase'] ?? 'il ricalcolo in prova non riesce'),
            self::INSIEME => 'è legato al piano «' . ($chiResta['nome'] ?? '') . '», che resta',
            default => $motivo,
        };
    }

    private function fraseDellaGestione(array $p, Esercizio $uscente, Esercizio $nuovo, array $gestioniChePassano): string
    {
        $mancanti = array_values(array_unique(array_diff([(int) $p['gestione_id'], ...$p['catena']['gestioni']], $gestioniChePassano)));
        $nomi = DB::table('gestioni')->whereIn('id', $mancanti)->orderBy('id')->pluck('nome', 'id')->all();
        $frase = 'è di una gestione che ' . AperturaDellEsercizio::detto($nuovo, 'il') . ' non ha';
        if (array_diff($mancanti, AperturaDellEsercizio::gestioniSpuntabili($uscente)) !== []) {
            return $frase;
        }
        $elenco = array_map(fn ($id) => '«' . ($nomi[$id] ?? $id) . '»', $mancanti);
        $ultima = array_pop($elenco);

        return $frase . ': spunta ' . ($elenco === [] ? $ultima : implode(', ', $elenco) . ' e ' . $ultima) . ' al passo 3 per portarlo';
    }

    // --- La pagina ---------------------------------------------------------------------------------------------------------------------------

    /**
     * Ciò che la pagina d'apertura riceve: i candidati larghi (le scadenze dopo la fine dell'uscente), ognuno con il ricalcolo fatto con le date proposte
     * del nuovo, e le frasi fisse dei motivi. La pagina filtra i piani con le date scritte al passo 2 e rifà il conto con le gestioni del passo 3.
     *
     * @return array{piani: list<array<string,mixed>>, motivi_dei_piani: array<string,string>}
     */
    public function perLaPagina(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo, ?array $gestioniChePassano = null): array
    {
        $candidati = $this->candidati($condominio, $uscente, $nuovo, largo: true);
        $modelli = $candidati === [] ? collect() : PianoRate::query()->whereIn('id', array_keys($candidati))->get()->keyBy('id');
        $piani = [];
        // Il tetto sulle voci si conta solo sui piani che passano con le date e le gestioni proposte (la stessa decisione del clic): un piano che resta per
        // altro non fa restare gli altri. La pagina non lo rifà con le date scritte.
        $decisione = $this->decidi($condominio, $uscente, $nuovo, null, $gestioniChePassano);
        foreach ($decisione['restano'] as $id => $r) {
            if ($r['motivo'] === self::TETTO && isset($candidati[$id])) {
                $candidati[$id]['prima'] = self::TETTO;
                $candidati[$id]['frase_prima'] = $decisione['candidati'][$id]['frase_prima'];
            }
        }
        foreach ($candidati as $id => $p) {
            // Con un motivo fisso il ricalcolo non serve: la pagina dice quello.
            if ($p['prima'] === null) {
                $p['ricalcolo'] = ['dal' => $nuovo->data_inizio->toDateString(), 'al' => $nuovo->data_fine->toDateString()] + $this->ricalcolo($modelli[$id], $uscente, $nuovo);
            }
            unset($p['ids']);
            $piani[] = $p;
        }

        return ['piani' => $piani, 'motivi_dei_piani' => self::frasiFisse($uscente, $nuovo)];
    }
}
