<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

/**
 * Decisione 1274 (3): una lettura sola delle voci di spesa ordinarie oltre il preventivo, per «Approva il …» e per la nota sintetica del rendiconto.
 * Legge lo speso contro il preventivo dalle voci, comunque ci si sia arrivati (registrazione, modifica, storno, importazione): la strada scelta sulla
 * fattura non decide se la voce c'è, serve solo al badge e alla nota. Le voci tecniche di «Fuori preventivo» non ci sono: si ratificano.
 */
final class VociOltreIlPreventivo
{
    /**
     * Le voci di spesa delle gestioni ordinarie che hanno superato il preventivo, una per una, nell'ordine del riepilogo. @param array<string,mixed> $riepilogo
     * il riepilogo dei controlli (`ControlliDelRendiconto::perEsercizio(...)['riepilogo']`).
     *
     * @return list<array{voce_id:?int, voce:string, preventivo:int, speso:int, oltre:int}>
     */
    public static function da(array $riepilogo): array
    {
        $voci = [];
        $cerca = function (mixed $nodo) use (&$cerca, &$voci): void {
            if (! is_array($nodo)) {
                return;
            }
            if (isset($nodo['scostamento_preventivo']) && is_int($nodo['scostamento_preventivo']) && ! isset($nodo['voci']) && ($nodo['tipo'] ?? 'spesa') === 'spesa' && $nodo['scostamento_preventivo'] > 0) {
                $voci[] = ['voce_id' => isset($nodo['voce_id']) ? (int) $nodo['voce_id'] : null, 'voce' => (string) ($nodo['nome'] ?? ''), 'preventivo' => (int) ($nodo['preventivo'] ?? 0),
                    'speso' => (int) ($nodo['consuntivo'] ?? 0), 'oltre' => (int) $nodo['scostamento_preventivo']];
            }
            foreach ($nodo as $figlio) {
                $cerca($figlio);
            }
        };
        foreach ((array) ($riepilogo['blocchi'] ?? []) as $b) {
            if (($b['gestione']['tipo'] ?? null) === 'ordinaria') {
                $cerca($b['spese'] ?? []);
            }
        }

        // La voce tecnica nata da «Fuori preventivo» (la spesa urgente, con il preventivo a zero) non è una voce che ha superato un preventivo: la sua spesa
        // si ratifica con l'assemblea (la questione Q5 della nota), non «si approva con il rendiconto».
        $ids = array_values(array_filter(array_column($voci, 'voce_id')));
        $tecniche = $ids === [] ? [] : \App\Models\Gestionale\Conto::whereIn('id', $ids)->where('is_tecnico', true)->pluck('id')->map(fn ($i) => (int) $i)->all();

        return array_values(array_filter($voci, fn (array $v) => ! in_array($v['voce_id'], $tecniche, true)));
    }
}
