// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { meseBreve } from '@/lib/mesiBrevi';
import type { Segnalazione } from '@/types/segnalazioni';

/** Estrae giorno e mese breve (es. `28` / `nov`) dalla data ISO o da `creata_il` (`dd/mm/yyyy`). */
export function giornoEMeseCalendarioSegnalazione(
    dataRiferimento?: string | null,
    creataIl?: string | null,
): { giorno: string; mese: string } {
    const iso = (dataRiferimento || '').trim();
    const matchIso = iso.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (matchIso) {
        const mese = meseBreve(Number(matchIso[2]));
        return { giorno: matchIso[3], mese };
    }

    const it = (creataIl || '').trim();
    const matchIt = it.match(/^(\d{2})\/(\d{2})\/(\d{4})/);
    if (matchIt) {
        const mese = meseBreve(Number(matchIt[2]));
        return { giorno: matchIt[1], mese };
    }

    return { giorno: '—', mese: '' };
}

/** Rimuove eventuali tag HTML e comprime gli spazi per l'estratto della card. */
export function estrattoSegnalazione(descrizione?: string | null): string {
    if (!descrizione) {
        return '';
    }

    return descrizione
        .replace(/<[^>]*>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

/** Restituisce il nome leggibile del condominio della segnalazione. */
export function nomeCondominioSegnalazione(segnalazione: Segnalazione): string {
    return (
        segnalazione.condominio?.full?.nome?.trim() ||
        segnalazione.condominio?.option?.label?.trim() ||
        ''
    );
}

/** Restituisce il nome leggibile dell'autore della segnalazione. */
export function nomeAutoreSegnalazione(segnalazione: Segnalazione): string {
    return (
        segnalazione.created_by?.anagrafica?.nome?.trim() ||
        segnalazione.created_by?.user?.name?.trim() ||
        ''
    );
}

/** Restituisce l'elenco pulito dei nomi delle persone coinvolte nella segnalazione. */
export function nomiPersoneCoinvolte(segnalazione: Segnalazione): string[] {
    const persone = Array.isArray(segnalazione.anagrafiche) ? segnalazione.anagrafiche : [];
    return persone
        .map((a) => a.nome?.trim() || '')
        .filter((nome) => nome !== '');
}
