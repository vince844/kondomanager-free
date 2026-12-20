// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le voci di una tendina del menu in alto (decisioni 1426 e 1444): il nome, l'indirizzo, la frase sotto il nome e l'icona. Una voce senza icona non
 * lascia il posto vuoto (decisione 1459). I gruppi servono a chi compone la tendina: nella tendina le voci stanno in fila, senza i titoli dei gruppi.
 */
import type { Component } from 'vue';

export type VoceDellaTendina = { titolo: string; href: string; frase?: string; icona?: Component };
export type GruppoDellaTendina = { titolo: string; voci: VoceDellaTendina[] };

/** Il percorso di un indirizzo: senza il dominio (Ziggy li dà interi), senza la ricerca, il segno «#» e la barra in fondo. */
export const percorsoDi = (indirizzo: string): string => indirizzo.replace(/^[a-z]+:\/\/[^/]+/i, '').split(/[?#]/)[0].replace(/\/+$/, '') || '/';

/** Vero se la pagina aperta è quella della voce o ci sta dentro; con `soloQuella`, solo la pagina stessa. */
export function sullaPagina(url: string, href: string, soloQuella = false): boolean {
    const qui = percorsoDi(url);
    const voce = percorsoDi(href);

    return qui === voce || (!soloQuella && qui.startsWith(`${voce}/`));
}

/**
 * La voce della pagina aperta, fra quelle della tendina: fra quelle che la contengono, quella con l'indirizzo più lungo. Sulla pagina dei piani rate si
 * accende «Piani rate», non anche «Esercizi», il cui indirizzo è più corto. `accende` dice se una voce contiene la pagina: di serie `sullaPagina`; il menu
 * dello studio passa la regola di tutto il suo menu (`voceAccesa`), che conosce anche le pagine con un indirizzo loro.
 */
export function voceDellaPagina(voci: VoceDellaTendina[], url: string, accende: (href: string) => boolean = (href) => sullaPagina(url, href)): string | null {
    return voci
        .filter((v) => accende(v.href))
        .reduce<string | null>((scelta, v) => (scelta === null || percorsoDi(v.href).length > percorsoDi(scelta).length ? v.href : scelta), null);
}
