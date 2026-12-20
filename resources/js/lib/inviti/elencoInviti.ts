// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole dell'elenco degli inviti a card (decisioni 949 e 950): i numeri delle card, i filtri, l'ordine e le date della striscia.
 *
 * Il server manda tutti gli inviti in una volta (`InvitoController::index`, non paginato), quindi tutto si decide qui, nel browser. Lo
 * stato di un invito è quello di `statoInvito()`: l'accettazione prima della scadenza.
 *
 * I numeri delle card contano tutti gli inviti, indipendenti dalla card scelta, dalla ricerca e dal condominio, come nell'elenco dei
 * fornitori (`CardElencoFornitori`).
 */

import { giornoItaliano, oggiLocale } from '@/lib/giorno';
import { statoInvito, type StatoInvito } from './statoInvito';

/** Un condominio dell'invito, come lo manda `CondominioResource`. */
export interface CondominioDellInvito {
    id?: number | string | null;
    codice_identificativo?: string | null;
    nome?: string | null;
}

/** Un invito dell'elenco, come lo manda `InvitoResource`. */
export interface InvitoDellElenco {
    id: number | string;
    email: string;
    expires_at?: string | null;
    accepted_at?: string | null;
    created_at?: string | null;
    condomini?: CondominioDellInvito[] | null;
}

/** La card scelta: «Tutti» o uno dei tre stati. */
export type FiltroStatoInvito = 'tutti' | StatoInvito;

export type OrdineInviti = 'recenti' | 'meno_recenti' | 'email';

export interface FiltriInviti {
    stato: FiltroStatoInvito;
    ricerca: string;
    /** La chiave di `condominiDegliInviti()`, o null per «Tutti i condomini». */
    condominio: string | null;
}

/** Una voce del menu «Tutti i condomini»: solo i condomini che compaiono in almeno un invito, con quanti inviti li nominano. */
export interface CondominioDelFiltro {
    chiave: string;
    nome: string;
    inviti: number;
}

/** La chiave con cui il filtro riconosce un condominio: l'id, o il codice, o il nome se mancano entrambi. */
export function chiaveCondominio(condominio: CondominioDellInvito): string {
    return String(condominio.id ?? condominio.codice_identificativo ?? condominio.nome ?? '');
}

/** Quanti inviti per card: «Tutti» e i tre stati. */
export function contaPerStato(inviti: InvitoDellElenco[], adesso: Date = new Date()): Record<FiltroStatoInvito, number> {
    const conti: Record<FiltroStatoInvito, number> = { tutti: inviti.length, in_attesa: 0, scaduto: 0, accettato: 0 };
    for (const invito of inviti) {
        conti[statoInvito(invito.accepted_at, invito.expires_at, adesso)] += 1;
    }

    return conti;
}

/** I condomini nominati dagli inviti, una volta sola ciascuno, in ordine di nome. */
export function condominiDegliInviti(inviti: InvitoDellElenco[]): CondominioDelFiltro[] {
    const visti = new Map<string, CondominioDelFiltro>();
    for (const invito of inviti) {
        // Un invito che nomina due volte lo stesso condominio conta una volta.
        const giaContati = new Set<string>();
        for (const condominio of invito.condomini ?? []) {
            const chiave = chiaveCondominio(condominio);
            if (!chiave || giaContati.has(chiave)) continue;
            giaContati.add(chiave);
            const voce = visti.get(chiave) ?? { chiave, nome: condominio.nome || 'Condominio senza nome', inviti: 0 };
            voce.inviti += 1;
            visti.set(chiave, voce);
        }
    }

    return [...visti.values()].sort((a, b) => a.nome.localeCompare(b.nome, 'it', { sensitivity: 'base' }));
}

/** Gli inviti che passano la card, la ricerca per email e il condominio scelti. */
export function filtraInviti(inviti: InvitoDellElenco[], filtri: FiltriInviti, adesso: Date = new Date()): InvitoDellElenco[] {
    const cercato = filtri.ricerca.trim().toLowerCase();

    return inviti.filter((invito) => {
        if (filtri.stato !== 'tutti' && statoInvito(invito.accepted_at, invito.expires_at, adesso) !== filtri.stato) return false;
        if (cercato && !(invito.email ?? '').toLowerCase().includes(cercato)) return false;
        if (filtri.condominio && !(invito.condomini ?? []).some((c) => chiaveCondominio(c) === filtri.condominio)) return false;

        return true;
    });
}

function istante(valore: string | null | undefined): number {
    const tempo = valore ? new Date(valore).getTime() : NaN;

    return Number.isNaN(tempo) ? 0 : tempo;
}

/** L'elenco nell'ordine scelto, senza toccare quello ricevuto: «Più recenti» per data d'invio, «Email (A–Z)» per indirizzo. */
export function ordinaInviti(inviti: InvitoDellElenco[], ordine: OrdineInviti): InvitoDellElenco[] {
    const copia = [...inviti];
    if (ordine === 'email') {
        return copia.sort((a, b) => (a.email ?? '').localeCompare(b.email ?? '', 'it', { sensitivity: 'base' }));
    }
    const verso = ordine === 'meno_recenti' ? 1 : -1;

    return copia.sort((a, b) => verso * (istante(a.created_at) - istante(b.created_at)));
}

/**
 * Il giorno di un istante del server (`2026-06-08T21:30:00.000000Z`) come gg/mm/aaaa, nel calendario di chi guarda: dai numeri della data
 * locale, non dai primi dieci caratteri, che sono il giorno di Greenwich. Vuoto senza una data.
 */
export function giornoDellIstante(valore: string | null | undefined): string {
    if (!valore) return '';
    const data = new Date(valore);
    if (Number.isNaN(data.getTime())) return '';

    return giornoItaliano(oggiLocale(data));
}
