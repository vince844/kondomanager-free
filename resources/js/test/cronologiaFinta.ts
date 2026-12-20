// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { reactive, watch } from 'vue';

/**
 * La cronologia del browser, finta, per le prove: `useRemember` di Inertia ci tiene lo stato di una pagina o di una scheda, e una pagina montata di
 * nuovo (tornando indietro) lo ritrova. Si svuota prima di ogni prova (`cronologia.clear()`), perché lo stato non passi da una prova all'altra.
 *
 * Si usa nel finto di `@inertiajs/vue3`: `useRemember: (await import('@/test/cronologiaFinta')).useRememberFinto`.
 */
export const cronologia = new Map<string, unknown>();

const copia = <T>(valore: T): T => JSON.parse(JSON.stringify(valore));

export function useRememberFinto<T extends object>(dati: T, chiave: string): T {
    const salvato = cronologia.get(chiave) as T | undefined;
    const stato = salvato ? (reactive(copia(salvato)) as T) : dati;
    watch(stato, (valore) => cronologia.set(chiave, copia(valore)), { deep: true, immediate: true });

    return stato;
}
