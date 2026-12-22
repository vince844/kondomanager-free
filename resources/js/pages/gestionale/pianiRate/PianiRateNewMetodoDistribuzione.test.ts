// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Caso: una gestione con saldi disponibili, moduli debiti e crediti separati.
 * Con vue-select e la correzione vSelectChiusoDopoLaScelta si fanno due scelte
 * col mouse, una scelta durante un nuovo rendering e una con la tastiera.
 * Coda 900: si confrontano i nomi dei menu, le rispettive schede di aiuto
 * e il menu del piano dei soli saldi.
 *
 * Le due guide che le elencano (`PianoRateGuide.vue`, `SaldiGuide.vue`) le chiamano allo stesso modo, lette nei sorgenti: la parte della Coda 900
 * che la PR 86 aveva tolto, rimessa con i nomi nuovi. Il piano dei soli saldi ha la sua «i» (U1 della revisione della PR 86).
 *
 * Cosa resta scoperto: coordinate, sovrapposizioni e apertura al passaggio
 * del mouse in un browser reale.
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import '@/lib/vSelectChiusoDopoLaScelta';

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));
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
    PageHeaderGuide: { template: '<div><slot /></div>' },
    PianoRateGuide: true,
    ScopertoWarning: true,
    DestinatariWarning: true,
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
            condominio: { id: 16, nome: 'Via roma' } as never, esercizio: { id: 41, nome: '2026' } as never,
            gestioni: [{ id: 35, nome: 'Ordinaria 2026', tipo: 'ordinaria', data_inizio: '2026-01-01' }] as never,
            // I saldi da distribuire ci sono: il riquadro con il menu si vede.
            saldoInfo: { saldo: 5000, applicabile: true, has_movimenti: true, is_primo_anno: false, motivo: '' }, anagraficheDisponibili: [], hasPianoEsistente: false, precompilato: precompilato as never,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
}

const form = () => (pagina!.vm as any).form;
function menu(segno: 'debiti' | 'crediti' = 'debiti'): HTMLElement {
    return pagina!.get('[data-testid="pregresso-' + segno + '"]').element as HTMLElement;
}
const mouse = (el: Element, tipo: string) => el.dispatchEvent(new MouseEvent(tipo, { bubbles: true, cancelable: true, button: 0 }));
const scelto = () => menu().querySelector('.vs__selected')?.textContent?.trim();

/** Apre il menu come il mouse (pressione sul campo) e sceglie la voce con pressione, rilascio e clic; `inMezzo` succede fra pressione e rilascio. */
async function scegliColMouse(voce: string, inMezzo: () => void = () => {}) {
    mouse(menu().querySelector('.vs__dropdown-toggle')!, 'mousedown');
    await flushPromises();
    const li = [...menu().querySelectorAll('.vs__dropdown-option')].find((x) => x.textContent?.trim() === voce);
    if (!li) throw new Error(`La voce «${voce}» non è nel menu aperto.`);
    mouse(li, 'mouseover');
    mouse(li, 'mousedown');
    inMezzo();
    await flushPromises();
    mouse(li, 'mouseup');
    mouse(li, 'click');
    await flushPromises();
}

describe('«Debiti pregressi»: la scelta con il mouse resta', () => {
    test('due scelte di seguito con il mouse: ognuna resta nel modulo e nel campo, e il menu si chiude', async () => {
        await monta();
        expect(form().pregresso.debiti.modo).toBe('rata_zero');

        await scegliColMouse('Prima rata');
        expect(form().pregresso.debiti.modo).toBe('prima_rata');
        expect(scelto()).toBe('Prima rata');
        expect(menu().querySelector('.vs__dropdown-menu')).toBeNull();

        await scegliColMouse('Tutte le rate in parti uguali');
        expect(form().pregresso.debiti.modo).toBe('tutte_rate');
        expect(scelto()).toBe('Tutte le rate in parti uguali');
        expect(menu().querySelector('.vs__dropdown-menu')).toBeNull();
    });

    test('con la pagina che si ridisegna fra la pressione e il rilascio (un errore che si toglie, il nome che cambia) la scelta resta', async () => {
        await monta();
        form().setError('pregresso.debiti.modo', 'Scegli il metodo');
        await flushPromises();

        await scegliColMouse('Prima rata', () => { form().nome = 'Saldi della successione'; });
        expect(form().pregresso.debiti.modo).toBe('prima_rata');
        expect(form().errors['pregresso.debiti.modo']).toBeUndefined();
        expect(scelto()).toBe('Prima rata');
    });

    test('controllo: con la tastiera (freccia giù e invio) la scelta resta, come a video', async () => {
        await monta();
        const campo = menu().querySelector('input.vs__search') as HTMLInputElement;
        campo.focus();
        await flushPromises();
        // jsdom non legge `keyCode` dalle opzioni dell'evento, e `vue-select` guarda quello: si mette a mano.
        const tasto = async (codice: number) => {
            const evento = new KeyboardEvent('keydown', { bubbles: true, cancelable: true });
            Object.defineProperty(evento, 'keyCode', { value: codice });
            campo.dispatchEvent(evento);
            await flushPromises();
        };
        const evidenziata = () => menu().querySelector('.vs__dropdown-option--highlight')?.textContent?.trim();
        // Freccia giù fino alla voce (dove parte l'evidenza dipende da `vue-select`), poi invio.
        for (let i = 0; i < 3 && evidenziata() !== 'Prima rata'; i++) await tasto(40);
        expect(evidenziata()).toBe('Prima rata');
        await tasto(13);

        expect(form().pregresso.debiti.modo).toBe('prima_rata');
        expect(scelto()).toBe('Prima rata');
    });
});

test('A esaurimento si trova solo nel menu dei crediti', async () => {
    await monta();
    expect(menu('debiti').textContent).toContain('Rata 0 separata (consigliata)');
    expect(menu('crediti').textContent).toContain('Rata 0 separata (consigliata)');

    mouse(menu('debiti').querySelector('.vs__dropdown-toggle')!, 'mousedown');
    await flushPromises();
    expect(menu('debiti').querySelector('.vs__dropdown-menu')?.textContent).not.toContain('A esaurimento');

    mouse(menu('crediti').querySelector('.vs__dropdown-toggle')!, 'mousedown');
    await flushPromises();
    expect(menu('crediti').querySelector('.vs__dropdown-menu')?.textContent).toContain('A esaurimento');
});

describe("i nomi delle voci corrispondono nei menu e nell'aiuto (Coda 900)", () => {
    const vociComuni = ['Rata 0 separata (consigliata)', 'Prima rata', 'Una rata a scelta', 'Tutte le rate in parti uguali'];
    const testi = (elementi: NodeListOf<Element>) => [...elementi].map(el => el.textContent?.trim());
    const apriMenu = async (el: Element) => {
        mouse(el.querySelector('.vs__dropdown-toggle')!, 'mousedown');
        await flushPromises();

        return testi(el.querySelectorAll('.vs__dropdown-option'));
    };

    test.each([
        { segno: 'debiti' as const, attese: vociComuni },
        { segno: 'crediti' as const, attese: [...vociComuni, 'A esaurimento'] },
    ])('$segno', async ({ segno, attese }) => {
        await monta();
        const el = menu(segno);
        expect(await apriMenu(el)).toEqual(attese);
        await pagina!.get('[data-testid="aiuto-pregresso-' + segno + '"]').trigger('click');
        await vi.waitFor(() => {
            expect(testi(document.body.querySelectorAll('[data-testid="suggerimento"] strong'))).toEqual(attese);
        });
    });

    test('il piano dei soli saldi conserva le tre voci esistenti, e la sua «i» le chiama allo stesso modo', async () => {
        await monta({ origine: 'saldi', gestione_id: 35, nome: 'Saldi 2025', numero_rate: 1, metodo_distribuzione: 'prima_rata', totale: 5000 });
        const el = pagina!.get('#metodo-distribuzione-saldi').element.closest('.v-select')!;
        expect(await apriMenu(el)).toEqual(['Crea rata separata (Rata 0 - Consigliata)', 'Somma alla prima rata', 'Spalma su tutte le rate']);
        await pagina!.get('[data-testid="aiuto-metodo-distribuzione"]').trigger('click');
        await vi.waitFor(() => {
            expect(testi(document.body.querySelectorAll('[data-testid="suggerimento"] strong'))).toEqual(['Crea rata separata (Rata 0)', 'Somma alla prima rata', 'Spalma su tutte le rate']);
        });
    });

    const sorgente = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
    test.each(['resources/js/components/guides/PianoRateGuide.vue', 'resources/js/components/guides/SaldiGuide.vue'])('la guida %s usa i nomi dei menu', (file) => {
        const guida = sorgente(file);

        for (const nome of ['Debiti pregressi', 'Crediti pregressi', 'Rata 0 separata (consigliata)', 'Prima rata', 'Una rata a scelta', 'Tutte le rate in parti uguali',
            'A esaurimento']) expect(guida).toContain(nome);
        // Il piano dei soli saldi, con i nomi del suo menu.
        expect(guida).toContain('«Metodo di distribuzione», con i nomi di prima: «Crea rata separata (Rata 0)», «Somma alla prima rata» e «Spalma su tutte le rate».');
        expect(guida).not.toMatch(/Sommato alla prima rata|Spalmato su tutte le rate|Aggiungi alla prima rata|Spalma su tutte le rate<\/strong>|Somma alla prima rata<\/strong>/);
    });
});
