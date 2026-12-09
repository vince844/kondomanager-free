<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestione;
use App\Services\Gestionale\ImportoDellaVoce;
use Illuminate\Support\Facades\DB;

/**
 * La fotografia della gestione agganciata all'esercizio in corso dopo il clic dell'apertura (1.13.0-beta.2; riga
 * K118 del laboratorio). Al clic `ImportoDellaVoce::fotografa` ferma le voci delle gestioni che stanno nell'uscente e nel nuovo; una straordinaria non
 * spuntata resta nell'uscente, e se si aggancia dopo le sue voci sarebbero lette da tutti e due gli esercizi in `conti.importo`: un importo cambiato nel
 * nuovo cambierebbe anche il preventivo dell'anno prima.
 *
 * Qui, subito dopo l'aggancio e prima che un importo del nuovo possa cambiare, le voci della gestione si fermano negli esercizi che non sono in corso e
 * hanno la fotografia, con l'importo di adesso: è quello che leggevano fino a questo momento. Come al clic, una voce già fotografata non si riscrive.
 * Un esercizio senza fotografia (i dati di prima della 1.13.0-beta.2) resta com'è: legge `conti.importo`, come prima.
 */
final class FotografiaDellAggancio
{
    /** Ritorna le righe scritte: zero se la gestione non è in un esercizio in corso, o se nessun altro suo esercizio ha la fotografia. */
    public static function dopoLAggancio(Gestione $gestione): int
    {
        $esercizi = DB::table('esercizio_gestione as eg')->join('esercizi as e', 'e.id', '=', 'eg.esercizio_id')
            ->where('eg.gestione_id', $gestione->id)->get(['e.id', 'e.stato']);
        if (! $esercizi->contains(fn ($e) => $e->stato === Esercizio::IN_CORSO)) {
            return 0;
        }
        $fotografati = $esercizi->filter(fn ($e) => $e->stato !== Esercizio::IN_CORSO && ImportoDellaVoce::haLaFotografia((int) $e->id))
            ->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($fotografati === []) {
            return 0;
        }
        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestione->id)
            ->orderBy('conti.id')->get(['conti.id', 'conti.importo']);
        $adesso = now();
        $righe = [];
        foreach ($fotografati as $esercizioId) {
            foreach ($voci as $v) {
                $righe[] = ['esercizio_id' => $esercizioId, 'conto_id' => (int) $v->id, 'importo' => (int) $v->importo, 'created_at' => $adesso, 'updated_at' => $adesso];
            }
        }

        // Il nome della tabella per intero, come in `ImportoDellaVoce::fotografa`: la guardia del registro legge dal testo su quale tabella si scrive.
        return $righe === [] ? 0 : DB::table('fotografie_del_preventivo')->insertOrIgnore($righe);
    }

    /**
     * Le voci tecniche di un'ordinaria appena agganciata all'esercizio in corso, e i loro figli, a € 0,00 (decisione 1148 con la 1161): come al clic con
     * «Parti dagli importi», perché vengono dai debiti dell'anno prima e non sono spese del nuovo. Si chiama dopo `dopoLAggancio`, e solo per un aggancio
     * nuovo: una scheda salvata di nuovo non riporta a zero ciò che l'in corso ha cambiato.
     *
     * Solo se ogni esercizio della gestione che non è in corso ha la fotografia: allora legge le voci da lì, e lo zero cambia solo l'in corso. Se uno non
     * ce l'ha (i dati di prima della 1.13.0-beta.2) leggerebbe lo zero anche lui: non si tocca niente, e `senza` dice quali sono.
     *
     * @return array{azzerate: list<string>, senza: list<int>} i nomi delle voci portate a zero; gli esercizi senza fotografia (allora `azzerate` è vuoto)
     */
    public static function tecnicheAZero(Gestione $gestione): array
    {
        $esito = ['azzerate' => [], 'senza' => []];
        if ($gestione->tipo !== 'ordinaria') {
            return $esito;
        }
        $esercizi = DB::table('esercizio_gestione as eg')->join('esercizi as e', 'e.id', '=', 'eg.esercizio_id')
            ->where('eg.gestione_id', $gestione->id)->orderBy('e.data_inizio')->get(['e.id', 'e.stato']);
        if (! $esercizi->contains(fn ($e) => $e->stato === Esercizio::IN_CORSO)) {
            return $esito;
        }
        $esito['senza'] = $esercizi->filter(fn ($e) => $e->stato !== Esercizio::IN_CORSO && ! ImportoDellaVoce::haLaFotografia((int) $e->id))
            ->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($esito['senza'] !== []) {
            return $esito;
        }
        $piani = DB::table('piani_conti')->where('gestione_id', $gestione->id)->pluck('id')->all();
        $voci = Conto::query()->whereIn('piano_conto_id', $piani === [] ? [0] : $piani)->orderBy('id')->get()->keyBy('id');
        foreach ($voci as $voce) {
            if ((int) $voce->importo !== 0 && AperturaDellEsercizio::tecnica($voce, $voci)) {
                $voce->importo = 0;
                $voce->save();
                $esito['azzerate'][] = (string) $voce->nome;
            }
        }

        return $esito;
    }
}
