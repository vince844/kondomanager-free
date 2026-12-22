<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;
use Illuminate\Support\Facades\DB;

/**
 * Le fatture attese per voce di spesa (decisione 1312, Coda 960): per le voci delle gestioni **ordinarie** il numero di fatture registrate nell'esercizio
 * contro quello dell'esercizio prima, con i fornitori dei due anni accanto. Si legge, non blocca, e non scrive «manca una fattura»: una manutenzione può
 * avere meno fatture perché ci sono stati meno guasti. Dice solo i due numeri.
 *
 * Che cosa conta:
 * - una fattura con più righe sulla stessa voce conta una volta;
 * - le note di credito e le fatture stornate non contano; le contestate sì, perché la fattura è arrivata;
 * - l'esercizio è quello in cui la fattura è registrata (`fatture_passive.esercizio_id`).
 *
 * La voce è la stessa da un anno all'altro finché la gestione ordinaria continua (la stessa chiave di `RiepilogoPerCompetenza` per la colonna dell'anno
 * prima): rinominarla non rompe il confronto. Se l'esercizio ha solo gestioni ordinarie nuove, le voci non sono quelle dell'anno prima e il confronto non si
 * fa: nessuna riga e `confronto_non_fatto` con la frase, invece di «12 → 0» per ogni voce.
 *
 * Esce una riga quando il totale della voce scende, **e anche** quando il totale è uguale ma un fornitore ne ha meno dell'anno prima e sulla voce non c'è un
 * fornitore nuovo (con uno nuovo è un cambio di fornitore, non una fattura che non è arrivata).
 *
 * La forma, fissata per la pagina «Approva» e per chi la legge:
 *
 * ```
 * [
 *   'anno'                => '2026',         // com'è detto l'esercizio nelle frasi, «2026» o il nome per gli esercizi a cavallo
 *   'anno_prima'          => '2025'|null,    // null: non c'è un esercizio prima
 *   'confronto_non_fatto' => string|null,    // la frase unica quando le voci non sono quelle dell'anno prima; con la frase le righe sono vuote
 *   'righe' => [ [
 *       'voce_id' => int, 'voce' => 'Luce', 'prima' => 12, 'adesso' => 11,
 *       'frase' => 'Luce: 12 fatture nel 2025, 11 nel 2026',
 *       'fornitori' => [ ['nome' => 'Enel', 'prima' => 12, 'adesso' => 6], ['nome' => 'Iren', 'prima' => 0, 'adesso' => 5] ],
 *       'href' => '/admin/gestionale/…/fatture?data_da=…&data_a=…',   // l'elenco delle fatture dell'esercizio (il filtro per voce non c'è)
 *   ] ],
 * ]
 * ```
 */
final class FattureAttese
{
    /**
     * @return array{anno:string, anno_prima:?string, confronto_non_fatto:?string, righe:list<array{voce_id:int, voce:string, prima:int, adesso:int, frase:string, fornitori:list<array{nome:string, prima:int, adesso:int}>, href:?string}>}
     */
    public static function per(Esercizio $esercizio): array
    {
        $anno = AperturaDellEsercizio::anno($esercizio);
        $prima = Esercizio::where('condominio_id', $esercizio->condominio_id)->where('data_inizio', '<', $esercizio->data_inizio->format('Y-m-d'))
            ->orderByDesc('data_inizio')->first();
        $vuoto = ['anno' => $anno, 'anno_prima' => $prima === null ? null : AperturaDellEsercizio::anno($prima), 'confronto_non_fatto' => null, 'righe' => []];
        if ($prima === null) {
            return $vuoto;
        }

        $adesso = self::ordinarie((int) $esercizio->id);
        if ($adesso === []) {
            return $vuoto;
        }
        $comuni = array_values(array_intersect($adesso, self::ordinarie((int) $prima->id)));
        if ($comuni === []) {
            return ['confronto_non_fatto' => 'La gestione ordinaria ' . AperturaDellEsercizio::detto($esercizio, 'del') . ' è nuova e le sue voci non sono quelle '
                . AperturaDellEsercizio::detto($prima, 'del') . ': le fatture per voce non si confrontano.'] + $vuoto;
        }

        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->whereIn('pc.gestione_id', $comuni)
            ->where('conti.tipo', 'spesa')->orderBy('conti.id')->pluck('conti.nome', 'conti.id')->all();
        $perVoceAdesso = self::fatturePerVoce((int) $esercizio->id, array_keys($voci));
        $perVocePrima = self::fatturePerVoce((int) $prima->id, array_keys($voci));
        $href = route('admin.gestionale.fatture.index', ['condominio' => $esercizio->condominio_id,
            'data_da' => $esercizio->data_inizio->format('Y-m-d'), 'data_a' => $esercizio->data_fine->format('Y-m-d')], false);

        $righe = [];
        foreach ($voci as $voceId => $nome) {
            $a = $perVoceAdesso[$voceId] ?? [];
            $p = $perVocePrima[$voceId] ?? [];
            $totaleAdesso = array_sum($a);
            $totalePrima = array_sum($p);
            $fornitori = [];
            foreach (array_unique(array_merge(array_keys($p), array_keys($a))) as $fornitore) {
                $fornitori[(string) $fornitore] = ['nome' => (string) $fornitore, 'prima' => $p[$fornitore] ?? 0, 'adesso' => $a[$fornitore] ?? 0];
            }
            $fornitori = array_values($fornitori);
            usort($fornitori, fn (array $x, array $y) => [$y['prima'], $x['nome']] <=> [$x['prima'], $y['nome']]);
            if (! self::esce($totaleAdesso, $totalePrima, $fornitori)) {
                continue;
            }
            $righe[] = ['voce_id' => (int) $voceId, 'voce' => (string) $nome, 'prima' => $totalePrima, 'adesso' => $totaleAdesso,
                'frase' => $nome . ': ' . self::fatture($totalePrima) . ' ' . AperturaDellEsercizio::detto($prima, 'nel') . ', ' . $totaleAdesso . ' ' . AperturaDellEsercizio::detto($esercizio, 'nel'),
                'fornitori' => $fornitori, 'href' => $href];
        }

        return ['righe' => $righe] + $vuoto;
    }

    /** @param list<array{nome:string, prima:int, adesso:int}> $fornitori */
    private static function esce(int $adesso, int $prima, array $fornitori): bool
    {
        if ($adesso < $prima) {
            return true;
        }
        if ($adesso > $prima) {
            return false;
        }
        $nuovo = array_filter($fornitori, fn (array $f) => $f['prima'] === 0 && $f['adesso'] > 0) !== [];

        return ! $nuovo && array_filter($fornitori, fn (array $f) => $f['adesso'] < $f['prima']) !== [];
    }

    private static function fatture(int $n): string
    {
        return $n . ($n === 1 ? ' fattura' : ' fatture');
    }

    /** Gli id delle gestioni ordinarie dell'esercizio. @return list<int> */
    private static function ordinarie(int $esercizioId): array
    {
        return DB::table('gestioni')->join('esercizio_gestione as eg', 'eg.gestione_id', '=', 'gestioni.id')->where('eg.esercizio_id', $esercizioId)
            ->where('gestioni.tipo', 'ordinaria')->orderBy('gestioni.id')->pluck('gestioni.id')->map(fn ($i) => (int) $i)->all();
    }

    /**
     * Le fatture registrate nell'esercizio per voce e per fornitore: una fattura conta una volta per voce, anche con più righe. Senza note di credito e
     * senza stornate.
     *
     * @param  list<int|string>  $voci
     * @return array<int, array<string,int>>  voce => [fornitore => numero di fatture]
     */
    private static function fatturePerVoce(int $esercizioId, array $voci): array
    {
        if ($voci === []) {
            return [];
        }
        $righe = DB::table('righe_fattura as r')->join('fatture_passive as f', 'f.id', '=', 'r.fattura_passiva_id')->join('fornitori as fo', 'fo.id', '=', 'f.fornitore_id')
            ->where('f.esercizio_id', $esercizioId)->where('f.tipo_documento', 'fattura')->where('f.stato_pagamento', '!=', 'stornata')
            ->where(fn ($q) => $q->whereIn('r.conto_id', $voci)->orWhere(fn ($w) => $w->whereNull('r.conto_id')->whereIn('r.conto_addebito_id', $voci)))
            ->get(['f.id as fattura', 'f.dati_extra', 'fo.ragione_sociale as fornitore', 'r.conto_id', 'r.conto_addebito_id']);

        $visti = [];
        $conta = [];
        foreach ($righe as $r) {
            $extra = is_string($r->dati_extra) ? (json_decode($r->dati_extra, true) ?: []) : [];
            if ($extra['is_stornata'] ?? false) {
                continue;
            }
            $voce = (int) ($r->conto_id ?? $r->conto_addebito_id);
            if (isset($visti[$r->fattura][$voce])) {
                continue;
            }
            $visti[$r->fattura][$voce] = true;
            $nome = (string) $r->fornitore;
            $conta[$voce][$nome] = ($conta[$voce][$nome] ?? 0) + 1;
        }

        return $conta;
    }
}
