// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le percentuali scritte a mano nelle finestre del piano dei conti: la virgola vale come il punto, e due decimali, quanti ne tiene il database.
 * `v-model.number` si ferma alla virgola: «33,33» diventava 33, e la casella mostrava ancora «33,33».
 */

/** Due decimali, senza il resto dei calcoli in virgola mobile (100 − 70,1 lì è 29,900000000000006). */
export const aDueDecimali = (n: number): number => Math.round((n + Number.EPSILON) * 100) / 100;

/** Il numero scritto nella casella: vuota vale 0, e ciò che non è un numero (anche con due virgole) è `NaN`. */
export function percentualeDalTesto(testo: string | number | null | undefined): number {
    const numero = Number(String(testo ?? '').trim().replace(',', '.'));

    return Number.isFinite(numero) ? aDueDecimali(numero) : NaN;
}

/** Il numero come si legge in una frase: «66,67». */
export const percentualeScritta = (n: number): string => String(aDueDecimali(n)).replace('.', ',');
