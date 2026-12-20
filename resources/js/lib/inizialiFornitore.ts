// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le iniziali del fornitore nel quadrato della sua card e in testa alle pagine dei suoi documenti (decisione 1004, 04/12/2026).
 *
 * Le parole di forma societaria e le preposizioni non fanno le iniziali: «Mario Rossi Impianti s.r.l» → «MR». Senza parole
 * utili, «?».
 */
const PAROLE_VUOTE = /^(s|r|l|n|c|a|p|srl|snc|spa|sas|dott|dottssa|ssa|di|de|del|della|e)$/i;

export function inizialiFornitore(ragioneSociale: string | null | undefined): string {
    const parole = (ragioneSociale ?? '')
        .replace(/[^\p{L}\p{N} ]/gu, ' ')
        .split(/\s+/)
        .filter((p) => p && !PAROLE_VUOTE.test(p));
    if (parole.length === 0) return '?';
    return parole
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
}
