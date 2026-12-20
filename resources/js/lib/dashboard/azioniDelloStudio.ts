// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le voci di «Azioni» nella dashboard dello studio (decisione 1469, Coda 1133), come la bozza (`bozza_azioni.js`): due gruppi, «Scrivi» e «Aggiungi».
 *
 * - **Il permesso:** ogni voce c'è solo per chi può creare quella cosa, con lo stesso permesso che mostra il pulsante «Nuovo …» della sua pagina
 *   (`ComunicazioniList`, `SegnalazioniList`, `DocumentiList`, `EventiList`, `AnagraficheList`, `FornitoriList`). Un gruppo senza voci non c'è.
 * - **Il condominio già scelto** nel menu in alto della dashboard va nell'indirizzo, dove la pagina nuova lo sa leggere:
 *   - la comunicazione con `condomini[]`, come «Scrivi una comunicazione» dall'elenco dei condomini (decisione 946);
 *   - la segnalazione, il documento e l'evento con `condominio` (`CondominioGiaScelto` sul server, che controlla il perimetro);
 *   - la persona e il fornitore non hanno un campo del condominio: la pagina si apre vuota.
 */

import { Permission } from '@/enums/Permission';

export type ChiaveAzione = 'comunicazione' | 'segnalazione' | 'documento' | 'evento' | 'persona' | 'fornitore';

/** Come il condominio scelto entra nell'indirizzo della pagina nuova. */
type ModoDelCondominio = 'condomini[]' | 'condominio' | null;

interface Azione {
    chiave: ChiaveAzione;
    titolo: string;
    riga: string;
    permesso: Permission;
    /** Il nome della rotta senza il prefisso del ruolo: lo aggiunge `generateRoute`. */
    rotta: string;
    condominio: ModoDelCondominio;
}

const GRUPPI: ReadonlyArray<{ titolo: string; azioni: readonly Azione[] }> = [
    {
        titolo: 'Scrivi',
        azioni: [
            { chiave: 'comunicazione', titolo: 'Una comunicazione', riga: 'A tutti i condòmini o solo ad alcuni', permesso: Permission.CREATE_COMUNICAZIONI, rotta: 'comunicazioni.create', condominio: 'condomini[]' },
            { chiave: 'segnalazione', titolo: 'Una segnalazione', riga: 'Un guasto o una richiesta, per un condominio', permesso: Permission.CREATE_SEGNALAZIONI, rotta: 'segnalazioni.create', condominio: 'condominio' },
        ],
    },
    {
        titolo: 'Aggiungi',
        azioni: [
            { chiave: 'documento', titolo: 'Un documento', riga: 'Un verbale, un contratto, una polizza', permesso: Permission.CREATE_ARCHIVE_DOCUMENTS, rotta: 'documenti.create', condominio: 'condominio' },
            { chiave: 'evento', titolo: 'Un evento in agenda', riga: 'Una scadenza o un appuntamento', permesso: Permission.CREATE_EVENTS, rotta: 'eventi.create', condominio: 'condominio' },
            { chiave: 'persona', titolo: 'Una persona', riga: 'Un condòmino, un inquilino o un collaboratore', permesso: Permission.CREATE_ANAGRAFICHE, rotta: 'anagrafiche.create', condominio: null },
            { chiave: 'fornitore', titolo: 'Un fornitore', riga: 'Una ditta o un professionista', permesso: Permission.CREATE_ANAGRAFICHE, rotta: 'fornitori.create', condominio: null },
        ],
    },
];

export interface VoceAzione {
    chiave: ChiaveAzione;
    titolo: string;
    riga: string;
    href: string;
}

export interface GruppoAzioni {
    titolo: string;
    voci: VoceAzione[];
}

/** I parametri dell'indirizzo per il condominio scelto: nessuno se non c'è, se non è un intero positivo o se la pagina non ha il campo. */
export function parametriDelCondominio(chiave: ChiaveAzione, condominioId: number | null | undefined): Record<string, unknown> {
    const modo = GRUPPI.flatMap((g) => g.azioni).find((a) => a.chiave === chiave)?.condominio ?? null;
    if (modo === null || typeof condominioId !== 'number' || !Number.isInteger(condominioId) || condominioId <= 0) {
        return {};
    }

    return modo === 'condomini[]' ? { condomini: [condominioId] } : { condominio: condominioId };
}

/**
 * I gruppi con le voci che chi guarda può usare, e i loro indirizzi.
 *
 * @param puo dice se chi guarda ha il permesso (`hasPermission`)
 * @param indirizzo scrive l'indirizzo dalla rotta e dai parametri (`route(generateRoute(…), …)`)
 */
export function gruppiDelleAzioni(
    puo: (permesso: Permission) => boolean,
    condominioId: number | null | undefined,
    indirizzo: (rotta: string, parametri: Record<string, unknown>) => string,
): GruppoAzioni[] {
    return GRUPPI.map((gruppo) => ({
        titolo: gruppo.titolo,
        voci: gruppo.azioni
            .filter((azione) => puo(azione.permesso))
            .map((azione) => ({
                chiave: azione.chiave,
                titolo: azione.titolo,
                riga: azione.riga,
                href: indirizzo(azione.rotta, parametriDelCondominio(azione.chiave, condominioId)),
            })),
    })).filter((gruppo) => gruppo.voci.length > 0);
}
