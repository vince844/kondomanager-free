// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { ref, shallowRef, toRaw } from 'vue';
import { router } from '@inertiajs/vue3';
import { usePreparazioneDellElenco } from './usePreparazioneDellElenco';
import { useCaricamentoVisibile } from './useTabellaServer';

/**
 * I filtri delle pagine «Allegati» e «Commenti» dello studio (decisioni 940 e 971), come li rimanda il server dopo averli
 * validati: i collegamenti di prima (`tipo`, `autore`) ci arrivano già tradotti in voci e ricerca; `stato` è la linguetta.
 */
export interface FiltriModerazione {
    cerca: string;
    stato?: string;
    card: string;
    filtri: string[];
    tipo: string;
    condominio_id: number | null;
    elemento?: number | null;
    elemento_nome?: string | null;
    dal: string;
    al: string;
}

type Valore = string | number | string[] | null | undefined;

/**
 * Il cablaggio delle due pagine, sul principio di `useTabellaServer`: lo stato vive nell'indirizzo, e ogni cambio riparte
 * dai filtri che il server ha rimandato, così chi cambia una cosa cambia una cosa sola e il resto viaggia.
 *
 * - `vai(cambio)` torna alla prima pagina con le righe per pagina di adesso; `vaiAPagina` e `cambiaRighe` tengono i filtri.
 * - Il ricaricamento chiede solo l'elenco e i filtri (`only`): i numeri delle card e del menu non dipendono dai filtri, e
 *   il server li conta solo quando servono (dopo un'approvazione o un'eliminazione, che ricaricano tutto).
 * - Il tipo viaggia solo con un elemento: da solo il numero non dice se è una segnalazione o una comunicazione.
 * - Passando sopra una card la risposta si prepara (`precarica`), la card si accende al clic (`filtroMostrato`) e l'icona del caricamento compare
 *   solo se l'attesa si allunga (`caricamentoVisibile`), come negli elenchi di `useTabellaServer` (12/12/2026).
 */
export function useElencoModerazione(opzioni: {
    rotta: string;
    filtri: () => FiltriModerazione;
    perPage: () => number;
    only: string[];
    /** Prima di ogni visita: le pagine tolgono la selezione, che vale per le righe di adesso. */
    primaDiAndare?: () => void;
}) {
    const inCorso = ref(false);
    const caricamentoVisibile = useCaricamentoVisibile(inCorso);
    const preparazione = usePreparazioneDellElenco();

    /** Ciò che si è appena chiesto, finché i filtri rimandati dal server sono quelli su cui è stato chiesto: la card si accende al clic. */
    const inArrivo = shallowRef<{ cambio: Record<string, Valore>; base: unknown } | null>(null);

    function attuali(): Record<string, Valore> {
        const f = opzioni.filtri();
        return {
            cerca: f.cerca || null,
            stato: f.stato || null,
            card: f.card || null,
            filtri: f.filtri && f.filtri.length > 0 ? [...f.filtri] : null,
            elemento: f.elemento ?? null,
            tipo: f.elemento ? f.tipo || null : null,
            condominio_id: f.condominio_id ?? null,
            dal: f.dal || null,
            al: f.al || null,
        };
    }

    /** I parametri di adesso con il cambio, senza i vuoti: un elenco vuoto resterebbe nell'indirizzo come filtro su niente. */
    function parametri(cambio: Record<string, Valore> = {}): Record<string, string | number | string[]> {
        const uniti = { ...attuali(), ...cambio };
        if (!uniti.elemento) uniti.tipo = null;
        const puliti: Record<string, string | number | string[]> = {};
        for (const [chiave, valore] of Object.entries(uniti)) {
            if (valore === null || valore === undefined || valore === '') continue;
            if (Array.isArray(valore) && valore.length === 0) continue;
            puliti[chiave] = valore;
        }
        return puliti;
    }

    function visita(dati: Record<string, string | number | string[]>): void {
        opzioni.primaDiAndare?.();
        preparazione.primaDelClic();
        router.get(route(opzioni.rotta), dati, {
            preserveState: true,
            preserveScroll: true,
            only: opzioni.only,
            onBefore: preparazione.segnaNostra,
            onStart: () => {
                inCorso.value = true;
            },
            onFinish: (esito?: { cancelled?: boolean; interrupted?: boolean }) => {
                inCorso.value = false;
                if (esito?.cancelled || esito?.interrupted) inArrivo.value = null;
            },
            onHttpException: () => { inArrivo.value = null; },
            onNetworkError: () => { inArrivo.value = null; },
        });
    }

    /** I parametri di un cambio di filtro: li usano sia il clic sia la preparazione, e devono venire uguali. */
    const datiDel = (cambio: Record<string, Valore>) => ({ ...parametri(cambio), per_page: opzioni.perPage(), page: 1 });

    function vai(cambio: Record<string, Valore>): void {
        inArrivo.value = { cambio, base: toRaw(opzioni.filtri()) };
        visita(datiDel(cambio));
    }

    /** Prepara la risposta di un cambio di filtro passando sopra una card: al clic l'elenco cambia senza attesa. */
    function precarica(cambio: Record<string, Valore>): void {
        if (inCorso.value) return;
        preparazione.prepara(route(opzioni.rotta), datiDel(cambio), { only: opzioni.only });
    }

    /** Il valore di un filtro da mostrare: quello appena chiesto finché il server non risponde, poi quello che il server ha applicato. */
    function filtroMostrato<K extends keyof FiltriModerazione>(chiave: K): FiltriModerazione[K] {
        const chiesto = inArrivo.value;
        const dalServer = opzioni.filtri()[chiave];
        if (chiesto && chiesto.base === toRaw(opzioni.filtri()) && chiave in chiesto.cambio) {
            const valore = chiesto.cambio[chiave];
            // `null` vuol dire «togli»: si mostra il vuoto del suo tipo, come lo rimanda il server (un elenco vuoto, un testo vuoto).
            if (valore === null || valore === undefined) return (Array.isArray(dalServer) ? [] : typeof dalServer === 'string' ? '' : null) as FiltriModerazione[K];
            return valore as FiltriModerazione[K];
        }
        return dalServer;
    }

    function vaiAPagina(pagina: number): void {
        visita({ ...parametri(), per_page: opzioni.perPage(), page: pagina });
    }

    function cambiaRighe(righe: number): void {
        visita({ ...parametri(), per_page: righe, page: 1 });
    }

    return { inCorso, caricamentoVisibile, parametri, vai, vaiAPagina, cambiaRighe, precarica, filtroMostrato };
}
