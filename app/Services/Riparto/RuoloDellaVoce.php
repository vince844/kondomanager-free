<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Riparto;

use App\Enums\RuoloAnagraficaImmobile;
use App\Services\Gestionale\MillesimiDellEsercizio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Il ruolo che una voce chiede, per l'addebito diretto a una sola unità scritto su quella voce: l'addebito segue la voce, e chi l'ha
 * scelta per l'unità in usufrutto (il passaggio che l'ha spostata sull'«Usufruttuario» o l'ha tenuta sul «Proprietario») decide anche lui.
 *
 * - **«Proprietario»**: la voce chiede il solo «Proprietario» (l'«Usufruttuario» e l'«Inquilino» a zero) in tutte le sue tabelle. Una tabella
 *   senza percentuali scritte vale «Proprietario 100 %», come la legge il motore (`CalcoloQuoteService::distribuisciSuTabelle`).
 * - **«Usufruttuario»**: la voce chiede il solo «Usufruttuario» (il «Proprietario» e l'«Inquilino» a zero).
 * - **null**: la riga non ha una voce, la voce non ha tabelle, divide fra «Proprietario» e «Usufruttuario» o chiede anche l'«Inquilino»: la voce
 *   non dice a chi va, e decide la regola dell'unità (il passaggio che ha fatto nascere l'usufrutto, altrimenti l'ordine di sempre).
 *
 * Le percentuali sono quelle di oggi, come le legge il motore quando genera; con il lettore di un esercizio (`MillesimiDellEsercizio`, Coda 956) sono
 * quelle di quell'anno, se la voce ci è fotografata: il già versato di un esercizio terminato si divide con le percentuali di allora. La riga congelata
 * di un piano porta `piano_rate_id`, e il ruolo della sua voce si legge nell'esercizio del piano (`dellaRigaDiRiparto`).
 *
 * La voce di una riga di fattura assegnata a un'unità è `conto_id` se c'è (le righe scritte prima della 1.9.0), altrimenti `conto_addebito_id`, la voce
 * scelta nel modulo e tenuta fuori dal preventivo comune (`FatturaPassivaService`). La riga di riparto dell'addebito diretto porta `conto_id` vuoto
 * come la sua riga di fattura: la voce si rilegge da quella (`dellaRigaDiRiparto`).
 */
final class RuoloDellaVoce
{
    /**
     * Il ruolo della voce di una riga di riparto dell'addebito diretto: la sua voce, altrimenti la voce dell'addebito della riga di fattura da cui
     * viene (`riga_fattura_id`). Una riga senza nessuna delle due: null.
     */
    public static function dellaRigaDiRiparto(object $riga): ?RuoloAnagraficaImmobile
    {
        return self::di(self::idDellaRigaDiRiparto($riga), self::delPiano($riga));
    }

    /**
     * Il lettore dei millesimi dell'esercizio del piano della riga (Coda 956): l'addebito diretto di un piano di un anno fotografato segue la voce com'era
     * quell'anno. Senza `piano_rate_id` sulla riga, o con un piano senza esercizio, null: si leggono i dati di oggi.
     */
    private static function delPiano(object $riga): ?MillesimiDellEsercizio
    {
        $piano = isset($riga->piano_rate_id) ? (int) $riga->piano_rate_id : 0;
        if ($piano <= 0) {
            return null;
        }
        $dati = DB::table('piani_rate')->where('id', $piano)->first(['esercizio_id', 'gestione_id']);

        return $dati === null || $dati->esercizio_id === null ? null : MillesimiDellEsercizio::per((int) $dati->esercizio_id, (int) $dati->gestione_id);
    }

    /** L'id della voce di una riga di riparto dell'addebito diretto, come `dellaRigaDiRiparto` (null se non ne ha). */
    public static function idDellaRigaDiRiparto(object $riga): ?int
    {
        if (isset($riga->conto_id) && (int) $riga->conto_id > 0) {
            return (int) $riga->conto_id;
        }
        if (! isset($riga->riga_fattura_id) || (int) $riga->riga_fattura_id <= 0) {
            return null;
        }
        $voce = DB::table('righe_fattura')->where('id', (int) $riga->riga_fattura_id)->value('conto_addebito_id');

        return $voce === null ? null : (int) $voce;
    }

    public static function di(?int $contoId, ?MillesimiDellEsercizio $millesimi = null): ?RuoloAnagraficaImmobile
    {
        if ($contoId === null || $contoId <= 0) {
            return null;
        }
        [$tabelle, $ripartizioni] = self::legamiDi($contoId, $millesimi);
        if ($tabelle->isEmpty()) {
            return null;
        }
        $somme = self::somme($tabelle, $ripartizioni);
        if ($somme['inquilino'] > 0.0) {
            return null;
        }

        return match (true) {
            $somme['proprietario'] > 0.0 && $somme['usufruttuario'] <= 0.0 => RuoloAnagraficaImmobile::PROPRIETARIO,
            $somme['usufruttuario'] > 0.0 && $somme['proprietario'] <= 0.0 => RuoloAnagraficaImmobile::USUFRUTTUARIO,
            default => null,
        };
    }

    /**
     * Le percentuali della voce per ruolo («proprietario», «usufruttuario», «inquilino»), sommate sulle sue tabelle come le legge `di`; solo quelle
     * sopra zero. Vuoto se la voce non ha tabelle.
     *
     * @return array<string, float>
     */
    public static function percentuali(int $contoId, ?MillesimiDellEsercizio $millesimi = null): array
    {
        [$tabelle, $ripartizioni] = self::legamiDi($contoId, $millesimi);
        if ($tabelle->isEmpty()) {
            return [];
        }

        return array_filter(self::somme($tabelle, $ripartizioni), fn (float $p) => $p > 0.0);
    }

    /**
     * I legami della voce e le loro percentuali: quelli di oggi, o quelli dell'esercizio del lettore (la fotografia se la voce ce l'ha).
     *
     * @return array{0: Collection, 1: Collection} gli id dei legami, e le percentuali per legame
     */
    private static function legamiDi(int $contoId, ?MillesimiDellEsercizio $millesimi): array
    {
        if ($millesimi === null) {
            $tabelle = DB::table('conto_tabella_millesimale')->where('conto_id', $contoId)->pluck('id');

            return [$tabelle, self::ripartizioni($tabelle->all())];
        }
        $legami = collect($millesimi->legami([$contoId])[$contoId] ?? []);

        return [$legami->pluck('id'), $legami->mapWithKeys(fn (object $l) => [$l->id => collect($l->ripartizioni)])];
    }

    /**
     * Le voci, fra quelle date, che dividono fra «Proprietario» e «Usufruttuario» o chiedono l'«Inquilino»: per loro l'addebito a una sola unità non dice a
     * chi va, e dopo un passaggio decide la regola dell'unità. Una voce senza tabelle non è divisa. Due letture per tutte, per l'elenco delle voci a video.
     *
     * @param list<int> $contoIds
     * @return array<int, true>
     */
    public static function divise(array $contoIds): array
    {
        $perConto = DB::table('conto_tabella_millesimale')->whereIn('conto_id', $contoIds)->get(['id', 'conto_id'])->groupBy('conto_id');
        $ripartizioni = self::ripartizioni($perConto->flatten(1)->pluck('id')->all());
        $esito = [];
        foreach ($perConto as $contoId => $tabelle) {
            $somme = self::somme($tabelle->pluck('id'), $ripartizioni);
            if ($somme['inquilino'] > 0.0 || ($somme['proprietario'] > 0.0 && $somme['usufruttuario'] > 0.0)) {
                $esito[(int) $contoId] = true;
            }
        }

        return $esito;
    }

    /** @param list<int> $tabelle */
    private static function ripartizioni(array $tabelle): Collection
    {
        return DB::table('conto_tabella_ripartizioni')->whereIn('conto_tabella_millesimale_id', $tabelle)
            ->get(['conto_tabella_millesimale_id', 'soggetto', 'percentuale'])->groupBy('conto_tabella_millesimale_id');
    }

    /**
     * La somma delle percentuali per ruolo sulle tabelle della voce; una tabella senza percentuali scritte vale «Proprietario 100 %».
     *
     * @return array<string, float>
     */
    private static function somme(Collection $tabelle, Collection $ripartizioni): array
    {
        $somme = ['proprietario' => 0.0, 'usufruttuario' => 0.0, 'inquilino' => 0.0];
        foreach ($tabelle as $id) {
            $righe = $ripartizioni[$id] ?? collect();
            if ($righe->isEmpty()) {
                $somme['proprietario'] += 100.0;

                continue;
            }
            foreach ($righe as $r) {
                $somme[(string) $r->soggetto] = ($somme[(string) $r->soggetto] ?? 0.0) + max(0.0, (float) $r->percentuale);
            }
        }

        return $somme;
    }
}
