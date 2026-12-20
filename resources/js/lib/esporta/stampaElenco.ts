// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Esporta» degli elenchi dello studio (condomini, anagrafiche, fornitori; decisione 1466): le regole che non dipendono dalla pagina.
 *
 * - **Il foglio si sceglie da solo** finché l'amministratore non lo cambia: più di quattro colonne vanno in orizzontale. È la stessa regola del
 *   server (`EsportaElenco::foglioDaSolo`), così la finestra e il PDF dicono lo stesso foglio.
 * - **Le colonne valide** sono quelle dell'elenco, nel suo ordine; la prima è il nome e c'è sempre.
 * - **La scelta resta** per la prossima stampa, una chiave per elenco nel `localStorage` (`km_stampa_elenco_anagrafiche`): le colonne e il foglio, se
 *   l'ha scelto lui (`null` se si sceglie da solo).
 * - **L'indirizzo** porta i filtri di ora della pagina (quelli che il server ha applicato), l'ordine e il formato; la stampa anche le colonne e il foglio.
 */

export type ElencoEsportabile = 'condomini' | 'anagrafiche' | 'fornitori';
export type Foglio = 'verticale' | 'orizzontale';
export type FormatoEsportazione = 'xlsx' | 'csv' | 'pdf';

export interface SceltaDellaStampa {
    colonne: string[];
    /** Il foglio scelto a mano; `null` finché si sceglie da solo. */
    foglio: Foglio | null;
}

/** Oltre questo numero di colonne il foglio va in orizzontale. */
export const COLONNE_IN_VERTICALE = 4;

export function foglioDaSolo(colonne: number): Foglio {
    return colonne > COLONNE_IN_VERTICALE ? 'orizzontale' : 'verticale';
}

export function chiaveMemoria(elenco: ElencoEsportabile): string {
    return `km_stampa_elenco_${elenco}`;
}

/** Le colonne scelte che l'elenco ha, nel suo ordine, con il nome (la prima) sempre. Senza una scelta, tutte. */
export function colonneValide(tutte: readonly string[], scelte: unknown): string[] {
    if (!Array.isArray(scelte)) return [...tutte];
    const volute = scelte.filter((c): c is string => typeof c === 'string');

    return tutte.filter((c, i) => i === 0 || volute.includes(c));
}

function archivio(): Storage | null {
    try {
        return typeof window === 'undefined' ? null : window.localStorage;
    } catch {
        return null;
    }
}

/** La scelta della volta prima, ripulita: colonne che l'elenco non ha più restano fuori, un foglio sconosciuto torna a sceglierlo da solo. */
export function leggiScelta(elenco: ElencoEsportabile, tutte: readonly string[], memoria: Pick<Storage, 'getItem'> | null = archivio()): SceltaDellaStampa {
    let salvata: unknown = null;
    try {
        salvata = JSON.parse(memoria?.getItem(chiaveMemoria(elenco)) ?? 'null');
    } catch {
        salvata = null;
    }
    const scelta = salvata !== null && typeof salvata === 'object' ? (salvata as Record<string, unknown>) : {};
    const foglio = scelta.foglio === 'verticale' || scelta.foglio === 'orizzontale' ? scelta.foglio : null;

    return { colonne: colonneValide(tutte, scelta.colonne), foglio };
}

export function salvaScelta(elenco: ElencoEsportabile, scelta: SceltaDellaStampa, memoria: Pick<Storage, 'setItem'> | null = archivio()): void {
    try {
        memoria?.setItem(chiaveMemoria(elenco), JSON.stringify({ colonne: scelta.colonne, foglio: scelta.foglio }));
    } catch {
        // Senza spazio (o in una finestra privata) la scelta vale per questa volta.
    }
}

/**
 * I parametri dell'indirizzo di tutto l'elenco: i filtri della pagina senza quelli vuoti, l'ordine, il formato e, per la stampa, le colonne e il foglio.
 *
 * @param filtri i filtri che il server ha applicato (`props.filters`)
 */
export function parametriDellElenco(
    filtri: Record<string, unknown> | null | undefined,
    ordine: { sort?: string | null; direction?: string | null },
    formato: FormatoEsportazione,
    stampa?: { colonne: string[]; foglio: Foglio },
): Record<string, unknown> {
    const parametri: Record<string, unknown> = {};
    for (const [chiave, valore] of Object.entries(filtri ?? {})) {
        if (valore === null || valore === undefined || valore === '' || (Array.isArray(valore) && valore.length === 0)) continue;
        parametri[chiave] = valore;
    }
    if (ordine.sort) parametri.sort = ordine.sort;
    if (ordine.direction) parametri.direction = ordine.direction;
    parametri.formato = formato;
    if (stampa) {
        parametri.colonne = stampa.colonne;
        parametri.foglio = stampa.foglio;
    }

    return parametri;
}

/** I parametri delle righe scelte: gli id, il formato e, per la stampa, le colonne e il foglio. */
export function parametriDelleScelte(ids: number[], formato: FormatoEsportazione, stampa?: { colonne: string[]; foglio: Foglio }): Record<string, unknown> {
    return stampa ? { ids, formato, colonne: stampa.colonne, foglio: stampa.foglio } : { ids, formato };
}

/** «6 colonne · A4 orizzontale», il riepilogo nel piede della finestra. */
export function riepilogoDellaStampa(colonne: number, foglio: Foglio): string {
    return `${colonne === 1 ? '1 colonna' : `${colonne} colonne`} · A4 ${foglio}`;
}

// ── Le parole di ogni elenco ─────────────────────────────────────────────────────────────────────────────────────────────
// Le stesse del server (`esporta.*.quante`, `esporta.*.scelte`, `esporta.*.titolo`), così il foglio in piccolo e il PDF dicono lo stesso.

interface ParoleDellElenco {
    uno: string;
    molti: string;
    nessuno: string;
    scelto: string;
    scelti: string;
    /** «L'anagrafica scelta.», «Il condominio scelto.» */
    ilScelto: string;
    /** L'articolo davanti al numero: «Le 3 anagrafiche scelte.», «I 3 condomini scelti.» */
    articolo: string;
    titolo: string;
    finestra: string;
}

const PAROLE: Record<ElencoEsportabile, ParoleDellElenco> = {
    anagrafiche: {
        uno: 'anagrafica',
        molti: 'anagrafiche',
        nessuno: 'Nessuna anagrafica',
        scelto: 'anagrafica scelta',
        scelti: 'anagrafiche scelte',
        ilScelto: "L'anagrafica scelta.",
        articolo: 'Le',
        titolo: 'Anagrafiche',
        finestra: "Stampa l'elenco delle anagrafiche",
    },
    condomini: {
        uno: 'condominio',
        molti: 'condomini',
        nessuno: 'Nessun condominio',
        scelto: 'condominio scelto',
        scelti: 'condomini scelti',
        ilScelto: 'Il condominio scelto.',
        articolo: 'I',
        titolo: 'Condomini',
        finestra: "Stampa l'elenco dei condomini",
    },
    fornitori: {
        uno: 'fornitore',
        molti: 'fornitori',
        nessuno: 'Nessun fornitore',
        scelto: 'fornitore scelto',
        scelti: 'fornitori scelti',
        ilScelto: 'Il fornitore scelto.',
        articolo: 'I',
        titolo: 'Fornitori',
        finestra: "Stampa l'elenco dei fornitori",
    },
};

/** «620 anagrafiche», «1 anagrafica», «Nessuna anagrafica». */
export function conteggioDellElenco(elenco: ElencoEsportabile, quante: number): string {
    const p = PAROLE[elenco];
    if (quante === 0) return p.nessuno;
    return quante === 1 ? `1 ${p.uno}` : `${quante.toLocaleString('it-IT')} ${p.molti}`;
}

/** «3 anagrafiche scelte», «1 anagrafica scelta». */
export function conteggioDelleScelte(elenco: ElencoEsportabile, quante: number): string {
    const p = PAROLE[elenco];
    return quante === 1 ? `1 ${p.scelto}` : `${quante} ${p.scelti}`;
}

/** La riga sotto il titolo della finestra: «620 anagrafiche, con i filtri e la ricerca di ora.» oppure «Le 3 anagrafiche scelte.». */
export function descrizioneDellaStampa(elenco: ElencoEsportabile, quante: number, scelte: boolean): string {
    const p = PAROLE[elenco];
    if (!scelte) return `${conteggioDellElenco(elenco, quante)}, con i filtri e la ricerca di ora.`;
    return quante === 1 ? p.ilScelto : `${p.articolo} ${quante} ${p.scelti}.`;
}

export function titoloDellaFinestra(elenco: ElencoEsportabile): string {
    return PAROLE[elenco].finestra;
}

export function titoloDelFoglio(elenco: ElencoEsportabile): string {
    return PAROLE[elenco].titolo;
}

/** Come {@see conteggioDellElenco}, ma per dopo i due punti («Tutto l'elenco: nessuna anagrafica»): la parola non apre una frase, quindi è minuscola. */
export function conteggioDopoIDuePunti(elenco: ElencoEsportabile, quante: number): string {
    const testo = conteggioDellElenco(elenco, quante);

    return testo.charAt(0).toLowerCase() + testo.slice(1);
}
