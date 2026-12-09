<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Subentro;

use App\Helpers\MoneyHelper;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RigaRiparto;
use App\Models\Gestionale\SceltaSpesaNelPassaggio;
use App\Models\Gestionale\SceltaSpesaSenzaPeriodo;
use App\Models\Gestionale\Subentro;
use App\Services\Gestionale\AChiVaLaSpesaVecchia;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Support\ProRataTemporis;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La spesa di una sola unità che l'amministratore ha dato a una persona nel piano («chi indico io», {@see SceltaSpesaSenzaPeriodo::PERSONA}), quando
 * quella persona esce dall'unità con un passaggio. L'amministratore sceglie nel passaggio come va da lì in poi: resta tutta a chi esce (già scelta),
 * si divide per giorni sul tratto di chi esce, passa tutta a chi entra, o due importi a mano. La scelta si scrive come due cifre in centesimi
 * ({@see SceltaSpesaNelPassaggio}).
 *
 * Una funzione sola dice, per ogni riga di fattura, chi paga quanto ({@see perRighe()}): parte dalla persona del piano con tutto l'importo e applica in
 * ordine le scelte dei passaggi non annullati. La leggono il motore del riparto, il consuntivo per persona e il conguaglio, così le cifre sono le
 * stesse dappertutto.
 *
 * La scelta si offre nella vendita (anche con la riserva d'usufrutto e nella donazione) e nell'usufrutto (costituzione ed estinzione), con «Resta» già
 * scelta; non nella successione né nella locazione. Non si offre per una spesa il cui periodo è finito prima del giorno dell'atto, né in un esercizio
 * chiuso: lì la spesa resta com'è.
 */
final class SpeseAssegnateNelPassaggio
{
    /** I passaggi in cui la scelta non c'è: la spesa resta a chi l'aveva. */
    private const SENZA_SCELTA = ['successione', 'inizio_locazione', 'fine_locazione'];

    /**
     * Chi paga quanto di ogni riga di fattura data a una persona nel piano: `riga_fattura_id => [anagrafica_id => centesimi]`, con la somma uguale
     * all'importo della riga. Una riga senza «chi indico io» non c'è nell'esito.
     *
     * Una scelta di un passaggio il cui uscente non ha più una parte della spesa (la scelta del carrello è cambiata dopo) non vale.
     *
     * @param  list<int>  $righe
     * @return array<int, array<int, int>>
     */
    public static function perRighe(array $righe): array
    {
        $righe = array_values(array_unique(array_map('intval', $righe)));
        if ($righe === []) {
            return [];
        }
        $persone = DB::table('scelte_spese_senza_periodo')->whereIn('riga_fattura_id', $righe)->where('scelta', SceltaSpesaSenzaPeriodo::PERSONA)
            ->whereNotNull('anagrafica_id')->pluck('anagrafica_id', 'riga_fattura_id')->map(fn ($id) => (int) $id)->all();
        if ($persone === []) {
            return [];
        }
        $lordi = DB::table('righe_fattura')->whereIn('id', array_keys($persone))->get(['id', 'importo_imponibile', 'importo_iva'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => (int) $r->importo_imponibile + (int) $r->importo_iva])->all();
        $passaggi = DB::table('scelte_spese_nel_passaggio as s')->join('subentri as sub', 'sub.id', '=', 's.subentro_id')
            ->whereNull('sub.annullato_il')->whereIn('s.riga_fattura_id', array_keys($persone))
            ->orderBy('sub.decorrenza')->orderBy('sub.id')
            ->get(['s.riga_fattura_id', 's.anagrafica_uscente_id', 's.anagrafica_entrante_id', 's.importo_uscente', 's.importo_entrante'])
            ->groupBy('riga_fattura_id');

        $esito = [];
        foreach ($persone as $riga => $persona) {
            $parti = [$persona => (int) ($lordi[$riga] ?? 0)];
            foreach ($passaggi[$riga] ?? [] as $p) {
                $u = (int) $p->anagrafica_uscente_id;
                $e = (int) $p->anagrafica_entrante_id;
                $tot = (int) $p->importo_uscente + (int) $p->importo_entrante;
                $parte = (int) ($parti[$u] ?? 0);
                if ($u === 0 || $e === 0 || $parte === 0 || $tot === 0) {
                    continue;
                }
                $va = $parte === $tot ? (int) $p->importo_entrante : (int) round($parte * (int) $p->importo_entrante / $tot);
                $parti[$u] = $parte - $va;
                $parti[$e] = ($parti[$e] ?? 0) + $va;
            }
            $esito[(int) $riga] = array_filter($parti, fn (int $c) => $c !== 0);
        }

        return $esito;
    }

    /** {@see perRighe()} per una riga sola. @return array<int, int> */
    public static function perRiga(int $riga): array
    {
        return self::perRighe([$riga])[$riga] ?? [];
    }

    /** La riga ha almeno una scelta di un passaggio non annullato? Senza, il motore e il consuntivo leggono la scelta del carrello come prima. */
    public static function conPassaggi(array $righe): array
    {
        $righe = array_values(array_unique(array_map('intval', $righe)));

        return $righe === [] ? [] : array_flip(DB::table('scelte_spese_nel_passaggio as s')->join('subentri as sub', 'sub.id', '=', 's.subentro_id')
            ->whereNull('sub.annullato_il')->whereIn('s.riga_fattura_id', $righe)->distinct()->pluck('s.riga_fattura_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * Le spese che l'amministratore ha dato a chi esce, sulle unità del passaggio, per il riquadro: una per riga di fattura con la parte di chi esce, le
     * cifre delle quattro scelte e i nomi veri. Vuoto nei passaggi senza la scelta.
     *
     * Restano fuori la spesa il cui periodo (quello del piano da cui è stata data) finisce prima del giorno dell'atto, quella di un esercizio chiuso e
     * quella di cui chi esce non ha giorni prima dell'atto.
     *
     * @param  list<int>  $immobileIds
     * @return list<array<string, mixed>>
     */
    public function elenco(int $uscenteId, array $immobileIds, CarbonImmutable $decorrenza, string $tipo, ?string $sottotipo, ?int $entranteId, ?string $entrante, ?string $uscente = null): array
    {
        if (in_array($tipo, self::SENZA_SCELTA, true) || $immobileIds === []) {
            return [];
        }
        $righe = DB::table('scelte_spese_senza_periodo as s')->join('righe_fattura as rf', 'rf.id', '=', 's.riga_fattura_id')
            ->join('fatture_passive as fp', 'fp.id', '=', 'rf.fattura_passiva_id')->leftJoin('immobili as i', 'i.id', '=', 'rf.immobile_id')
            ->where('s.scelta', SceltaSpesaSenzaPeriodo::PERSONA)->whereNotNull('s.anagrafica_id')->whereIn('rf.immobile_id', $immobileIds)
            ->orderBy('rf.id')
            ->get(['rf.id', 'rf.descrizione', 'rf.immobile_id', 'rf.importo_imponibile', 'rf.importo_iva', 'fp.data_documento', 's.piano_rate_id', 'i.nome as immobile_nome', 'i.interno']);
        if ($righe->isEmpty()) {
            return [];
        }
        $parti = self::perRighe($righe->pluck('id')->all());
        $competenza = app(CompetenzaDelPiano::class);
        $uscente ??= (string) DB::table('anagrafiche')->where('id', $uscenteId)->value('nome');
        $entrante ??= $entranteId === null ? 'chi entra' : (string) DB::table('anagrafiche')->where('id', $entranteId)->value('nome');
        $riserva = $tipo === 'vendita' && $sottotipo === Subentro::RISERVA_USUFRUTTO;

        $esito = [];
        foreach ($righe as $r) {
            $parte = (int) ($parti[(int) $r->id][$uscenteId] ?? 0);
            if ($parte === 0) {
                continue;
            }
            $piano = $r->piano_rate_id === null ? null : PianoRate::with('gestione')->find((int) $r->piano_rate_id);
            $esercizio = $piano === null ? null : $competenza->esercizioDelPiano($piano);
            if ($esercizio === null || Esercizio::statoChiusoAllaScrittura($esercizio->stato)) {
                continue;
            }
            $base = $competenza->perPiano($piano, $esercizio)?->periodi;
            if ($base === null || $base->al()->lt($decorrenza)) {
                continue;
            }
            $giorno = substr((string) $r->data_documento, 0, 10);
            $tratto = AChiVaLaSpesaVecchia::trattoDellaPersona((int) $r->immobile_id, $uscenteId, $giorno, $base);
            if ($tratto === null || ! $tratto->dal->lt($decorrenza)) {
                continue;
            }
            $giorni = ProRataTemporis::dividi($parte, $tratto, $decorrenza);
            $lordo = (int) $r->importo_imponibile + (int) $r->importo_iva;
            $cifre = fn (int $u, int $e) => ['uscente' => $u, 'entrante' => $e, 'uscente_formattato' => MoneyHelper::format($u), 'entrante_formattato' => MoneyHelper::format($e)];
            $esito[] = [
                'riga_fattura_id' => (int) $r->id,
                'descrizione' => trim((string) $r->descrizione) !== '' ? trim((string) $r->descrizione) : 'Spesa dell\'unità',
                'unita' => trim((string) $r->immobile_nome) !== '' ? trim((string) $r->immobile_nome) : 'Interno ' . trim((string) $r->interno),
                'immobile_id' => (int) $r->immobile_id,
                'importo' => $lordo,
                'importo_formattato' => MoneyHelper::format($lordo),
                'parte' => $parte,
                'parte_formattata' => MoneyHelper::format($parte),
                'fattura_del' => CarbonImmutable::parse($giorno)->format('d/m/Y'),
                'piano' => (string) $piano->nome,
                'piano_rate_id' => (int) $piano->id,
                'gestione_id' => (int) $piano->gestione_id,
                'esercizio_id' => (int) $esercizio->id,
                'uscente_id' => $uscenteId,
                'uscente' => $uscente,
                'entrante_id' => $entranteId,
                'entrante' => $entrante,
                'tratto' => ['dal' => $tratto->dal->toDateString(), 'al' => $tratto->al->toDateString()],
                'riserva' => $riserva,
                'consigliata' => SceltaSpesaNelPassaggio::RESTA,
                'scelte' => [
                    SceltaSpesaNelPassaggio::RESTA => $cifre($parte, 0),
                    SceltaSpesaNelPassaggio::GIORNI => $cifre((int) $giorni['uscente'], (int) $giorni['entrante'])
                        + ['giorni_uscente' => (int) $giorni['giorni_uscente'], 'giorni_entrante' => (int) $giorni['giorni_entrante']],
                    SceltaSpesaNelPassaggio::PASSA => $cifre(0, $parte),
                ],
            ];
        }

        return $esito;
    }

    /**
     * Le scelte del modulo sulle spese del riquadro, nella forma che il conguaglio e la scrittura leggono: `riga_fattura_id => [scelta, uscente,
     * entrante, giorni_uscente, giorni_entrante, nota]`, una per ogni spesa del riquadro («resta» dove il modulo non ha scritto niente). «Due importi a
     * mano» con un importo mancante, la somma sbagliata o un importo fuori da zero e la parte di chi esce si rifiutano con la frase. Una riga che il
     * riquadro non ha (il modulo di prima di un cambio di chi esce o della data, o la spesa di un'altra persona nei passaggi registrati insieme) non
     * conta: il riquadro di adesso è quello che si scrive.
     *
     * @param  list<array<string, mixed>>  $elenco  {@see elenco()}
     * @param  array<int, array{scelta?: ?string, uscente?: ?int, entrante?: ?int, nota?: ?string}>  $date
     * @return array<int, array{scelta: string, uscente: int, entrante: int, giorni_uscente: ?int, giorni_entrante: ?int, nota: ?string}>
     *
     * @throws ValidationException
     */
    public static function risolvi(array $elenco, array $date): array
    {
        $errori = [];
        $perRiga = [];
        foreach ($elenco as $b) {
            $perRiga[(int) $b['riga_fattura_id']] = $b;
        }
        $esito = [];
        foreach ($perRiga as $riga => $b) {
            $d = $date[$riga] ?? [];
            $scelta = (string) ($d['scelta'] ?? SceltaSpesaNelPassaggio::RESTA);
            $nota = isset($d['nota']) && trim((string) $d['nota']) !== '' ? trim((string) $d['nota']) : null;
            if (! in_array($scelta, SceltaSpesaNelPassaggio::SCELTE, true)) {
                $errori["spese_assegnate.{$riga}"] = 'Scegli come va la spesa «' . $b['descrizione'] . '».';

                continue;
            }
            if ($scelta === SceltaSpesaNelPassaggio::A_MANO) {
                $u = $d['uscente'] ?? null;
                $e = $d['entrante'] ?? null;
                if ($u === null || $e === null) {
                    $errori["spese_assegnate.{$riga}"] = sprintf('Scrivi i due importi della spesa «%s»: a %s e a %s.', $b['descrizione'], $b['uscente'], $b['entrante']);
                } elseif ($u < 0 || $e < 0 || $u > $b['parte'] || $e > $b['parte']) {
                    $errori["spese_assegnate.{$riga}"] = sprintf('Ognuno dei due importi della spesa «%s» va da %s a %s.', $b['descrizione'], MoneyHelper::format(0), $b['parte_formattata']);
                } elseif ($u + $e !== (int) $b['parte']) {
                    $errori["spese_assegnate.{$riga}"] = sprintf('La somma dei due importi della spesa «%s» deve fare %s: hai scritto %s e %s.', $b['descrizione'], $b['parte_formattata'],
                        MoneyHelper::format((int) $u), MoneyHelper::format((int) $e));
                }
                $esito[$riga] = ['scelta' => $scelta, 'uscente' => (int) $u, 'entrante' => (int) $e, 'giorni_uscente' => null, 'giorni_entrante' => null, 'nota' => $nota];

                continue;
            }
            $c = $b['scelte'][$scelta];
            $esito[$riga] = ['scelta' => $scelta, 'uscente' => (int) $c['uscente'], 'entrante' => (int) $c['entrante'],
                'giorni_uscente' => $c['giorni_uscente'] ?? null, 'giorni_entrante' => $c['giorni_entrante'] ?? null, 'nota' => $nota];
        }
        if ($errori !== []) {
            throw ValidationException::withMessages($errori);
        }

        return $esito;
    }

    /**
     * La coppia di ogni spesa scelta, per il conguaglio del passaggio: la parte di chi entra riportata alla parte di chi esce che nessun ricalcolo
     * cambia più (la «parte fissata»), divisa per gestione ed esercizio.
     *
     * La parte fissata di chi esce è quella che ha nelle quote dei piani che non si ricalcolano più (emesse o in bozza; anche le bozze passate a lui
     * con un passaggio di prima) più quella che gli è arrivata con la coppia di un passaggio di prima. La parte che sta in un piano che si ricalcola
     * ancora la prende «Ricalcola», con la stessa funzione. La coppia è lorda: le rate in bozza che passano a chi entra con questo passaggio si tolgono
     * nel gruppo della loro gestione, come per le altre spese; `nella_bozza` dice quanto di questa spesa è dentro quelle rate.
     *
     * @param  array<int, array{scelta: string, uscente: int, entrante: int}>  $scelte
     * @param  list<int>  $quotePassate  le quote in bozza che passano a chi entra con questo passaggio
     * @return list<array{riga_fattura_id: int, scelta: string, immobile_id: int, gestione_id: int, esercizio_id: ?int, importo: int, nella_bozza: int}>
     */
    public function coppie(int $uscenteId, array $scelte, array $quotePassate = []): array
    {
        $esito = [];
        if ($scelte === []) {
            return [];
        }
        $parti = self::perRighe(array_keys($scelte));
        $passate = array_flip(array_map('intval', $quotePassate));
        foreach ($scelte as $riga => $s) {
            $parte = (int) ($parti[(int) $riga][$uscenteId] ?? 0);
            $e = (int) $s['entrante'];
            if ($parte === 0 || $e === 0) {
                continue;
            }
            [$pezzi, $perQuota] = $this->parteFissata((int) $riga, $uscenteId);
            $fissata = (int) array_sum(array_column($pezzi, 'importo'));
            if ($fissata === 0) {
                continue;
            }
            $totale = (int) round($e * $fissata / $parte);
            $divisa = MoneyHelper::ripartisciPerQuote($totale, array_map(fn (array $p) => (float) abs($p['importo']), $pezzi));
            $nellaBozza = 0;
            foreach ($perQuota as $quotaId => $cents) {
                if (isset($passate[$quotaId])) {
                    $nellaBozza += $cents;
                }
            }
            foreach ($pezzi as $i => $p) {
                if ((int) ($divisa[$i] ?? 0) === 0) {
                    continue;
                }
                $esito[] = ['riga_fattura_id' => (int) $riga, 'scelta' => (string) $s['scelta'], 'immobile_id' => $p['immobile_id'], 'gestione_id' => $p['gestione_id'],
                    'esercizio_id' => $p['esercizio_id'], 'importo' => (int) $divisa[$i], 'nella_bozza' => 0];
            }
            // Le rate in bozza che passano sono della gestione del loro piano: la parte di questa spesa dentro di loro si dice sul primo pezzo.
            foreach ($esito as $k => $x) {
                if ($x['riga_fattura_id'] === (int) $riga) {
                    $esito[$k]['nella_bozza'] = $nellaBozza;
                    break;
                }
            }
        }

        return $esito;
    }

    /**
     * La parte fissata di chi esce in una spesa: i pezzi per gestione ed esercizio e, per ogni quota che chi esce ha, quanto di questa spesa contiene.
     *
     * @return array{0: list<array{gestione_id: int, esercizio_id: ?int, immobile_id: int, importo: int}>, 1: array<int, int>}
     */
    private function parteFissata(int $riga, int $uscenteId): array
    {
        $pezzi = [];
        $perQuota = [];
        $immobileId = (int) DB::table('righe_fattura')->where('id', $riga)->value('immobile_id');
        $competenza = app(CompetenzaDelPiano::class);
        // Le righe del riparto di questa spesa, per piano e per chi il piano l'ha chiesta.
        $chieste = DB::table('righe_riparto')->where('riga_fattura_id', $riga)->where('tipo', RigaRiparto::TIPO_AD_PERSONAM)
            ->groupBy('piano_rate_id', 'anagrafica_id')->select('piano_rate_id', 'anagrafica_id', DB::raw('SUM(importo) as importo'))->get();
        $immutabili = array_flip(PianoRate::immutabiliFra($chieste->pluck('piano_rate_id')->all()));
        foreach ($chieste->groupBy('piano_rate_id') as $pianoId => $perChi) {
            if (! isset($immutabili[(int) $pianoId])) {
                continue;
            }
            $piano = PianoRate::find((int) $pianoId);
            if ($piano === null) {
                continue;
            }
            $quote = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $pianoId)
                ->where('rate_quote.immobile_id', $immobileId)->where('rate_quote.stato', '!=', 'annullata')
                ->get(['rate_quote.id', 'rate_quote.anagrafica_id', 'rate_quote.importo', 'rate_quote.regole_calcolo']);
            $letta = $quote->map(function ($q) {
                $regole = is_string($q->regole_calcolo) ? (json_decode($q->regole_calcolo, true) ?: []) : (array) $q->regole_calcolo;

                return ['id' => (int) $q->id, 'di' => (int) $q->anagrafica_id, 'righe_di' => (int) ($regole['riassegnazione']['righe_di'] ?? $q->anagrafica_id),
                    'pura' => (int) ($regole['importi']['quota_pura_gestione'] ?? $q->importo)];
            });
            $qui = 0;
            foreach ($perChi as $c) {
                $sue = $letta->where('righe_di', (int) $c->anagrafica_id);
                $totale = (int) $sue->sum('pura');
                if ($totale === 0) {
                    continue;
                }
                foreach ($sue->where('di', $uscenteId) as $q) {
                    $cents = (int) round($q['pura'] * (int) $c->importo / $totale);
                    $perQuota[$q['id']] = ($perQuota[$q['id']] ?? 0) + $cents;
                    $qui += $cents;
                }
            }
            if ($qui !== 0) {
                $pezzi[] = ['gestione_id' => (int) $piano->gestione_id, 'esercizio_id' => $competenza->esercizioDelPiano($piano)?->id, 'immobile_id' => $immobileId, 'importo' => $qui];
            }
        }
        // La parte arrivata a chi esce con la coppia di un passaggio di prima.
        foreach (DB::table('scelte_spese_nel_passaggio as s')->join('subentri as sub', 'sub.id', '=', 's.subentro_id')->whereNull('sub.annullato_il')
            ->where('s.riga_fattura_id', $riga)->where('s.anagrafica_entrante_id', $uscenteId)->where('s.importo_nella_coppia', '!=', 0)
            ->get(['s.importo_nella_coppia', 's.gestione_id', 's.esercizio_id']) as $s) {
            $pezzi[] = ['gestione_id' => (int) $s->gestione_id, 'esercizio_id' => $s->esercizio_id === null ? null : (int) $s->esercizio_id, 'immobile_id' => $immobileId,
                'importo' => (int) $s->importo_nella_coppia];
        }

        return [$pezzi, $perQuota];
    }

    /**
     * Le scelte del passaggio nella forma del registro del passaggio (`registro['spese_assegnate']`): per ogni spesa del riquadro la scelta, le due
     * cifre, quanto è andato nella coppia e la nota. Lo storico e il registro delle modifiche le leggono da qui.
     *
     * @param  list<array<string, mixed>>  $riquadro  il riquadro dell'anteprima (`spese_assegnate`)
     * @return list<array<string, mixed>>
     */
    public static function perIlRegistro(array $riquadro, bool $conCoppia): array
    {
        return array_map(fn (array $b) => ['riga_fattura_id' => (int) $b['riga_fattura_id'], 'descrizione' => (string) $b['descrizione'], 'importo' => (int) $b['importo'],
            'parte' => (int) $b['parte'], 'uscente' => (string) $b['uscente'], 'entrante' => (string) $b['entrante'], 'scelta' => (string) $b['scelta'],
            'importo_uscente' => (int) $b['importo_uscente'], 'importo_entrante' => (int) $b['importo_entrante'], 'nella_coppia' => (int) $b['nella_coppia'],
            'coppia_scritta' => $conCoppia, 'nota' => $b['nota']], $riquadro);
    }

    /**
     * Scrive le scelte del passaggio, una per spesa del riquadro (anche «resta», con la sua nota), con le cifre che l'anteprima ha mostrato.
     *
     * @param  list<array<string, mixed>>  $riquadro  il riquadro dell'anteprima (`spese_assegnate`)
     * @param  list<array<string, mixed>>  $coppie  {@see coppie()}, come l'ha calcolata il conguaglio
     */
    public function scrivi(Subentro $subentro, array $riquadro, array $coppie, ?int $userId): void
    {
        foreach ($riquadro as $b) {
            $riga = (int) $b['riga_fattura_id'];
            $primo = collect($coppie)->first(fn (array $c) => (int) $c['riga_fattura_id'] === $riga);
            $giorni = $b['scelta'] === SceltaSpesaNelPassaggio::GIORNI ? $b['scelte'][SceltaSpesaNelPassaggio::GIORNI] : null;
            SceltaSpesaNelPassaggio::create([
                'condominio_id' => (int) $subentro->condominio_id, 'subentro_id' => (int) $subentro->id, 'riga_fattura_id' => $riga, 'scelta' => (string) $b['scelta'],
                'anagrafica_uscente_id' => (int) $b['uscente_id'], 'anagrafica_entrante_id' => $b['entrante_id'],
                'importo_uscente' => (int) $b['importo_uscente'], 'importo_entrante' => (int) $b['importo_entrante'],
                'giorni_uscente' => $giorni['giorni_uscente'] ?? null, 'giorni_entrante' => $giorni['giorni_entrante'] ?? null,
                'importo_nella_coppia' => (int) $b['nella_coppia'],
                'gestione_id' => $primo['gestione_id'] ?? $b['gestione_id'], 'esercizio_id' => $primo['esercizio_id'] ?? $b['esercizio_id'],
                'nota' => $b['nota'], 'user_id' => $userId,
            ]);
        }
    }

    /**
     * Le frasi di «Cosa cambierà» per una spesa scelta: che cosa succede e la cifra del conguaglio; con un piano che si ricalcola ancora, che cosa
     * chiederà «Ricalcola».
     *
     * @param  array<string, mixed>  $b  la spesa del riquadro
     * @param  array<string, mixed>  $s  la scelta risolta
     * @return list<string>
     */
    public static function frasi(array $b, array $s, int $coppia, int $nellaBozza, bool $ricalcolabile): array
    {
        $come = SceltaSpesaNelPassaggio::inParole((string) $s['scelta'], (string) $b['uscente'], (string) $b['entrante']);
        $frasi = [sprintf('%s, %s: %s.', $b['descrizione'], $b['importo_formattato'], $come)];
        $nellaCoppia = $coppia - $nellaBozza;
        if ($nellaBozza !== 0) {
            $frasi[] = sprintf('La rata in bozza che passa a %s ne porta %s.', $b['entrante'], MoneyHelper::format($nellaBozza));
        }
        $frasi[] = $nellaCoppia === 0 && (int) $s['entrante'] === 0
            ? sprintf('Conguaglio di questa spesa: %s, a %s non passa niente.', MoneyHelper::format(0), $b['entrante'])
            // Chi la deve e chi la ha a credito, detti per nome: «da X a Y» si leggeva al contrario.
            : ($nellaCoppia === 0
                ? ($nellaBozza !== 0 ? sprintf('Conguaglio di questa spesa: %s, la parte di %s è nella rata in bozza.', MoneyHelper::format(0), $b['entrante'])
                    : sprintf('Conguaglio di questa spesa: %s.', MoneyHelper::format(0)))
                : ($nellaCoppia > 0
                    ? sprintf('Conguaglio di questa spesa: %s a debito di %s, a credito di %s.', MoneyHelper::format($nellaCoppia), $b['entrante'], $b['uscente'])
                    : sprintf('Conguaglio di questa spesa: %s a credito di %s, a debito di %s.', MoneyHelper::format(-$nellaCoppia), $b['entrante'], $b['uscente'])));
        if ($ricalcolabile && (int) $s['entrante'] !== 0) {
            $frasi[] = sprintf('Il piano «%s» non ha niente a giornale: con «Ricalcola» chiede %s a %s e %s a %s.', $b['piano'], MoneyHelper::format((int) $s['uscente']), $b['uscente'],
                MoneyHelper::format((int) $s['entrante']), $b['entrante']);
        }
        if ($s['nota'] !== null) {
            $frasi[] = sprintf('Nota: «%s»', mb_strlen((string) $s['nota']) > 60 ? rtrim(mb_substr((string) $s['nota'], 0, 57)) . '…' : $s['nota']);
        }

        return $frasi;
    }
}
