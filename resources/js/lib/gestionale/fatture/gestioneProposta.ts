// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La gestione che la pagina della fattura propone, e la data da cui una fattura diventa «debito dell'esercizio precedente».
 *
 * La proposta guarda solo le gestioni **dell'esercizio scelto** (le stesse del menu): fra le ordinarie, quella che contiene la data del documento;
 * se l'esercizio ha una sola ordinaria, lei; se la data sta in più di una, o in nessuna, nessuna proposta, e la pagina chiede di scegliere. Senza
 * ordinarie, la gestione dell'esercizio se è una sola. Mai la prima della lista: la lista arriva senza ordine.
 *
 * La spunta della pregressa guarda l'inizio della **gestione scelta**: con una gestione 01/11/2025–31/10/2026 dentro l'esercizio 2026, la fattura del
 * 15/11/2025 è una spesa della gestione, non un debito di prima. Se la gestione non ha la data (dati vecchi) vale l'inizio dell'esercizio; senza
 * gestione scelta, nessuna data, e la spunta non si mette da sola.
 *
 * Le date sono stringhe `AAAA-MM-GG` (o con l'ora dopo): il confronto fra stringhe ISO è un confronto di date.
 */
export interface GestioneDellaFattura {
    id: number;
    nome?: string;
    tipo: string;
    esercizio_ids?: number[];
    data_inizio?: string | null;
    data_fine?: string | null;
}

export type PropostaGestione = {
    id: number | null;
    /** Quante ordinarie contengono la data (o ci sono, se nessuna ha le date) quando la proposta non c'è: serve alla frase che chiede di scegliere. */
    ordinarieInDubbio: number;
};

const giorno = (d?: string | null): string | null => (d ? d.substring(0, 10) : null);

/** Le gestioni che il menu mostra per l'esercizio: quelle legate a lui, e quelle senza esercizi (dati vecchi). */
export const gestioniDellEsercizio = <G extends GestioneDellaFattura>(gestioni: G[], esercizioId: number | null | undefined): G[] => {
    if (!esercizioId) return [];

    return gestioni.filter(g => !g.esercizio_ids || g.esercizio_ids.length === 0 || g.esercizio_ids.includes(esercizioId));
};

/** La data sta fra l'inizio e la fine della gestione. Una gestione senza date non contiene niente: non si sa. */
export const contieneLaData = (g: GestioneDellaFattura, data: string | null | undefined): boolean => {
    const d = giorno(data);
    const dal = giorno(g.data_inizio);
    const al = giorno(g.data_fine);
    if (!d || !dal || !al) return false;

    return dal <= d && d <= al;
};

export const gestioneProposta = (
    gestioni: GestioneDellaFattura[],
    esercizioId: number | null | undefined,
    dataDocumento: string | null | undefined,
): PropostaGestione => {
    const dellEsercizio = gestioniDellEsercizio(gestioni, esercizioId);
    const ordinarie = dellEsercizio.filter(g => g.tipo === 'ordinaria');

    if (ordinarie.length === 1) return { id: ordinarie[0].id, ordinarieInDubbio: 0 };

    if (ordinarie.length === 0) {
        return { id: dellEsercizio.length === 1 ? dellEsercizio[0].id : null, ordinarieInDubbio: 0 };
    }

    const conLaData = ordinarie.filter(g => contieneLaData(g, dataDocumento));
    if (conLaData.length === 1) return { id: conLaData[0].id, ordinarieInDubbio: 0 };

    return { id: null, ordinarieInDubbio: conLaData.length > 1 ? conLaData.length : ordinarie.length };
};

const NUMERI = ['zero', 'una', 'due', 'tre', 'quattro', 'cinque', 'sei', 'sette', 'otto', 'nove', 'dieci'];

/** La frase sotto il campo quando la pagina non propone niente perché le ordinarie sono più d'una. */
export const fraseSceltaGestione = (p: PropostaGestione): string | null => {
    if (p.id !== null || p.ordinarieInDubbio < 2) return null;

    return `Scegli la gestione: ce ne sono ${NUMERI[p.ordinarieInDubbio] ?? p.ordinarieInDubbio} ordinarie in questo esercizio.`;
};

/** Da quale giorno in poi la fattura è una spesa della gestione: prima di questo giorno la spunta della pregressa si mette da sola. */
export const inizioPerLaPregressa = (
    gestione: GestioneDellaFattura | null | undefined,
    inizioEsercizio: string | null | undefined,
): string | null => {
    if (!gestione) return null;

    return giorno(gestione.data_inizio) ?? giorno(inizioEsercizio);
};
