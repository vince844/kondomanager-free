<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\StatoPianoRate;
use App\Helpers\MoneyHelper;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use Illuminate\Support\Facades\DB;

/**
 * Quanto resta da pagare delle rate di un piano, quota per quota (Coda 1126, decisione 1598): la cifra del piano, quanto è già pagato, quanto ne ha
 * portato nel nuovo esercizio una chiusura, e l'acconto non ancora scalato che l'emissione toglierà da lì. È una lettura: il piano, le rate e la
 * contabilità restano come sono. La usa la stampa «Solo quanto resta» dello scadenziario; la colonna «Resta» della issue #81 (Coda 783) userà la stessa.
 *
 * L'acconto è della gestione, non del piano, e va dove lo scaleranno le emissioni: una volta sola, sulle quote della persona da emettere (né riportate, né
 * annullate) del piano stampato e degli altri piani approvati della stessa gestione, nell'ordine in cui le emissioni le prenderebbero: la scadenza della
 * rata, poi il piano, il numero della rata (la rata 0 compresa) e la quota ({@see daEmettere()}). Ogni quota ne prende con la regola dello scalo
 * ({@see ScaloDegliAcconti::passiDelloScalo()}), fino al saldo che l'emissione di quel piano userebbe ({@see ScaloDegliAcconti::accontiDelPiano()}): così
 * l'acconto «per l'anno dopo» va solo ai piani di un esercizio seguente. La stampa di un piano toglie la parte che cade sulle sue rate, e sotto il nome dice
 * dove va il resto. Il caso: Bianchi ha € 150,00 in acconto, la rata del «Piano della differenza 2026» di € 100,00 il 20/01 e la 1ª del preventivo di
 * € 300,00 il 31/01; la differenza dice € 0,00 e «€ 50,00 vanno sulle rate di «Preventivo 2026»», il preventivo € 250,00.
 *
 * Una rata da emettere con un numero più basso di una rata già emessa dello stesso piano è rimasta indietro: viene dopo le altre. Il caso: Verdi ha la
 * rata 0 di € 50,00 non emessa e la 1ª e la 2ª emesse e pagate, con un acconto di € 200,00; la 3ª dice € 100,00 e la 0ª resta € 50,00, come dopo
 * l'emissione della 3ª. Lo scalo non torna sulle rate già emesse: Rossi ha la 2ª emessa e non pagata (€ 250,00) e un acconto di € 100,00; la 2ª resta
 * € 250,00, come nell'estratto conto e nei solleciti, e la 3ª dice € 150,00.
 *
 * Il credito di una quota sotto zero (la rata 0 dei saldi dell'anno prima) resta dov'è: il programma non lo sposta da solo, lo usa il condòmino quando
 * lo chiede.
 */
final class QuantoRestaDaPagare
{
    /** La frase di un acconto quando il piano non ha rate da emettere per quella persona. */
    public const NESSUNA_RATA = 'resta in acconto: in questo piano non c\'è una rata da emettere da cui toglierlo';

    /** La frase di un acconto quando le rate da emettere della persona ci sono, ma sono già pagate. */
    public const RATE_PAGATE = 'resta in acconto: le rate da emettere di questo piano non chiedono più niente';

    public function __construct(private readonly ScaloDegliAcconti $scalo) {}

    /**
     * Le quote del piano con quanto resta, le rate emesse e gli acconti delle persone con dove vanno.
     *
     * - `quote`: per quota la cifra del piano, i pagati (il versato davvero, {@see RataQuote::versato()}), i riportati da una chiusura, l'acconto che
     *   l'emissione toglierà e quanto resta (`importo − importo_pagato − acconto`, col segno: sotto zero è un credito), e per un credito chiuso se è stato
     *   usato o rimborsato;
     * - `emesse`: per rata, se è emessa (una sua quota è a giornale, il criterio dell'emissione);
     * - `acconti`: per persona l'acconto (saldo, giorno e quanti versamenti), quanto ne è tolto dalle rate di questo piano e da quali, quanto va sulle
     *   rate degli altri piani della gestione, quanto avanza, se una rata emessa prima resta da pagare, se il piano ha rate da emettere per lei, e la parte
     *   tolta da ogni sua unità (0 per le quote senza unità).
     *
     * @return array{
     *     quote: array<int, array{piano:int, pagati:int, riportati:int, acconto:int, resta:int, riportata:bool, riportata_nel:?string, parole_del_riporto:?string, numero_rata:int, chiuso_da:?string}>,
     *     emesse: array<int, bool>,
     *     acconti: array<int, array{saldo:int, data:?string, quanti:int, tolto:int, altrove:list<array{nome:string, importo:int}>, avanza:int, rate:list<int>, dopo_una_emessa:bool, da_emettere:bool, per_unita:array<int, array{tolto:int, rate:list<int>}>}>
     * }
     */
    public function delPiano(PianoRate $piano): array
    {
        $piano->loadMissing('rate.rateQuote');
        $rate = $piano->rate->sortBy('numero_rata')->values();
        RataQuote::caricaIlDoveDelRiporto($rate->flatMap->rateQuote);
        $chiusoDa = self::comeSiEChiusoIlCredito($rate->flatMap->rateQuote);

        $emesse = [];
        $quote = [];
        foreach ($rate as $rata) {
            $emesse[(int) $rata->id] = self::emessa($rata);
            foreach ($rata->rateQuote as $q) {
                $quote[(int) $q->id] = [
                    'piano' => (int) $q->importo,
                    'pagati' => $q->versato(),
                    'riportati' => (int) $q->riportato,
                    'acconto' => 0,
                    'resta' => (int) $q->importo - (int) $q->importo_pagato,
                    'riportata' => $q->riportata(),
                    'riportata_nel' => $q->riportataNel(),
                    'parole_del_riporto' => $q->paroleDelRiporto(),
                    'numero_rata' => (int) $rata->numero_rata,
                    'chiuso_da' => $chiusoDa[(int) $q->id] ?? null,
                ];
            }
        }

        $diQuesto = $this->scalo->accontiDelPiano($piano);
        if ($diQuesto === []) {
            return ['quote' => $quote, 'emesse' => $emesse, 'acconti' => []];
        }

        // Gli altri piani approvati della gestione, e per ognuno il saldo che la sua emissione userebbe.
        $altri = PianoRate::query()->where('condominio_id', $piano->condominio_id)->where('gestione_id', $piano->gestione_id)->where('id', '!=', $piano->id)
            ->where('stato', StatoPianoRate::APPROVATO->value)->with('rate.rateQuote')->orderBy('id')->get();
        $tetti = [(int) $piano->id => $diQuesto];
        $nomi = [];
        foreach ($altri as $altro) {
            $tetti[(int) $altro->id] = $this->scalo->accontiDelPiano($altro);
            $nomi[(int) $altro->id] = (string) $altro->nome;
        }
        $voci = self::daEmettere(collect([$piano])->concat($altri));

        $acconti = [];
        foreach ($diQuesto as $persona => $l) {
            $preso = 0;
            $tolto = 0;
            $numeri = [];
            $perUnita = [];
            $altrove = [];
            $daEmettere = false;
            foreach ($voci as $v) {
                if ((int) $v['quota']->anagrafica_id !== (int) $persona) {
                    continue;
                }
                $qui = $v['piano'] === (int) $piano->id;
                $daEmettere = $daEmettere || ($qui && (int) $v['quota']->importo > 0);
                $tetto = (int) ($tetti[$v['piano']][$persona]['saldo'] ?? 0) - $preso;
                foreach (ScaloDegliAcconti::passiDelloScalo($tetto, [$v['quota']]) as ['quota' => $q, 'importo' => $x]) {
                    $preso += $x;
                    if (! $qui) {
                        $altrove[$v['piano']] = ($altrove[$v['piano']] ?? 0) + $x;
                        continue;
                    }
                    $id = (int) $q->id;
                    $quote[$id]['acconto'] += $x;
                    $quote[$id]['resta'] -= $x;
                    $tolto += $x;
                    $numeri[] = $quote[$id]['numero_rata'];
                    $unita = (int) ($q->immobile_id ?? 0);
                    $perUnita[$unita]['tolto'] = ($perUnita[$unita]['tolto'] ?? 0) + $x;
                    $perUnita[$unita]['rate'][] = $quote[$id]['numero_rata'];
                }
            }

            // «la prossima da emettere»: una rata emessa prima di quella da cui si toglie l'acconto chiede ancora qualcosa a questa persona.
            $prima = $numeri[0] ?? null;
            $dopoUnaEmessa = $prima !== null && $rate->contains(fn ($rata) => $emesse[(int) $rata->id] && (int) $rata->numero_rata < $prima
                && $rata->rateQuote->where('anagrafica_id', $persona)->contains(fn (RataQuote $q) => $quote[(int) $q->id]['resta'] > 0));
            $numeri = array_values(array_unique($numeri));
            sort($numeri);
            foreach ($perUnita as &$u) {
                $u['rate'] = array_values(array_unique($u['rate']));
                sort($u['rate']);
            }
            unset($u);

            // Quel che va sugli altri piani, detto con l'acconto di questo piano: la frase non dice più di quanto l'acconto è.
            $resto = (int) $l['saldo'] - $tolto;
            $detto = [];
            foreach ($altrove as $id => $x) {
                $x = min($x, $resto);
                if ($x > 0) {
                    $detto[] = ['nome' => $nomi[$id], 'importo' => $x];
                    $resto -= $x;
                }
            }

            $acconti[(int) $persona] = [
                'saldo' => (int) $l['saldo'], 'data' => $l['data'] ?? null, 'quanti' => (int) ($l['quanti'] ?? 0),
                'tolto' => $tolto, 'altrove' => $detto, 'avanza' => max(0, $resto), 'rate' => $numeri, 'dopo_una_emessa' => $dopoUnaEmessa,
                'da_emettere' => $daEmettere, 'per_unita' => $perUnita,
            ];
        }

        return ['quote' => $quote, 'emesse' => $emesse, 'acconti' => $acconti];
    }

    /**
     * Le persone a cui, emesse senza lo scalo le rate scelte, l'acconto andrebbe ancora a una rata da emettere (Coda 1193, decisione 1603 (2)): la finestra
     * dell'emissione lo dice sotto la casella tolta. Legge come la stampa ({@see delPiano()}): tutti i piani approvati della gestione, nell'ordine delle
     * emissioni, con le rate scelte contate come emesse, la 0ª rimasta indietro e il saldo che l'emissione di ogni piano userebbe. Il caso: Verdi ha un
     * acconto di € 700,00, la 3ª scelta e la 0ª ancora da emettere: l'acconto va alla 0ª, e la frase non dice «non c'è un'altra rata».
     *
     * @param  list<int>  $rateIds  gli id delle rate scelte del piano
     * @return list<int>  gli id delle persone
     */
    public function personeConUnaRataDopo(PianoRate $piano, array $rateIds): array
    {
        $piano->loadMissing('rate.rateQuote');
        $diQuesto = $this->scalo->accontiDelPiano($piano);
        if ($diQuesto === []) {
            return [];
        }
        $altri = PianoRate::query()->where('condominio_id', $piano->condominio_id)->where('gestione_id', $piano->gestione_id)->where('id', '!=', $piano->id)
            ->where('stato', StatoPianoRate::APPROVATO->value)->with('rate.rateQuote')->orderBy('id')->get();
        $tetti = [(int) $piano->id => $diQuesto];
        foreach ($altri as $altro) {
            $tetti[(int) $altro->id] = $this->scalo->accontiDelPiano($altro);
        }
        $voci = self::daEmettere(collect([$piano])->concat($altri), array_map('intval', $rateIds));

        $persone = [];
        foreach ($diQuesto as $persona => $l) {
            $preso = 0;
            foreach ($voci as $v) {
                if ((int) $v['quota']->anagrafica_id !== (int) $persona) {
                    continue;
                }
                $tetto = (int) ($tetti[$v['piano']][$persona]['saldo'] ?? 0) - $preso;
                foreach (ScaloDegliAcconti::passiDelloScalo($tetto, [$v['quota']]) as ['importo' => $x]) {
                    $preso += $x;
                    $persone[(int) $persona] = true;
                }
            }
        }

        return array_keys($persone);
    }

    /** Una rata è emessa quando una sua quota è a giornale: l'emissione la salta come «già emessa». */
    private static function emessa(\App\Models\Gestionale\Rata $rata): bool
    {
        return $rata->rateQuote->contains(fn (RataQuote $q) => $q->scrittura_contabile_id !== null);
    }

    /**
     * Le quote da emettere dei piani, nell'ordine in cui le emissioni le prenderebbero: la scadenza della rata, il piano, il numero della rata, la quota.
     * Una rata da emettere con un numero più basso di una rata già emessa dello stesso piano è rimasta indietro e viene dopo tutte le altre: chi emette
     * la rata che viene non la riprende. Senza rate emesse l'ordine resta 0, 1, 2…
     *
     * @param  \Illuminate\Support\Collection<int, PianoRate>  $piani
     * @param  list<int>  $comeEmesse  gli id di rate da trattare come già emesse (la finestra dell'emissione: le rate scelte, emesse senza lo scalo)
     * @return list<array{quota: RataQuote, piano: int}>
     */
    private static function daEmettere(\Illuminate\Support\Collection $piani, array $comeEmesse = []): array
    {
        $voci = [];
        $emessa = fn ($rata) => self::emessa($rata) || in_array((int) $rata->id, $comeEmesse, true);
        foreach ($piani as $p) {
            $ultimaEmessa = $p->rate->filter($emessa)->max('numero_rata');
            foreach ($p->rate as $rata) {
                if ($emessa($rata)) {
                    continue;
                }
                $indietro = $ultimaEmessa !== null && (int) $rata->numero_rata < (int) $ultimaEmessa;
                foreach ($rata->rateQuote as $q) {
                    if ($q->riportata() || $q->stato === 'annullata') {
                        continue;
                    }
                    $voci[] = ['quota' => $q, 'piano' => (int) $p->id,
                        'chiave' => [$indietro ? 1 : 0, $rata->data_scadenza?->format('Y-m-d') ?? '9999-12-31', (int) $p->id, (int) $rata->numero_rata, (int) $q->id]];
                }
            }
        }
        usort($voci, fn ($a, $b) => $a['chiave'] <=> $b['chiave']);

        return array_map(fn ($v) => ['quota' => $v['quota'], 'piano' => $v['piano']], $voci);
    }

    /**
     * Come si è chiuso il credito delle quote sotto zero: «rimborso» se l'ha chiuso un «Rimborsa» (una scrittura `rimborso_condomino` sulla quota), «uso»
     * se l'ha preso un incasso, «misto» se tutti e due.
     *
     * @param  \Illuminate\Support\Collection<int, RataQuote>  $quote
     * @return array<int, string>
     */
    private static function comeSiEChiusoIlCredito(\Illuminate\Support\Collection $quote): array
    {
        $ids = $quote->filter(fn (RataQuote $q) => (int) $q->importo < 0 && (int) $q->importo_pagato < 0)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return [];
        }
        $modi = [];
        foreach (DB::table('quota_scrittura as qs')->join('scritture_contabili as s', 's.id', '=', 'qs.scrittura_contabile_id')->whereIn('qs.rate_quota_id', $ids)
            ->where('qs.importo_pagato', '<', 0)->where('s.stato', 'registrata')->get(['qs.rate_quota_id', 's.tipo_movimento']) as $r) {
            $modi[(int) $r->rate_quota_id][$r->tipo_movimento === 'rimborso_condomino' ? 'rimborso' : 'uso'] = true;
        }

        return array_map(fn (array $m) => count($m) > 1 ? 'misto' : array_key_first($m), $modi);
    }

    /**
     * La frase sotto il nome, nella stampa per condòmino: l'acconto, il giorno e le rate da cui è tolto. «acconto di € 200,00 del 10/01/2026, tolto dalla
     * 3ª rata»; con più versamenti «dal» il più vecchio; «tolto dalla 1ª e dalla 2ª rata»; con una rata emessa prima ancora da pagare «…, la prossima da
     * emettere». Se una parte va sulle rate di un altro piano o avanza: «acconto di € 150,00 del 15/01/2026: € 100,00 tolti dalla 1ª rata; € 50,00 vanno
     * sulle rate di «Piano della differenza 2026»», «…; € 900,00 restano in acconto». Se nessuna rata lo prende, il perché ({@see NESSUNA_RATA},
     * {@see RATE_PAGATE}). Senza il giorno nella stampa per unità.
     *
     * @param  array{saldo:int, data:?string, quanti:int, tolto:int, altrove:list<array{nome:string, importo:int}>, avanza:int, rate:list<int>, dopo_una_emessa:bool, da_emettere:bool}  $acconto
     */
    public static function fraseDellAcconto(array $acconto, bool $conIlGiorno = true): string
    {
        $di = 'acconto di ' . MoneyHelper::format($acconto['saldo']);
        if ($conIlGiorno && $acconto['data'] !== null) {
            $di .= ($acconto['quanti'] > 1 ? ' dal ' : ' del ') . \Carbon\CarbonImmutable::parse($acconto['data'])->format('d/m/Y');
        }
        $coda = self::doveVaIlResto($acconto);
        if ($acconto['tolto'] > 0) {
            $dalle = self::dalleRate($acconto['rate']);
            if ($acconto['dopo_una_emessa']) {
                $dalle .= count($acconto['rate']) > 1 ? ', le prossime da emettere' : ', la prossima da emettere';
            }

            return $coda === [] ? $di . ', tolto ' . $dalle : $di . ': ' . MoneyHelper::format($acconto['tolto']) . ' tolti ' . $dalle . '; ' . implode('; ', $coda);
        }
        if ($acconto['altrove'] === []) {
            return $di . ', ' . ($acconto['da_emettere'] ? self::RATE_PAGATE : self::NESSUNA_RATA);
        }
        if (count($acconto['altrove']) === 1 && $acconto['avanza'] <= 0) {
            return $di . ', va sulle rate di «' . $acconto['altrove'][0]['nome'] . '»';
        }

        return $di . ': ' . implode('; ', $coda);
    }

    /**
     * Dove va la parte dell'acconto che questo piano non prende: «€ 50,00 vanno sulle rate di «Preventivo 2026»», «€ 900,00 restano in acconto».
     *
     * @param  array{altrove:list<array{nome:string, importo:int}>, avanza:int}  $acconto
     * @return list<string>
     */
    public static function doveVaIlResto(array $acconto): array
    {
        $parti = array_map(fn (array $x) => MoneyHelper::format($x['importo']) . ' vanno sulle rate di «' . $x['nome'] . '»', $acconto['altrove']);
        if ($acconto['avanza'] > 0) {
            $parti[] = MoneyHelper::format($acconto['avanza']) . ' restano in acconto';
        }

        return $parti;
    }

    /**
     * La frase sotto il nome, nella stampa per unità: la parte dell'acconto tolta dalle quote di quell'unità, senza il giorno. «acconto di € 100,00, tolto
     * dalla 3ª rata».
     *
     * @param  list<int>  $rate
     */
    public static function fraseNellUnita(int $tolto, array $rate): string
    {
        return 'acconto di ' . MoneyHelper::format($tolto) . ', tolto ' . self::dalleRate($rate);
    }

    /** «dalla 3ª rata», «dalla 1ª e dalla 2ª rata», «dalla 1ª, dalla 2ª e dalla 3ª rata». @param list<int> $numeri */
    public static function dalleRate(array $numeri): string
    {
        $parti = array_map(fn (int $n) => 'dalla ' . $n . 'ª', $numeri);
        $ultima = array_pop($parti);

        return ($parti === [] ? $ultima : implode(', ', $parti) . ' e ' . $ultima) . ' rata';
    }

    /**
     * La cella di una rata, per una riga (le quote di quella rata della persona, o del soggetto in quell'unità): null se la riga non ha niente in quella
     * rata («—»). Una rata chiusa dice «pagata» in grigio e conta zero; chiusa da una chiusura dell'esercizio, «riportata nel 2027»; il credito di una quota
     * sotto zero chiuso tutto, «credito usato» o «credito rimborsato». «pagata» solo se tutte le quote della cella sono chiuse: un credito su un'unità e un
     * debito sull'altra che fanno zero dicono «€ 0,00» e sotto «credito − € 80,00 · da pagare € 80,00». Una cifra sotto zero è un credito: resta col meno e
     * la parola «credito», e il totale della riga la toglie. Una cifra diversa da quella del piano porta sotto «di € 300,00».
     *
     * @param  list<array{piano:int, pagati:int, riportati:int, acconto:int, resta:int, riportata:bool, parole_del_riporto:?string, chiuso_da?:?string}>  $parti
     * @return array{testo:string, sotto:?string, grigia:bool, conta:int}|null
     */
    public static function cella(array $parti): ?array
    {
        $parti = array_values(array_filter($parti, fn (array $p) => $p['piano'] !== 0 || $p['pagati'] !== 0 || $p['riportati'] !== 0 || $p['acconto'] !== 0));
        if ($parti === []) {
            return null;
        }
        $piano = array_sum(array_column($parti, 'piano'));
        $acconto = array_sum(array_column($parti, 'acconto'));
        $resta = array_sum(array_column($parti, 'resta'));
        if ($resta === 0 && $acconto === 0) {
            $restano = array_column($parti, 'resta');
            if (array_filter($restano) !== []) {
                $credito = array_sum(array_filter($restano, fn (int $r) => $r < 0));
                $daPagare = array_sum(array_filter($restano, fn (int $r) => $r > 0));

                return ['testo' => self::cifra(0), 'sotto' => 'credito ' . self::cifra($credito) . ' · da pagare ' . self::cifra($daPagare), 'grigia' => false, 'conta' => 0];
            }
            $conCifra = array_values(array_filter($parti, fn (array $p) => $p['piano'] !== 0));
            $riportate = $conCifra !== [] && ! in_array(false, array_column($conCifra, 'riportata'), true);
            $testo = match (true) {
                $riportate => (string) ($conCifra[0]['parole_del_riporto'] ?? 'riportata nel nuovo esercizio'),
                $piano < 0 => self::creditoChiuso(array_filter($conCifra, fn (array $p) => $p['piano'] < 0)),
                default => 'pagata',
            };

            return ['testo' => $testo, 'sotto' => null, 'grigia' => true, 'conta' => 0];
        }
        if ($resta < 0) {
            return ['testo' => self::cifra($resta), 'sotto' => $resta === $piano ? 'credito' : 'credito · di ' . self::cifra($piano), 'grigia' => false, 'conta' => $resta];
        }

        return ['testo' => self::cifra($resta), 'sotto' => $resta === $piano ? null : 'di ' . self::cifra($piano), 'grigia' => false, 'conta' => $resta];
    }

    /**
     * La parola del credito chiuso tutto: «credito usato» se l'ha preso un incasso, «credito rimborsato» se l'ha chiuso un «Rimborsa», «credito usato e
     * rimborsato» per una parte e per l'altra; «credito chiuso» quando la quota non dice come.
     *
     * @param  array<array{chiuso_da?:?string}>  $crediti
     */
    private static function creditoChiuso(array $crediti): string
    {
        $modi = array_values(array_unique(array_map(fn (array $p) => $p['chiuso_da'] ?? 'non si sa', $crediti)));

        return match (true) {
            $modi === ['uso'] => 'credito usato',
            $modi === ['rimborso'] => 'credito rimborsato',
            in_array('non si sa', $modi, true) => 'credito chiuso',
            default => 'credito usato e rimborsato',
        };
    }

    /**
     * La riga piccola sotto «Resta da pagare»: «piano € 1.200,00 · pagati € 600,00 · acconto € 200,00», senza le parti a zero; null se non è stato tolto
     * niente. `$dove` è l'esercizio dove una chiusura ha riportato le quote («2027»).
     */
    public static function rigaPiccola(int $piano, int $pagati, int $riportati, ?string $dove, int $acconto): ?string
    {
        if ($pagati === 0 && $riportati === 0 && $acconto === 0) {
            return null;
        }
        $parti = ['piano ' . self::cifra($piano)];
        if ($pagati !== 0) {
            $parti[] = 'pagati ' . self::cifra($pagati);
        }
        if ($riportati !== 0) {
            $parti[] = 'riportati ' . self::nel($dove) . ' ' . self::cifra($riportati);
        }
        if ($acconto !== 0) {
            $parti[] = 'acconto ' . self::cifra($acconto);
        }

        return implode(' · ', $parti);
    }

    /** «nel 2027», o «nel nuovo esercizio» se l'esercizio non si legge. */
    public static function nel(?string $dove): string
    {
        return $dove !== null ? 'nel ' . $dove : 'nel nuovo esercizio';
    }

    /** Una cifra della stampa, con il meno davanti al simbolo: «€ 1.200,00», «− € 80,00». */
    public static function cifra(int $centesimi): string
    {
        return ($centesimi < 0 ? '− ' : '') . MoneyHelper::format(abs($centesimi));
    }
}
