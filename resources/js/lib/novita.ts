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

/** La parola cercata senza accenti e senza maiuscole: «piu» trova «più». */
export function senzaAccenti(testo: string): string {
    return testo.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}
