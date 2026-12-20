// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { router } from '@inertiajs/vue3';

/**
 * Il cambio di palazzo dal menu del palazzo (`MenuDelPalazzo`), uguale nella Casa e in «La mia posizione» (decisioni 1526 e 1533).
 *
 * - `preparaPalazzo(id)`: al passaggio del mouse su un altro palazzo, Inertia precarica la pagina di quel palazzo per 30 secondi.
 * - `cambiaPalazzo(id)`: la visita, con gli stessi parametri del precaricamento (Inertia usa la risposta precaricata solo se sono
 *   uguali) e senza tornare in cima.
 *
 * Il server non ricorda il palazzo di un precaricamento (`TelaioDelPortale::scegliDallIndirizzo`), e un clic servito dalla risposta
 * precaricata non arriva al server: dopo il cambio, una ricarica parziale e asincrona (`scelto`) fa ricordare il palazzo, così il menu
 * del portale e «Nuova segnalazione» aprono il palazzo che la persona vede. Poi i precaricamenti dell'altro palazzo si buttano: le
 * pagine senza `condominio` nell'indirizzo sarebbero quelle di prima.
 */
export function useSceltaDelPalazzo(nomeDellaRotta: string) {
    const opzioni = { preserveScroll: true } as const;
    const precaricati = new Set<number>();

    function cambiaPalazzo(id: number | null): void {
        if (id === null) {
            return;
        }
        const daRicordare = precaricati.has(id);

        router.get(route(nomeDellaRotta), { condominio: id }, {
            ...opzioni,
            onSuccess: () => {
                precaricati.clear();
                router.flushAll();
                if (daRicordare) {
                    router.reload({ only: ['scelto'], async: true });
                }
            },
        });
    }

    function preparaPalazzo(id: number): void {
        router.prefetch(route(nomeDellaRotta), { method: 'get', data: { condominio: id }, ...opzioni }, { cacheFor: '30s' });
        precaricati.add(id);
    }

    return { cambiaPalazzo, preparaPalazzo };
}
