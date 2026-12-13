<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Gestionale\RataQuote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * La correzione che le letture per persona sommano al loro netto per le quote che una chiusura dell'esercizio ha portato nel nuovo (1.13.0-beta.3,
 * tappa 4a, decisione 1183, caso C2–C4 e C18).
 *
 * **Perché esiste.** La rata 2026 emessa e non pagata ha il suo DARE e nessun AVERE, e la chiusura non la chiude ({@see ScrittureDiChiusura}): quindi per il
 * giornale la persona la deve ancora, anche se quei soldi sono ormai nel saldo del 2027. Le letture per persona
 * ({@see \App\Services\Gestionale\Debiti\LetturaDebiti}, l'estratto conto) sommano questa correzione, e così non chiedono due volte gli stessi soldi.
 *
 * **La formula.** Per ogni quota riportata con `riportata_il` ≤ D: **+ importo, se la quota non è mai stata emessa** (nessuna scrittura di emissione
 * con data ≤ D: il suo debito non è nel giornale, ma `riportato` lo conta come già passato nel saldo), per una quota a credito senza la parte già uscita dai
 * «Riporti da esercizi precedenti» (compensata o rimborsata: quella è già nel giornale), **− riportato**. Una quota emessa dà −riportato
 * (il DARE c'è già); una mai emessa senza acconti dà zero (importo − riportato); una mai emessa con un acconto di € 100,00 su € 300,00 e € 200,00
 * riportati dà +€ 100,00, che annulla l'anticipo scritto sul giornale. Prima del giorno del riporto niente cambia: la lettura al 31/12/2026 vede
 * ancora la rata aperta. La data è quella di `riportata_il`, non lo stato di oggi della chiusura: «Annulla l'approvazione» azzera `chiusura_id` e
 * `riportato`, e la correzione sparisce da sola.
 *
 * Dà anche le chiavi che il giornale non ha (netto zero): una quota mai emessa e riportata, su cui uno storno riapre una parte, torna a dovere il
 * suo residuo senza una sola riga di giornale. La chiave è la stessa di {@see \App\Services\Gestionale\Debiti\LetturaDebiti}: persona|unità|rata.
 *
 * **Con le scritture di chiusura** (tappa 4b) resta com'è: le letture per persona non le guardano, e così la stessa cifra non si somma due volte. Il legame fra le
 * due lo controlla il clic: scritture di chiusura della persona − correzione = riporto. Chi cambia questa funzione cambia tutte le letture insieme.
 */
final class CorrezioneDelRiporto
{
    /**
     * Le quote riportate alla data D, con la correzione di ognuna.
     *
     * @param  list<int>|null  $anagraficheIds  solo le quote di queste persone
     * @param  list<int>|null  $rataIds  solo le quote di queste rate
     * @return Collection<int, object{quota_id:int, rata_id:int, anagrafica_id:int, immobile_id:?int, numero_rata:?int, piano_rate_id:int, gestione_id:?int, importo:int, riportato:int, riportata_il:string, chiusura_id:int, emessa:bool, correzione:int, chiave:string}>
     */
    public function quote(int $condominioId, string $alla, ?array $anagraficheIds = null, ?array $rataIds = null): Collection
    {
        $dopo = CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');
        $righe = DB::table('rate_quote as q')
            ->join('rate as r', 'r.id', '=', 'q.rata_id')
            ->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
            ->leftJoin('scritture_contabili as em', 'em.id', '=', 'q.scrittura_contabile_id')
            ->where('p.condominio_id', $condominioId)
            ->whereNotNull('q.chiusura_id')
            ->whereNotNull('q.anagrafica_id')
            // «Minore del giorno dopo»: su SQLite le DATE sono testo, con o senza l'ora.
            ->where('q.riportata_il', '<', $dopo)
            ->when($anagraficheIds !== null, fn ($q) => $q->whereIn('q.anagrafica_id', $anagraficheIds ?: [0]))
            ->when($rataIds !== null, fn ($q) => $q->whereIn('q.rata_id', $rataIds ?: [0]))
            ->orderBy('q.id')
            ->get(['q.id as quota_id', 'q.rata_id', 'q.anagrafica_id', 'q.immobile_id', 'q.importo', 'q.riportato', 'q.riportata_il', 'q.chiusura_id',
                'r.numero_rata', 'r.piano_rate_id', 'p.gestione_id', 'em.id as em_id', 'em.deleted_at as em_cancellata', 'em.tipo_movimento as em_tipo', 'em.data_competenza as em_data']);

        $emessa = function (object $r) use ($dopo): bool {
            $tipo = $r->em_tipo instanceof \BackedEnum ? $r->em_tipo->value : $r->em_tipo;

            return $r->em_id !== null && $r->em_cancellata === null && $tipo === 'emissione_rata' && $r->em_data !== null && substr((string) $r->em_data, 0, 10) < $dopo;
        };
        $usati = $this->creditiGiaUsciti($condominioId, $dopo, $righe->filter(fn ($r) => (int) $r->importo <= 0 && ! $emessa($r))->pluck('quota_id')->all());

        return $righe->map(function ($r) use ($emessa, $usati) {
            $emessa = $emessa($r);

            return (object) [
                'quota_id' => (int) $r->quota_id, 'rata_id' => (int) $r->rata_id, 'anagrafica_id' => (int) $r->anagrafica_id,
                'immobile_id' => $r->immobile_id === null ? null : (int) $r->immobile_id, 'numero_rata' => $r->numero_rata === null ? null : (int) $r->numero_rata,
                'piano_rate_id' => (int) $r->piano_rate_id, 'gestione_id' => $r->gestione_id === null ? null : (int) $r->gestione_id,
                'importo' => (int) $r->importo, 'riportato' => (int) $r->riportato, 'riportata_il' => substr((string) $r->riportata_il, 0, 10),
                'chiusura_id' => (int) $r->chiusura_id, 'emessa' => $emessa,
                'correzione' => ($emessa ? 0 : (int) $r->importo + ($usati[(int) $r->quota_id] ?? 0)) - (int) $r->riportato,
                'chiave' => self::chiave($r->anagrafica_id, $r->immobile_id, $r->rata_id),
            ];
        });
    }

    /**
     * Il credito delle quote mai emesse già uscito dai «Riporti da esercizi precedenti» prima di D, quota per quota: la regola dell'emissione
     * ({@see RataQuote::scritturaDiEmissione()}), con la data.
     *
     * @param  list<int>  $ids
     * @return array<int,int>
     */
    private function creditiGiaUsciti(int $condominioId, string $dopo, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $quote = RataQuote::whereIn('id', $ids)->orderBy('id')->get(['id', 'rata_id', 'anagrafica_id', 'immobile_id', 'importo', 'regole_calcolo']);
        $uscito = DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')->where('sc.condominio_id', $condominioId)->where('sc.data_competenza', '<', $dopo)->where('cc.ruolo', 'passate_gestioni')
            ->where(fn ($q) => $q->whereNull('sc.tipo_movimento')->orWhere('sc.tipo_movimento', '!=', 'emissione_rata'))->whereIn('rs.rata_id', $quote->pluck('rata_id')->unique())
            ->whereNotNull('rs.anagrafica_id')->groupBy('rs.anagrafica_id', 'rs.immobile_id', 'rs.rata_id')->select('rs.anagrafica_id', 'rs.immobile_id', 'rs.rata_id')
            ->selectRaw("SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END) as n")->get()
            ->mapWithKeys(fn ($r) => [self::chiave($r->anagrafica_id, $r->immobile_id, $r->rata_id) => max(0, (int) $r->n)])->all();
        $esito = [];
        foreach ($quote as $q) {
            $k = self::chiave($q->anagrafica_id, $q->immobile_id, $q->rata_id);
            $usato = min($uscito[$k] ?? 0, max(0, -$q->componenti()['riporto']));
            $uscito[$k] = ($uscito[$k] ?? 0) - $usato;
            $esito[(int) $q->id] = $usato;
        }

        return $esito;
    }

    /**
     * La correzione per chiave (persona|unità|rata), sommata sulle quote: solo le chiavi con una correzione diversa da zero.
     *
     * @param  list<int>|null  $anagraficheIds
     * @param  list<int>|null  $rataIds
     * @return array<string, int>
     */
    public function perChiave(int $condominioId, string $alla, ?array $anagraficheIds = null, ?array $rataIds = null): array
    {
        $esito = [];
        foreach ($this->quote($condominioId, $alla, $anagraficheIds, $rataIds) as $q) {
            $esito[$q->chiave] = ($esito[$q->chiave] ?? 0) + $q->correzione;
        }

        return array_filter($esito, fn (int $c) => $c !== 0);
    }

    /** La chiave di una quota nelle letture del giornale: persona, unità (vuota se manca) e rata. */
    public static function chiave(mixed $anagraficaId, mixed $immobileId, mixed $rataId): string
    {
        return ((int) $anagraficaId) . '|' . ($immobileId === null ? '' : (int) $immobileId) . '|' . ($rataId === null ? '' : (int) $rataId);
    }
}
