// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I ritocchi della revisione della PR 86 sul passo «Saldi Pregressi» di «Nuovo piano rate».
 *
 * Caso: una gestione con € 50,00 di saldi da distribuire e un calendario di tre rate (31/01, 28/02 e 31/03/2027).
 * - U2: si sceglie «Una rata a scelta» per i debiti; la rata non c'è ancora e nessun errore compare. «Salva piano rate» resta cliccabile:
 *   cliccato, il piano non parte, l'errore si legge sotto il menu della rata e il menu viene portato sotto gli occhi. Scelta la rata 3, l'errore
 *   sparisce. Se la rata scelta era la 5 e il calendario ne ha tre, l'errore compare subito.
 * - B1 dello scettico della tappa: mentre il calendario si ricalcola (una data cambiata) la rata 3 scelta non si giudica, e «Salva» in quel momento non
 *   lascia l'errore appeso.
 * - U3: la «i» dei debiti ha un esempio con le cifre, come quella dei crediti.
 * - U4: negli esempi «€» non va a capo dalla cifra (spazio fisso).
 * - La descrizione del passo dice le due scelte con i nomi dei menu.
 *
 * Cosa resta scoperto: dove finisce la pagina dopo lo scorrimento in un browser vero (si guarda a video).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import '@/lib/vSelectChiusoDopoLaScelta';

const DATE = ['2027-01-31', '2027-02-28', '2027-03-31'];
const axios = vi.hoisted(() => ({
    get: vi.fn(async () => ({ data: [] })),
    post: vi.fn(async () => ({ data: { date: ['2027-01-31', '2027-02-28', '2027-03-31'], preventivo_cents: 0 } })),
}));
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
    // Le schede dei passi in testa alla pagina, con la loro descrizione.
    PageHeaderGuide: { props: ['guides'], template: '<div><p v-for="g in guides" :key="g.title" data-testid="passo">{{ g.title }}: {{ g.description }}</p><slot /></div>' },
    PianoRateGuide: true,
    ScopertoWarning: true,
    DestinatariWarning: true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
};

let pagina: VueWrapper | null = null;
const scorri = vi.fn();
beforeEach(() => {
    vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
    (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = scorri;
    scorri.mockClear();
});
afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
    delete (Element.prototype as unknown as { scrollIntoView?: unknown }).scrollIntoView;
});

async function monta() {
    pagina = mount(PianiRateNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 16, nome: 'Via roma' } as never, esercizio: { id: 41, nome: '2026' } as never,
            gestioni: [{ id: 35, nome: 'Ordinaria 2026', tipo: 'ordinaria', data_inizio: '2026-01-01' }] as never,
            saldoInfo: { saldo: 5000, applicabile: true, has_movimenti: true, is_primo_anno: false, motivo: '' }, anagraficheDisponibili: [], hasPianoEsistente: false, precompilato: null,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
}

const form = () => (pagina!.vm as any).form;
const el = (testid: string) => document.body.querySelector(`[data-testid="${testid}"]`) as HTMLElement | null;
const mouse = (nodo: Element, tipo: string) => nodo.dispatchEvent(new MouseEvent(tipo, { bubbles: true, cancelable: true, button: 0 }));
/** Un errore di `InputError` si vede quando ha un testo e il suo riquadro non è nascosto (`v-show`). */
const erroreVisibile = (testid: string) => {
    const nodo = el(testid);
    return nodo && nodo.style.display !== 'none' ? (nodo.textContent ?? '').trim() : '';
};

async function scegli(testid: string, voce: string) {
    const menu = el(testid)!;
    mouse(menu.querySelector('.vs__dropdown-toggle')!, 'mousedown');
    await flushPromises();
    const li = [...menu.querySelectorAll('.vs__dropdown-option')].find((x) => x.textContent?.trim() === voce);
    if (!li) throw new Error(`La voce «${voce}» non è nel menu ${testid}.`);
    mouse(li, 'mouseover');
    mouse(li, 'mousedown');
    mouse(li, 'mouseup');
    mouse(li, 'click');
    await flushPromises();
}

/** La gestione e tre rate; il calendario arriva dal server dopo un attimo (250 ms): si aspetta che il menu della rata abbia le tre scadenze. */
async function calendarioPronto() {
    form().gestione_id = 35;
    form().numero_rate = 3;
    await flushPromises();
    await vi.waitFor(() => expect((pagina!.vm as any).opzioniRataPregresso.length).toBe(DATE.length), { timeout: 2000 });
}

describe('U2: «Una rata a scelta» senza la rata', () => {
    test('appena scelta nessun errore e «Salva» cliccabile; al clic il piano non parte, l\'errore si legge e il menu della rata viene mostrato', async () => {
        await monta();
        await calendarioPronto();
        await scegli('pregresso-debiti', 'Una rata a scelta');
        expect(form().pregresso.debiti.modo).toBe('rata');
        expect(form().pregresso.debiti.rata).toBeNull();

        expect(erroreVisibile('errore-pregresso-rata-debiti')).toBe('');
        const salva = document.body.querySelector('button[type="submit"]') as HTMLButtonElement;
        expect(salva.disabled).toBe(false);

        await pagina!.get('#pianoRateForm').trigger('submit');
        await flushPromises();
        expect(form().errors['pregresso.debiti.rata']).toBe('Scegli una rata con una scadenza nel calendario del piano.');
        expect(erroreVisibile('errore-pregresso-rata-debiti')).toBe('Scegli una rata con una scadenza nel calendario del piano.');
        expect(scorri).toHaveBeenCalledTimes(1);
        expect((scorri.mock.contexts[0] as HTMLElement).id).toBe('pregresso-rata-debiti');

        await scegli('pregresso-rata-debiti', 'Rata 3 · 31/03/2027');
        expect(form().pregresso.debiti.rata).toBe(3);
        expect(form().errors['pregresso.debiti.rata']).toBeUndefined();
        expect(erroreVisibile('errore-pregresso-rata-debiti')).toBe('');
    });

    test('la rata scelta (la 5) non è più nel calendario di tre rate: l\'errore compare subito, senza aspettare «Salva»', async () => {
        await monta();
        await calendarioPronto();
        await scegli('pregresso-crediti', 'Una rata a scelta');
        form().pregresso.crediti.rata = 5;
        await flushPromises();

        expect(erroreVisibile('errore-pregresso-rata-crediti')).toBe('Scegli una rata con una scadenza nel calendario del piano.');
    });
});

describe('B1 dello scettico: il calendario che si ricalcola', () => {
    test('scelta la rata 3, si cambia la prima scadenza: mentre il calendario torna nessun errore, nemmeno con «Salva» in quel momento, e la rata resta', async () => {
        await monta();
        await calendarioPronto();
        await scegli('pregresso-debiti', 'Una rata a scelta');
        await scegli('pregresso-rata-debiti', 'Rata 3 · 31/03/2027');
        // Il piano non parte davvero: si guarda solo che cosa scrive la pagina.
        form().transform = vi.fn(() => ({ post: vi.fn() }));

        form().data_prima_scadenza = '2027-01-10';
        await flushPromises();
        expect((pagina!.vm as any).attesaScadenze).toBe(true);
        expect(erroreVisibile('errore-pregresso-rata-debiti')).toBe('');

        await pagina!.get('#pianoRateForm').trigger('submit');
        await flushPromises();
        expect(form().errors['pregresso.debiti.rata']).toBeUndefined();

        await vi.waitFor(() => expect((pagina!.vm as any).attesaScadenze).toBe(false), { timeout: 2000 });
        await flushPromises();
        expect(form().pregresso.debiti.rata).toBe(3);
        expect(erroreVisibile('errore-pregresso-rata-debiti')).toBe('');
    });
});

describe('U3 e U4: gli esempi nella «i»', () => {
    const esempio = async (segno: 'debiti' | 'crediti') => {
        await pagina!.get(`[data-testid="aiuto-pregresso-${segno}"]`).trigger('click');
        let testo = '';
        await vi.waitFor(() => {
            testo = el(`esempio-pregresso-${segno}`)?.textContent ?? '';
            expect(testo).not.toBe('');
        });
        return testo.replace(/[ \t\n]+/g, ' ').trim();
    };

    test('la «i» dei debiti ha l\'esempio con le cifre di ogni scelta, e «€» resta attaccato alla cifra', async () => {
        await monta();
        const testo = await esempio('debiti');

        expect(testo).toBe('Con tre rate da € 300,00 e € 150,00 di debito: «Prima rata» dà € 450,00 · € 300,00 · € 300,00; '
            + '«Una rata a scelta», la rata 3, € 300,00 · € 300,00 · € 450,00; «Tutte le rate in parti uguali» € 350,00 · € 350,00 · € 350,00.');
    });

    test('nell\'esempio dei crediti nessun «€» è seguito da uno spazio che va a capo', async () => {
        await monta();
        const testo = await esempio('crediti');

        expect(testo).toContain('Con «A esaurimento» tre rate da € 300,00 e € 400,00 di credito danno € 0,00 · € 200,00 · € 300,00');
        expect(testo).not.toMatch(/€ /);
    });
});

test('la descrizione del passo «Saldi Pregressi» dice dove possono andare debiti e crediti', async () => {
    await monta();
    const passi = [...document.body.querySelectorAll('[data-testid="passo"]')].map((p) => p.textContent?.trim());

    expect(passi).toContain('Saldi Pregressi: Scegli dove vanno i debiti e i crediti degli anni prima: in una Rata 0 separata o dentro le rate del nuovo piano.');
});
