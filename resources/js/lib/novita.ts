// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le novità di una versione, lette dalle voci dei file `resources/data/changelogs/{lingua}/{versione}.json`, scritte «TIPO: titolo — testo» nelle
 * tre lingue. Una voce con un'altra forma resta nel tipo «altro», intera. L'ordine è quello di chi ha appena aggiornato: il database, ciò che
 * cambia nel suo lavoro, le cose nuove, le correzioni, il resto; dentro un tipo resta l'ordine del file.
 */
export type TipoNovita = 'database' | 'cambia' | 'nuovo' | 'corretto' | 'altro';

export interface Novita {
    id: number;
    tipo: TipoNovita;
    titolo: string;
    testo: string;
}

const PREFISSI: Record<string, TipoNovita> = {
    'TOCCA IL DATABASE': 'database', 'TOUCHES THE DATABASE': 'database', 'MEXE NA BASE DE DADOS': 'database',
    CAMBIA: 'cambia', CHANGED: 'cambia', CHANGE: 'cambia', MUDA: 'cambia', ALTERADO: 'cambia',
    NUOVO: 'nuovo', NEW: 'nuovo', NOVO: 'nuovo',
    CORRETTO: 'corretto', FIXED: 'corretto', CORRIGIDO: 'corretto',
};

export const ORDINE: Record<TipoNovita, number> = { database: 0, cambia: 1, nuovo: 2, corretto: 3, altro: 4 };

export function leggiNovita(voci: string[]): Novita[] {
    const lette = voci.map((voce, id): Novita => {
        const conTipo = voce.match(/^([^:—]{2,30}?):\s*([\s\S]+)$/);
        const tipo = conTipo ? PREFISSI[conTipo[1].trim()] : undefined;
        const resto = tipo ? conTipo![2] : voce;
        const trattino = resto.indexOf(' — ');

        return {
            id,
            tipo: tipo ?? 'altro',
            titolo: (trattino < 0 ? resto : resto.slice(0, trattino)).trim(),
            testo: trattino < 0 ? '' : resto.slice(trattino + 3).trim(),
        };
    });

    return lette.sort((a, b) => ORDINE[a.tipo] - ORDINE[b.tipo] || a.id - b.id);
}

/** Un gruppo del testo di una voce: «Successioni: Le successioni… Per quelle…» diventa l'etichetta e le sue frasi. */
export interface GruppoDelTesto {
    etichetta: string;
    frasi: string[];
}

/**
 * L'etichetta di un gruppo: all'inizio del testo o dopo la fine di una frase, una parola con la maiuscola (o «…») e al più altre sei, poi i due
 * punti e una frase che comincia con la maiuscola, una cifra o «. Così «Ora la soglia vale sul totale del mese: per il 20 %» resta una frase: dopo
 * i due punti c'è la minuscola. Senza lookbehind, che i Safari prima della 16.4 non leggono: la fine della frase di prima sta nel primo gruppo.
 */
const ETICHETTA = /(^|[.!?]\s+)([A-ZÀ-Ý«][^.:;!?\s]*(?:\s[^.:;!?\s]+){0,6}):\s+(?=[A-ZÀ-Ý0-9«])/g;

/** Le frasi di un testo: si va a capo dopo un punto seguito dalla maiuscola o da «; «art. 63» e «1.11.0» restano interi. */
export function frasiDelTesto(testo: string): string[] {
    return testo.replace(/([.!?])\s+(?=[A-ZÀ-Ý«])/g, '$1\n').split('\n').map((f) => f.trim()).filter((f) => f !== '');
}

/**
 * I gruppi del testo di una voce, scritti nel file delle novità uno dopo l'altro come «Etichetta: frasi. Etichetta: frasi.». `null` quando il testo
 * non comincia con un'etichetta: resta un paragrafo, come le voci delle versioni di prima.
 */
export function gruppiDelTesto(testo: string): GruppoDelTesto[] | null {
    const trovate = [...testo.matchAll(ETICHETTA)].map((m) => ({ inizio: m.index! + m[1].length, fine: m.index! + m[0].length, etichetta: m[2] }));
    if (trovate.length === 0 || trovate[0].inizio !== 0) return null;

    return trovate.map((e, i) => ({
        etichetta: e.etichetta,
        frasi: frasiDelTesto(testo.slice(e.fine, i + 1 < trovate.length ? trovate[i + 1].inizio : testo.length)),
    }));
}

/** La parola cercata senza accenti e senza maiuscole: «piu» trova «più». */
export function senzaAccenti(testo: string): string {
    return testo.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}
