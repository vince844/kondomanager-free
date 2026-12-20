// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { ref, type Ref } from 'vue';
import { MENU_DI_SERIE, menuValido, type PosizioneDelMenu } from '@/lib/portale/aspetto';

const CHIAVE_MENU = 'portale.menu';
const CHIAVE_RIDOTTA = 'portale.menu.ridotta';

function leggiMenu(): PosizioneDelMenu {
    try {
        if (typeof window === 'undefined' || !window.localStorage) {
            return MENU_DI_SERIE;
        }

        return menuValido(window.localStorage.getItem(CHIAVE_MENU));
    } catch {
        return MENU_DI_SERIE;
    }
}

function leggiRidotta(): boolean {
    try {
        if (typeof window === 'undefined' || !window.localStorage) {
            return false;
        }

        return window.localStorage.getItem(CHIAVE_RIDOTTA) === '1';
    } catch {
        return false;
    }
}

const menu: Ref<PosizioneDelMenu> = ref(leggiMenu());
const ridotta: Ref<boolean> = ref(leggiRidotta());

function imposta(valore: PosizioneDelMenu): void {
    const valido = menuValido(valore);
    menu.value = valido;

    try {
        if (typeof window !== 'undefined' && window.localStorage) {
            window.localStorage.setItem(CHIAVE_MENU, valido);
        }
    } catch {
        // In navigazione privata o senza spazio nel browser la scelta vale comunque per la pagina aperta.
    }
}

function impostaRidotta(valore: boolean): void {
    const prossimo = Boolean(valore);
    ridotta.value = prossimo;

    try {
        if (typeof window !== 'undefined' && window.localStorage) {
            window.localStorage.setItem(CHIAVE_RIDOTTA, prossimo ? '1' : '0');
        }
    } catch {
        // In navigazione privata o senza spazio nel browser la scelta vale comunque per la pagina aperta.
    }
}

function alternaRidotta(): void {
    impostaRidotta(!ridotta.value);
}

export function useMenuDelPortale(): {
    menu: Ref<PosizioneDelMenu>;
    imposta: (valore: PosizioneDelMenu) => void;
    ridotta: Ref<boolean>;
    impostaRidotta: (valore: boolean) => void;
    alternaRidotta: () => void;
} {
    return {
        menu,
        imposta,
        ridotta,
        impostaRidotta,
        alternaRidotta,
    };
}
