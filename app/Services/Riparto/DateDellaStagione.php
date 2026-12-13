<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Riparto;

use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use Illuminate\Support\Facades\DB;

/**
 * Le date di una stagione che ha già spese o rate emesse non si spostano in modo da lasciarle fuori (Coda 984, scettico A7). Una stagione che si accorcia
 * dopo che un gasolio è stato pagato, o che comincia dopo una rata già emessa, farebbe sparire dal conguaglio una spesa o una rata che c'è: si rifiuta, e si dice
 * la strada, che è creare la gestione della nuova stagione. Ciò che era già fuori con le date di oggi (la fattura arrivata dopo la fine) non ferma niente.
 *
 * Un anno approvato ha già detto che cosa fa della stagione: «in corso», senza proporre niente, o il conguaglio. Date che cambiano quella risposta fanno
 * sparire il conguaglio, o lo chiedono due volte: si rifiutano. E una gestione che diventa una stagione quando il suo primo anno è già approvato, con il
 * suo conguaglio, resta conguagliata anno per anno ({@see restaPerAnno()}), come all'aggiornamento.
 */
final class DateDellaStagione
{
    /**
     * @return string|null il motivo del rifiuto, con la strada; null se si può
     */
    public static function rifiuto(Gestione $gestione, ?string $dal, ?string $al): ?string
    {
        $dal = $dal === null ? null : substr($dal, 0, 10);
        $al = $al === null ? null : substr($al, 0, 10);
        // Solo una gestione che oggi è una stagione: con le date di adesso, nell'esercizio in cui comincia.
        $oggi = $dal === null || $al === null ? null : StagioneDelPiano::riconosci($gestione);
        if ($oggi === null) {
            return null;
        }
        $nuova = self::conLeDate($gestione, $dal, $al);
        foreach (self::approvati($gestione) as $e) {
            $prima = StagioneDelPiano::stato($gestione, $e)['stato'] ?? null;
            if ($prima === null || $prima === 'finita_prima' || $prima === (StagioneDelPiano::stato($nuova, $e)['stato'] ?? null)) {
                continue;
            }
            $anno = ConguaglioDelRendiconto::annoBreve((string) $e->nome);

            return $prima === 'in_corso'
                ? 'Il rendiconto '.$anno.' è approvato e dice che la stagione è in corso: con queste date il suo conguaglio non si farebbe più. La fine deve restare dopo il '
                    .substr((string) $e->data_fine, 8, 2).'/'.substr((string) $e->data_fine, 5, 2).'/'.substr((string) $e->data_fine, 0, 4).' e la stagione non può durare più di un anno. '
                    .'Per la stagione successiva crea la sua gestione.'
                : 'Il rendiconto '.$anno.' è approvato con il conguaglio di questa stagione: con queste date si farebbe un\'altra volta. Per la stagione successiva crea la sua gestione.';
        }
        // Dentro con le date di oggi e fuori con quelle nuove.
        [$dalOggi, $alOggi] = [$oggi['periodo']->dal->toDateString(), $oggi['periodo']->al->toDateString()];
        $fuoriSpese = DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', fn ($j) => $j->on('rs.scrittura_id', '=', 'sc.id')->whereNull('sc.deleted_at'))
            ->join('conti as c', 'c.id', '=', 'rs.voce_spesa_id')->join('piani_conti as pc', 'pc.id', '=', 'c.piano_conto_id')
            ->where('pc.gestione_id', $gestione->id)
            ->whereDate('sc.data_competenza', '>=', $dalOggi)->whereDate('sc.data_competenza', '<=', $alOggi)
            ->where(fn ($q) => $q->whereDate('sc.data_competenza', '<', $dal)->orWhereDate('sc.data_competenza', '>', $al))->count();
        $fuoriRate = DB::table('rate_quote as rq')->join('rate as r', 'r.id', '=', 'rq.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
            ->where('p.gestione_id', $gestione->id)->whereNotNull('rq.scrittura_contabile_id')
            ->whereDate('r.data_scadenza', '>=', $dalOggi)->whereDate('r.data_scadenza', '<=', $alOggi)
            ->where(fn ($q) => $q->whereDate('r.data_scadenza', '<', $dal)->orWhereDate('r.data_scadenza', '>', $al))->count();
        if ($fuoriSpese === 0 && $fuoriRate === 0) {
            return null;
        }
        $cosa = match (true) {
            $fuoriSpese > 0 && $fuoriRate > 0 => 'spese e rate emesse',
            $fuoriSpese > 0 => 'spese',
            default => 'rate emesse',
        };

        return 'Le nuove date lasciano fuori '.$cosa.' di questa gestione: non si possono spostare così. Per la stagione successiva crea la gestione della nuova stagione, '
            .'con le sue date; le date di questa si possono solo allungare.';
    }

    /**
     * La gestione non era una stagione, con le date nuove lo diventa, e l'esercizio in cui comincia è già approvato: il suo conguaglio è stato fatto sull'anno
     * da solo, quindi anche gli anni dopo si conguagliano da soli. Chi scrive le date mette `stagione_per_anno`.
     */
    public static function restaPerAnno(Gestione $gestione, ?string $dal, ?string $al): bool
    {
        if ($dal === null || $al === null || (bool) $gestione->stagione_per_anno || StagioneDelPiano::riconosci($gestione) !== null) {
            return false;
        }
        $s = StagioneDelPiano::riconosci(self::conLeDate($gestione, substr($dal, 0, 10), substr($al, 0, 10)));

        return $s !== null && array_key_exists((int) $s['inizio']->id, self::approvati($gestione));
    }

    private static function conLeDate(Gestione $gestione, string $dal, string $al): Gestione
    {
        $nuova = clone $gestione;
        $nuova->data_inizio = $dal;
        $nuova->data_fine = $al;

        return $nuova;
    }

    /**
     * Gli esercizi della gestione che non cambiano più: approvati, bloccati, o con una versione approvata del rendiconto (la regola dell'aggiornamento).
     *
     * @return array<int, Esercizio>
     */
    private static function approvati(Gestione $gestione): array
    {
        $esercizi = Esercizio::join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $gestione->id)
            ->orderBy('esercizi.data_inizio')->get(['esercizi.*'])->keyBy('id');
        $conVersione = DB::table('rendiconto_versioni')->whereIn('esercizio_id', $esercizi->keys())->where('stato', 'approvata')->pluck('esercizio_id')->map(fn ($id) => (int) $id)->all();

        return $esercizi->filter(fn (Esercizio $e) => Esercizio::statoChiusoAllaScrittura($e->stato) || in_array((int) $e->id, $conVersione, true))->all();
    }
}
