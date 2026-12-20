// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le iniziali del condominio nel quadrato della sua card (decisione 1000, 04/12/2026), come quelle delle persone nelle anagrafiche.
 *
 * Quasi tutti i nomi cominciano con «Condominio»: le iniziali saltano quella parola, «Supercondominio» e le preposizioni, altrimenti
 * sarebbero quasi tutte «C…». «Condominio Demo Foto» → «DF», «Condominio Via dei Tigli 51» → «VT», «Condominio Collaudo 46» → «C4».
 * Se resta una parola sola, una lettera; se il nome è fatto solo di parole saltate, valgono quelle; senza nome, «?».
 */
const PAROLE_SALTATE = /^(condominio|supercondominio|cond|condom|di|de|del|dei|dello|della|delle|degli|dell|d|l|e)$/i;

export function inizialiCondominio(nome: string | null | undefined): string {
    const parole = (nome ?? '').replace(/[^\p{L}\p{N} ]/gu, ' ').split(/\s+/).filter(Boolean);
    if (parole.length === 0) return '?';
    const utili = parole.filter((p) => !PAROLE_SALTATE.test(p));
    return (utili.length > 0 ? utili : parole)
        .slice(0, 2)
        .map((p) => p[0].toUpperCase())
        .join('');
}
