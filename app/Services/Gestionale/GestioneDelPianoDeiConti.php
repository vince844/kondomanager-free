<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Services\Riparto\SpeseNegativeNelPiano;

/**
 * Su quale gestione può stare un piano dei conti.
 *
 * Una gestione ne ha uno solo: i piani rate, la copertura e il cruscotto leggono `Gestione::pianoConto`, e le voci di un secondo piano non si possono
 * mettere a rate (€ 3.000,00 di «Riscaldamento» spostati per sbaglio su «Ordinaria 2026» sparivano dalle voci da scegliere). E il piano dei conti non cambia
 * gestione finché un piano rate chiede le sue voci: il piano rate resta sulla gestione di prima, le voci tornano da mettere a rate su quella nuova, dove si
 * chiederebbero una seconda volta, e il piano in bozza non si ricalcola più («nessuna quota calcolata»).
 *
 * Vale solo per la gestione che cambia: chi ha già due piani dei conti sulla stessa gestione ne salva il nome, la descrizione e le note come prima.
 */
final class GestioneDelPianoDeiConti
{
    /** Il rifiuto della gestione che ha già un altro piano dei conti, o `null` se è libera. */
    public static function occupata(int $gestioneId, ?int $tranne = null): ?string
    {
        $altro = PianoConto::where('gestione_id', $gestioneId)->when($tranne !== null, fn ($q) => $q->where('id', '!=', $tranne))->orderBy('id')->value('nome');
        if ($altro === null) {
            return null;
        }

        return 'La gestione «' . Gestione::whereKey($gestioneId)->value('nome') . "» ha già il piano dei conti «{$altro}», e le voci di un secondo non si potrebbero mettere a rate. "
            . 'Scegli una gestione senza piano dei conti.';
    }

    /** Il rifiuto dello spostamento se un piano rate chiede le voci di questo piano dei conti, con la strada; `null` se nessuno le chiede. */
    public static function voceNeiPianiRate(PianoConto $pianoConto): ?string
    {
        $voci = Conto::where('piano_conto_id', $pianoConto->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($voci === []) {
            return null;
        }

        $premessa = 'La gestione non si cambia finché delle voci di questo piano dei conti sono ';
        $approvati = BloccoDellaVoce::piani(array_merge([], ...array_values(Conto::pianiCheBloccanoLaVoce($voci))));
        $altri = self::altriPiani($pianoConto, $voci, array_column($approvati, 'id'));

        // Il piano di un esercizio terminato non torna in bozza e non si elimina: niente strada, e la frase dice perché.
        $fermo = PianoRate::whereIn('id', [...array_column($approvati, 'id'), ...array_keys($altri)])->orderBy('id')->get()
            ->first(fn (PianoRate $p) => $p->ragioneDellEsercizio() !== null);
        if ($fermo !== null) {
            return "{$premessa}nel piano rate «{$fermo->nome}», che {$fermo->ragioneDellEsercizio()}. Il piano dei conti resta sulla sua gestione.";
        }

        if ($approvati !== []) {
            $quanti = count($approvati) + count($altri);
            $frase = BloccoDellaVoce::frase($premessa . BloccoDellaVoce::nelPiano($approvati), $approvati, ($quanti === 1 ? 'eliminalo' : 'eliminali') . ' e cambia la gestione',
                'il piano dei conti resta sulla sua gestione');

            return $altri === [] ? $frase : $frase . (count($altri) === 1 ? ' Le chiede anche ' : ' Le chiedono anche ') . self::nomi($altri) . '.';
        }
        if ($altri === []) {
            return null;
        }
        $nomi = self::nomi($altri);

        return count($altri) === 1
            ? "{$premessa}nel piano rate {$nomi}: elimina prima il piano rate dalla sua pagina, poi cambia la gestione e rifallo su quella nuova."
            : "{$premessa}nei piani rate {$nomi}: elimina prima i piani rate dalle loro pagine, poi cambia la gestione e rifalli su quella nuova.";
    }

    /** @param  array<int, string>  $piani */
    private static function nomi(array $piani): string
    {
        return SpeseNegativeNelPiano::elenco(array_map(fn (string $n) => "«{$n}»", array_values($piani)));
    }

    /**
     * I piani rate che chiedono le voci e che `Conto::pianiCheBloccanoLaVoce` non dà: quelli in bozza (anche il piano straordinario, che chiede le voci delle
     * sue fatture: «Facciata 2026» riportato in bozza, e «Scale» si metteva a rate una seconda volta), e quelli senza righe, che chiedono tutte le voci della
     * loro gestione (il piano dei conti che la gestione legge, non un secondo).
     *
     * @param  list<int>  $voci
     * @param  list<int>  $giaDetti
     * @return array<int, string>  id => nome, in ordine di creazione
     */
    private static function altriPiani(PianoConto $pianoConto, array $voci, array $giaDetti): array
    {
        $loLegge = (int) Gestione::find($pianoConto->gestione_id)?->pianoConto?->id === (int) $pianoConto->id;

        return PianoRate::query()->whereNotIn('id', $giaDetti)
            ->where(fn ($q) => $q->whereHas('capitoli', fn ($c) => $c->whereIn('conti.id', $voci))
                ->orWhereIn('id', Conto::righeDeiPianiStraordinari($voci, ['bozza'])->pluck('id'))
                ->when($loLegge, fn ($o) => $o->orWhere(fn ($g) => $g->where('gestione_id', $pianoConto->gestione_id)->delRiparto()->where('tipo', '!=', 'straordinario')->whereDoesntHave('capitoli'))))
            ->orderBy('id')->get()
            ->reject(fn (PianoRate $p) => $p->eDiSoliSaldi())
            ->pluck('nome', 'id')->map(fn ($n) => (string) $n)->all();
    }
}
