// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1324: in «Distribuzione dei saldi pregressi» di «Nuovo piano rate» i menu si aprono interi.
 *
 * Caso: scelta la gestione, si apre «Crediti pregressi», l'ultimo menu del riquadro. Il riquadro tagliava ciò che esce dai suoi bordi: «Tutte le rate in
 * parti uguali» era mozzata e «A esaurimento» non si vedeva. Vale anche per «Metodo di distribuzione», il menu del piano dei soli saldi.
 *
 * Che cosa NON copre: quanto il menu è alto e dove cade nella pagina (a video).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [] })), post: vi.fn(async () => ({ data: { date: [], preventivo_cents: 0 } })) } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router: { get: vi.fn(), post: vi.fn(), reload: vi.fn(), flushAll: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const PianiRateNew = (await import('@/pages/gestionale/pianiRate/PianiRateNew.vue')).default;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: true, PianoRateGuide: true, ScopertoWarning: true, DestinatariWarning: true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
};

let pagina: VueWrapper | null = null;
beforeEach(() => {
    vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
});
afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
});

async function monta(precompilato: unknown = null) {
    pagina = mount(PianiRateNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' } as never, esercizio: { id: 41, nome: '2026' } as never,
            gestioni: [{ id: 35, nome: 'Ordinaria 2026', tipo: 'ordinaria', data_inizio: '2026-01-01' }] as never,
            saldoInfo: { saldo: 126000, applicabile: true, has_movimenti: true, is_primo_anno: false, motivo: '' }, anagraficheDisponibili: [],
            hasPianoEsistente: false, precompilato: precompilato as never,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
}

/** Le classi dei contenitori, dal menu fino alla pagina, che tagliano ciò che esce dai loro bordi. */
function cheTagliano(menu: Element): string[] {
    const trovati: string[] = [];
    for (let sopra = menu.parentElement; sopra && sopra !== document.body; sopra = sopra.parentElement) {
        if (/(^|\s)overflow(-[xy])?-(hidden|clip)(\s|$)/.test(sopra.className)) trovati.push(sopra.className);
    }
    return trovati;
}

describe('i menu dei saldi pregressi si aprono interi', () => {
    test('nessun contenitore taglia «Debiti pregressi» e «Crediti pregressi», e aperto quello dei crediti le cinque voci ci sono, con «A esaurimento»', async () => {
        await monta();
        const debiti = document.querySelector('[data-testid="pregresso-debiti"]')!;
        const crediti = document.querySelector('[data-testid="pregresso-crediti"]')!;
        expect(cheTagliano(debiti)).toEqual([]);
        expect(cheTagliano(crediti)).toEqual([]);

        crediti.querySelector('.vs__dropdown-toggle')!.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
        await flushPromises();
        expect([...crediti.querySelectorAll('.vs__dropdown-option')].map((v) => v.textContent!.trim())).toEqual([
            'Rata 0 separata (consigliata)', 'Prima rata', 'Una rata a scelta', 'Tutte le rate in parti uguali', 'A esaurimento',
        ]);
    });

    test('il piano dei soli saldi: nessun contenitore taglia «Metodo di distribuzione»', async () => {
        await monta({ origine: 'saldi', gestione_id: 35, nome: 'Saldi iniziali 2026', numero_rate: 1, metodo_distribuzione: 'prima_rata', totale: 126000 });
        const menu = document.querySelector('#metodo-distribuzione-saldi')!.closest('.v-select')!;
        expect(cheTagliano(menu)).toEqual([]);
    });

    test('la fascia grigia del titolo ha gli angoli del riquadro, che non li ritaglia più', async () => {
        await monta();
        const riquadro = document.querySelector('[data-testid="pregresso-crediti"]')!.closest('.rounded-xl')!;
        expect(riquadro.firstElementChild!.className).toContain('rounded-t-xl');
    });
});
