<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Services\Riparto\StagioneDelPiano;
use Illuminate\Support\Facades\DB;

/**
 * Le righe «per sapere» del conguaglio (Coda 984, bozza della stagione, vista 4): non sono controlli che tornano o non tornano e non ferma niente. Dicono
 * una cosa che l'amministratore vuole sapere, con la strada per cambiarla. Hanno un esito loro, `per_sapere`, che non conta fra i «da leggere» e non entra
 * nel confronto delle versioni del rendiconto.
 *
 * - **PT, la tabella cambiata dal 2027**: una stagione finita su più anni divide ogni anno con i suoi millesimi; se una tabella è cambiata fra un anno e
 *   l'altro lo dice, con quante unità sono diverse.
 * - **PD, un riscaldamento senza le date**: un'ordinaria con le rate che vanno oltre la fine dell'esercizio e che non è una stagione. Dice il motivo vero
 *   (senza date, più lunga di un anno, già conguagliata anno per anno, o la prima ordinaria dell'esercizio) e la strada giusta: correggere le date, o per una
 *   gestione che ha già più stagioni crearne una per ogni stagione.
 * - **PL, i lavori in corso**: una straordinaria senza la fine, prima del voto (Coda 1037).
 */
final class PerSapereDelConguaglio
{
    public const ESITO = 'per_sapere';

    /**
     * @param  array<string,mixed>  $letto  la lettura del consuntivo per persona
     * @return list<array<string,mixed>>
     */
    public static function tutti(array $letto): array
    {
        return [...self::tabelleCambiate($letto), ...self::senzaDate($letto), ...self::dueStagioni($letto), ...self::lavoriInCorso($letto)];
    }

    /**
     * **PL, i lavori in corso** (Coda 1037, decisione 1348 (4)): una straordinaria senza la fine, prima che l'assemblea approvi il rendiconto. Chiuderli
     * nell'anno si può solo adesso: dopo l'approvazione la fine va nell'anno dopo, e il conguaglio con lei (Coda 1038). Con il rendiconto approvato la
     * riga non c'è: «Approva» ha la sua.
     */
    private static function lavoriInCorso(array $letto): array
    {
        $esercizio = isset($letto['esercizio_id']) ? Esercizio::find((int) $letto['esercizio_id']) : null;
        if ($esercizio === null || MillesimiDellEsercizio::approvato($esercizio)) {
            return [];
        }
        $dopo = Esercizio::query()->where('condominio_id', $esercizio->condominio_id)->where('data_inizio', '>', $esercizio->data_fine)->orderBy('data_inizio')->first();
        $nel = \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::detto($esercizio, 'nel');
        $euro = fn (int $c) => '€ '.number_format($c / 100, 2, ',', '.');
        $righe = [];
        foreach ($letto['gestioni'] as $gid => $g) {
            $i = $g['in_corso'] ?? null;
            if ($i === null || ($g['stagione'] ?? null) !== null || ($i['data_fine'] ?? null) !== null) {
                continue;
            }
            $inizio = Gestione::query()->whereKey((int) $gid)->value('data_inizio');
            $frase = $g['nome'].': lavori in corso'.($inizio === null ? '' : ' dal '.date('d/m/Y', strtotime((string) $inizio))).', spesi '.$euro((int) $i['spesi'])
                .', chiesti '.$euro((int) $i['chiesti']).'. Se sono finiti '.$nel.', chiudili prima che l\'assemblea approvi il rendiconto: dopo, il conguaglio va '
                .($dopo === null ? 'nell\'anno dopo.' : \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::detto($dopo, 'nel').'.');
            $righe[] = self::riga('PL-'.$gid, 'Lavori in corso', $frase, 'chiudi-lavori', (string) $gid);
        }

        return $righe;
    }

    /**
     * Una riga per tabella cambiata fra gli anni di una stagione finita: i millesimi di ogni anno sono quelli della sua fotografia ({@see MillesimiDellEsercizio}),
     * letti dalle tabelle delle voci della gestione.
     */
    private static function tabelleCambiate(array $letto): array
    {
        $righe = [];
        foreach ($letto['gestioni'] as $gid => $g) {
            $anni = $g['anni'] ?? [];
            if (count($anni) < 2) {
                continue;
            }
            $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gid)->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
            $prima = null;
            foreach (Esercizio::whereIn('id', array_keys($anni))->orderBy('data_inizio')->get() as $e) {
                $lettore = MillesimiDellEsercizio::per($e, (int) $gid);
                $tabelle = [];
                foreach ($lettore->legami($voci) as $legami) {
                    foreach ($legami as $l) {
                        $tabelle[(int) $l->tabella_id] = true;
                    }
                }
                $adesso = [];
                foreach ($lettore->valori(array_keys($tabelle)) as $tid => $valori) {
                    foreach ($valori as $iid => $q) {
                        $adesso[$tid][$iid] = $q['escluso'] ? null : (float) $q['valore'];
                    }
                }
                foreach ($prima === null ? [] : $adesso as $tid => $valori) {
                    $diverse = 0;
                    foreach (array_unique([...array_keys($prima[1][$tid] ?? []), ...array_keys($valori)]) as $iid) {
                        if (($prima[1][$tid][$iid] ?? null) !== ($valori[$iid] ?? null)) {
                            $diverse++;
                        }
                    }
                    if ($diverse === 0) {
                        continue;
                    }
                    $nome = (string) DB::table('tabelle')->where('id', $tid)->value('nome');
                    $frase = 'La tabella «'.$nome.'» è cambiata dal '.ConguaglioDelRendiconto::annoBreve((string) $e->nome).': il '.ConguaglioDelRendiconto::annoBreve((string) $prima[0]->nome)
                        .' è diviso con i suoi millesimi ('.$diverse.($diverse === 1 ? ' unità diversa' : ' unità diverse').').';
                    $righe[] = self::riga('PT-'.$tid, 'La tabella è cambiata durante la stagione', $frase, 'tabella', (string) $tid);
                }
                $prima = [$e, $adesso];
            }
        }

        return $righe;
    }

    /**
     * Una riga per ogni stagione finita in questo esercizio con un piano le cui rate cominciano dopo la sua fine: il riscaldamento dell'inverno dopo messo nella stessa
     * gestione. Il conguaglio conta anche quelle rate, e non si può sapere quali spese d'autunno siano dell'una o dell'altra: la strada è una gestione per stagione.
     */
    private static function dueStagioni(array $letto): array
    {
        $righe = [];
        foreach ($letto['gestioni'] as $gid => $g) {
            $al = $g['stagione']['al'] ?? null;
            if (($g['stagione']['stato'] ?? null) !== 'finita' || $al === null) {
                continue;
            }
            foreach (PianoRate::where('gestione_id', $gid)->whereIn('esercizio_id', array_keys($g['anni'] ?? []) ?: [(int) ($letto['esercizio_id'] ?? 0)])->delRiparto()->orderBy('id')->get() as $piano) {
                $prima = substr((string) $piano->rate()->min('data_scadenza'), 0, 10);
                if ($prima === '' || $prima <= $al) {
                    continue;
                }
                $righe[] = self::riga('PD-'.$gid, 'Due stagioni nella stessa gestione', 'La gestione «'.$g['nome'].'» ha un piano con le rate dal '.date('d/m/Y', strtotime($prima))
                    .', dopo la fine della stagione ('.date('d/m/Y', strtotime($al)).'): il conguaglio conta insieme due stagioni. Crea una gestione per ogni stagione.', 'gestione-nuova', null);
                break;
            }
        }

        return $righe;
    }

    /** Una riga per ogni ordinaria con le rate oltre la fine dell'esercizio che non è una stagione. */
    private static function senzaDate(array $letto): array
    {
        $esercizio = isset($letto['esercizio_id']) ? Esercizio::find((int) $letto['esercizio_id']) : null;
        if ($esercizio === null) {
            return [];
        }
        $fineEsercizio = substr((string) $esercizio->data_fine, 0, 10);
        $righe = [];
        foreach ($letto['gestioni'] as $gid => $g) {
            if (($g['stagione'] ?? null) !== null || ($g['non_calcolabile'] ?? null) !== null) {
                continue;
            }
            $gestione = Gestione::find((int) $gid);
            $perche = $gestione === null ? null : StagioneDelPiano::perCheNonLoE($gestione, $esercizio);
            if ($perche === null) {
                continue;
            }
            $ultima = null;
            $esercizi = [];
            foreach (PianoRate::where('gestione_id', $gestione->id)->where(fn ($q) => $q->whereNull('natura')->orWhere('natura', '!=', PianoRate::NATURA_ADDEBITI))->get() as $piano) {
                $esercizi[(int) $piano->esercizio_id] = true;
                $max = $piano->rate()->max('data_scadenza');
                $ultima = $max !== null && ($ultima === null || substr((string) $max, 0, 10) > $ultima) ? substr((string) $max, 0, 10) : $ultima;
            }
            if ($ultima === null || $ultima <= $fineEsercizio) {
                continue;
            }
            $righe[] = self::rigaSenzaDate($gestione, $letto, (int) $gid, $perche, $ultima, count($esercizi) > 1);
        }

        return $righe;
    }

    private static function rigaSenzaDate(Gestione $gestione, array $letto, int $gid, string $perche, string $ultima, bool $piuStagioni): array
    {
        $motivo = [
            'senza_date' => 'non ha le date',
            'piu_di_un_anno' => 'dura più di un anno',
            'per_anno' => 'è già conguagliata anno per anno',
            'riusata' => 'ha le date di una stagione già finita',
            'prima_ordinaria' => 'è la prima ordinaria dell\'esercizio, che resta annuale',
        ][$perche];
        $conguagli = [];
        foreach ($letto['persone'][$gid] ?? [] as $perUnita) {
            foreach ($perUnita as $r) {
                if (($r['conguaglio'] ?? null) !== null) {
                    $conguagli[] = (int) $r['conguaglio'];
                }
            }
        }
        $cifra = '';
        if ($conguagli !== []) {
            $uguali = count(array_unique($conguagli)) === 1 && count($conguagli) > 1;
            $valore = $uguali ? $conguagli[0] : array_sum($conguagli);
            $cifra = ' e il conguaglio è '.self::euroConSegno($valore).($uguali ? ' a testa' : ' in tutto');
        }
        $frase = 'La gestione «'.$gestione->nome.'» '.$motivo.': le rate arrivano fino al '.date('d/m/Y', strtotime($ultima)).$cifra.'.';
        // Una gestione che ha già più stagioni non si corregge con le date: ogni stagione ha la sua gestione.
        if ($piuStagioni) {
            return self::riga('PD-'.$gestione->id, 'Le rate vanno oltre l\'esercizio', $frase.' Ha i piani di più stagioni: crea una gestione per ogni stagione.', 'gestione-nuova', null);
        }

        return self::riga('PD-'.$gestione->id, 'Le rate vanno oltre l\'esercizio', $frase.' Con le date della stagione il conguaglio si fa sull\'intera stagione.', 'gestione', (string) $gestione->id);
    }

    private static function riga(string $id, string $nome, string $frase, string $azione, ?string $parametro): array
    {
        return ['id' => $id, 'nome' => $nome, 'titolo' => $nome, 'sinistra' => 0, 'destra' => 0, 'esito' => self::ESITO, 'nota' => $frase, 'breve' => $frase,
            'rimedio' => null, 'azione' => $azione, 'azione_parametro' => $parametro, 'cifra_testo' => 'solo per sapere'];
    }

    private static function euroConSegno(int $centesimi): string
    {
        return ($centesimi < 0 ? '− ' : ($centesimi > 0 ? '+ ' : '')).'€ '.number_format(abs($centesimi) / 100, 2, ',', '.');
    }
}
