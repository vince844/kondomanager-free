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
     * Dalla Coda 984 la domanda «è una stagione?» ha una risposta sola, {@see riconosci()}: questa la rilegge dal punto di vista di un esercizio (il taglio).
     *
     * @return array{taglio: PeriodoCompetenza, stagione: PeriodoCompetenza}|null
     */
    public static function dellaGestione(Gestione $gestione, Esercizio $esercizio): ?array
    {
        $s = self::riconosci($gestione, $esercizio);
        $anno = PeriodoCompetenza::daEsercizio($esercizio);
        $taglio = $s === null || $anno === null ? null : $s['periodo']->intersezione($anno);
        if ($taglio === null || ($s['periodo']->dal->gte($anno->dal) && $s['periodo']->al->lte($anno->al))) {
            return null;
        }

        return ['taglio' => $taglio, 'stagione' => $s['periodo']];
    }

    /**
     * **La domanda sola** (Coda 984, scettico A1 e B3): la gestione è una stagione? Lo dicono, in un posto solo, le sue date e l'esercizio in cui comincia:
     * un'ordinaria con le due date, non più lunga di un anno, che esce dall'esercizio in cui comincia (il legato che contiene il primo giorno, o se non c'è il
     * primo legato che tocca il periodo), che non è una gestione annuale uscita di qualche giorno ({@see annualeCheSborda()}) e che in quell'esercizio non è la
     * prima ordinaria. Si decide lì, una volta, e vale per tutti gli esercizi: una
     * ordinaria nuova scritta dopo non fa diventare il riscaldamento «la prima». Una gestione con `stagione_per_anno` ha già conguagliato il primo anno con la
     * regola vecchia e resta annuale fino alla fine (scettico B4).
     *
     * I **suoi esercizi** sono quelli legati alla gestione che hanno un giorno in comune con il suo periodo: una gestione riusata porta anche gli anni già
     * conguagliati, che non sono suoi. `$suggerito` è l'esercizio da cui si guarda: se tocca il periodo conta anche se la gestione non gli è legata.
     *
     * @return array{periodo: PeriodoCompetenza, esercizi: list<Esercizio>, inizio: Esercizio}|null
     */
    public static function riconosci(Gestione $gestione, ?Esercizio $suggerito = null): ?array
    {
        if (NaturaGestione::daStringa($gestione->tipo) !== NaturaGestione::Ordinaria || (bool) $gestione->stagione_per_anno) {
            return null;
        }
        $periodo = PeriodoCompetenza::daGestione($gestione);
        if ($periodo === null || $periodo->giorni() > 366) {
            return null;
        }
        $tocca = fn (Esercizio $e) => (PeriodoCompetenza::daEsercizio($e)?->giorniDiSovrapposizione($periodo) ?? 0) > 0;
        $legati = Esercizio::join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $gestione->id)
            ->orderBy('esercizi.data_inizio')->get(['esercizi.*'])->filter($tocca)->values();
        if ($suggerito !== null && $tocca($suggerito) && ! $legati->contains(fn (Esercizio $e) => (int) $e->id === (int) $suggerito->id)) {
            $legati = $legati->push($suggerito)->sortBy(fn (Esercizio $e) => (string) $e->data_inizio)->values();
        }
        $inizio = $legati->first(fn (Esercizio $e) => PeriodoCompetenza::daEsercizio($e)->contiene($periodo->dal)) ?? $legati->first();
        if ($inizio === null) {
            return null;
        }
        $anno = PeriodoCompetenza::daEsercizio($inizio);
        if (($periodo->dal->gte($anno->dal) && $periodo->al->lte($anno->al)) || self::annualeCheSborda($periodo, $anno) || self::primaOrdinaria($gestione, $inizio)) {
            return null;
        }

        return ['periodo' => $periodo, 'esercizi' => $legati->all(), 'inizio' => $inizio];
    }

    /**
     * Lo stato della stagione in un esercizio (Coda 984): `in_corso` se la fine è dopo l'esercizio, `finita` se la fine è dentro, `finita_prima` se è prima
     * (le spese scritte dopo la fine); null se la gestione non è una stagione, o l'esercizio sta prima del suo inizio. Come per le opere: `esercizi` sono
     * quelli della stagione fino a questo (in corso e finita), `esercizio_della_fine` quello che contiene la fine (fra i legati, altrimenti uno qualunque del
     * condominio) e `legata_alla_fine` dice se la gestione è legata a lui: se no, il conguaglio non si proporrebbe mai.
     *
     * @return array{stato: string, periodo: PeriodoCompetenza, esercizi: list<Esercizio>, tutti: list<Esercizio>, inizio: Esercizio, data_fine: string, esercizio_della_fine: ?Esercizio, legata_alla_fine: bool}|null
     */
    public static function stato(Gestione $gestione, Esercizio $esercizio): ?array
    {
        $s = self::riconosci($gestione, $esercizio);
        $anno = PeriodoCompetenza::daEsercizio($esercizio);
        if ($s === null || $anno === null) {
            return null;
        }
        $periodo = $s['periodo'];
        if ($anno->giorniDiSovrapposizione($periodo) > 0) {
            $stato = $periodo->al->gt($anno->al) ? 'in_corso' : 'finita';
        } elseif ($anno->dal->gt($periodo->al)) {
            // Una gestione riusata: l'esercizio dopo la fine ha un suo piano, quindi le sue spese non sono la coda della stagione finita. Si conguaglia da solo,
            // con le sue quote e i suoi millesimi; letto come «dopo la fine» chiederebbe le spese senza togliere le rate già chieste.
            if (self::haUnSuoPiano($gestione, $esercizio)) {
                return null;
            }
            $stato = 'finita_prima';
        } else {
            return null;
        }
        $contiene = fn (Esercizio $e) => PeriodoCompetenza::daEsercizio($e)?->contiene($periodo->al) === true;
        $dellaFine = collect($s['esercizi'])->first($contiene)
            ?? Esercizio::where('condominio_id', $esercizio->condominio_id)->get()->first($contiene);
        $fino = array_values(array_filter($s['esercizi'], fn (Esercizio $e) => (string) $e->data_inizio <= (string) $esercizio->data_inizio));

        return ['stato' => $stato, 'periodo' => $periodo, 'esercizi' => $stato === 'finita_prima' ? [] : $fino, 'tutti' => $s['esercizi'], 'inizio' => $s['inizio'],
            'data_fine' => $periodo->al->toDateString(), 'esercizio_della_fine' => $dellaFine,
            'legata_alla_fine' => $dellaFine !== null && DB::table('esercizio_gestione')->where('gestione_id', $gestione->id)->where('esercizio_id', $dellaFine->id)->exists()];
    }

    /** La gestione ha un piano del riparto di questo esercizio (scritto sul piano, o dedotto per i piani vecchi). */
    private static function haUnSuoPiano(Gestione $gestione, Esercizio $esercizio): bool
    {
        $competenza = new CompetenzaDelPiano();

        return PianoRate::where('gestione_id', $gestione->id)->delRiparto()->get()
            ->contains(fn (PianoRate $p) => (int) ($competenza->esercizioDelPiano($p)?->id ?? 0) === (int) $esercizio->id);
    }

    /** La stagione è in corso in questo esercizio (la fine è dopo l'esercizio): le sue rate non si conguagliano ancora (decisioni 1183 e 1184, tappa 4). */
    public static function inCorso(Gestione $gestione, Esercizio $esercizio): bool
    {
        return (self::stato($gestione, $esercizio)['stato'] ?? null) === 'in_corso';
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

    /**
     * Perché un'ordinaria **non** è una stagione, con le stesse regole di {@see riconosci()} (Coda 984, scettico M10): `senza_date`, `piu_di_un_anno`,
     * `per_anno` (già conguagliata anno per anno), `riusata` (le date sono di una stagione finita prima) o `prima_ordinaria`. Null se è una stagione o se per essere una stagione non manca niente (una gestione che
     * sta dentro l'esercizio, o non ordinaria). Chi dice all'amministratore «questa gestione non è una stagione» dice anche il perché vero.
     */
    public static function perCheNonLoE(Gestione $gestione, Esercizio $esercizio): ?string
    {
        if (NaturaGestione::daStringa($gestione->tipo) !== NaturaGestione::Ordinaria) {
            return null;
        }
        if ((bool) $gestione->stagione_per_anno) {
            return 'per_anno';
        }
        $periodo = PeriodoCompetenza::daGestione($gestione);
        if ($periodo === null) {
            return 'senza_date';
        }
        if ($periodo->giorni() > 366) {
            return 'piu_di_un_anno';
        }

        // Una stagione, ma finita prima di questo esercizio, che ha un suo piano: la gestione è stata riusata senza cambiare le date.
        if (self::riconosci($gestione, $esercizio) !== null) {
            $anno = PeriodoCompetenza::daEsercizio($esercizio);

            return $anno !== null && $anno->dal->gt($periodo->al) && self::haUnSuoPiano($gestione, $esercizio) ? 'riusata' : null;
        }

        return self::primaOrdinaria($gestione, $esercizio)
            && ! (($anno = PeriodoCompetenza::daEsercizio($esercizio)) !== null && $periodo->dal->gte($anno->dal) && $periodo->al->lte($anno->al)) ? 'prima_ordinaria' : null;
    }

    /**
     * Una gestione annuale in un esercizio accorciato (o allungata di qualche giorno): copre tutti i giorni dell'esercizio e ne ha fuori meno di quanti ne ha
     * dentro, come «Scala B» 01/01–31/12 in un esercizio che finisce il 02/12. Si conguaglia nel suo esercizio, e il controllo delle date lo dice. Un
     * riscaldamento 01/10–30/09 in un primo esercizio di tre mesi copre tutti i suoi giorni, ma ne ha nove fuori: è una stagione.
     */
    private static function annualeCheSborda(PeriodoCompetenza $periodo, PeriodoCompetenza $anno): bool
    {
        return $periodo->dal->lte($anno->dal) && $periodo->al->gte($anno->al) && $periodo->giorni() - $anno->giorni() < $anno->giorni();
    }

    /** La prima ordinaria dell'esercizio, nell'ordine del wizard: agganciata attiva, poi attiva, poi la più vecchia. */
    private static function primaOrdinaria(Gestione $gestione, Esercizio $esercizio): bool
    {
        $prima = $esercizio->gestioni()->where('gestioni.tipo', 'ordinaria')->get()
            ->sortBy(fn (Gestione $g) => [$g->pivot->attiva ? 0 : 1, $g->attiva ? 0 : 1, (int) $g->id])->first();

        return $prima !== null && (int) $prima->id === (int) $gestione->id;
    }
}
