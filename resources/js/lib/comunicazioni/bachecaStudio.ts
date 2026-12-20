// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { meseBreve } from '@/lib/mesiBrevi';
import type { Comunicazione } from '@/types/comunicazioni';

/** Estrae giorno e mese breve (es. `28` / `Nov`) dalla data ISO della comunicazione. */
export function giornoEMeseCalendario(
    dataRiferimento?: string | null,
    dataProgrammata?: string | null,
): { giorno: string; mese: string } {
    const sorgente = (dataRiferimento || dataProgrammata || '').trim();
    const match = sorgente.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) {
        return { giorno: '—', mese: '' };
    }

    const mese = meseBreve(Number(match[2]));

    return {
        giorno: match[3],
        mese,
    };
}

/** Rimuove eventuali tag HTML e comprime gli spazi per mostrare un estratto pulito su una riga. */
export function estrattoComunicazione(descrizione?: string | null): string {
    if (!descrizione) {
        return '';
    }

    return descrizione
        .replace(/<[^>]*>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

/** Restituisce l'elenco leggibile dei nomi dei condomini collegati alla comunicazione. */
export function nomiCondomini(comunicazione: Comunicazione): string[] {
    const full = Array.isArray(comunicazione.condomini?.full) ? comunicazione.condomini.full : [];
    const options = Array.isArray(comunicazione.condomini?.options) ? comunicazione.condomini.options : [];

    const totale = Math.max(full.length, options.length);
    const nomi: string[] = [];

    for (let i = 0; i < totale; i++) {
        const nome = full[i]?.nome || options[i]?.label || '';
        if (nome.trim() !== '') {
            nomi.push(nome.trim());
        }
    }

    return nomi;
}

/** Etichetta sintetica dei destinatari della comunicazione. */
export function etichettaDestinatari(comunicazione: Comunicazione): string {
    const persone = Array.isArray(comunicazione.anagrafiche) ? comunicazione.anagrafiche : [];
    if (persone.length === 1) {
        return '1 destinatario';
    }
    if (persone.length > 1) {
        return `${persone.length} destinatari`;
    }

    const condomini = nomiCondomini(comunicazione);
    if (condomini.length > 0) {
        return 'Tutti i condòmini';
    }

    return comunicazione.is_private ? 'Solo studio' : 'Nessun destinatario';
}

/** Nome leggibile dell'autore della comunicazione. */
export function nomeAutore(comunicazione: Comunicazione): string {
    return (
        comunicazione.created_by?.anagrafica?.nome?.trim() ||
        comunicazione.created_by?.user?.name?.trim() ||
        ''
    );
}
