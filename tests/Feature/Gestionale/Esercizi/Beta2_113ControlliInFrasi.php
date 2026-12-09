<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * Le righe di un controllo del passo 1 rilette come frase (decisione 1228): dal riquadro «Per tipo» e dalle righe divise si ricompone la frase di prima,
 * «15/01/2027, Incasso di gennaio: € 100,00 (il perché)», in ordine di data. Le prove che contano quali registrazioni compaiono, e con quale motivo, restano
 * quelle; la forma nuova la provano `Beta2_113PassoUnoPerTipoTest` e la prova della pagina.
 */

use App\Helpers\MoneyHelper;
use Carbon\CarbonImmutable;

if (! function_exists('controlloInFrasi')) {
    function controlloInFrasi(?array $c): ?array
    {
        if ($c === null) {
            return null;
        }
        $frase = function (array $r, ?string $motivo): string {
            if (! isset($r['data']) && ! isset($r['importo'])) {
                return (string) $r['descrizione'] . (filled($r['nota'] ?? null) ? ' (' . $r['nota'] . ')' : '');
            }
            $nota = $r['nota'] ?? $motivo;

            return (isset($r['data']) ? CarbonImmutable::parse($r['data'])->format('d/m/Y') . ', ' : '') . $r['descrizione']
                . (isset($r['importo']) ? ': ' . MoneyHelper::format((int) $r['importo']) : '') . (filled($nota) ? ' (' . $nota . ')' : '');
        };
        if (($c['gruppi'] ?? null) !== null) {
            $righe = collect($c['gruppi'])->flatMap(fn ($g) => $g['righe'])->sortBy(fn ($r) => $r['data'])->values();
            $c['righe'] = $righe->map(fn ($r) => ['frase' => $frase($r, $c['motivo'] ?? null), 'href' => $r['href']])->all();
            $c['altre'] = (int) collect($c['gruppi'])->sum('altre');
        } else {
            $c['righe'] = array_map(fn ($r) => ['frase' => $frase($r, null)] + $r, $c['righe'] ?? []);
        }

        return $c;
    }
}
