// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { ref } from 'vue';

export type PosizioneMenuAdmin = 'alto' | 'lato';
export type VistaDashboardPredefinita = 'panoramica' | 'finanze' | 'scadenze' | 'monitoraggio';

const CHIAVE_MENU = 'km_admin_menu';
const CHIAVE_RIDOTTA = 'km_admin_sidebar_ridotta';
const CHIAVE_VISTA_DASHBOARD = 'km_admin_dashboard_vista';

function normalizzaVistaDashboard(salvata: string | null): VistaDashboardPredefinita {
    if (salvata === 'finanze' || salvata === 'statistiche') {
        return 'finanze';
    }
    if (salvata === 'scadenze' || salvata === 'monitoraggio') {
        return salvata;
    }

    return 'panoramica';
}

function leggiMenuIniziale(): PosizioneMenuAdmin {
    if (typeof window === 'undefined') {
        return 'alto';
    }
    try {
        const salvato = window.localStorage.getItem(CHIAVE_MENU);
        return salvato === 'lato' ? 'lato' : 'alto';
    } catch {
        return 'alto';
    }
}

function leggiRidottaIniziale(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }
    try {
        return window.localStorage.getItem(CHIAVE_RIDOTTA) === '1';
    } catch {
        return false;
    }
}

function leggiVistaDashboardIniziale(): VistaDashboardPredefinita {
    if (typeof window === 'undefined') {
        return 'panoramica';
    }
    try {
        return normalizzaVistaDashboard(window.localStorage.getItem(CHIAVE_VISTA_DASHBOARD));
    } catch {
        return 'panoramica';
    }
}

const menu = ref<PosizioneMenuAdmin>(leggiMenuIniziale());
const ridotta = ref<boolean>(leggiRidottaIniziale());
const vistaDashboard = ref<VistaDashboardPredefinita>(leggiVistaDashboardIniziale());
const aspettoAperto = ref<boolean>(false);

export function useMenuAmministratore() {
    function impostaMenu(valore: PosizioneMenuAdmin): void {
        menu.value = valore;
        try {
            window.localStorage.setItem(CHIAVE_MENU, valore);
        } catch {
            // Ignora errori di storage privato
        }
    }

    function impostaRidotta(valore: boolean): void {
        ridotta.value = valore;
        try {
            window.localStorage.setItem(CHIAVE_RIDOTTA, valore ? '1' : '0');
        } catch {
            // Ignora errori di storage privato
        }
    }

    function alternaRidotta(): void {
        impostaRidotta(!ridotta.value);
    }

    function impostaVistaDashboard(valore: VistaDashboardPredefinita): void {
        vistaDashboard.value = valore;
        try {
            window.localStorage.setItem(CHIAVE_VISTA_DASHBOARD, valore);
        } catch {
            // Ignora errori di storage privato
        }
    }

    function apriAspetto(): void {
        aspettoAperto.value = true;
    }

    return {
        menu,
        ridotta,
        vistaDashboard,
        aspettoAperto,
        impostaMenu,
        impostaRidotta,
        alternaRidotta,
        impostaVistaDashboard,
        apriAspetto,
    };
}
