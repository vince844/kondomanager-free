// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Quale voce del menu è accesa (Coda 1069), la stessa regola per il menu in alto (`AppHeader.vue`) e per quello di lato (`AppSidebar.vue`).
 *
 * Una voce è accesa nella sua pagina e in tutte quelle che ci stanno dentro: l'elenco con un filtro o alla seconda pagina, la scheda, «Nuovo» e
 * «Modifica». Prima il menu in alto confrontava l'indirizzo intero, e si spegneva appena si entrava.
 */

/** Le pagine che appartengono a una voce ma hanno un indirizzo loro: le schede di «Impostazioni», le categorie dell'archivio e dei fornitori. */
const ALTRE_PAGINE: Record<string, string[]> = {
    '/impostazioni': ['/utenti', '/ruoli', '/inviti', '/logs', '/system/upgrade'],
    '/admin/documenti': ['/admin/categorie'],
    '/admin/fornitori': ['/admin/categorie-fornitore'],
    '/user/categorie-documenti': ['/user/documenti'],
};

/** Gli indirizzi di Ziggy sono interi (`https://studio.it/admin/inbox`), quelli della pagina no: si confronta solo il percorso. */
const percorso = (indirizzo: string): string => indirizzo.replace(/^[a-z]+:\/\/[^/]+/i, '').split(/[?#]/)[0].replace(/\/+$/, '') || '/';

export function voceAccesa(pagina: string, voce: string | undefined, anche: string[] = []): boolean {
    if (!voce) return false;
    const adesso = percorso(pagina);
    const base = percorso(voce);

    return [base, ...(ALTRE_PAGINE[base] ?? []), ...anche.map(percorso)].some((inizio) => adesso === inizio || adesso.startsWith(`${inizio}/`));
}
