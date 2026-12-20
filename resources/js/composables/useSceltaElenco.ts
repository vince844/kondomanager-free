// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

type Riga = { id: number | string };

export interface OpzioniInBlocco<T extends Riga> {
    /** Le props che tornano dopo l'azione: l'elenco, i numeri e il messaggio, come dopo un'azione della card. */
    only: string[];
    /** La cache dei precaricamenti dell'elenco, che dopo un cambio non vale più. */
    tag: string;
    /** Dopo un'eliminazione la selezione si svuota; dopo un cambio di valore resta, per un'altra azione sulle stesse righe. */
    svuota?: boolean;
    /** La card cambia subito (`optimistic` di Inertia): se il server rifiuta tutto torna com'era. */
    ottimista?: { prop: string; cambia: (riga: T) => Partial<T> };
    /** Alla fine, andata bene o no: le pagine chiudono la finestra di conferma. */
    allaFine?: () => void;
}

/**
 * La selezione degli elenchi dello studio per le azioni in blocco (decisioni 941, 943, 944 e 946), una volta sola per
 * comunicazioni, documenti, agenda, condomini e fornitori: le stesse regole delle anagrafiche e delle segnalazioni.
 *
 * - La selezione è della pagina: quando l'elenco cambia restano scelte solo le righe che ci sono ancora, così cambiare
 *   pagina o filtro la svuota e un'azione che cambia un valore la lascia com'è.
 * - `sceglibile` dice quali righe hanno la casella (nell'agenda non le serie, le sedute e le scadenze delle rate); «Seleziona
 *   tutti» sceglie solo quelle.
 * - `invia` manda gli id scelti alla rotta in blocco con una visita parziale di Inertia; il server risponde con il messaggio
 *   che dice quante sì e quante no.
 */
export function useSceltaElenco<T extends Riga>(righe: () => T[], sceglibile: (riga: T) => boolean = () => true) {
    const scelti = ref<number[]>([]);
    const inCorso = ref(false);

    const sceglibili = computed(() => righe().filter(sceglibile));
    const scelte = computed(() => righe().filter((r) => scelti.value.includes(Number(r.id))));

    watch(righe, (nuove) => {
        const presenti = new Set(nuove.filter(sceglibile).map((r) => Number(r.id)));
        scelti.value = scelti.value.filter((id) => presenti.has(id));
    });

    function scelto(riga: T): boolean {
        return scelti.value.includes(Number(riga.id));
    }

    function alterna(riga: T): void {
        const id = Number(riga.id);
        scelti.value = scelti.value.includes(id) ? scelti.value.filter((x) => x !== id) : [...scelti.value, id];
    }

    function tutti(): void {
        scelti.value = sceglibili.value.map((r) => Number(r.id));
    }

    function nessuno(): void {
        scelti.value = [];
    }

    function invia(url: string, dati: Record<string, unknown>, opzioni: OpzioniInBlocco<T>): void {
        if (scelti.value.length === 0 || inCorso.value) return;
        const ids = [...scelti.value];
        const ottimista = opzioni.ottimista;
        inCorso.value = true;
        router.post(url, { ids, ...dati }, {
            only: opzioni.only,
            preserveState: true,
            preserveScroll: true,
            showProgress: false,
            invalidateCacheTags: [opzioni.tag],
            ...(ottimista
                ? {
                      optimistic: (pagina: Record<string, unknown>) => ({
                          [ottimista.prop]: ((pagina[ottimista.prop] as T[] | undefined) ?? []).map((r) =>
                              ids.includes(Number(r.id)) ? { ...r, ...ottimista.cambia(r) } : r,
                          ),
                      }),
                  }
                : {}),
            onSuccess: () => {
                if (opzioni.svuota) scelti.value = [];
            },
            onFinish: () => {
                inCorso.value = false;
                opzioni.allaFine?.();
            },
        });
    }

    return { scelti, scelte, sceglibili, inCorso, scelto, alterna, tutti, nessuno, invia };
}

// Le classi dei pulsanti della barra, le stesse di anagrafiche e segnalazioni.
export const CLASSE_AZIONE_BLOCCO =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:opacity-60';
export const CLASSE_AZIONE_BLOCCO_ELIMINA =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-destructive/30 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-destructive shadow-2xs transition-colors hover:bg-destructive/10 disabled:opacity-60';
export const CLASSE_VOCE_BLOCCO = 'flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-[13px]';
