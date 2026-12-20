// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le iniziali della persona nel quadrato della sua card e in testa alle pagine dei suoi documenti (decisione 1005, 04/12/2026):
 * le prime lettere delle prime due parole del nome, «Mario Rossi» → «MR»; senza nome, «?».
 */
export function inizialiPersona(nome: string | null | undefined): string {
    const parti = (nome ?? '').trim().split(/\s+/).filter(Boolean);
    if (parti.length === 0) return '?';
    return parti
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
}
