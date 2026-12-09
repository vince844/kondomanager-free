// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I conti della finestra «Versata fuori dal programma»: le ritenute di una delega una per pagamento, e perché l'uscita dalla banca a una data non si
 * registra. La regola dell'esercizio è la stessa del server (`SegnaVersataFuoriF24Action::motivoUscitaNonRegistrabile`): la pagina la dice prima,
 * il server la rifà.
 */

export interface EsercizioDellaFinestra {
    nome: string;
    /** Riceve ancora registrazioni: in corso o terminato (1.13.0-beta.2). */
    aperto: boolean;
    /** Lo stato dell'esercizio, per la frase («approvato», «bloccato»). */
    stato?: string;
    dal: string | null;
    al: string | null;
}

export interface RitenutaDellaFinestra {
    pagamentoId: number;
    fornitore: string;
    /** «Codice 1020 · 03/2026 · pagato il 12/03/2026» */
    dettaglio: string;
    importo: number;
}

const giornoItaliano = (iso: string | null | undefined) => (iso ? String(iso).slice(0, 10).split('-').reverse().join('/') : '—');

/** Le ritenute della delega, una per pagamento e per riga, nell'ordine delle righe. */
export function ritenuteDellaDelega(delega: any): RitenutaDellaFinestra[] {
    const esito: RitenutaDellaFinestra[] = [];
    for (const riga of delega?.righe ?? []) {
        const periodo = `${String(riga.rateazione_mese_rif ?? '').slice(2, 4)}/${riga.anno_riferimento}`;
        for (const p of riga.pagamenti ?? []) {
            esito.push({
                pagamentoId: Number(p.id),
                fornitore: p.fornitore?.ragione_sociale ?? p.fornitore_snapshot?.ragione_sociale ?? 'Fornitore',
                dettaglio: `Codice ${riga.codice_tributo} · ${periodo} · pagato il ${giornoItaliano(p.data_pagamento)}`,
                importo: Number(p.pivot?.importo ?? 0),
            });
        }
    }

    return esito;
}

/**
 * Perché l'uscita dalla banca alla data non si registra, o `null`: la data deve cadere in un esercizio aperto (con due che la contengono, quello che
 * comincia più tardi).
 */
export function motivoUscitaNonRegistrabile(esercizi: EsercizioDellaFinestra[], data: string | null | undefined): string | null {
    if (!data) return null;
    const giorno = String(data).slice(0, 10);
    const contiene = esercizi
        .filter((e) => e.dal !== null && e.al !== null && e.dal.slice(0, 10) <= giorno && e.al.slice(0, 10) >= giorno)
        .sort((a, b) => String(b.dal).localeCompare(String(a.dal)))[0];
    if (!contiene) {
        return `Il ${giornoItaliano(giorno)} non cade in nessun esercizio del condominio: l'uscita dalla banca non si registra. Scegli «È già nel programma».`;
    }
    if (!contiene.aperto) {
        return `Il ${giornoItaliano(giorno)} è nell'esercizio «${contiene.nome}», ${contiene.stato ?? 'chiuso'}: l'uscita dalla banca non si registra più. Scegli «È già nel programma».`;
    }

    return null;
}
