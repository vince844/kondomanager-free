// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { ConteggiDelMenu } from '@/types/portale';

export type ChiaveVoceMenu = 'casa' | 'posizione' | 'assemblee' | 'bacheca' | 'segnalazioni' | 'documenti' | 'agenda';
export type GruppoVoceMenu = 'tu' | 'palazzo';

export interface VoceDelMenu {
    chiave: ChiaveVoceMenu;
    etichetta: string;
    rotta: string;
    gruppo: GruppoVoceMenu;
    conteggio: number;
}

export interface VoceDellaBarra {
    chiave: ChiaveVoceMenu | 'altro';
    etichetta: string;
    rotta: string | null;
    gruppo: GruppoVoceMenu | null;
    conteggio: number;
}

interface DefinizioneVoce {
    chiave: ChiaveVoceMenu;
    rotta: string;
    gruppo: GruppoVoceMenu;
    permesso: string | null;
}

const DEFINIZIONI_VOCI: ReadonlyArray<DefinizioneVoce> = [
    { chiave: 'casa', rotta: 'user.dashboard', gruppo: 'tu', permesso: null },
    { chiave: 'posizione', rotta: 'user.posizione', gruppo: 'tu', permesso: null },
    { chiave: 'assemblee', rotta: 'user.assemblee.index', gruppo: 'tu', permesso: null },
    { chiave: 'bacheca', rotta: 'user.comunicazioni.index', gruppo: 'palazzo', permesso: 'Visualizza comunicazioni' },
    { chiave: 'segnalazioni', rotta: 'user.segnalazioni.index', gruppo: 'palazzo', permesso: 'Visualizza segnalazioni' },
    { chiave: 'documenti', rotta: 'user.categorie-documenti.index', gruppo: 'palazzo', permesso: 'Visualizza documenti archivio' },
    { chiave: 'agenda', rotta: 'user.eventi.index', gruppo: 'palazzo', permesso: 'Visualizza scadenze in agenda' },
];

const ORDINE_DELLA_BARRA: ReadonlyArray<ChiaveVoceMenu> = ['casa', 'posizione', 'segnalazioni', 'bacheca'];

/**
 * Le pagine di una voce che non hanno il nome della sua rotta: la voce «Documenti» è `user.categorie-documenti.index`, ma «Nuovo» e
 * «Modifica» di un documento sono `user.documenti.create` e `user.documenti.edit`. Lì la voce resta accesa (punto 31 della tappa 16).
 */
const ALTRE_PAGINE_DELLA_VOCE: Readonly<Record<string, ReadonlyArray<string>>> = {
    'user.categorie-documenti.index': ['user.documenti.*'],
};

export function altrePagineDellaVoce(rotta: string): ReadonlyArray<string> {
    return ALTRE_PAGINE_DELLA_VOCE[rotta] ?? [];
}

export function vociDelMenu(
    puo: (permesso: string) => boolean,
    esiste: (rotta: string) => boolean,
    conteggi: ConteggiDelMenu,
): VoceDelMenu[] {
    const risultato: VoceDelMenu[] = [];

    for (const voce of DEFINIZIONI_VOCI) {
        const haPermesso = voce.permesso === null || puo(voce.permesso);
        const haRotta = esiste(voce.rotta);
        if (!haPermesso || !haRotta) {
            continue;
        }

        const conteggio =
            voce.chiave === 'assemblee'
                ? conteggi.assemblee
                : voce.chiave === 'documenti'
                  ? conteggi.documenti
                  : 0;

        risultato.push({
            chiave: voce.chiave,
            etichetta: `portale.menu.${voce.chiave}`,
            rotta: voce.rotta,
            gruppo: voce.gruppo,
            conteggio,
        });
    }

    return risultato;
}

export function vociDiAltro(voci: ReadonlyArray<VoceDelMenu>): VoceDelMenu[] {
    return voci.filter((voce) => !ORDINE_DELLA_BARRA.includes(voce.chiave));
}

export function contoDiAltro(voci: ReadonlyArray<VoceDelMenu>): number {
    const assemblee = vociDiAltro(voci).find((voce) => voce.chiave === 'assemblee');

    return assemblee ? assemblee.conteggio : 0;
}

export function vociDellaBarra(voci: ReadonlyArray<VoceDelMenu>): VoceDellaBarra[] {
    const barra: VoceDellaBarra[] = [];

    for (const chiave of ORDINE_DELLA_BARRA) {
        const trovata = voci.find((voce) => voce.chiave === chiave);
        if (!trovata) {
            continue;
        }

        barra.push(
            trovata.chiave === 'posizione'
                ? { ...trovata, etichetta: 'portale.menu.posizione_breve' }
                : trovata,
        );
    }

    barra.push({
        chiave: 'altro',
        etichetta: 'portale.menu.altro',
        rotta: null,
        gruppo: null,
        conteggio: contoDiAltro(voci),
    });

    return barra;
}
