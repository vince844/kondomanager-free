<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Riparto;

use App\Enums\NaturaGestione;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RigaRiparto;
use App\Models\Gestione;
use App\Support\PeriodoCompetenza;
use Illuminate\Support\Facades\DB;

/**
 * La stagione di un'ordinaria a cavallo di due esercizi, per il passaggio (Coda 983, decisione 1189).
 *
 * Il riscaldamento dal 01/10/2025 al 30/09/2026 ha il piano del 2025: 12 rate da € 500,00, Rossi e Bianchi a metà. La competenza del piano è tagliata
 * all'esercizio (`CompetenzaDelPiano::perPiano`, dal 01/10/2025 al 31/12/2025), e il motore congela quel taglio sulle righe del riparto. Rossi vende a
 * Verdi dal 01/01/2026: diviso sui 92 giorni del taglio, il passaggio dava a Rossi tutta la quota e a Verdi niente, e la coppia era di € 2.250,00. Contando
 * la stagione intera, la quota di Rossi è 92/365 di € 3.000,00, € 756,16, e la coppia è di € 6,16.
 *
 * Qui solo il passaggio: il consuntivo e chi genera il piano restano sul taglio (il conguaglio a fine stagione è la decisione 1191, nella beta.3).
 *
 * È una stagione un'ordinaria **diversa dalla prima** dell'esercizio del piano (la regola del wizard, `AperturaDellEsercizio::gestioniDellUscente`, e della
 * 1191), con le due date, un giorno in comune con l'esercizio, un periodo che va oltre l'esercizio da una parte o dall'altra e non più lungo di un anno,
 * e un piano solo per la stagione. La prima ordinaria, una senza data di fine, una che sta dentro l'esercizio e una stagione con un piano anche in un
 * altro esercizio restano sul taglio.
 */
final class StagioneDelPiano
{
    /**
     * Il taglio (la competenza del piano nell'esercizio, quella congelata sulle righe) e la stagione (il periodo intero della gestione); null se il piano
     * non è di una stagione.
     *
     * @return array{taglio: PeriodoCompetenza, stagione: PeriodoCompetenza}|null
     */
    public static function di(PianoRate $piano, ?Esercizio $esercizio): ?array
    {
        $gestione = $piano->gestione;
        if ($gestione === null || $esercizio === null || ($s = self::dellaGestione($gestione, $esercizio)) === null
            || self::divisaFraPiuPiani($piano, $gestione, $esercizio)) {
            return null;
        }

        return $s;
    }

    /**
     * La stagione della gestione vista dall'esercizio, senza guardare i piani: un'ordinaria diversa dalla prima, con le due date, un giorno in comune con
     * l'esercizio, un periodo che ne esce e non più lungo di un anno. La legge anche il preventivo che nessun piano chiede (Coda 987): il piano della
     * stagione è dell'esercizio in cui comincia, e nell'esercizio dopo la voce non è «non a rate».
     *
     * @return array{taglio: PeriodoCompetenza, stagione: PeriodoCompetenza}|null
     */
    public static function dellaGestione(Gestione $gestione, Esercizio $esercizio): ?array
    {
        if (NaturaGestione::daStringa($gestione->tipo) !== NaturaGestione::Ordinaria) {
            return null;
        }
        $stagione = PeriodoCompetenza::daGestione($gestione);
        $anno = PeriodoCompetenza::daEsercizio($esercizio);
        $taglio = $stagione !== null && $anno !== null ? $stagione->intersezione($anno) : null;
        if ($taglio === null || ($stagione->dal->gte($anno->dal) && $stagione->al->lte($anno->al)) || $stagione->giorni() > 366
            || self::primaOrdinaria($gestione, $esercizio)) {
            return null;
        }

        return ['taglio' => $taglio, 'stagione' => $stagione];
    }

    /**
     * Se le righe congelate del piano sull'unità hanno un cambio di intestatario dentro il taglio: un tratto che finisce prima della fine del taglio, o
     * che comincia dopo il suo inizio. Le quote dei due tratti sono state divise sui giorni del taglio, e allargarle alla stagione non le rimette in
     * proporzione: il passaggio si ferma su quel piano.
     *
     * @param array{taglio: PeriodoCompetenza, stagione: PeriodoCompetenza} $s
     * @param list<int> $immobileIds
     */
    public static function cambioNelTaglio(PianoRate $piano, array $s, array $immobileIds): bool
    {
        $dal = $s['taglio']->dal->toDateString();
        $al = $s['taglio']->al->toDateString();

        return DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->whereIn('immobile_id', $immobileIds)->where('tipo', RigaRiparto::TIPO_RIPARTO)
            ->get(['titolarita_dal', 'titolarita_al'])
            ->contains(function ($r) use ($dal, $al) {
                $inizio = $r->titolarita_dal === null ? null : substr((string) $r->titolarita_dal, 0, 10);
                $fine = $r->titolarita_al === null ? null : substr((string) $r->titolarita_al, 0, 10);

                return ($fine !== null && $fine >= $dal && $fine < $al) || ($inizio !== null && $inizio > $dal && $inizio <= $al);
            });
    }

    /**
     * Una riga congelata del riparto, con il taglio tolto dove la stagione continua: il tratto di titolarità che arriva al confine dell'esercizio va fino al
     * confine della stagione, con i suoi giorni. All'indietro solo fino all'inizio della riga di titolarità da cui viene: chi ha comprato il primo giorno
     * dell'esercizio non era titolare prima. La competenza congelata si allarga solo sulle righe della base (gradino «gestione» o «esercizio»): i tratti
     * scritti per voce e la competenza della fattura restano come sono stati dichiarati.
     *
     * @param array{taglio: PeriodoCompetenza, stagione: PeriodoCompetenza} $s
     * @param ?string $inizioTitolarita `anagrafica_immobile.data_inizio` della riga da cui viene, se si sa (null = da sempre)
     */
    public static function allarga(object $riga, array $s, ?string $inizioTitolarita = null, bool $titolaritaNota = false): object
    {
        if (($riga->gradino_competenza ?? null) === GradinoCompetenza::Dichiarata->value) {
            return $riga;
        }
        $r = clone $riga;
        $giorno = fn ($d) => $d === null ? null : substr((string) $d, 0, 10);
        $taglioDal = $s['taglio']->dal->toDateString();
        $taglioAl = $s['taglio']->al->toDateString();
        $stagioneDal = $s['stagione']->dal->toDateString();
        $stagioneAl = $s['stagione']->al->toDateString();
        $aggiunti = 0;
        if ($giorno($r->titolarita_al ?? null) === $taglioAl && $stagioneAl > $taglioAl) {
            $r->titolarita_al = $stagioneAl;
            $aggiunti += (new PeriodoCompetenza($s['taglio']->al->addDay(), $s['stagione']->al))->giorni();
        }
        if ($giorno($r->titolarita_dal ?? null) === $taglioDal && $stagioneDal < $taglioDal && $titolaritaNota) {
            $dal = max($stagioneDal, $inizioTitolarita ?? $stagioneDal);
            if ($dal < $taglioDal) {
                $r->titolarita_dal = $dal;
                $aggiunti += (new PeriodoCompetenza($dal, $s['taglio']->dal->subDay()))->giorni();
            }
        }
        if ($aggiunti > 0 && ($r->giorni_titolarita ?? null) !== null) {
            $r->giorni_titolarita = (int) $r->giorni_titolarita + $aggiunti;
        }
        if (in_array($r->gradino_competenza ?? null, [GradinoCompetenza::Gestione->value, GradinoCompetenza::Esercizio->value], true)) {
            if ($giorno($r->competenza_al ?? null) === $taglioAl) {
                $r->competenza_al = $stagioneAl;
            }
            if ($giorno($r->competenza_dal ?? null) === $taglioDal) {
                $r->competenza_dal = $stagioneDal;
            }
        }

        return $r;
    }

    /**
     * La stagione divisa fra i piani di più esercizi: la gestione ha un piano del riparto anche in un altro esercizio, e ognuno copre il suo taglio.
     * Allargare le righe di uno dei due conterebbe due volte i giorni dell'altro.
     */
    private static function divisaFraPiuPiani(PianoRate $piano, Gestione $gestione, Esercizio $esercizio): bool
    {
        return PianoRate::query()->where('gestione_id', $gestione->id)->whereKeyNot($piano->id)
            ->whereNotNull('esercizio_id')->where('esercizio_id', '!=', $esercizio->id)
            ->where(fn ($q) => $q->whereNull('natura')->orWhere('natura', '!=', PianoRate::NATURA_ADDEBITI))
            ->exists();
    }

    /** La prima ordinaria dell'esercizio, nell'ordine del wizard: agganciata attiva, poi attiva, poi la più vecchia. */
    private static function primaOrdinaria(Gestione $gestione, Esercizio $esercizio): bool
    {
        $prima = $esercizio->gestioni()->where('gestioni.tipo', 'ordinaria')->get()
            ->sortBy(fn (Gestione $g) => [$g->pivot->attiva ? 0 : 1, $g->attiva ? 0 : 1, (int) $g->id])->first();

        return $prima !== null && (int) $prima->id === (int) $gestione->id;
    }
}
