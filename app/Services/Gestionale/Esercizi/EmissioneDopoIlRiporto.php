<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Coda 1106 (1.13.0-beta.4, decisione 1411): l'emissione di una rata che porta i saldi di una chiusura dell'esercizio non si data prima del giorno in cui
 * la chiusura li ha portati nel nuovo esercizio.
 *
 * **Perché.** Fino al giorno del riporto quei soldi stanno ancora nell'anno chiuso: le rate non pagate sulla rata vecchia (`rate_quote.riportata_il`, letto da
 * {@see \App\Services\Gestionale\Accessori\PropostaInteressi} e da {@see CorrezioneDelRiporto}), gli acconti negli «Anticipi», che la chiusura svuota quel
 * giorno, e la rata di un inquilino sul suo nome. Dal giorno dell'emissione stanno sulla rata nuova. Con l'emissione datata prima del riporto, nei giorni in
 * mezzo la stessa cifra conta due volte: gli interessi di mora la contano sulle due rate, un versamento registrato sulla rata nuova prima dell'emissione copre
 * la rata vecchia solo fino all'emissione, e la lettura dei debiti cambia di colpo il giorno del riporto. Le finestre propongono la data di oggi, che viene
 * sempre dopo il riporto (il saldo entra nella rata solo quando il piano si genera); ci si arriva scrivendo a mano una data passata, o annullando
 * l'emissione e riemettendo con la data vecchia.
 *
 * **Il giorno.** Quello della riga del riporto che ha scritto il saldo (`chiusure_esercizio.righe.persone[].saldo_id`, il suo `letta_il`): ogni saldo ha il
 * suo, anche quando la chiusura riporta in due momenti. La regola vale per ogni saldo della chiusura, anche fatto solo di conguaglio: prima di quel giorno il
 * saldo non c'era, e una regola sola non lascia buchi (scettico della tappa: l'acconto «nel conguaglio», la rata dell'inquilino, il secondo riporto). Senza
 * la riga (dati scritti a mano), il giorno dell'ultimo riporto della chiusura, poi il giorno in cui il saldo è nato.
 */
final class EmissioneDopoIlRiporto
{
    /**
     * La frase del rifiuto, o null se la data va bene. Le quote già a giornale non contano: l'emissione le salta.
     *
     * @param  Collection<int, \App\Models\Gestionale\Rata>  $rate  le rate da emettere, con `rateQuote`
     * @param  Esercizio|null  $inCorso  l'esercizio dell'emissione: se il riporto viene dopo la sua fine, la frase dice di aprire il nuovo
     */
    public static function rifiuto(Collection $rate, string $dataEmissione, ?Esercizio $inCorso = null): ?string
    {
        $data = Carbon::parse($dataEmissione)->format('Y-m-d');

        $ratePerSaldo = [];
        foreach ($rate as $rata) {
            foreach ($rata->rateQuote as $q) {
                if ($q->scrittura_contabile_id !== null) {
                    continue;
                }
                $regole = is_array($q->regole_calcolo) ? $q->regole_calcolo : (json_decode((string) $q->regole_calcolo, true) ?: []);
                if ((int) ($regole['importi']['saldo_usato'] ?? 0) === 0) {
                    continue;
                }
                $dettagli = $regole['dettagli_saldo'] ?? [];
                $dettagli = isset($dettagli['saldo_origine_id']) ? [$dettagli] : array_filter((array) $dettagli, fn ($d) => is_array($d) && isset($d['saldo_origine_id']));
                foreach ($dettagli as $d) {
                    $ratePerSaldo[(int) $d['saldo_origine_id']][(int) $rata->numero_rata] = true;
                }
            }
        }
        if ($ratePerSaldo === []) {
            return null;
        }

        $saldi = DB::table('saldi')->whereIn('id', array_keys($ratePerSaldo))->whereNotNull('chiusura_id')->orderBy('id')->get(['id', 'chiusura_id', 'esercizio_id', 'created_at']);
        $chiusure = ChiusuraEsercizio::with('esercizio')->whereIn('id', $saldi->pluck('chiusura_id')->unique()->all() ?: [0])->get()->keyBy('id');

        $giorno = null;
        $numeri = [];
        $saldoDelGiorno = null;
        foreach ($saldi as $s) {
            $chiusura = $chiusure[(int) $s->chiusura_id] ?? null;
            $suo = self::giornoDelSaldo($chiusura, (int) $s->id, (string) $s->created_at);
            if ($data >= $suo) {
                continue;
            }
            $numeri += $ratePerSaldo[(int) $s->id];
            if ($giorno === null || $suo > $giorno) {
                [$giorno, $saldoDelGiorno] = [$suo, $s];
            }
        }
        if ($giorno === null) {
            return null;
        }

        $numeri = array_keys($numeri);
        sort($numeri);
        $chiusura = $chiusure[(int) $saldoDelGiorno->chiusura_id] ?? null;
        $vecchio = $chiusura?->esercizio;
        $nuovo = Esercizio::find((int) $saldoDelGiorno->esercizio_id);
        $del = $vecchio !== null ? AperturaDellEsercizio::detto($vecchio, 'del') : "dell'esercizio di prima";
        $nel = $nuovo !== null ? AperturaDellEsercizio::detto($nuovo, 'nel') : 'nel nuovo esercizio';
        $il = Carbon::parse($giorno)->format('d/m/Y');
        $una = count($numeri) === 1;
        $chi = $una ? "La rata {$numeri[0]} ha" : 'Le rate ' . self::elenco($numeri) . ' hanno';
        $emetti = $una ? 'emettila' : 'emettile';
        // Il riporto fatto dopo la fine dell'esercizio in corso (il nuovo non ancora aperto): la data giusta sta nell'esercizio dopo, che prima va aperto.
        $dove = $inCorso !== null && $giorno > $inCorso->data_fine->format('Y-m-d') ? ', nel nuovo esercizio, che prima va aperto' : '';

        return "{$chi} dentro i saldi che la chiusura {$del} ha portato {$nel} il {$il}: {$emetti} con una data dal {$il}{$dove}. "
            . 'Fino a quel giorno quei saldi erano ancora nell\'anno chiuso, e una data di prima li conterebbe in tutti e due gli anni.';
    }

    /** Il giorno del riporto che ha scritto il saldo: la sua riga, o l'ultimo riporto della chiusura, o il giorno in cui il saldo è nato. */
    private static function giornoDelSaldo(?ChiusuraEsercizio $chiusura, int $saldoId, string $nato): string
    {
        foreach ((array) ($chiusura?->righe['persone'] ?? []) as $riga) {
            if ((int) ($riga['saldo_id'] ?? 0) === $saldoId && ! empty($riga['letta_il'])) {
                return substr((string) $riga['letta_il'], 0, 10);
            }
        }

        return $chiusura?->riportata_il?->format('Y-m-d') ?? substr($nato, 0, 10);
    }

    /** «1, 2 e 3». @param list<int> $numeri */
    private static function elenco(array $numeri): string
    {
        $ultimo = array_pop($numeri);

        return implode(', ', $numeri) . ' e ' . $ultimo;
    }
}
