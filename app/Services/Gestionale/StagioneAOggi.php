<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\CalcoloQuoteService;
use App\Services\Riparto\StagioneDelPiano;
use Illuminate\Support\Facades\DB;

/**
 * La cifra «a oggi» di una stagione in corso (Coda 984, scettico M3): quanto, con le spese scritte fino a un giorno, toccherebbe a ogni persona.
 *
 * Sta in una classe a parte e **non la chiama il consuntivo per persona**: il consuntivo si conserva nelle versioni del rendiconto e si confronta intero,
 * e una cifra che dipende dal giorno in cui si guarda lo farebbe cambiare ogni giorno. Qui si divide con il periodo che va dall'inizio della stagione al
 * giorno dato, solo le spese con la competenza fino a quel giorno, ogni anno con i suoi millesimi. È una informazione, non una proposta: niente quote, niente
 * coppie dei passaggi, niente conguaglio.
 */
class StagioneAOggi
{
    public function __construct(private readonly SpesaPerVoceService $spese = new SpesaPerVoceService()) {}

    /**
     * La cifra a un giorno, per persona e unità: le spese con la competenza fino a quel giorno (`spese`), le rate emesse (`emesse`), la differenza (`differenza`,
     * positiva = ha speso più di quanto gli è stato chiesto). Per un'unità con un passaggio dentro la stagione la cifra non c'è e c'è il perché (`perche`
     * = `passaggio`): la coppia del passaggio è calcolata sull'intera stagione e a metà stagione farebbe una cifra falsa (scettico M3).
     * Dopo la fine della stagione si conta fino all'ultimo giorno della stagione. Null per una stagione finita prima, o per una gestione che non lo è.
     *
     * @return array{dal: string, al: string, speso: int, uscite: array<int,int>, persone: array<int, array<int, array{spese:int, emesse:int, differenza:?int, perche:?string}>>}|null
     */
    public function per(Gestione $gestione, Esercizio $esercizio, ?string $oggi = null): ?array
    {
        $stagione = StagioneDelPiano::stato($gestione, $esercizio);
        if ($stagione === null || $stagione['stato'] === 'finita_prima') {
            return null;
        }
        $al = min($oggi ?? now()->toDateString(), $stagione['periodo']->al->toDateString());
        $dal = $stagione['periodo']->dal->toDateString();
        if ($al < $dal) {
            return null;
        }
        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestione->id)->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
        $tagli = array_values(array_map(fn (Esercizio $e) => substr((string) $e->data_fine, 0, 10), array_filter($stagione['tutti'], fn (Esercizio $e) => substr((string) $e->data_fine, 0, 10) < $stagione['periodo']->al->toDateString())));
        $risultato = ['dal' => $dal, 'al' => $al, 'speso' => 0, 'uscite' => [], 'persone' => []];
        $spese = [];
        // Gli esercizi della stagione che cominciano fino a quel giorno: la scheda del primo anno, guardata a febbraio dell'anno dopo, conta anche le spese
        // scritte nell'esercizio dopo (la bozza della stagione: «Spesi finora» sono quelli dei due anni).
        $esercizi = array_values(array_filter($stagione['tutti'], fn (Esercizio $e) => substr((string) $e->data_inizio, 0, 10) <= $al));
        foreach ($esercizi as $e) {
            $suo = $this->spese->perEsercizioFino($e, $voci, null, $al);
            $cifre = array_filter($suo, fn (int $c) => $c !== 0);
            if ($cifre === []) {
                continue;
            }
            $scritte = array_values(array_filter($this->spese->perEsercizioEFatturaFino($e, array_keys($cifre), $al),
                fn (array $r) => $r['competenza_dal'] !== null && $r['competenza_al'] !== null && $r['importo'] !== 0));
            $esito = (new CalcoloQuoteService())->consuntivoPerGestione($gestione, $e, $cifre, ['righe_per' => [], 'per_tabella' => false,
                'stagione' => ['dal' => $dal, 'al' => $al, 'tagli' => $tagli], 'competenze_scritte' => $scritte]);
            $risultato['speso'] += (int) array_sum($cifre);
            foreach ($esito['persone'] as $aid => $perUnita) {
                foreach ($perUnita as $iid => $perVoce) {
                    foreach ($perVoce as $vid => $cifra) {
                        $spese[$aid][$iid] = ($spese[$aid][$iid] ?? 0) + $cifra;
                    }
                }
            }
            foreach ($esito['uscite'] as $vid => $cifra) {
                $risultato['uscite'][$vid] = ($risultato['uscite'][$vid] ?? 0) + $cifra;
            }
        }

        // Le rate emesse a quel giorno, dai piani degli esercizi della stagione.
        $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);
        $ids = array_map(fn (Esercizio $e) => (int) $e->id, $esercizi);
        $pianiIds = \App\Models\Gestionale\PianoRate::where('gestione_id', $gestione->id)->delRiparto()->get()
            ->filter(fn ($p) => in_array((int) ($competenza->esercizioDelPiano($p)?->id ?? 0), $ids, true))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $emesse = [];
        if ($pianiIds !== []) {
            foreach (app(\App\Services\Gestionale\Debiti\LetturaDebiti::class)->quoteDeiPianiPerUnita((int) $esercizio->condominio_id, $pianiIds, $al) as $aid => $perGestione) {
                foreach ($perGestione[$gestione->id] ?? [] as $iid => $q) {
                    $emesse[$aid][$iid] = ($q['spesa'] - $q['spesa_non_emessa']) - ($q['personale'] - $q['personale_non_emessa']);
                }
            }
        }
        // Le unità con un passaggio dentro la stagione, fino a quel giorno.
        $finestra = $esercizio->replicate();
        $finestra->id = $esercizio->id;
        $finestra->exists = true;
        $finestra->data_inizio = $dal;
        $finestra->data_fine = $al;
        $cambiano = (new ConsuntivoPerPersona($this->spese))->unitaCheCambiano($finestra);
        // E quelle vendute prima dell'inizio, con le rate della stagione già intestate a chi vende: la coppia del passaggio le ha spostate, e qui non si conta.
        foreach (DB::table('saldi')->where('gestione_id', $gestione->id)->whereNotNull('subentro_id')->whereNotNull('immobile_id')->distinct()->pluck('immobile_id') as $iid) {
            $cambiano[(int) $iid] ??= [];
        }
        foreach (\App\Models\Gestionale\Subentro::where('condominio_id', $esercizio->condominio_id)->whereNull('subentro_padre_id')->whereDate('decorrenza', '<=', $al)->get(['id', 'immobile_id', 'registro']) as $sub) {
            foreach ((array) ($sub->registro['regolato_fuori'] ?? []) as $voce) {
                if (is_array($voce) && (int) ($voce['gestione_id'] ?? 0) === (int) $gestione->id) {
                    foreach (isset($voce['per_unita']) ? array_column((array) $voce['per_unita'], 'immobile_id') : [$sub->immobile_id] as $iid) {
                        $cambiano[(int) $iid] ??= [];
                    }
                }
            }
        }
        foreach ([$spese, $emesse] as $fonte) {
            foreach ($fonte as $aid => $perUnita) {
                foreach ($perUnita as $iid => $_) {
                    $dellUnita = array_key_exists((int) $iid, $cambiano);
                    $sp = $spese[$aid][$iid] ?? 0;
                    $em = $emesse[$aid][$iid] ?? 0;
                    $risultato['persone'][$aid][$iid] = ['spese' => $sp, 'emesse' => $em, 'differenza' => $dellUnita ? null : $sp - $em, 'perche' => $dellUnita ? 'passaggio' : null];
                }
            }
        }

        return $risultato;
    }
}
