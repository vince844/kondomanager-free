// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I permessi raggruppati per area (decisione 950 (1)): la pagina dei permessi, la finestra dei permessi di un utente o
 * di un ruolo e la colonna destra dei moduli li mostrano così, invece di 89 righe in fila.
 *
 * L'area si riconosce dal nome del permesso, che è l'unica cosa che i permessi hanno in comune: «Crea comunicazioni»,
 * «Approva commenti comunicazioni» e «Carica allegati comunicazioni» sono tutti delle comunicazioni. L'ordine delle
 * regole conta: «Sospendi utenti» è degli utenti prima di tutto il resto, «Elimina documenti archvio» (scritto così nel
 * database) è dell'archivio. Ciò che non è di nessuna area va in «Pannello e impostazioni», che viene per primo: è lì
 * l'accesso al pannello, il permesso che decide tutti gli altri.
 */

export interface PermessoConNome {
    name: string;
    description?: string | null;
}

export interface AreaDiPermessi<T extends PermessoConNome> {
    chiave: string;
    titolo: string;
    permessi: T[];
}

const PANNELLO = { chiave: 'pannello', titolo: 'Pannello e impostazioni' } as const;

const AREE: ReadonlyArray<{ chiave: string; titolo: string; regola: RegExp }> = [
    { chiave: 'utenti', titolo: 'Utenti', regola: /utenti/i },
    { chiave: 'condomini', titolo: 'Condomini', regola: /condomini/i },
    { chiave: 'comunicazioni', titolo: 'Comunicazioni', regola: /comunicazioni/i },
    { chiave: 'segnalazioni', titolo: 'Segnalazioni', regola: /segnalazioni/i },
    { chiave: 'archivio', titolo: 'Documenti dell’archivio', regola: /archi?vio/i },
    { chiave: 'agenda', titolo: 'Agenda', regola: /agenda/i },
    { chiave: 'anagrafiche', titolo: 'Anagrafiche', regola: /anagrafiche/i },
    { chiave: 'assemblee', titolo: 'Assemblee', regola: /assemblee|verbale/i },
];

/** Le aree nell'ordine in cui si mostrano, per il menu «Tutte le aree». */
export const ELENCO_AREE: ReadonlyArray<{ chiave: string; titolo: string }> = [
    PANNELLO,
    ...AREE.map(({ chiave, titolo }) => ({ chiave, titolo })),
];

/** La chiave dell'area di un permesso. */
export function areaDelPermesso(nome: string): string {
    return AREE.find((area) => area.regola.test(nome))?.chiave ?? PANNELLO.chiave;
}

/**
 * I permessi divisi per area, nell'ordine di `ELENCO_AREE`; dentro l'area restano nell'ordine in cui arrivano.
 * Le aree senza permessi non ci sono.
 */
export function permessiPerArea<T extends PermessoConNome>(permessi: readonly T[]): AreaDiPermessi<T>[] {
    const perChiave = new Map<string, T[]>();

    for (const permesso of permessi) {
        const chiave = areaDelPermesso(permesso.name);
        const gruppo = perChiave.get(chiave) ?? [];
        gruppo.push(permesso);
        perChiave.set(chiave, gruppo);
    }

    return ELENCO_AREE.filter((area) => perChiave.has(area.chiave)).map((area) => ({
        chiave: area.chiave,
        titolo: area.titolo,
        permessi: perChiave.get(area.chiave) ?? [],
    }));
}
