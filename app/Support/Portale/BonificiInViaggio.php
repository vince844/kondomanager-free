<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\EventoTipo;
use App\Helpers\DateHelper;
use App\Models\Evento;
use App\Services\Gestionale\Incassi\BonificiSegnalati;
use App\Services\Gestionale\SegnalazioneDelBonifico;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * I bonifici che la persona ha segnalato dal portale e lo studio non ha ancora registrato né rifiutato (1.13.0-beta.6, Coda 1219, decisione 1666): quel
 * denaro non si chiede un'altra volta, qualunque cosa succeda alla rata segnalata.
 *
 * Prima «in verifica» stava solo nel promemoria della rata. Bastava che la rata cambiasse, e il portale richiedeva lo stesso denaro:
 *
 *  - Conti segnala € 255,61 per la rata 3 del 2026; «Approva il 2026» la porta nel saldo, e il saldo va nella rata 0 del 2027 (€ 308,40). Con la rata 1 il
 *    portale chiedeva € 564,02; ora € 308,41, e la rata 0 dice «€ 255,61 già segnalati: da versare € 52,79»;
 *  - Sala segnala € 427,25 per la rata 3; «Rimetti in ordine» sposta i versamenti, e il debito passa sulla 3 (€ 0,01) e sulla 4 (€ 427,24). Il portale
 *    chiedeva € 427,25; ora le due rate sono in verifica, e non c'è niente da versare.
 *
 * **La regola.** Il bonifico in viaggio è il compito dello studio ancora aperto (`VERIFICA_PAGAMENTO`), con la sua cifra. Le rate segnalate che sono ancora in
 * verifica ne coprono la loro parte; ciò che avanza si toglie dalle rate da pagare: prima quelle della segnalazione, poi le altre dello stesso bonifico
 * (il palazzo, o la gestione che si paga a parte), dalla più vecchia. Una rata coperta tutta è «in verifica»; una coperta in parte chiede il resto.
 *
 * **Quando il bonifico è registrato.** Lo studio lo chiude dal compito («Registra l'incasso», «Fatto», «Non serve»). Se invece lo registra dalla pagina degli
 * incassi il compito resta aperto, ma il denaro è già nei conti e non si toglie due volte: gli incassi della persona registrati dopo la segnalazione, con il
 * giorno del pagamento non più vecchio di {@see self::GIORNI_PRIMA} giorni, valgono come il bonifico segnalato, fino alla sua cifra. Non contano quelli con
 * cui lo studio ha chiuso un'altra segnalazione, né quelli che «Rimetti in ordine» ha registrato di nuovo ma c'erano già prima, né quelli che lo studio, in
 * «Registra incasso», ha detto che sono un altro versamento ({@see BonificiSegnalati}).
 *
 * **La regola vale nei due versi** (Coda 1244, decisione 1719, {@see self::liberate()}): le rate in verifica non valgono più del bonifico che le paga. Sala
 * segnala € 427,25 per la rata 2, e lo studio registra quel bonifico dalla pagina degli incassi, sulla rata 1: la rata 2 torna da versare. Qui conta solo un
 * incasso che è di certo quel bonifico: la stessa cifra (o più incassi dello stesso giorno che insieme la fanno), non in contanti, e dello stesso palazzo o
 * della stessa gestione che si paga a parte. Uno diverso può essere un altro denaro, e la rata segnalata resta in verifica.
 */
final class BonificiInViaggio
{
    /** Chi segnala lo fa il giorno del bonifico o pochi giorni dopo: un incasso con un pagamento più vecchio è di un altro bonifico. */
    public const GIORNI_PRIMA = 14;

    /**
     * I bonifici in viaggio della persona nel palazzo, dal più vecchio. `resta` è la parte che nessun incasso ha ancora portato nei conti; `gestione` è la
     * gestione che si paga a parte se il bonifico era suo, 0 per quello del palazzo. `certo` è la cifra che non è di certo già arrivata ({@see
     * self::menoGliIncassi()}): per le rate in verifica conta questa ({@see self::liberate()}). `incasso` è l'incasso con cui è arrivata, se è uno solo, e
     * `arrivato_il` il suo giorno; `crediti` il credito chiesto insieme, per rata.
     *
     * @param  list<array<string, mixed>>  $libro  i versamenti della persona nel palazzo
     * @param  array<int, array<string, mixed>>  $aParte  le gestioni che si pagano a parte
     * @return list<array{compito: int, importo: int, resta: int, segnalato_il: string, giorno: string, rate: list<int>, eventi: list<int>, gestione: int, certo: int, incasso: ?int, arrivato_il: ?string, crediti: array<int, int>, altri_versamenti: list<int>}>
     */
    public static function della(int $anagraficaId, int $condominioId, array $libro, array $aParte): array
    {
        $aperti = self::compiti($anagraficaId, $condominioId)->where('is_completed', false)->orderBy('created_at')->orderBy('id')->get()
            ->filter(fn (Evento $c) => self::importo($c) > 0 && $c->created_at !== null)->values();
        if ($aperti->isEmpty()) {
            return [];
        }
        $rateDelle = $aperti->mapWithKeys(fn (Evento $c) => [(int) $c->id => self::rateDelCompito($c)]);
        $tutte = $rateDelle->flatten()->unique()->values()->all() ?: [0];
        $gestioni = DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')->whereIn('rate.id', $tutte)->pluck('piani_rate.gestione_id', 'rate.id');
        // La rata che «Approva il …» ha portato nel saldo non è più della sua gestione: il saldo sta nel piano del nuovo esercizio.
        $portate = DB::table('rate_quote')->whereIn('rata_id', $tutte)->where('anagrafica_id', $anagraficaId)->whereNotNull('chiusura_id')->pluck('rata_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true]);
        $esito = [];
        foreach ($aperti as $c) {
            $rate = $rateDelle[(int) $c->id];
            $prima = $rate[0] ?? 0;
            $g = (int) ($gestioni[$prima] ?? 0);
            $esito[] = [
                'compito' => (int) $c->id,
                'importo' => self::importo($c),
                'resta' => self::importo($c),
                'segnalato_il' => $c->created_at->toIso8601String(),
                'giorno' => DateHelper::istanteUtente($c->created_at, 'Y-m-d'),
                'rate' => $rate,
                'eventi' => SegnalazioneDelBonifico::idDelleRate($c),
                'gestione' => isset($aParte[$g]) && ! isset($portate[$prima]) ? $g : 0,
                'certo' => self::importo($c),
                'altri_versamenti' => BonificiSegnalati::altriVersamenti($c),
                'incasso' => null,
                'arrivato_il' => null,
                'crediti' => self::creditiDelCompito($c),
            ];
        }

        return self::menoGliIncassi($esito, $anagraficaId, $condominioId, $libro, $aParte);
    }

    /**
     * Le rate in verifica che il loro bonifico non paga (più), tornate da versare (Coda 1244). Per il palazzo, o per la gestione che si paga a parte, ciò che le
     * rate in verifica hanno oltre i bonifici in viaggio si libera, dalla rata più recente: il denaro va prima sulle più vecchie. Una rata liberata tutta torna come
     * prima della segnalazione (`liberata`), e si segnala di nuovo; una liberata in parte dice «€ 300,20 già segnalati: da versare € 127,05».
     *
     * I due casi: il bonifico di Sala per la rata 2 è già nei conti, sulla rata 1; e un bonifico di € 727,45 per due rate da € 427,25, perché € 127,05 erano di
     * un altro bonifico, che poi lo studio rifiuta.
     *
     * Prima del credito ({@see PosizioneDelPortale::conIlCreditoOra()}), che su una rata tornata da versare si toglie come sulle altre.
     *
     * @param  list<array<string, mixed>>  $insieme  in ordine di scadenza
     * @param  list<array<string, mixed>>  $inViaggio
     * @param  array<int, int>  $restiNascosti
     * @return list<array<string, mixed>>
     */
    public static function liberate(array $insieme, array $inViaggio, array $restiNascosti, int $anagraficaId): array
    {
        $coperto = self::coperto($insieme, $inViaggio, $restiNascosti);
        $eccede = [];
        foreach ($inViaggio as $b) {
            $eccede[$b['gestione']] = ($eccede[$b['gestione']] ?? 0) + $coperto[$b['compito']] - $b['certo'];
        }
        foreach ($inViaggio as $b) {
            $daLiberare = min(max(0, $eccede[$b['gestione']]), max(0, $coperto[$b['compito']] - $b['certo']));
            $eccede[$b['gestione']] -= $daLiberare;
            foreach (array_reverse(array_keys($insieme)) as $i) {
                $r = $insieme[$i];
                if ($daLiberare <= 0) {
                    break;
                }
                if (! self::inVerificaPer($r, $b)) {
                    continue;
                }
                $coperta = max(0, (int) $r['residuo'] - (int) $r['credito_richiesto']);
                $parte = min($daLiberare, $coperta);
                if ($parte <= 0) {
                    continue;
                }
                $daLiberare -= $parte;
                $frase = $b['incasso'] === null ? null : app(SegnalazioneDelBonifico::class)->doveEAndatoLIncasso($b['incasso'], $anagraficaId, (int) $r['rata_id'], $b['rate']);
                $insieme[$i] = ['segnalazione' => null, 'segnalazione_id' => null, 'importo_segnalato' => null, 'segnalata_il' => null, 'motivo' => null,
                    'richiesta_del_credito' => false, 'segnalabile' => (bool) ($r['liberata']['segnalabile'] ?? false),
                    'promemoria' => self::promemoriaLiberato($r['liberata']['promemoria'] ?? null, $frase),
                    'gia_segnalato' => $coperta - $parte, 'gia_segnalato_da' => $b['compito'], 'e_liberata' => true, 'frase_del_versamento' => $frase] + $r;
            }
        }

        return $insieme;
    }

    /**
     * Quanto di ogni bonifico coprono le rate ancora in verifica, le parti già dette da {@see self::liberate()} e le sue rate nascoste; senza il credito
     * chiesto insieme, che non è nel bonifico.
     *
     * @return array<int, int> per compito
     */
    private static function coperto(array $insieme, array $inViaggio, array $restiNascosti): array
    {
        $coperto = [];
        foreach ($inViaggio as $b) {
            $sue = array_filter($insieme, fn (array $r) => self::inVerificaPer($r, $b));
            $coperto[$b['compito']] = array_sum(array_map(fn (array $r) => max(0, (int) $r['residuo'] - (int) $r['credito_richiesto']), $sue))
                + array_sum(array_map(fn (array $r) => ($r['gia_segnalato_da'] ?? null) === $b['compito'] ? (int) $r['gia_segnalato'] : 0, $insieme))
                + array_sum(array_map(fn (int $rata) => max(0, (int) ($restiNascosti[$rata] ?? 0) - ($b['crediti'][$rata] ?? 0)), $b['rate']));
        }

        return $coperto;
    }

    /** Il promemoria della rata tornata da versare, con dove è andato il versamento. @return array<string, mixed>|null */
    private static function promemoriaLiberato(?array $promemoria, ?string $frase): ?array
    {
        if ($promemoria !== null && $frase !== null) {
            $promemoria['meta']['esito_segnalazione'] = $frase;
        }

        return $promemoria;
    }

    /**
     * Il `meta` del promemoria come sarebbe senza la segnalazione. Si legge e basta: quello salvato lo cambia lo studio, quando chiude il compito.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function metaLiberata(array $meta, ?string $frase = null): array
    {
        unset($meta['reported_at'], $meta['segnalazione_id'], $meta['importo_segnalato'], $meta['intent_usa_credito'], $meta['credito_richiesto'], $meta['esito_segnalazione']);
        $meta = ['status' => (int) ($meta['importo_pagato'] ?? 0) > 0 ? 'partial' : 'pending'] + BonificoSegnalabile::conLaRichiesta($meta, false);

        return $frase === null ? $meta : ['esito_segnalazione' => $frase] + $meta;
    }

    /**
     * Le rate «insieme» con il denaro in viaggio già tolto: `segnalazione` in verifica sulle rate che copre tutte (`in_viaggio` dice che il segno viene da qui
     * e non dal promemoria), `gia_segnalato` su quella che copre in parte. E i bonifici in viaggio che non hanno più una rata in verifica, da dire lo stesso.
     *
     * Il credito viene prima: è già stato tolto (`PosizioneDelPortale::conIlCreditoOra()`), e una rata che copre tutta non aspetta un bonifico.
     *
     * @param  list<array<string, mixed>>  $insieme  in ordine di scadenza
     * @param  list<array<string, mixed>>  $inViaggio
     * @param  array<int, array<string, mixed>>  $aParte
     * @param  array<int, int>  $restiNascosti  quanto resta delle rate che la persona non vede (Coda 1218), per rata: un bonifico segnalato per loro resta loro
     * @return array{0: list<array<string, mixed>>, 1: list<array{importo: int, giorno: string, numero_rate: int, gestione: int}>}
     */
    public static function sulleRate(array $insieme, array $inViaggio, array $aParte, array $restiNascosti = []): array
    {
        foreach ($insieme as $i => $r) {
            $insieme[$i]['gia_segnalato'] = (int) ($r['gia_segnalato'] ?? 0);
            $insieme[$i]['in_viaggio'] = false;
        }
        if ($inViaggio === []) {
            return [$insieme, []];
        }
        $coperto = self::coperto($insieme, $inViaggio, $restiNascosti);
        $siVede = [];
        foreach ($inViaggio as $b) {
            $siVede[$b['compito']] = collect($insieme)->contains(fn (array $r) => self::inVerificaPer($r, $b));
        }
        $gruppo = fn (array $r) => isset($aParte[(int) $r['gestione_id']]) ? (int) $r['gestione_id'] : 0;
        // Ciò che avanza si conta sul gruppo intero: due segnalazioni sulla stessa rata (la prima parte e il resto) insieme fanno la rata, e non avanza niente.
        $avanza = [];
        foreach (array_unique(array_column($inViaggio, 'gestione')) as $g) {
            $suoi = array_filter($inViaggio, fn (array $b) => $b['gestione'] === $g);
            $avanza[$g] = max(0, array_sum(array_column($suoi, 'resta')) - array_sum(array_map(fn (array $b) => $coperto[$b['compito']], $suoi)));
        }
        $daDare = [];
        foreach ($inViaggio as $b) {
            $daDare[$b['compito']] = min($avanza[$b['gestione']], max(0, $b['resta'] - $coperto[$b['compito']]));
            $avanza[$b['gestione']] -= $daDare[$b['compito']];
        }
        // Prima sulle rate della segnalazione, poi sulle altre dello stesso bonifico, dalla più vecchia.
        $dato = [];
        $di = [];
        foreach ([true, false] as $leSue) {
            foreach ($inViaggio as $b) {
                foreach ($insieme as $i => $r) {
                    $giusta = $leSue ? in_array((int) $r['rata_id'], $b['rate'], true) : $gruppo($r) === $b['gestione'];
                    $libero = (int) $r['da_versare'] - ($dato[$i] ?? 0);
                    if ($daDare[$b['compito']] <= 0 || ! $giusta || ! $r['emessa'] || $libero <= 0 || $r['segnalazione'] === 'in_verifica' || $r['coperta']) {
                        continue;
                    }
                    $parte = min($libero, $daDare[$b['compito']]);
                    $dato[$i] = ($dato[$i] ?? 0) + $parte;
                    $di[$i] ??= $b;
                    $daDare[$b['compito']] -= $parte;
                }
            }
        }
        $dette = [];
        foreach ($dato as $i => $parte) {
            if ($parte < (int) $insieme[$i]['da_versare']) {
                $insieme[$i]['gia_segnalato'] += $parte;
                $insieme[$i]['da_versare'] = (int) $insieme[$i]['da_versare'] - $parte;

                continue;
            }
            $dette[$di[$i]['compito']] = true;
            $insieme[$i] = ['in_viaggio' => true, 'segnalazione' => 'in_verifica', 'segnalazione_id' => $di[$i]['compito'], 'importo_segnalato' => $di[$i]['importo'],
                'segnalata_il' => $di[$i]['segnalato_il'], 'richiesta_del_credito' => false, 'motivo' => null, 'segnalabile' => false,
                // Come una rata segnalata: il resto intero, con la parte del credito chiesta insieme.
                'in_verifica' => true, 'credito_richiesto' => (int) $insieme[$i]['dal_credito_ora'], 'dal_credito_ora' => 0, 'da_versare' => (int) $insieme[$i]['residuo'],
                'promemoria' => self::promemoriaInVerifica($insieme[$i]['promemoria'], $di[$i]['segnalato_il'])] + $insieme[$i];
        }
        $senzaRata = [];
        foreach ($inViaggio as $b) {
            if ($b['resta'] > 0 && ! $siVede[$b['compito']] && ! isset($dette[$b['compito']])) {
                $senzaRata[] = ['importo' => $b['importo'], 'giorno' => $b['giorno'], 'numero_rate' => max(1, count($b['rate'])), 'gestione' => $b['gestione']];
            }
        }

        return [$insieme, $senzaRata];
    }

    /** Il promemoria della rata coperta dal bonifico in viaggio, come lo legge la finestra della rata: già segnalata. @return array<string, mixed>|null */
    public static function promemoriaInVerifica(?array $promemoria, string $segnalatoIl): ?array
    {
        if ($promemoria === null) {
            return null;
        }
        $promemoria['meta'] = self::metaInVerifica(is_array($promemoria['meta'] ?? null) ? $promemoria['meta'] : [], $segnalatoIl);
        $promemoria['richiesta_del_credito'] = false;

        return $promemoria;
    }

    /** @param array<string, mixed> $meta @return array<string, mixed> */
    public static function metaInVerifica(array $meta, string $segnalatoIl): array
    {
        unset($meta['rejection_reason'], $meta['esito_segnalazione']);

        return ['status' => 'reported', 'reported_at' => $segnalatoIl] + BonificoSegnalabile::conLaRichiesta($meta, false);
    }

    /** I compiti «Verifica incasso» della persona nel palazzo. */
    private static function compiti(int $anagraficaId, int $condominioId): Builder
    {
        return Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)
            ->whereHas('anagrafiche', fn ($q) => $q->where('anagrafiche.id', $anagraficaId))
            ->whereHas('condomini', fn ($q) => $q->where('condomini.id', $condominioId));
    }

    /** La cifra del bonifico: zero per la richiesta «Usa il credito», che non è un bonifico. */
    public static function importo(Evento $compito): int
    {
        return max(0, (int) ($compito->meta['importo_dichiarato'] ?? 0));
    }

    /** @return list<int> le rate (`rate.id`) della segnalazione */
    public static function rateDelCompito(Evento $compito): array
    {
        $contesto = is_array($compito->meta['context'] ?? null) ? $compito->meta['context'] : [];
        $rate = is_array($contesto['rate'] ?? null) && $contesto['rate'] !== [] ? array_column($contesto['rate'], 'rata_id') : [$contesto['rata_id'] ?? 0];

        return array_values(array_unique(array_filter(array_map('intval', $rate))));
    }

    /** Il credito che la segnalazione chiede di usare, per rata (`rate.id`). @return array<int, int> */
    private static function creditiDelCompito(Evento $compito): array
    {
        $rate = is_array($compito->meta['context'] ?? null) ? ($compito->meta['context']['rate'] ?? null) : null;

        return is_array($rate) ? array_map('intval', array_column($rate, 'credito', 'rata_id')) : [];
    }

    /** La rata è in verifica per questo bonifico; senza la `segnalazione_id` (prima della cifra unica) vale il promemoria che il compito nomina. */
    private static function inVerificaPer(array $r, array $b): bool
    {
        if ($r['segnalazione'] !== 'in_verifica' || (int) $r['residuo'] <= 0) {
            return false;
        }

        return $r['segnalazione_id'] !== null ? (int) $r['segnalazione_id'] === $b['compito'] : in_array((int) $r['evento_id'], $b['eventi'], true);
    }

    /**
     * Quanto di ogni bonifico è già nei conti senza che il compito si sia chiuso. Non contano per un bonifico gli incassi in contanti, quelli dell'altro
     * palazzo o gestione a parte e quelli che lo studio ha detto diversi. In ordine:
     *
     *  1. l'incasso che è di certo il bonifico (`certo` e `resta` a zero): la stessa cifra, prima quello che paga una delle rate segnalate. Di un incasso che
     *     ha chiuso un'altra segnalazione conta ciò che avanza: € 854,50 per due bonifici da € 427,25, con «Sì» al primo, sono anche il secondo. Sala segnala € 427,25 per la rata 2 e € 427,25 per i lavori, che si pagano a parte: l'incasso sulla
     *     rata dei lavori è il secondo bonifico, e il primo resta in viaggio;
     *  2. più incassi dello stesso giorno che insieme fanno la cifra: € 854,50 registrati in due volte, € 427,25 sulla rata 1 e € 427,25 sulla 2;
     *  3. per il solo `resta`, gli altri incassi, dal più vecchio e fino alla cifra.
     *
     * @param  list<array<string, mixed>>  $inViaggio
     * @param  list<array<string, mixed>>  $libro
     * @param  array<int, array<string, mixed>>  $aParte
     * @return list<array<string, mixed>>
     */
    private static function menoGliIncassi(array $inViaggio, int $anagraficaId, int $condominioId, array $libro, array $aParte): array
    {
        $dal = CarbonImmutable::parse($inViaggio[0]['segnalato_il']);
        $candidati = array_values(array_filter($libro, fn (array $v) => ! ($v['compensazione'] ?? false) && (int) $v['importo'] > 0
            && $v['giorno'] >= self::nonPrimaDel($inViaggio[0]['giorno'])));
        if ($candidati === []) {
            return $inViaggio;
        }
        $origini = self::origini(array_column($candidati, 'incasso_id'));
        // Gli incassi con cui lo studio ha chiuso le altre segnalazioni (`incassi` del compito, {@see SegnalazioneDelBonifico::chiusa()}): quanto ne prendono.
        $prese = self::preseDa(self::compiti($anagraficaId, $condominioId)->where('is_completed', true)->where('completed_at', '>=', $dal->utc()->format('Y-m-d H:i:s'))->get(['id', 'meta']));
        $gruppi = self::gruppiDegliIncassi($candidati, $aParte);
        $resta = [];
        foreach ($candidati as $v) {
            $o = $origini[(int) $v['incasso_id']] ?? null;
            $avanza = $o === null ? 0 : (int) $v['importo'] - ($prese[$o['id']] ?? 0);
            if ($o !== null && $avanza > 0) {
                $resta[] = ['id' => (int) $v['incasso_id'], 'origine' => $o['id'], 'importo' => $avanza, 'intero' => ! isset($prese[$o['id']]), 'giorno' => $v['giorno'], 'registrato' => $o['registrato'],
                    'contanti' => (bool) ($v['contanti'] ?? false), 'rate' => array_keys($v['rate']), 'gruppi' => $gruppi[(int) $v['incasso_id']]];
            }
        }
        usort($resta, fn (array $a, array $b) => $a['giorno'] <=> $b['giorno']);
        $eDelBonifico = fn (array $v, array $b): bool => $v['importo'] > 0 && $v['giorno'] >= self::nonPrimaDel($b['giorno'])
            && ! $v['registrato']->lessThan(CarbonImmutable::parse($b['segnalato_il'])) && ! in_array($v['origine'], $b['altri_versamenti'], true)
            && ! $v['contanti'] && in_array($b['gestione'], $v['gruppi'], true);
        $arrivato = function (int $i, array $quali) use (&$inViaggio, &$resta): void {
            $primo = $resta[$quali[0]];
            $inViaggio[$i] = ['certo' => 0, 'resta' => 0, 'incasso' => count($quali) === 1 ? $primo['id'] : null, 'arrivato_il' => $primo['giorno']] + $inViaggio[$i];
            foreach ($quali as $j) {
                $resta[$j]['importo'] = 0;
            }
        };
        foreach ([true, false] as $suUnaSuaRata) {
            foreach ($inViaggio as $i => $b) {
                $j = $b['certo'] <= 0 ? null : array_key_first(array_filter($resta, fn (array $v) => $v['importo'] === $b['importo'] && $eDelBonifico($v, $b)
                    && (! $suUnaSuaRata || array_intersect($v['rate'], $b['rate']) !== [])));
                if ($j !== null) {
                    $arrivato($i, [$j]);
                }
            }
        }
        foreach ($inViaggio as $i => $b) {
            if ($b['certo'] <= 0) {
                continue;
            }
            $perGiorno = [];
            foreach ($resta as $j => $v) {
                if ($v['intero'] && $eDelBonifico($v, $b)) {
                    $perGiorno[$v['giorno']][] = $j;
                }
            }
            foreach ($perGiorno as $quali) {
                if (array_sum(array_map(fn (int $j) => $resta[$j]['importo'], $quali)) === $b['importo']) {
                    $arrivato($i, $quali);
                    break;
                }
            }
        }
        foreach ([true, false] as $cifraGiusta) {
            foreach ($inViaggio as $i => $b) {
                foreach ($resta as $j => $v) {
                    if ($inViaggio[$i]['resta'] <= 0) {
                        break;
                    }
                    if (! $v['intero'] || ($cifraGiusta && $v['importo'] !== $b['importo']) || ! $eDelBonifico($v, $b)) {
                        continue;
                    }
                    $parte = min($inViaggio[$i]['resta'], $v['importo']);
                    $inViaggio[$i]['resta'] -= $parte;
                    $resta[$j]['importo'] -= $parte;
                }
            }
        }

        return $inViaggio;
    }

    /**
     * Quanto di ogni incasso (quello da cui viene, {@see self::origini()}) prendono le segnalazioni chiuse con quello. Una segnalazione senza la cifra del
     * bonifico lo prende tutto.
     *
     * @param  Collection<int, Evento>  $chiuse
     * @return array<int, int>
     */
    public static function preseDa(Collection $chiuse): array
    {
        $con = $chiuse->filter(fn (Evento $c) => is_array($c->meta['incassi'] ?? null) && $c->meta['incassi'] !== []);
        $origini = self::origini($con->flatMap(fn (Evento $c) => array_map('intval', $c->meta['incassi']))->unique()->values()->all());
        $prese = [];
        foreach ($con as $c) {
            foreach (array_unique(array_map('intval', $c->meta['incassi'])) as $id) {
                if (isset($origini[$id])) {
                    $prese[$origini[$id]['id']] = min(PHP_INT_MAX >> 1, ($prese[$origini[$id]['id']] ?? 0) + (self::importo($c) ?: PHP_INT_MAX >> 2));
                }
            }
        }

        return $prese;
    }

    /**
     * Per ogni incasso, di quali bonifici può essere: le gestioni che si pagano a parte fra quelle che ha pagato, e 0 per il palazzo. Un acconto non ha rate, e
     * vale la sua gestione.
     *
     * @param  list<array<string, mixed>>  $incassi
     * @param  array<int, array<string, mixed>>  $aParte
     * @return array<int, list<int>>
     */
    private static function gruppiDegliIncassi(array $incassi, array $aParte): array
    {
        $rate = array_values(array_unique(array_merge([], ...array_map(fn (array $v) => array_keys($v['rate']), $incassi))));
        $gestioni = DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')->whereIn('rate.id', $rate ?: [0])->pluck('piani_rate.gestione_id', 'rate.id');
        $delleTestate = DB::table('scritture_contabili')->whereIn('id', array_column($incassi, 'incasso_id'))->pluck('gestione_id', 'id');
        $esito = [];
        foreach ($incassi as $v) {
            $sue = $v['rate'] === [] ? [$delleTestate[$v['incasso_id']] ?? 0] : array_map(fn (int $r) => $gestioni[$r] ?? 0, array_keys($v['rate']));
            $esito[(int) $v['incasso_id']] = array_values(array_unique(array_map(fn ($g) => isset($aParte[(int) $g]) ? (int) $g : 0, $sue)));
        }

        return $esito;
    }

    public static function nonPrimaDel(string $giorno): string
    {
        return CarbonImmutable::parse($giorno)->subDays(self::GIORNI_PRIMA)->format('Y-m-d');
    }

    /**
     * Per ogni incasso quello da cui viene: «Rimetti in ordine» annulla e registra di nuovo, e il nuovo dice quale sostituisce (`sostituisce_id`).
     *
     * @param  list<int>  $ids
     * @return array<int, array{id: int, registrato: CarbonImmutable}>
     */
    public static function origini(array $ids): array
    {
        $lette = collect();
        $mancano = array_values(array_unique($ids));
        while ($mancano !== []) {
            /** @var Collection<int, object> $blocco */
            $blocco = DB::table('scritture_contabili')->whereIn('id', $mancano)->get(['id', 'sostituisce_id', 'created_at'])->keyBy('id');
            $lette = $lette->union($blocco);
            $mancano = $blocco->pluck('sostituisce_id')->filter()->map(fn ($id) => (int) $id)->reject(fn (int $id) => $lette->has($id))->unique()->values()->all();
        }
        $esito = [];
        foreach ($ids as $id) {
            $s = $lette->get($id);
            while ($s !== null && $s->sostituisce_id !== null && $lette->has((int) $s->sostituisce_id)) {
                $s = $lette->get((int) $s->sostituisce_id);
            }
            if ($s !== null && $s->created_at !== null) {
                $esito[$id] = ['id' => (int) $s->id, 'registrato' => CarbonImmutable::parse((string) $s->created_at)];
            }
        }

        return $esito;
    }
}
