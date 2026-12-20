// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un'azione sulla riga di un elenco che si vede subito (12/12/2026): approva, mostra o nascondi, togli l'approvazione, blocca, sospendi.
 *
 * - **La riga cambia prima che il server risponda** (`optimistic` di Inertia). Se il server dice di no, Inertia rimette le prop com'erano.
 * - **Esce dall'elenco** se il filtro aperto non la mostrerebbe più (approvata nella linguetta «In attesa»), e il totale scende di uno.
 * - **I numeri che cambiano con lei** (le linguette, quello del menu in alto) li dà `altro`. Gli altri arrivano con la risposta, come prima.
 * - **Niente barra in alto** (`showProgress: false`): la riga dice già che l'azione è partita. Il messaggio resta com'era.
 *
 * L'agenda fa lo stesso da prima con `useAzioniEvento`, le azioni in blocco con l'opzione `ottimista` di `useSceltaElenco`.
 */

type Id = number | string;
type Pagina = Record<string, unknown>;

export interface CambioDellaRiga<T extends { id: Id }> {
    /** La prop dell'elenco: un array di righe, o un paginatore con `data` e `total`. */
    prop: string;
    id: Id;
    cambia: (riga: T) => Partial<T>;
    /** Vero se la riga cambiata non va più nell'elenco aperto. Le prop della pagina danno il filtro del server. */
    esce?: (riga: T, pagina: Pagina) => boolean;
    /** Le altre prop che cambiano con la riga, dallo stato di prima e di dopo. */
    altro?: (prima: T, dopo: T, pagina: Pagina) => Pagina;
}

const conDati = (valore: unknown): valore is { data: unknown[]; total?: unknown } =>
    typeof valore === 'object' && valore !== null && !Array.isArray(valore) && Array.isArray((valore as { data?: unknown }).data);

const menoUno = (valore: unknown): unknown => (typeof valore === 'number' ? Math.max(0, valore - 1) : valore);

/** Le prop come saranno dopo l'azione; vuoto se la riga non è nella pagina. */
export function propDopoLAzione<T extends { id: Id }>(pagina: Pagina, cambio: CambioDellaRiga<T>): Pagina {
    const valore = pagina[cambio.prop];
    const righe = (conDati(valore) ? valore.data : Array.isArray(valore) ? valore : []) as T[];
    const prima = righe.find((riga) => String(riga.id) === String(cambio.id));
    if (!prima) {
        return {};
    }

    const dopo = { ...prima, ...cambio.cambia(prima) } as T;
    const esce = cambio.esce?.(dopo, pagina) ?? false;
    const nuoveRighe = esce ? righe.filter((riga) => riga !== prima) : righe.map((riga) => (riga === prima ? dopo : riga));

    const risultato: Pagina = {
        [cambio.prop]: conDati(valore) ? { ...valore, data: nuoveRighe, ...(esce ? { total: menoUno(valore.total) } : {}) } : nuoveRighe,
    };

    // Gli elenchi senza paginatore tengono il totale in `meta`.
    const meta = pagina.meta;
    if (esce && !conDati(valore) && typeof meta === 'object' && meta !== null && typeof (meta as { total?: unknown }).total === 'number') {
        risultato.meta = { ...meta, total: menoUno((meta as { total: number }).total) };
    }

    return { ...risultato, ...(cambio.altro?.(prima, dopo, pagina) ?? {}) };
}

/** Le opzioni della visita: si aggiungono `only`, `invalidateCacheTags` e i callback della pagina. */
export function rigaSubito<T extends { id: Id }>(cambio: CambioDellaRiga<T>) {
    return {
        preserveScroll: true,
        preserveState: true,
        showProgress: false,
        optimistic: (pagina: Pagina) => propDopoLAzione(pagina, cambio),
    };
}

/** Un numero di un gruppo di conteggi (`conteggi_card`) che scende di uno e un altro che sale, se ci sono. */
export function spostaNelConteggio(conteggi: unknown, da: string | null, a: string | null): unknown {
    if (typeof conteggi !== 'object' || conteggi === null || da === a) {
        return conteggi;
    }
    const nuovi = { ...(conteggi as Record<string, unknown>) };
    if (da && typeof nuovi[da] === 'number') {
        nuovi[da] = Math.max(0, (nuovi[da] as number) - 1);
    }
    if (a && typeof nuovi[a] === 'number') {
        nuovi[a] = (nuovi[a] as number) + 1;
    }
    return nuovi;
}

/** Un filtro del server con un solo valore (`['sospeso']`), o null se non filtra (vuoto, o tutti i valori). */
export function unicoValore(filtro: unknown): string | null {
    const valori = Array.isArray(filtro) ? [...new Set(filtro.map(String))] : typeof filtro === 'string' && filtro !== '' ? [filtro] : [];
    return valori.length === 1 ? valori[0] : null;
}

/**
 * Il filtro della visibilità di segnalazioni e comunicazioni (`visibility[]`), come nel server (`SegnalazioneService`, `ComunicazioneService`):
 * la riga resta se soddisfa almeno uno dei valori. Vero se non ne soddisfa nessuno, quindi esce dall'elenco.
 */
export function fuoriDallaVisibilita(
    riga: { is_approved?: boolean; is_published?: boolean; is_private?: boolean; data_programmata?: string | null },
    visibilita: unknown,
): boolean {
    const valori = Array.isArray(visibilita) ? visibilita.map(String) : [];
    if (valori.length === 0) {
        return false;
    }
    const approvata = Boolean(riga.is_approved);
    const pubblicata = Boolean(riga.is_published);
    const programmata = Boolean(riga.data_programmata);
    const soddisfa: Record<string, boolean> = {
        published: approvata && pubblicata,
        draft: approvata && !pubblicata && !programmata,
        scheduled: programmata,
        pending: !approvata,
        private: Boolean(riga.is_private),
    };

    return !valori.some((valore) => soddisfa[valore] ?? true);
}
