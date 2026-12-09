<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\AnnoACavallo;
use App\Services\Gestionale\RiportoDiCassa;
use Illuminate\Support\Facades\DB;

/**
 * Le registrazioni del vecchio esercizio datate nel periodo del nuovo passano nel nuovo al clic dell'apertura (decisione 1126, che chiude la 1119 e cambia
 * la 1107 per ciò che è datato in quel periodo).
 *
 * L'INSIEME. Le scritture dell'esercizio uscente con `data_competenza` nel periodo del nuovo, senza le aperture di cassa: il verso A di `AnnoACavallo`,
 * che ha già le categorie e gli importi. Non c'è una seconda query con regole sue.
 *
 * LE CATENE. Una catena passa intera o resta intera. Due registrazioni sono nella stessa catena se sono legate da:
 * - lo storno e il suo originale, le figlie (`scrittura_padre_id`, nei due versi);
 * - la fattura e le sue scritture di competenza (`fattura_scrittura`, tipo `competenza`): la fattura passa se passa la sua competenza, e una fattura di
 *   gennaio con il costo maturato a dicembre resta nel vecchio (1103); il pagamento segue la sua data;
 * - la delega F24 e la scrittura del suo versamento (`deleghe_f24.scrittura_contabile_id`), con la delega che storna (`delega_padre_id`).
 *
 * RESTANO NEL VECCHIO, e si dice perché:
 * - tutto, se il vecchio ha una versione del rendiconto presentata o approvata: le sue cifre non cambiano;
 * - la catena con una registrazione fuori dal periodo del nuovo (lo storno di gennaio di un incasso di dicembre), o di un altro esercizio, o con
 *   un'apertura di cassa;
 * - le emissioni delle rate, e le loro figlie: seguono il loro piano rate, e passano solo se il piano passa (`PianiDelNuovoPeriodo`); altrimenti restano;
 * - lo storno di una fattura: la nota di credito e la fattura che storna sono una catena (`dati_extra`: `stornata_da_id` e `audit_trail.fattura_originale_id`);
 * - la nota di credito collegata alla fattura che rettifica (`fattura_rettificata_id`): sono una catena come lo storno;
 * - lo storno di un incasso o di un rimborso: la rettifica resta con la sua emissione, che non passa;
 * - il costo maturato: la fattura con la competenza finita prima del nuovo periodo (`competenza_al`); la scrittura ha la data del documento;
 * - la fattura dentro un piano rate (`piano_rate_fatture`): non passa senza il suo piano, a meno che il piano sia già nel nuovo o passi anch'esso;
 * - la catena con una registrazione, o una fattura, di una gestione che il nuovo non ha: non si aggancia da sola, l'anteprima dice quale spuntare.
 *
 * LE TABELLE che portano l'esercizio e una scrittura: `scritture_contabili` (l'esercizio e la data), `fatture_passive` (la competenza), `deleghe_f24` (il
 * versamento), `pagamenti_fornitori.esercizio_storno_id` (l'esercizio dello storno, che segue la scrittura dello storno). Le righe delle scritture, i
 * collegamenti `quota_scrittura` e `fattura_scrittura` e il protocollo non cambiano. I saldi, le coppie dei passaggi e `rate_quote.esercizio_origine_id`
 * non sono registrazioni datate e restano dove sono.
 *
 * Lo spostamento è una scrittura in blocco: non passa dagli eventi dei modelli, quindi il registro delle modifiche lo racconta il gesto dell'apertura.
 */
final class RegistrazioniDelNuovoPeriodo
{
    /** Le registrazioni lette o scritte con una sola domanda. */
    private const BLOCCO = 400;

    public const RENDICONTO = 'rendiconto';

    /** L'esercizio da cui si parte è bloccato o approvato (1219): chiuso alla scrittura, niente di ciò che c'è scritto passa nel nuovo. */
    public const CHIUSO = 'chiuso';

    public const EMISSIONE = 'emissione';

    public const DATE_MISTE = 'date_miste';

    public const ALTRO_ESERCIZIO = 'altro_esercizio';

    public const APERTURA = 'apertura';

    public const GESTIONE = 'gestione';

    public const STORNO_INCASSO = 'storno_incasso';

    public const COSTO_MATURATO = 'costo_maturato';

    public const PIANO = 'piano';

    /**
     * Le catene dell'uscente che hanno almeno una registrazione datata nel periodo (con `$largo`, da `$dal` in poi, per la pagina che il periodo lo può
     * cambiare), ognuna con le sue registrazioni, fatture, deleghe e gestioni. Il motivo per cui una catena non passa dipende dal periodo e dalle gestioni:
     * lo dice `motivo`. `righe` sono le registrazioni datate nel periodo (tutte quelle da `$dal` con `$largo`), con la loro data.
     *
     * @return list<array{scritture: list<int>, fatture: list<int>, deleghe: list<int>, gestioni: list<int>, righe: list<array<string,mixed>>, prima: ?string,
     *     storno: bool, piani: list<int>, emissione: bool, maturato: ?string, dal: string, al: string}>
     */
    public function catene(Condominio $condominio, Esercizio $uscente, string $dal, string $al, ?int $nuovoId = null, bool $largo = false): array
    {
        $righe = [];
        foreach (app(AnnoACavallo::class)->dellEsercizioNelPeriodo($condominio, $uscente, $dal, $largo ? '9999-12-31' : $al) as $r) {
            $righe[(int) $r['scrittura_id']] = $r;
        }
        if ($righe === []) {
            return [];
        }
        $sigillato = RendicontoVersione::query()->where('esercizio_id', $uscente->id)
            ->whereIn('stato', [RendicontoVersione::PRESENTATA, RendicontoVersione::APPROVATA])->exists();

        [$scritture, $fatture, $deleghe, $archi, $inUnPiano] = $this->chiusura($condominio, array_keys($righe));
        $radice = $this->componenti($archi);
        $piani = $this->pianiDelleCatene($scritture, $inUnPiano);

        // Le registrazioni, le fatture e le deleghe di ogni catena.
        $gruppi = [];
        foreach ($scritture as $id => $r) {
            $gruppi[$radice('s' . $id)]['scritture'][] = $id;
        }
        foreach ($fatture as $id => $f) {
            $gruppi[$radice('f' . $id)]['fatture'][] = $id;
        }
        foreach ($deleghe as $id => $d) {
            $gruppi[$radice('d' . $id)]['deleghe'][] = $id;
        }

        $catene = [];
        foreach ($gruppi as $g) {
            $ids = $g['scritture'] ?? [];
            $candidate = array_values(array_intersect($ids, array_keys($righe)));
            if ($candidate === []) {
                continue;
            }
            $catena = $this->descrivi($ids, $g['fatture'] ?? [], $g['deleghe'] ?? [], $scritture, $fatture, $piani, $sigillato, $uscente, $nuovoId, $deleghe);
            $catena['righe'] = array_map(fn (int $id) => $righe[$id], $candidate);
            $catene[] = $catena;
        }
        usort($catene, fn ($a, $b) => $a['scritture'][0] <=> $b['scritture'][0]);

        return $catene;
    }

    /**
     * La catena di un piano rate, o di qualunque altra partenza: tutto ciò che è legato alle registrazioni e alle fatture date, come una catena sola
     * (l'unione delle catene che toccano la partenza), con gli stessi campi di `catene` tranne `righe`. Per i piani che passano (`PianiDelNuovoPeriodo`):
     * le registrazioni delle loro emissioni e quelle di competenza delle loro fatture.
     *
     * @param  list<int>  $scritture
     * @param  list<int>  $fatture
     * @return array<string,mixed>
     */
    public function catenaDi(Condominio $condominio, Esercizio $uscente, ?int $nuovoId, array $scritture, array $fatture): array
    {
        $sigillato = RendicontoVersione::query()->where('esercizio_id', $uscente->id)
            ->whereIn('stato', [RendicontoVersione::PRESENTATA, RendicontoVersione::APPROVATA])->exists();
        [$lette, $lefatture, $leDeleghe, , $inUnPiano] = $this->chiusura($condominio, $scritture, $fatture);

        return $this->descrivi(array_keys($lette), array_keys($lefatture), array_keys($leDeleghe), $lette, $lefatture, $this->pianiDelleCatene($lette, $inUnPiano), $sigillato, $uscente, $nuovoId, $leDeleghe);
    }

    /**
     * I campi di una catena: le sue registrazioni, fatture e deleghe, le gestioni, il motivo fisso (`prima`), lo storno, il costo maturato, le date più
     * vecchia e più nuova, e i piani rate che la tengono (`piani`, senza quelli già nel nuovo; `0` per un'emissione di cui non si trova il piano) con
     * `emissione` se c'è un'emissione di rata.
     *
     * @param  list<int>  $ids  le registrazioni
     * @param  array<int,object>  $scritture
     * @param  array<int,object>  $fatture
     * @param  array{emissioni: array<int, list<int>>, fatture: array<int, list<int>>, esercizi: array<int, ?int>}  $piani
     * @return array<string,mixed>
     */
    private function descrivi(array $ids, array $idFatture, array $idDeleghe, array $scritture, array $fatture, array $piani, bool $sigillato, Esercizio $uscente, ?int $nuovoId, array $deleghe = []): array
    {
        sort($ids);
        sort($idFatture);
        sort($idDeleghe);
        $gestioni = [];
        $date = [];
        $emissione = false;
        $dei = [];
        foreach ($ids as $id) {
            if ($scritture[$id]->gestione_id !== null) {
                $gestioni[(int) $scritture[$id]->gestione_id] = true;
            }
            $date[] = substr((string) $scritture[$id]->data_competenza, 0, 10);
            if ((string) $scritture[$id]->tipo_movimento === 'emissione_rata' && $scritture[$id]->scrittura_padre_id === null) {
                $emissione = true;
                foreach ($piani['emissioni'][$id] ?? [0] as $p) {
                    $dei[$p] = true;
                }
            }
        }
        $maturato = null;
        foreach ($idFatture as $id) {
            if ($fatture[$id]->gestione_id !== null) {
                $gestioni[(int) $fatture[$id]->gestione_id] = true;
            }
            $fine = $fatture[$id]->competenza_al === null ? null : substr((string) $fatture[$id]->competenza_al, 0, 10);
            if ($fine !== null && ($maturato === null || $fine < $maturato)) {
                $maturato = $fine;
            }
            foreach ($piani['fatture'][$id] ?? [] as $p) {
                $dei[$p] = true;
            }
            if ($fatture[$id]->senza_competenza ?? false) {
                $date[] = substr((string) $fatture[$id]->data_documento, 0, 10);
            }
        }
        // Una delega senza la sua registrazione conta con il suo esercizio e la sua data, come una fattura senza competenza.
        foreach ($idDeleghe as $id) {
            $d = $deleghe[$id] ?? null;
            if ($d !== null && $d->scrittura_contabile_id === null) {
                $data = $d->data_versamento ?? $d->data_scadenza ?? null;
                if ($data !== null) {
                    $date[] = substr((string) $data, 0, 10);
                }
            }
        }
        // I piani già nel nuovo non tengono la catena nel vecchio (Coda 998): la catena passa, e loro sono già dove devono stare.
        $tengono = array_values(array_filter(array_keys($dei), fn (int $p) => $p === 0 || $nuovoId === null || ($piani['esercizi'][$p] ?? null) !== $nuovoId));
        sort($tengono);
        $gestioni = array_keys($gestioni);
        sort($gestioni);
        $membri = array_map(fn (int $id) => $scritture[$id], $ids);

        return [
            'scritture' => $ids,
            'fatture' => $idFatture,
            'deleghe' => $idDeleghe,
            'gestioni' => $gestioni,
            'prima' => $this->perche($sigillato, $membri, $uscente, $nuovoId) ?? $this->fatturaAltrove($fatture, $idFatture, $uscente, $nuovoId) ?? $this->delegaAltrove($deleghe, $idDeleghe, $uscente, $nuovoId),
            'storno' => $this->stornoDiUnIncasso($membri, $scritture),
            'piani' => $tengono,
            'emissione' => $emissione,
            'maturato' => $maturato,
            'dal' => $date === [] ? null : min($date),
            'al' => $date === [] ? null : max($date),
        ];
    }

    /**
     * I piani rate delle emissioni (`rate_quote.scrittura_contabile_id`) e delle fatture (`piano_rate_fatture`) lette, e l'esercizio di ognuno.
     *
     * @param  array<int,object>  $scritture
     * @param  array<int, list<int>>  $inUnPiano  fattura => piani
     * @return array{emissioni: array<int, list<int>>, fatture: array<int, list<int>>, esercizi: array<int, ?int>}
     */
    private function pianiDelleCatene(array $scritture, array $inUnPiano): array
    {
        $emissioni = array_keys(array_filter($scritture, fn ($m) => (string) $m->tipo_movimento === 'emissione_rata' && $m->scrittura_padre_id === null));
        $perEmissione = [];
        foreach (array_chunk($emissioni, self::BLOCCO) as $blocco) {
            foreach (DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->whereIn('rate_quote.scrittura_contabile_id', $blocco)
                ->distinct()->get(['rate_quote.scrittura_contabile_id as scrittura', 'rate.piano_rate_id as piano']) as $r) {
                $perEmissione[(int) $r->scrittura][] = (int) $r->piano;
            }
        }
        $fatture = array_map(fn (array $p) => array_values(array_unique($p)), $inUnPiano);
        $tutti = array_values(array_unique(array_merge(...array_values($perEmissione), ...array_values($fatture))));
        $esercizi = [];
        foreach (array_chunk($tutti, self::BLOCCO) as $blocco) {
            foreach (DB::table('piani_rate')->whereIn('id', $blocco)->get(['id', 'esercizio_id']) as $p) {
                $esercizi[(int) $p->id] = $p->esercizio_id === null ? null : (int) $p->esercizio_id;
            }
        }

        return ['emissioni' => $perEmissione, 'fatture' => $fatture, 'esercizi' => $esercizi];
    }

    /**
     * Perché una catena resta nel vecchio con il periodo `$dal`–`$al`, o null se passa: nell'ordine il motivo fisso, l'emissione di un piano che non
     * passa, le date miste, lo storno, il costo maturato prima del nuovo, il piano rate che non passa. Le gestioni le guarda `conto`. `$siSpostano` sono
     * i piani rate che al clic passano (`PianiDelNuovoPeriodo`): una catena con un piano che non è fra loro resta.
     *
     * @param  array<string,mixed>  $c
     * @param  list<int>  $siSpostano
     */
    public function motivo(array $c, string $dal, string $al, array $siSpostano = []): ?string
    {
        if ($c['prima'] !== null) {
            return $c['prima'];
        }
        $restano = array_diff($c['piani'], $siSpostano) !== [];
        if ($c['emissione'] && $restano) {
            return self::EMISSIONE;
        }
        if ($c['dal'] < $dal || $c['al'] > $al) {
            return self::DATE_MISTE;
        }
        if ($c['storno']) {
            return self::STORNO_INCASSO;
        }
        if ($c['maturato'] !== null && $c['maturato'] < $dal) {
            return self::COSTO_MATURATO;
        }

        return $restano ? self::PIANO : null;
    }

    /**
     * Il conto di ciò che passa e di ciò che resta, date le gestioni che il nuovo ha e i piani che passano: ogni catena senza un motivo fisso passa se tutte
     * le sue gestioni passano, altrimenti resta con il motivo `gestione`. I numeri contano le registrazioni (una per scrittura datata nel periodo), gli
     * importi sono la somma dei DARE.
     *
     * @param  list<array<string,mixed>>  $catene
     * @param  list<int>  $gestioniChePassano
     * @param  list<int>  $siSpostano
     * @return array{passano: array<string,mixed>, restano: array<string,mixed>}
     */
    public function conto(array $catene, array $gestioniChePassano, string $dal, string $al, array $siSpostano = []): array
    {
        $passano = ['numero' => 0, 'importo' => 0, 'scritture' => [], 'fatture' => [], 'deleghe' => [], 'per_tipo' => []];
        $restano = ['numero' => 0, 'importo' => 0, 'righe' => [], 'per_motivo' => []];
        foreach ($catene as $c) {
            $mancanti = array_values(array_diff($c['gestioni'], $gestioniChePassano));
            $motivo = $this->motivo($c, $dal, $al, $siSpostano) ?? ($mancanti !== [] ? self::GESTIONE : null);
            $dentro = array_values(array_filter($c['righe'], fn ($r) => $r['data'] >= $dal && $r['data'] <= $al));
            if ($dentro === []) {
                continue;
            }
            foreach ($dentro as $r) {
                if ($motivo === null) {
                    $t = &$passano['per_tipo'][$r['categoria']];
                    $t ??= ['numero' => 0, 'importo' => 0, 'costi' => 0, 'quote' => 0, 'entrate' => 0, 'cassa' => 0];
                    $t['numero']++;
                    foreach (['importo', 'costi', 'quote', 'entrate', 'cassa'] as $k) {
                        $t[$k] += (int) $r[$k];
                    }
                    unset($t);
                    $passano['numero']++;
                    $passano['importo'] += (int) $r['importo'];
                } else {
                    $restano['numero']++;
                    $restano['importo'] += (int) $r['importo'];
                    $restano['righe'][(int) $r['scrittura_id']] = $r + ['motivo' => $motivo, 'gestioni_mancanti' => $mancanti];
                    $m = &$restano['per_motivo'][$motivo];
                    $m ??= ['numero' => 0, 'importo' => 0, 'gestioni' => []];
                    $m['numero']++;
                    $m['importo'] += (int) $r['importo'];
                    $m['gestioni'] = array_values(array_unique([...$m['gestioni'], ...($motivo === self::GESTIONE ? $mancanti : [])]));
                    unset($m);
                }
            }
            if ($motivo === null) {
                $passano['scritture'] = [...$passano['scritture'], ...$c['scritture']];
                $passano['fatture'] = [...$passano['fatture'], ...$c['fatture']];
                $passano['deleghe'] = [...$passano['deleghe'], ...$c['deleghe']];
            }
        }
        $ordine = array_flip(array_keys(AnnoACavallo::CATEGORIE));
        uksort($passano['per_tipo'], fn ($a, $b) => $ordine[$a] <=> $ordine[$b]);
        sort($passano['scritture']);
        sort($passano['fatture']);
        sort($passano['deleghe']);

        return ['passano' => $passano, 'restano' => $restano];
    }

    /**
     * Lo spostamento, dentro la transazione del clic e dopo l'aggancio delle gestioni: passa ciò che il nuovo, con le sue gestioni di adesso, può avere.
     * `$siSpostano` sono i piani rate che passano (`PianiDelNuovoPeriodo::decidi`): le emissioni e le fatture dei loro piani passano con loro.
     * Chiamato di nuovo sullo stesso uscente e sullo stesso nuovo non trova niente da spostare.
     *
     * @param  list<int>  $siSpostano
     * @return array{numero: int, importo: int, per_tipo: array<string, array<string,int>>, id: array<string, list<int>>, restano: array<string,mixed>}
     */
    public function sposta(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo, array $siSpostano = []): array
    {
        $dal = $nuovo->data_inizio->toDateString();
        $al = $nuovo->data_fine->toDateString();
        $catene = $this->catene($condominio, $uscente, $dal, $al, (int) $nuovo->id);
        $gestioni = DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->pluck('gestione_id')->map(fn ($g) => (int) $g)->all();
        $conto = $this->conto($catene, $gestioni, $dal, $al, $siSpostano);
        $p = $conto['passano'];

        return ['numero' => $p['numero'], 'importo' => $p['importo'], 'per_tipo' => $p['per_tipo'],
            'id' => $this->scrivi($uscente, $nuovo, $p['scritture'], $p['fatture'], $p['deleghe']), 'restano' => $conto['restano']];
    }

    /**
     * Porta nel nuovo le registrazioni, le fatture e le deleghe date che sono ancora nell'uscente (e l'esercizio dello storno dei pagamenti ai fornitori che
     * seguono la loro scrittura). Restituisce gli id che l'UPDATE tocca davvero: il registro racconta solo quelli.
     *
     * @param  list<int>  $scritture
     * @param  list<int>  $fatture
     * @param  list<int>  $deleghe
     * @return array<string, list<int>>
     */
    public function scrivi(Esercizio $uscente, Esercizio $nuovo, array $scritture, array $fatture, array $deleghe): array
    {
        $toccateScritture = [];
        $pagamenti = [];
        foreach (array_chunk($scritture, self::BLOCCO) as $blocco) {
            $toccate = DB::table('scritture_contabili')->whereIn('id', $blocco)->where('esercizio_id', $uscente->id)->pluck('id')->map(fn ($i) => (int) $i)->all();
            DB::table('scritture_contabili')->whereIn('id', $toccate)->update(['esercizio_id' => $nuovo->id]);
            $toccateScritture = [...$toccateScritture, ...$toccate];
            $pagamenti = [...$pagamenti, ...DB::table('pagamenti_fornitori')->whereIn('scrittura_contabile_id', $blocco)->where('esercizio_storno_id', $uscente->id)
                ->pluck('id')->map(fn ($i) => (int) $i)->all()];
            DB::table('pagamenti_fornitori')->whereIn('scrittura_contabile_id', $blocco)->where('esercizio_storno_id', $uscente->id)->update(['esercizio_storno_id' => $nuovo->id]);
        }
        $toccateFatture = [];
        foreach (array_chunk($fatture, self::BLOCCO) as $blocco) {
            $toccate = DB::table('fatture_passive')->whereIn('id', $blocco)->where('esercizio_id', $uscente->id)->pluck('id')->map(fn ($i) => (int) $i)->all();
            DB::table('fatture_passive')->whereIn('id', $toccate)->update(['esercizio_id' => $nuovo->id]);
            $toccateFatture = [...$toccateFatture, ...$toccate];
        }
        $toccateDeleghe = [];
        foreach (array_chunk($deleghe, self::BLOCCO) as $blocco) {
            $toccate = DB::table('deleghe_f24')->whereIn('id', $blocco)->where('esercizio_id', $uscente->id)->pluck('id')->map(fn ($i) => (int) $i)->all();
            DB::table('deleghe_f24')->whereIn('id', $toccate)->update(['esercizio_id' => $nuovo->id]);
            $toccateDeleghe = [...$toccateDeleghe, ...$toccate];
        }
        sort($toccateScritture);
        sort($toccateFatture);
        sort($toccateDeleghe);
        sort($pagamenti);

        return ['scritture_contabili' => $toccateScritture, 'fatture_passive' => $toccateFatture, 'deleghe_f24' => $toccateDeleghe, 'pagamenti_fornitori' => $pagamenti];
    }

    /**
     * Ciò che la pagina d'apertura riceve: le catene raggruppate per gestioni e motivi fissi, ogni gruppo con le sue righe (data, tipo, cifre) e le date
     * più vecchia e più nuova della catena; ogni riga con le sue cifre per cassa (`casse`, per l'id della cassa). La pagina rifà il conto con il periodo
     * scritto al passo 2 e con le gestioni spuntate al passo 3 (stesse regole di `motivo` e `conto`); il clic lo rifà sul server. `agganciate` sono le
     * gestioni che un nuovo già creato ha già.
     *
     * @return array{sigillato: bool, gruppi: list<array<string,mixed>>, gestioni: array<int,string>, agganciate: list<int>, motivi: array<string,string>}
     */
    public function perLaPagina(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo): array
    {
        $catene = $this->catene($condominio, $uscente, $nuovo->data_inizio->toDateString(), $nuovo->data_fine->toDateString(), $nuovo->exists ? (int) $nuovo->id : null, true);
        $perCassa = $this->casseDelleScritture($condominio, array_merge(...array_map(fn ($c) => array_column($c['righe'], 'scrittura_id'), $catene) ?: [[]]));
        $gruppi = [];
        foreach ($catene as $c) {
            $chiave = implode('|', [$c['prima'] ?? '', (int) $c['storno'], (int) $c['emissione'], implode(',', $c['piani']), $c['maturato'] ?? '', $c['dal'], $c['al'], implode(',', $c['gestioni'])]);
            $gruppi[$chiave] ??= ['gestioni' => $c['gestioni'], 'prima' => $c['prima'], 'storno' => $c['storno'], 'piani' => $c['piani'], 'emissione' => $c['emissione'],
                'maturato' => $c['maturato'], 'dal' => $c['dal'], 'al' => $c['al'], 'righe' => []];
            foreach ($c['righe'] as $r) {
                $k = $r['data'] . '|' . $r['categoria'];
                $t = &$gruppi[$chiave]['righe'][$k];
                $t ??= ['data' => $r['data'], 'tipo' => $r['categoria'], 'numero' => 0, 'importo' => 0, 'costi' => 0, 'quote' => 0, 'entrate' => 0, 'cassa' => 0, 'casse' => []];
                $t['numero']++;
                foreach (['importo', 'costi', 'quote', 'entrate', 'cassa'] as $campo) {
                    $t[$campo] += (int) $r[$campo];
                }
                foreach ($perCassa[(int) $r['scrittura_id']] ?? [] as $cassa => $netto) {
                    $t['casse'][$cassa] = ($t['casse'][$cassa] ?? 0) + $netto;
                }
                unset($t);
            }
        }
        $ordine = array_flip(array_keys(AnnoACavallo::CATEGORIE));
        foreach ($gruppi as &$g) {
            $g['righe'] = array_values($g['righe']);
            usort($g['righe'], fn ($a, $b) => [$a['data'], $ordine[$a['tipo']]] <=> [$b['data'], $ordine[$b['tipo']]]);
        }
        unset($g);
        $ids = array_values(array_unique(array_merge(...array_map(fn ($c) => $c['gestioni'], $catene) ?: [[]])));
        $nomi = $ids === [] ? [] : DB::table('gestioni')->where('condominio_id', $condominio->id)->whereIn('id', $ids)->orderBy('id')->pluck('nome', 'id')->map(fn ($n) => (string) $n)->all();
        $sigillato = RendicontoVersione::query()->where('esercizio_id', $uscente->id)
            ->whereIn('stato', [RendicontoVersione::PRESENTATA, RendicontoVersione::APPROVATA])->exists();
        $agganciate = $nuovo->exists ? DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->orderBy('gestione_id')->pluck('gestione_id')->map(fn ($g) => (int) $g)->all() : [];

        return ['sigillato' => $sigillato, 'gruppi' => array_values($gruppi), 'gestioni' => $nomi, 'agganciate' => $agganciate, 'motivi' => self::frasi($uscente, $nuovo)];
    }

    /**
     * Le righe di cassa reale di alcune scritture, per scrittura e per cassa (dare meno avere), con lo stesso perimetro del riporto di cassa
     * ({@see RiportoDiCassa::perCassaReale()}): la pagina toglie dal saldo di ogni cassa ciò che al clic passa nel nuovo.
     *
     * @param  list<int>  $scritture
     * @return array<int, array<int,int>>
     */
    private function casseDelleScritture(Condominio $condominio, array $scritture): array
    {
        $perScrittura = [];
        foreach (array_chunk(array_values(array_unique($scritture)), 500) as $blocco) {
            $righe = RiportoDiCassa::senzaAccantonamenti(DB::table('righe_scritture as rs')
                ->join('casse as ca', 'ca.id', '=', 'rs.cassa_id')
                ->where('ca.condominio_id', $condominio->id)->whereIn('ca.tipo', RiportoDiCassa::CASSE_REALI)
                ->whereIn('rs.scrittura_id', $blocco))
                ->groupBy('rs.scrittura_id', 'rs.cassa_id')
                ->select('rs.scrittura_id', 'rs.cassa_id', DB::raw("COALESCE(SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END), 0) as netto"))
                ->get();
            foreach ($righe as $r) {
                if ((int) $r->netto !== 0) {
                    $perScrittura[(int) $r->scrittura_id][(int) $r->cassa_id] = (int) $r->netto;
                }
            }
        }

        return $perScrittura;
    }

    /**
     * Perché un motivo fisso tiene una catena nel vecchio, in parole (la gestione si dice con i nomi, caso per caso).
     *
     * @return array<string,string>
     */
    public static function frasi(Esercizio $uscente, Esercizio $nuovo): array
    {
        $vecchio = AperturaDellEsercizio::detto($uscente, 'del');
        $delNuovo = AperturaDellEsercizio::detto($nuovo, 'del');

        return [
            self::CHIUSO => AperturaDellEsercizio::detto($uscente, 'il') . ' è ' . Esercizio::statoInParole($uscente->stato) . ' e ciò che c\'è scritto non si sposta',
            self::RENDICONTO => 'il rendiconto ' . $vecchio . ' è presentato o approvato: le sue cifre non cambiano',
            self::EMISSIONE => 'le emissioni delle rate seguono il loro piano',
            self::DATE_MISTE => 'sono legate a registrazioni con una data fuori dal periodo ' . $delNuovo . ': una catena passa intera o resta intera',
            self::ALTRO_ESERCIZIO => 'sono legate a registrazioni di un altro esercizio',
            self::APERTURA => 'sono legate all\'apertura di una cassa',
            self::STORNO_INCASSO => 'lo storno di un incasso o di un rimborso resta con la sua emissione',
            self::COSTO_MATURATO => 'il costo è maturato ' . AperturaDellEsercizio::detto($uscente, 'nel'),
            self::PIANO => 'segue il suo piano rate',
        ];
    }

    /**
     * Il consiglio per ogni motivo, in una frase con la maiuscola: che cosa fare, o perché non c'è niente da fare. `gestione` lo dice la pagina con i nomi.
     *
     * @return array<string,string>
     */
    public static function consigli(Esercizio $uscente, Esercizio $nuovo): array
    {
        $vecchio = AperturaDellEsercizio::detto($uscente, 'del');
        $resta = 'Restano ' . AperturaDellEsercizio::detto($uscente, 'nel') . ' con la registrazione a cui sono legate';

        return [
            self::ALTRO_ESERCIZIO => 'Si stornano e si rifanno: la data le porta ' . AperturaDellEsercizio::detto($nuovo, 'nel'),
            // Il motivo («seguono il loro piano») la pagina lo dice già una volta: il consiglio dice dove guardare.
            self::EMISSIONE => 'Passano solo con il loro piano rate: al passo 5 vedi quali piani passano e perché',
            self::DATE_MISTE => $resta,
            self::STORNO_INCASSO => $resta,
            self::COSTO_MATURATO => 'Una fattura con il costo maturato ' . AperturaDellEsercizio::detto($uscente, 'nel') . ' resta nel suo anno',
            self::PIANO => 'Una fattura dentro un piano rate resta con il suo piano',
            self::APERTURA => $resta,
            self::RENDICONTO => 'Il rendiconto ' . $vecchio . ' è presentato o approvato: le sue cifre non cambiano',
            self::CHIUSO => ucfirst(AperturaDellEsercizio::detto($uscente, 'il')) . ' è ' . Esercizio::statoInParole($uscente->stato) . ': restano dove sono',
        ];
    }

    /** Una delega F24 senza la sua registrazione, di un altro esercizio: la catena resta dov'è. @param array<int,object> $deleghe @param list<int> $ids */
    private function delegaAltrove(array $deleghe, array $ids, Esercizio $uscente, ?int $nuovoId): ?string
    {
        foreach ($ids as $id) {
            $d = $deleghe[$id] ?? null;
            $dove = (int) ($d->esercizio_id ?? 0);
            if ($d !== null && $d->scrittura_contabile_id === null && $dove !== 0 && $dove !== (int) $uscente->id && ($nuovoId === null || $dove !== $nuovoId)) {
                return self::ALTRO_ESERCIZIO;
            }
        }

        return null;
    }

    /** Una fattura senza la sua registrazione di competenza, scritta in un altro esercizio: la catena resta dov'è. @param array<int,object> $fatture @param list<int> $ids */
    private function fatturaAltrove(array $fatture, array $ids, Esercizio $uscente, ?int $nuovoId): ?string
    {
        foreach ($ids as $id) {
            $dove = (int) ($fatture[$id]->esercizio_id ?? 0);
            if (($fatture[$id]->senza_competenza ?? false) && $dove !== 0 && $dove !== (int) $uscente->id && ($nuovoId === null || $dove !== $nuovoId)) {
                return self::ALTRO_ESERCIZIO;
            }
        }

        return null;
    }

    /** Il motivo fisso per cui la catena resta nel vecchio, prima dell'emissione e delle date miste, o null. L'emissione la dice `motivo`: segue il suo piano. @param list<object> $membri */
    private function perche(bool $sigillato, array $membri, Esercizio $uscente, ?int $nuovoId): ?string
    {
        if (in_array($uscente->stato, Esercizio::CHIUSI_ALLA_SCRITTURA, true)) {
            return self::CHIUSO;
        }
        if ($sigillato) {
            return self::RENDICONTO;
        }
        foreach ($membri as $m) {
            $dove = (int) $m->esercizio_id;
            if ($dove !== (int) $uscente->id && ($nuovoId === null || $dove !== $nuovoId)) {
                return self::ALTRO_ESERCIZIO;
            }
        }
        foreach ($membri as $m) {
            if ((string) $m->tipo_movimento === 'apertura') {
                return self::APERTURA;
            }
        }

        return null;
    }

    /**
     * Uno storno che ha scritto sulle rate: una figlia di un'emissione, o una rettifica che storna un incasso o un rimborso (resta con la figlia dell'emissione
     * che riporta il credito, che nessun legame diretto unisce a lei).
     */
    private function stornoDiUnIncasso(array $membri, array $scritture): bool
    {
        foreach ($membri as $m) {
            if ((string) $m->tipo_movimento === 'emissione_rata' && $m->scrittura_padre_id !== null) {
                return true;
            }
            if ((string) $m->tipo_movimento === 'rettifica' && $m->scrittura_padre_id !== null
                && in_array((string) ($scritture[(int) $m->scrittura_padre_id]->tipo_movimento ?? ''), ['incasso_rata', 'rimborso_condomino'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tutto ciò che è legato alle registrazioni date, anche a più passi: le scritture (con la riga letta), le fatture, le deleghe e gli archi fra loro.
     * Le registrazioni cancellate non contano.
     *
     * Con `$fatturePartenza` la chiusura parte anche da fatture date, senza che una registrazione le porti (una fattura di un piano rate senza la sua
     * registrazione di competenza). L'ultimo elemento dice, per ogni fattura letta, i piani rate che la tengono.
     *
     * @param  list<int>  $partenza
     * @param  list<int>  $fatturePartenza
     * @return array{0: array<int,object>, 1: array<int,object>, 2: array<int,object>, 3: list<array{0:string,1:string}>, 4: array<int, list<int>>}
     */
    public function chiusura(Condominio $condominio, array $partenza, array $fatturePartenza = []): array
    {
        $scritture = [];
        $fatture = [];
        $deleghe = [];
        $archi = [];
        $inUnPiano = [];
        $letti = [];
        $coda = $partenza;
        $fattureIniziali = array_values(array_unique(array_map('intval', $fatturePartenza)));
        foreach ($fattureIniziali as $id) {
            $fatture[$id] = null;
        }
        while ($coda !== [] || $fattureIniziali !== []) {
            $nuove = [];
            foreach (array_chunk(array_values(array_unique($coda)), self::BLOCCO) as $blocco) {
                foreach (DB::table('scritture_contabili')->where('condominio_id', $condominio->id)->whereNull('deleted_at')->whereIn('id', $blocco)
                    ->get(['id', 'esercizio_id', 'gestione_id', 'data_competenza', 'tipo_movimento', 'scrittura_padre_id']) as $r) {
                    $scritture[(int) $r->id] = $r;
                    $nuove[] = (int) $r->id;
                }
                foreach ($blocco as $id) {
                    $letti[$id] = true;
                }
            }
            $coda = [];
            if ($nuove === [] && $fattureIniziali === []) {
                break;
            }
            foreach ($nuove as $id) {
                if ($scritture[$id]->scrittura_padre_id !== null) {
                    $padre = (int) $scritture[$id]->scrittura_padre_id;
                    $archi[] = ['s' . $id, 's' . $padre];
                    $coda[] = $padre;
                }
            }
            $nuoveFatture = $fattureIniziali;
            $fattureIniziali = [];
            $nuoveDeleghe = [];
            foreach (array_chunk($nuove, self::BLOCCO) as $blocco) {
                // Le figlie.
                foreach (DB::table('scritture_contabili')->whereNull('deleted_at')->whereIn('scrittura_padre_id', $blocco)->get(['id', 'scrittura_padre_id']) as $f) {
                    $archi[] = ['s' . $f->id, 's' . $f->scrittura_padre_id];
                    $coda[] = (int) $f->id;
                }
                // Le fatture di cui sono la competenza.
                foreach (DB::table('fattura_scrittura')->whereIn('scrittura_contabile_id', $blocco)->where('tipo', 'competenza')->get(['fattura_passiva_id', 'scrittura_contabile_id']) as $l) {
                    $archi[] = ['s' . $l->scrittura_contabile_id, 'f' . $l->fattura_passiva_id];
                    if (! isset($fatture[(int) $l->fattura_passiva_id])) {
                        $fatture[(int) $l->fattura_passiva_id] = null;
                        $nuoveFatture[] = (int) $l->fattura_passiva_id;
                    }
                }
                // Le deleghe di cui sono il versamento.
                foreach (DB::table('deleghe_f24')->whereIn('scrittura_contabile_id', $blocco)->get(['id', 'scrittura_contabile_id', 'delega_padre_id', 'esercizio_id', 'data_scadenza', 'data_versamento']) as $d) {
                    if (! array_key_exists((int) $d->id, $deleghe)) {
                        $deleghe[(int) $d->id] = $d;
                        $nuoveDeleghe[] = $d;
                    }
                }
            }
            // Le fatture: la loro riga, le loro altre scritture di competenza, la fattura che storna o che è stornata, la nota collegata, il piano che le tiene.
            $daLeggere = $nuoveFatture;
            while ($daLeggere !== []) {
                $prossime = [];
                foreach (array_chunk($daLeggere, self::BLOCCO) as $blocco) {
                    foreach (DB::table('fatture_passive')->whereIn('id', $blocco)->get(['id', 'esercizio_id', 'gestione_id', 'data_documento', 'competenza_al', 'dati_extra', 'fattura_rettificata_id']) as $f) {
                        $fatture[(int) $f->id] = $f;
                        foreach ($this->fattureLegateDalloStorno($f) as $altra) {
                            $archi[] = ['f' . $f->id, 'f' . $altra];
                            if (! array_key_exists($altra, $fatture)) {
                                $fatture[$altra] = null;
                                $prossime[] = $altra;
                            }
                        }
                        // La nota di credito collegata alla fattura che rettifica: il verso dalla nota alla fattura.
                        if ($f->fattura_rettificata_id !== null) {
                            $altra = (int) $f->fattura_rettificata_id;
                            $archi[] = ['f' . $f->id, 'f' . $altra];
                            if (! array_key_exists($altra, $fatture)) {
                                $fatture[$altra] = null;
                                $prossime[] = $altra;
                            }
                        }
                    }
                    // E il verso dalla fattura alle sue note di credito.
                    foreach (DB::table('fatture_passive')->where('condominio_id', $condominio->id)->whereIn('fattura_rettificata_id', $blocco)->get(['id', 'fattura_rettificata_id']) as $nota) {
                        $archi[] = ['f' . $nota->id, 'f' . $nota->fattura_rettificata_id];
                        if (! array_key_exists((int) $nota->id, $fatture)) {
                            $fatture[(int) $nota->id] = null;
                            $prossime[] = (int) $nota->id;
                        }
                    }
                    // Il legame letto dall'altra parte: chi dice di essere stornata da questa, chi dice di stornarla.
                    foreach (DB::table('fatture_passive')->where('condominio_id', $condominio->id)->where(fn ($q) => $q->whereIn('dati_extra->stornata_da_id', $blocco)
                        ->orWhereIn('dati_extra->audit_trail->fattura_originale_id', $blocco))->get(['id', 'dati_extra']) as $f) {
                        foreach ($this->fattureLegateDalloStorno($f) as $altra) {
                            if (in_array($altra, $blocco, true)) {
                                $archi[] = ['f' . $f->id, 'f' . $altra];
                                if (! array_key_exists((int) $f->id, $fatture)) {
                                    $fatture[(int) $f->id] = null;
                                    $prossime[] = (int) $f->id;
                                }
                            }
                        }
                    }
                    foreach (DB::table('fattura_scrittura')->whereIn('fattura_passiva_id', $blocco)->where('tipo', 'competenza')->get(['fattura_passiva_id', 'scrittura_contabile_id']) as $l) {
                        $archi[] = ['s' . $l->scrittura_contabile_id, 'f' . $l->fattura_passiva_id];
                        $coda[] = (int) $l->scrittura_contabile_id;
                    }
                    foreach (DB::table('piano_rate_fatture')->whereIn('fattura_passiva_id', $blocco)->get(['fattura_passiva_id', 'piano_rate_id']) as $l) {
                        $inUnPiano[(int) $l->fattura_passiva_id][] = (int) $l->piano_rate_id;
                    }
                }
                $daLeggere = $prossime;
            }
            // Le deleghe: la loro scrittura, la delega che stornano e quelle che le stornano.
            while ($nuoveDeleghe !== []) {
                $prossime = [];
                foreach ($nuoveDeleghe as $d) {
                    if ($d->scrittura_contabile_id !== null) {
                        $archi[] = ['d' . $d->id, 's' . $d->scrittura_contabile_id];
                        $coda[] = (int) $d->scrittura_contabile_id;
                    }
                    if ($d->delega_padre_id !== null) {
                        $archi[] = ['d' . $d->id, 'd' . $d->delega_padre_id];
                    }
                }
                $padri = array_values(array_filter(array_map(fn ($d) => $d->delega_padre_id === null ? null : (int) $d->delega_padre_id, $nuoveDeleghe)));
                $figlie = array_map(fn ($d) => (int) $d->id, $nuoveDeleghe);
                foreach (array_chunk($padri, self::BLOCCO) as $blocco) {
                    foreach (DB::table('deleghe_f24')->whereIn('id', $blocco)->get(['id', 'scrittura_contabile_id', 'delega_padre_id', 'esercizio_id', 'data_scadenza', 'data_versamento']) as $d) {
                        if (! array_key_exists((int) $d->id, $deleghe)) {
                            $deleghe[(int) $d->id] = $d;
                            $prossime[] = $d;
                        }
                    }
                }
                foreach (array_chunk($figlie, self::BLOCCO) as $blocco) {
                    foreach (DB::table('deleghe_f24')->whereIn('delega_padre_id', $blocco)->get(['id', 'scrittura_contabile_id', 'delega_padre_id', 'esercizio_id', 'data_scadenza', 'data_versamento']) as $d) {
                        if (! array_key_exists((int) $d->id, $deleghe)) {
                            $deleghe[(int) $d->id] = $d;
                            $prossime[] = $d;
                        }
                    }
                }
                $nuoveDeleghe = $prossime;
            }
            // Le scritture già lette non si rileggono.
            $coda = array_values(array_filter($coda, fn ($id) => ! isset($letti[$id])));
        }

        // Una fattura senza la sua registrazione di competenza conta con il suo esercizio e la sua data del documento, come una registrazione.
        $conCompetenza = [];
        $lette = array_keys(array_filter($fatture));
        foreach (array_chunk($lette, self::BLOCCO) as $blocco) {
            foreach (DB::table('fattura_scrittura')->whereIn('fattura_passiva_id', $blocco)->where('tipo', 'competenza')->pluck('fattura_passiva_id') as $id) {
                $conCompetenza[(int) $id] = true;
            }
        }
        foreach ($lette as $id) {
            $fatture[$id]->senza_competenza = ! isset($conCompetenza[$id]);
        }

        return [$scritture, array_filter($fatture), $deleghe, $archi, $inUnPiano];
    }

    /**
     * Le fatture legate a questa dallo storno: quella che la stornò (`stornata_da_id`) e quella che essa storna (`audit_trail.fattura_originale_id`).
     *
     * @return list<int>
     */
    private function fattureLegateDalloStorno(object $fattura): array
    {
        $extra = is_string($fattura->dati_extra) ? json_decode($fattura->dati_extra, true) : $fattura->dati_extra;
        if (! is_array($extra)) {
            return [];
        }
        $legate = [$extra['stornata_da_id'] ?? null, $extra['audit_trail']['fattura_originale_id'] ?? null];

        return array_values(array_unique(array_map('intval', array_filter($legate, fn ($i) => is_numeric($i) && (int) $i > 0))));
    }

    /**
     * Le catene come componenti connesse: `$radice('s12')` dice a quale catena appartiene il nodo.
     *
     * @param  list<array{0:string,1:string}>  $archi
     */
    private function componenti(array $archi): \Closure
    {
        $padre = [];
        $trova = function (string $x) use (&$padre, &$trova): string {
            $padre[$x] ??= $x;
            while ($padre[$x] !== $x) {
                $padre[$x] = $padre[$padre[$x]];
                $x = $padre[$x];
            }

            return $x;
        };
        foreach ($archi as [$a, $b]) {
            $ra = $trova($a);
            $rb = $trova($b);
            if ($ra !== $rb) {
                $padre[$ra] = $rb;
            }
        }

        return $trova;
    }
}
