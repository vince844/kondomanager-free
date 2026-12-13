// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Riprendi dalle spese del …» (1.13.0-beta.3, tappa 7, Coda 962): i conti della finestra, con la stessa aritmetica intera del server
 * (`RiprendiDalleSpese::proposta`): spese × (100 + percentuale) / 100, arrotondato al centesimo (mezzo in su); la voce senza spese resta com'è; una voce
 * non scende sotto quanto chiedono le rate, e una voce ferma (un piano la tiene con una cifra che non si cambia) resta com'è.
 */

export interface VoceDaRiprendere {
    id: number;
    nome: string;
    capitolo: string | null;
    preventivo_prima: number;
    spese_prima: number;
    attuale: number;
    minimo: number;
    fissa: boolean;
    lucchetto: boolean;
}

/** «2», «2,5», «2,50» (anche col punto): la percentuale in centesimi di punto (200, 250, 250). Vuoto è 0; il resto (lettere, più di due decimali, meno) è null. */
export function puntiBaseDa(testo: string): number | null {
    const t = testo.trim().replace(/\s|%/g, '').replace(',', '.');
    if (t === '') return 0;
    if (!/^\d{1,3}(\.\d{1,2})?$/.test(t)) return null;
    const [intero, decimali = ''] = t.split('.');
    return Number(intero) * 100 + Number(decimali.padEnd(2, '0'));
}

/** La proposta di una voce, in centesimi. Le spese e i punti sono interi: niente virgola mobile. */
export function proposta(spese: number, puntiBase: number): number {
    return Math.floor((spese * (10000 + puntiBase) + 5000) / 10000);
}

/** La cifra che la finestra propone per la voce con quella percentuale: la voce ferma o senza spese resta com'è; sotto il minimo non si scende. */
export function propostaDellaVoce(v: VoceDaRiprendere, puntiBase: number): number {
    if (v.fissa || v.spese_prima <= 0) return v.attuale;
    return Math.max(proposta(v.spese_prima, puntiBase), v.minimo);
}

/** Una cifra scritta in euro all'italiana («1.336,20», «1336,2», «1336.20») in centesimi, o null se non è una cifra. */
export function centesimiDa(testo: string): number | null {
    let t = testo.trim().replace(/[€\s]/g, '');
    if (t === '') return null;
    if (t.includes(',')) t = t.replace(/\./g, '').replace(',', '.');
    if (!/^\d+(\.\d{1,2})?$/.test(t)) return null;
    const [intero, decimali = ''] = t.split('.');
    return Number(intero) * 100 + Number(decimali.padEnd(2, '0'));
}

/** Le voci che un piano con le rate emesse tiene e che nel conto nuovo non scendono: dove la cifra è al minimo, la finestra scrive la nota ambra. */
export function alMinimo(v: VoceDaRiprendere, cifra: number): boolean {
    return v.lucchetto && v.minimo > 0 && cifra <= v.minimo && v.spese_prima > 0 && proposta(v.spese_prima, 0) < v.minimo;
}
