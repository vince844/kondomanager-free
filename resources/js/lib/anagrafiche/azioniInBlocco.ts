// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I conti della finestra «Aggiungi a un condominio» / «Togli da un condominio» dell'elenco delle anagrafiche
 * (decisione 943): chi entra, chi c'è già, chi esce, chi resta perché lì ha unità, chi resta perché lì ha ancora quote o
 * saldi (Coda 1125), chi non c'entra. Sono gli stessi conti del server (`AnagraficheInBlocco::togli`), fatti prima, per
 * l'anteprima, sui dati che il server manda già calcolati; l'ultima parola resta al server.
 */
import type { OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';

export interface PersonaScelta {
    id: number;
    nome: string;
    condomini: Array<{ id: number; nome: string }>;
}

export interface UnitaInCorso {
    anagrafica_id: number;
    condominio_id: number;
}

/** Quanti nomi per intero; oltre, «e altre N», come il messaggio del server. */
const NOMI_PER_INTERO = 4;

/** «A, B e C»; oltre quattro, «A, B, C e altre N». */
export function elencoNomi(nomi: string[]): string {
    if (nomi.length === 0) return '';
    if (nomi.length === 1) return nomi[0];
    if (nomi.length > NOMI_PER_INTERO) {
        const altre = nomi.length - (NOMI_PER_INTERO - 1);
        return `${nomi.slice(0, NOMI_PER_INTERO - 1).join(', ')} e altre ${altre}`;
    }
    return `${nomi.slice(0, -1).join(', ')} e ${nomi[nomi.length - 1]}`;
}

function ha(persona: PersonaScelta, condominioId: number): boolean {
    return persona.condomini.some((c) => Number(c.id) === condominioId);
}

export function anteprimaAggiungi(persone: PersonaScelta[], condominioId: number): { entrano: PersonaScelta[]; gia: PersonaScelta[] } {
    return {
        entrano: persone.filter((p) => !ha(p, condominioId)),
        gia: persone.filter((p) => ha(p, condominioId)),
    };
}

/**
 * «Togli»: nell'ordine del server, prima chi lì ha un'unità in corso (`restano`), poi chi lì ha ancora quote o saldi
 * (`conDati`, la prop `quote_o_saldi`: `DatiDellaPersonaNeiCondomini::condominiConDati`); esce solo chi non è in nessuno dei due.
 * Esempio: Anna ha venduto l'Interno 4 e deve ancora € 120,00; non ha unità in corso, ma è in `conDati`, quindi resta.
 */
export function anteprimaTogli(
    persone: PersonaScelta[],
    condominioId: number,
    unita: UnitaInCorso[],
    quoteOSaldi: UnitaInCorso[] = [],
): { escono: PersonaScelta[]; restano: PersonaScelta[]; conDati: PersonaScelta[]; fuori: PersonaScelta[] } {
    const nelCondominio = (coppie: UnitaInCorso[]) =>
        new Set(coppie.filter((u) => Number(u.condominio_id) === condominioId).map((u) => Number(u.anagrafica_id)));
    const conUnita = nelCondominio(unita);
    const conQuote = nelCondominio(quoteOSaldi);
    const dentro = persone.filter((p) => ha(p, condominioId));
    return {
        escono: dentro.filter((p) => !conUnita.has(p.id) && !conQuote.has(p.id)),
        restano: dentro.filter((p) => conUnita.has(p.id)),
        conDati: dentro.filter((p) => !conUnita.has(p.id) && conQuote.has(p.id)),
        fuori: persone.filter((p) => !ha(p, condominioId)),
    };
}

/** «Aggiungi»: tutti i condomini di chi guarda; a destra quante delle persone scelte ci sono già. */
export function opzioniAggiungi(persone: PersonaScelta[], condomini: Array<{ id: number; nome: string }>): OpzioneFiltroSelect[] {
    return condomini.map((c) => {
        const gia = persone.filter((p) => ha(p, Number(c.id))).length;
        const nota = gia === 0 ? undefined : gia === persone.length ? 'ci sono già tutte' : gia === 1 ? "c'è già 1" : `ci sono già ${gia}`;
        return { value: String(c.id), label: c.nome, ...(nota ? { nota } : {}) };
    });
}

/** «Togli»: solo i condomini che almeno una persona scelta ha, per nome; a destra quante su quante. */
export function opzioniTogli(persone: PersonaScelta[]): OpzioneFiltroSelect[] {
    const perId = new Map<number, string>();
    persone.forEach((p) => p.condomini.forEach((c) => perId.set(Number(c.id), c.nome)));
    return [...perId.entries()]
        .sort((a, b) => a[1].localeCompare(b[1], 'it'))
        .map(([id, nome]) => ({
            value: String(id),
            label: nome,
            nota: `${persone.filter((p) => ha(p, id)).length} di ${persone.length}`,
        }));
}
