// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { nextTick, ref, type Ref } from 'vue';
import { spazioDaTenere } from '@/lib/dashboard/spazioTenuto';

/**
 * I filtri di una scheda della dashboard che non fanno risalire la pagina (decisione 1054, `lib/dashboard/spazioTenuto.ts`).
 * `spazio` va sotto la card (un `padding-bottom` sul contenitore della scheda); `cambiaTenendoIlPosto` cambia il filtro, misura la
 * pagina e, se il browser l'ha già fatta risalire, la rimette dov'era: tutto prima che si ridisegni, quindi non si vede.
 *
 * Lo spazio può arrivare da fuori: la scheda lo tiene con i suoi filtri nella cronologia del browser (`useRemember` di Inertia), così tornando
 * indietro la pagina è alta come quando la si è lasciata, e Inertia la rimette allo stesso punto.
 */
export function useSpazioTenuto(spazio: Ref<number> = ref(0)) {

    async function cambiaTenendoIlPosto(cambia: () => void): Promise<void> {
        const scorrimento = window.scrollY;
        const fondoVisibile = scorrimento + window.innerHeight;
        spazio.value = 0;
        cambia();
        await nextTick();
        spazio.value = spazioDaTenere({ fondoVisibile, altezzaPagina: document.documentElement.scrollHeight });
        await nextTick();
        if (window.scrollY !== scorrimento) window.scrollTo({ top: scorrimento, behavior: 'instant' });
    }

    return { spazio, cambiaTenendoIlPosto };
}
