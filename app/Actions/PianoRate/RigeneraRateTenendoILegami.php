<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\PianoRate;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Models\Gestionale\PianoRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * DC4 (decisione 75.3, strada b; 1.11.0-beta.49, voce P7): il ricalcolo del piano e «togli una voce» cancellano le rate e le
 * rigenerano. Un incasso, una compensazione o un rimborso stornati restano legati alle quote che toccavano — la pivot
 * `quota_scrittura` somma a zero, ed è per questo che il ricalcolo è ammesso (decisioni 38–47) — e con le quote la pivot andava
 * via a cascata, le righe del giornale perdevano la rata (`righe_scritture.rata_id`, nullOnDelete) e la pagina dell'incasso
 * stornato non diceva più che cosa pagava. Qui i legami si annotano prima e si rimettono dopo, sulla quota equivalente: la rata
 * con lo stesso numero, la stessa persona, la stessa unità. Nessun importo cambia.
 *
 * ⚠️ **Eccezione dichiarata a «il giornale è in sola aggiunta» (decisione 76.2).** Le righe del giornale che avevano una rata del
 * piano riprendono la rata nuova con lo stesso numero: si riscrive solo `righe_scritture.rata_id`, mai un importo, un conto, una
 * data o una persona. È la stessa colonna che la chiave esterna azzerava nella stessa transazione: il legame si rimette, non si
 * inventa. Vale anche per le righe senza pivot (la rettifica del riallineamento dei crediti e il suo storno).
 *
 * Allo stesso modo le rate coperte da un accordo di rientro (`accordo_rientro_rate`, a cascata sulla rata): si annotano prima e si rimettono
 * sulla rata nuova con lo stesso numero, con la stessa unità e lo stesso importo riconosciuto. Senza, l'accordo resterebbe senza rate e, dopo
 * l'emissione nuova, la rata tornerebbe intera nelle lettere.
 *
 * Le quote rimesse non si ricalcolano (`ricalcolaStato()`): la pivot di ognuna somma a zero, e la quota resta com'è nata —
 * `importo_pagato` 0 e lo stato del generatore. Ricalcolata, una quota a credito diventerebbe «pagata» (0 ≥ importo), e il
 * conguaglio di un passaggio dopo la leggerebbe come una bozza pagata (`ConguaglioPassaggio`, motivo «pagata»).
 *
 * Limite: se la persona non è più nella rata (un passaggio registrato fra la generazione e il ricalcolo), il legame si perde
 * come prima; il log lo conta. La terza sede di DC4, l'annullamento di un passaggio che riunisce la gemella del pregresso, sta
 * in `AnnullaPassaggioAction`, dove la quota equivalente è certa.
 */
final class RigeneraRateTenendoILegami
{
    /**
     * @template T
     * @param callable(): T $genera la generazione delle rate nuove, dopo che le vecchie sono state cancellate
     * @return T
     */
    public function esegui(PianoRate $piano, callable $genera): mixed
    {
        // Gesto 2 del registro delle modifiche: «Piano … rigenerato», una riga sola; la generazione dentro si conta nel suo lotto.
        return RegistroModifiche::durante(GestiDelRegistro::pianoGenerato($piano, 'rigenerato'), fn () => $this->rigenera($piano, $genera));
    }

    /** @template T @param callable(): T $genera @return T */
    private function rigenera(PianoRate $piano, callable $genera): mixed
    {
        $numeroDi = DB::table('rate')->where('piano_rate_id', $piano->id)->pluck('numero_rata', 'id')->map(fn ($n) => (int) $n);
        $legami = DB::table('quota_scrittura')->join('rate_quote', 'rate_quote.id', '=', 'quota_scrittura.rate_quota_id')
            ->whereIn('rate_quote.rata_id', $numeroDi->keys())
            ->orderBy('quota_scrittura.id')
            ->get(['quota_scrittura.scrittura_contabile_id', 'quota_scrittura.importo_pagato', 'quota_scrittura.data_pagamento',
                'quota_scrittura.created_at', 'quota_scrittura.updated_at', 'rate_quote.rata_id', 'rate_quote.anagrafica_id',
                'rate_quote.immobile_id', 'rate_quote.tipo', 'rate_quote.importo']);
        $righe = DB::table('righe_scritture')->whereIn('rata_id', $numeroDi->keys())->get(['id', 'rata_id']);
        $coperte = DB::table('accordo_rientro_rate')->whereIn('rata_id', $numeroDi->keys())->orderBy('id')->get();

        // 1.13.0-beta.3: i conguagli di un esercizio chiuso passati a una rata rimasta in bozza tornano alla chiusura, prima che la rata sparisca.
        \App\Services\Gestionale\Esercizi\ScrittureDiChiusura::togliDalPiano($piano);
        $piano->rate()->delete();
        $esito = $genera();

        $rataNuova = DB::table('rate')->where('piano_rate_id', $piano->id)->pluck('id', 'numero_rata')->map(fn ($id) => (int) $id);
        foreach ($righe->groupBy('rata_id') as $vecchia => $gruppo) {
            if (($nuova = $rataNuova[$numeroDi[$vecchia]] ?? null) !== null) {
                // In blocco, senza gli eventi: la guardia si chiede qui (1.13.0-beta.2, A4).
                \App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi::controllaLeRighe($gruppo->pluck('id'), 'le righe degli incassi riagganciate alle rate rigenerate');
                DB::table('righe_scritture')->whereIn('id', $gruppo->pluck('id'))->update(['rata_id' => $nuova]);
            }
        }

        $persiAccordi = 0;
        foreach ($coperte as $c) {
            if (($nuova = $rataNuova[$numeroDi[$c->rata_id]] ?? null) === null) {
                $persiAccordi++;
                continue;
            }
            DB::table('accordo_rientro_rate')->insert(['rata_id' => $nuova] + (array) $c);
        }
        if ($persiAccordi > 0) {
            Log::info("Ricalcolo del piano {$piano->id}: {$persiAccordi} rate coperte da un accordo di rientro senza una rata con lo stesso numero.");
        }

        $quoteNuove = DB::table('rate_quote')->whereIn('rata_id', $rataNuova->values())->get(['id', 'rata_id', 'anagrafica_id', 'immobile_id', 'tipo', 'importo'])
            ->groupBy(fn ($q) => $q->rata_id . '|' . $q->anagrafica_id . '|' . (int) $q->immobile_id);
        $persi = 0;
        foreach ($legami as $legame) {
            $rata = $rataNuova[$numeroDi[$legame->rata_id]] ?? null;
            $candidate = $rata === null ? collect() : ($quoteNuove[$rata . '|' . $legame->anagrafica_id . '|' . (int) $legame->immobile_id] ?? collect());
            // Il generatore scrive una quota sola per persona e unità in ogni rata; se un giorno fossero di più, si sceglie quella
            // dello stesso tipo e dello stesso segno, e altrimenti non si tira a indovinare.
            if ($candidate->count() > 1) {
                $candidate = $candidate->filter(fn ($q) => $q->tipo === $legame->tipo && ((int) $q->importo < 0) === ((int) $legame->importo < 0))->values();
            }
            if ($candidate->count() !== 1) {
                $persi++;
                continue;
            }
            DB::table('quota_scrittura')->insert([
                'rate_quota_id'          => $candidate->first()->id,
                'scrittura_contabile_id' => $legame->scrittura_contabile_id,
                'importo_pagato'         => $legame->importo_pagato,
                'data_pagamento'         => $legame->data_pagamento,
                'created_at'             => $legame->created_at,
                'updated_at'             => $legame->updated_at,
            ]);
        }
        if ($persi > 0) {
            Log::info("Ricalcolo del piano {$piano->id}: {$persi} legami fra quote e scritture senza una quota equivalente (la persona non è più nella rata).");
        }

        return $esito;
    }
}
