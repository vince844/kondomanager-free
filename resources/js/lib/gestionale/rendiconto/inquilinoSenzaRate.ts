// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'inquilino senza rate a suo nome nella scheda «Conguaglio»: le quattro scelte, la frase sotto la barra e la cifra del piede della finestra. Le cifre
 * arrivano dal server in centesimi; qui si sceglie solo che cosa mostrare.
 */
export type SceltaSenzaRate = 'proprietario_rimborsa' | 'inquilino' | 'fra_loro' | 'due_importi';

export interface SenzaRate {
    gestione_id: number; immobile_id: number; inquilino_id: number; inquilino: string; a_chi: string;
    parte: number; giorni: number; scelta: SceltaSenzaRate; salvata: boolean; importo_inquilino: number; nota: string | null; chiuso: boolean;
    /** L'importo di «Due importi» com'è salvato; null senza. */
    importo_salvato: number | null;
    /** Decisione 1139: in un esercizio approvato o bloccato, la frase con l'esercizio e il suo stato, dal server; null altrimenti. */
    frase_chiusa?: string | null;
    /** Le altre righe dell'esercizio non ancora salvate, con la loro proposta: salvare questa può cambiarla. */
    altre_non_salvate: { nome: string; scelta: SceltaSenzaRate }[];
    /** Ci sono esercizi dopo, aperti: la loro proposta segue questa scelta. */
    anni_dopo: boolean;
    /** Il conguaglio di chi ha le rate senza la parte che gli arriva dall'inquilino; null se non si sa. */
    base_a_chi: number | null;
    frase: string;
}

export const SCELTE_SENZA_RATE: { valore: SceltaSenzaRate; etichetta: string }[] = [
    { valore: 'proprietario_rimborsa', etichetta: 'Rimborsa' },
    { valore: 'inquilino', etichetta: 'Al condominio' },
    { valore: 'fra_loro', etichetta: 'Non rimborsa' },
    { valore: 'due_importi', etichetta: 'Due importi' },
];

/** La frase corta sotto la barra. Con la parte a credito (negativa) non c'è una spesa da chiedere: il credito va a qualcuno (Coda 865). */
export function fraseDellaScelta(s: SceltaSenzaRate, inquilino: string, aChi: string, parte = 0): string {
    if (parte < 0) {
        switch (s) {
            case 'inquilino': return `Il credito va a ${inquilino}; niente rimborso.`;
            case 'fra_loro': return `Il credito va a ${aChi}; niente rimborso, fra loro.`;
            case 'due_importi': return `Scrivi quanto del credito va a ${inquilino}; il resto a ${aChi}, che glielo dà.`;
            default: return `Il credito va a ${aChi}, che lo dà a ${inquilino}.`;
        }
    }
    switch (s) {
        case 'inquilino': return `Li chiede il condominio a ${inquilino}; niente rimborso.`;
        case 'fra_loro': return `Li chiede il condominio a ${aChi}; niente rimborso, fra loro.`;
        case 'due_importi': return `Scrivi quanto chiede il condominio a ${inquilino}; il resto a ${aChi}, che se lo fa rimborsare.`;
        default: return `Li chiede il condominio a ${aChi}; ${inquilino} glieli rimborsa.`;
    }
}

/** L'importo di «Due importi» ha il segno della parte: se è a credito vale anche scritto senza il meno. */
const colSegnoDellaParte = (scritto: number, parte: number): number => (parte < 0 ? 0 - Math.abs(scritto) : scritto);

/** Quanto chiede il condominio all'inquilino con la scelta: tutta la parte, l'importo scritto (fra zero e la parte), o niente. */
export function allInquilino(s: SceltaSenzaRate, parte: number, scritto: number): number {
    if (s === 'inquilino') return parte;
    if (s === 'due_importi') return Math.max(Math.min(parte, 0), Math.min(colSegnoDellaParte(scritto, parte), Math.max(parte, 0)));
    return 0;
}

/**
 * Gli inquilini delle altre righe non salvate che, salvando questa scelta, cambiano proposta: la proposta è l'ultima scelta salvata, e «Due importi»
 * propone «Rimborsa». Salvare la riga com'è non cambia niente.
 */
export function propostaCheCambia(x: SenzaRate, s: SceltaSenzaRate, scritto: number, nota: string): string[] {
    const comEra = x.salvata && s === x.scelta && nota.trim() === (x.nota ?? '') && (s !== 'due_importi' || colSegnoDellaParte(scritto, x.parte) === x.importo_salvato);
    if (x.chiuso || comEra) return [];
    const nuova: SceltaSenzaRate = s === 'due_importi' ? 'proprietario_rimborsa' : s;
    return [...new Set(x.altre_non_salvate.filter((a) => a.scelta !== nuova).map((a) => a.nome))];
}

/** Il conguaglio di chi ha le rate con la scelta; null se il server non lo sa. */
export function conguaglioDiChiHaLeRate(x: Pick<SenzaRate, 'base_a_chi' | 'parte'>, s: SceltaSenzaRate, scritto: number): number | null {
    return x.base_a_chi === null ? null : x.base_a_chi + x.parte - allInquilino(s, x.parte, scritto);
}

/** «Due importi» con la parte a debito: un importo fuori da zero e la parte si dice prima di salvare, con le parole del server. */
export function erroreDellImporto(s: SceltaSenzaRate, parte: number, scritto: number): string | null {
    if (s !== 'due_importi' || parte < 0 || (scritto >= 0 && scritto <= parte)) return null;
    const euro = (c: number) => '€ ' + (c / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return `Da € 0,00 a ${euro(parte)}, la sua parte.`;
}

/** La proposta degli anni dopo è l'ultima scelta salvata: cambiandola qui, cambia anche lì dove non è salvata. */
export function cambiaGliAnniDopo(x: SenzaRate, s: SceltaSenzaRate, scritto: number, nota: string): boolean {
    const comEra = x.salvata && s === x.scelta && nota.trim() === (x.nota ?? '') && (s !== 'due_importi' || colSegnoDellaParte(scritto, x.parte) === x.importo_salvato);
    const nuova: SceltaSenzaRate = s === 'due_importi' ? 'proprietario_rimborsa' : s;
    return x.anni_dopo && !x.chiuso && !comEra && nuova !== x.scelta;
}
