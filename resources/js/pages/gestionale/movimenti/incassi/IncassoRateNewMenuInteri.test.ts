// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1324: nel pannello di sinistra di «Nuovo incasso rate» i menu si aprono interi.
 *
 * Caso: un esercizio con cinque gestioni; si apre «Gestione (filtro)», l'ultimo menu prima della fascia con «Conferma incasso». Il pannello tagliava ciò
 * che esce dai suoi bordi, e la quinta gestione restava sotto.
 *
 * Che cosa NON copre: quanto il menu è alto e dove cade nella pagina (a video).
 */

import { afterEach, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('axios', () => ({
    default: { get: vi.fn(async () => ({ data: { rate: [] } })), post: vi.fn(async () => ({ data: { esito: 'ordine_scadenze', parte_in_piu: false, rata_aperta: null } })) },
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import IncassoRateNew from './IncassoRateNew.vue';

(globalThis as any).route = (name: string) => `/${name}`;
const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};
const GESTIONI = ['Ordinaria', 'Riscaldamento', 'Acqua', 'Rifacimento facciata', 'Sostituzione ascensore'];

let pagina: VueWrapper | null = null;
afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

/** Le classi dei contenitori, dal menu fino alla pagina, che tagliano ciò che esce dai loro bordi. */
function cheTagliano(menu: Element): string[] {
    const trovati: string[] = [];
    for (let sopra = menu.parentElement; sopra && sopra !== document.body; sopra = sopra.parentElement) {
        if (/(^|\s)overflow(-[xy])?-(hidden|clip)(\s|$)/.test(sopra.className)) trovati.push(sopra.className);
    }
    return trovati;
}

test('nessun contenitore taglia i menu del pannello; «Gestione (filtro)» offre le cinque gestioni e la fascia in fondo ha gli angoli del pannello', async () => {
    window.history.replaceState({}, '', '/gestionale/incassi/nuovo');
    pagina = mount(IncassoRateNew, {
        attachTo: document.body,
        props: { condominio: { id: 28, nome: 'Demo' }, risorse: [{ id: 2, nome: 'Banca', tipo: 'banca' }], condomini: [{ id: 5, nome: 'Ugo' }],
            persone: [{ id: 5, nome: 'Ugo', indirizzo: null, codice_fiscale: null, ha_rate: true }], immobili: [],
            gestioni: GESTIONI.map((nome, i) => ({ id: i + 1, nome, tipo: i < 3 ? 'ordinaria' : 'straordinaria' })) } as never,
        global: { stubs, mocks: { route: (name: string) => `/${name}` } },
    });
    await flushPromises();
    const menu = [...document.querySelectorAll('.v-select')];
    expect(menu.length).toBeGreaterThanOrEqual(3);
    menu.forEach((m) => expect(cheTagliano(m)).toEqual([]));

    const gestione = menu.find((m) => m.parentElement!.textContent!.includes('Gestione (filtro)'))!;
    gestione.querySelector('.vs__dropdown-toggle')!.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
    await flushPromises();
    expect([...gestione.querySelectorAll('.vs__dropdown-option span:first-child')].map((v) => v.textContent!.trim())).toEqual(GESTIONI);

    const conferma = [...document.querySelectorAll('button')].find((b) => b.textContent!.includes('Conferma incasso'))!;
    expect(conferma.closest('.border-t')!.className).toContain('rounded-b-xl');
});
