<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Incassi;

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Gestionale\AccontiDellePersone;
use Illuminate\Support\Facades\DB;

/**
 * Ciò che «Nuovo incasso» sa per l'interruttore «In anticipo, per le rate del 2027» (tappa 7, decisioni 1351 (2) e 1352 (2), bozza 5): dove la persona ha
 * un'ordinaria, che esercizio viene dopo quello in corso, e quante rate dell'esercizio in corso ha ancora da pagare, per il riquadro giallo dove decide
 * l'amministratore (art. 1193 c.c.: chi paga può dire quale debito salda).
 */
final class AccontoPerLAnnoDopo
{
    /**
     * L'esercizio in corso per i campi di sempre, e `per_esercizio`: lo stesso per ogni esercizio che riceve registrazioni, con il suo periodo. Il server
     * porta il versamento nell'esercizio della sua data (`RegistraAccontoAction`), non in quello in corso: la pagina sceglie la voce di `per_esercizio` con
     * la data scritta, e l'anno della frase è quello che poi si scrive (scettico della tappa 7).
     *
     * @return array{
     *     esercizio: ?string, dopo: ?string, anno: ?string, anno_dopo: ?string,
     *     persone_con_ordinaria: list<int>,
     *     rate_da_pagare: array<int, array<int, array{rate:int, centesimi:int}>>,
     *     per_esercizio: list<array<string, mixed>>
     * }
     */
    public function perLaPagina(Condominio $condominio, ?Esercizio $esercizio): array
    {
        $vuoto = ['esercizio' => null, 'dopo' => null, 'anno' => null, 'anno_dopo' => null, 'persone_con_ordinaria' => [], 'rate_da_pagare' => [], 'per_esercizio' => []];
        if ($esercizio === null) {
            return $vuoto;
        }

        // Chi ha un'ordinaria: i titolari di un'unità del condominio e chi ha quote nei piani delle ordinarie.
        $titolari = DB::table('anagrafica_immobile as ai')->join('immobili as i', 'i.id', '=', 'ai.immobile_id')
            ->where('i.condominio_id', $condominio->id)->where('ai.attivo', true)->pluck('ai.anagrafica_id');
        $esercizi = Esercizio::where('condominio_id', $condominio->id)->orderBy('data_inizio')->get();
        $uno = fn (Esercizio $e) => $this->perUno($condominio, $e, $esercizi, $titolari);

        $perEsercizio = $esercizi->filter(fn (Esercizio $e) => $e->scrivibile())->map(fn (Esercizio $e) => $uno($e) + [
            'data_inizio' => $e->data_inizio->toDateString(), 'data_fine' => $e->data_fine->toDateString()])->values()->all();

        return $uno($esercizio) + ['per_esercizio' => $perEsercizio];
    }

    /** @param  \Illuminate\Support\Collection<int, Esercizio>  $esercizi */
    private function perUno(Condominio $condominio, Esercizio $esercizio, $esercizi, $titolari): array
    {
        $vuoto = ['esercizio' => (string) $esercizio->nome, 'dopo' => null, 'anno' => $esercizio->data_fine->format('Y'),
            'anno_dopo' => (string) ((int) $esercizio->data_fine->format('Y') + 1), 'persone_con_ordinaria' => [], 'rate_da_pagare' => []];
        $ordinarie = $esercizio->gestioni()->where('gestioni.tipo', 'ordinaria')->pluck('gestioni.id')->map(fn ($id) => (int) $id)->all();
        if ($ordinarie === []) {
            return $vuoto;
        }

        // L'esercizio dopo, se esiste già: il primo che comincia dopo la fine di quello dato.
        $dopo = $esercizi->first(fn (Esercizio $e) => $e->data_inizio->gt($esercizio->data_fine));
        $conQuote = DB::table('rate_quote as q')->join('rate', 'rate.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'rate.piano_rate_id')
            ->where('p.condominio_id', $condominio->id)->whereIn('p.gestione_id', $ordinarie)->whereNotNull('q.anagrafica_id')
            ->distinct()->pluck('q.anagrafica_id');

        return [
            'esercizio' => (string) $esercizio->nome,
            'dopo' => $dopo?->nome,
            'anno' => $esercizio->data_fine->format('Y'),
            'anno_dopo' => (string) ((int) $esercizio->data_fine->format('Y') + 1),
            'persone_con_ordinaria' => $titolari->merge($conQuote)->map(fn ($id) => (int) $id)->unique()->values()->all(),
            'rate_da_pagare' => app(AccontiDellePersone::class)->rateDaPagareDellEsercizio((int) $condominio->id, (int) $esercizio->id, $ordinarie),
        ];
    }
}
