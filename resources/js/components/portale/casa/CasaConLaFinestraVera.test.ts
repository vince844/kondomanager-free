// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Ho fatto il bonifico» dalla Casa, con la finestra vera (compito 1, fase 3).
 *
 * Sta qui, accanto ai componenti della Casa, perché la fase 3 la lanci con i suoi test. Niente è sostituito tranne il
 * telaio, Chart.js (che nel documento di prova non disegna) e il router di Inertia: la pagina `portale/Casa.vue`, la card e
 * la finestra della rata (`EventDetailsDialog.vue`, con il suo `Dialog` della libreria, che scrive nel documento) sono
 * quelli veri. È la prova che dalla Casa si arriva alla stessa finestra dell'agenda e di «La mia posizione», e che la
 * segnalazione parte per la stessa rotta con l'id del promemoria:
 *
 *   router.post(route('user.eventi.report_payment', <id del promemoria>), {}, …)
 *
 * Anche con il promemoria di Mario, salvato da una versione precedente (senza `importo_versato` né `da_compensare`).
 *
 * L'ultima prova è una guardia sui dati di prova (ogni promemoria della Casa si apre nella finestra di oggi, con un pulsante
 * per segnalare): è verde anche prima del codice del compito, e deve restarlo.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { casaDelCaso, promemoriaDellaCasa } from '@/lib/portale/casiDiProva';

const post = vi.fn();
const get = vi.fn();
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href', 'prefetch', 'method', 'as'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } } }, url: '/user/dashboard' }),
    router: { post, get },
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({ default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' } }));
vi.mock('vue-chartjs', async () => {
    const { defineComponent, h } = await import('vue');
    const finto = defineComponent({ props: ['data', 'options'], setup: () => () => h('canvas') });

    return { Bar: finto, Line: finto };
});
const rotta = (nome?: string, parametro?: unknown) =>
    nome === undefined ? { has: () => true, current: () => false } : parametro === undefined || typeof parametro === 'object' ? `/${nome}` : `/${nome}/${parametro}`;
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

// La pagina si carica nella prova che la usa: l'ultima prova, una guardia sui dati, non ne ha bisogno, e deve poter girare
// anche prima che la pagina ci sia (un percorso scritto per esteso nell'import fermerebbe tutto il file).
const PAGINA = '../../../pages/portale/Casa.vue';
const laCasa = async () => (await import(/* @vite-ignore */ PAGINA)).default;
const EventDetailsDialog = (await import('@/components/eventi/EventDetailsDialog.vue')).default;

let montato: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 40));
    await flushPromises();
};
async function monta(caso: string) {
    montato = mount(await laCasa(), { props: casaDelCaso(caso) as never, global: { mocks: { route: rotta } }, attachTo: document.body });
    await aspetta();
}
async function premi(cosa: string) {
    const pulsante = document.body.querySelector(`[data-da-fare="${cosa}"] button[data-azione-da-fare]`) as HTMLButtonElement | null;
    expect(pulsante, `la cosa ${cosa} non ha il pulsante che apre la finestra`).not.toBeNull();
    pulsante!.click();
    await aspetta();
}

const SPAZIO_FISSO = String.fromCharCode(160);
const normalizza = (t: string | null | undefined) => (t ?? '').split(SPAZIO_FISSO).join(' ').replace(/\s+/g, ' ').trim();
const testo = () => normalizza(document.body.textContent);
const pulsante = (frammento: string) => [...document.body.querySelectorAll('button')].find((b) => normalizza(b.textContent).includes(frammento));

afterEach(() => {
    montato?.unmount();
    montato = null;
    document.body.innerHTML = '';
    post.mockClear();
    get.mockClear();
});

describe('dalla Casa alla finestra della rata di oggi (le voci di prima, con un promemoria)', () => {
    const collegamento = () => document.body.querySelector('a[data-azione="ho-fatto-il-bonifico"]');

    test('la rata di Mario: si apre la finestra con il titolo e la cifra, e il collegamento «Ho fatto il bonifico» porta a «La mia posizione»; niente parte per il server', async () => {
        await monta('con_assemblea');
        expect(testo()).not.toContain('Scadenza rata 4 - Preventivo 2026');

        await premi('rata-990604');

        expect(testo()).toContain('Scadenza rata 4 - Preventivo 2026');
        expect(testo()).toMatch(/Totale da versare\s*€ 312,00/);
        expect(collegamento()?.textContent?.trim()).toBe('portale.rate.segnala');
        expect(pulsante("Ho pagato l'intera rata tramite bonifico")).toBeUndefined();
        expect(post).not.toHaveBeenCalled();
    });

    test('con un credito a inizio gestione la finestra non offre più di usarlo: lo toglie il server', async () => {
        await monta('in_regola');
        await premi('rata-990104');

        expect(testo()).not.toContain('Il tuo Salvadanaio');
        expect(pulsante('Ho pagato la differenza')).toBeUndefined();
        expect(collegamento()).not.toBeNull();
    });

    test('una segnalazione non accolta si rifà dal collegamento «Segnala di nuovo»', async () => {
        await monta('scaduto');
        await premi('rata-990203');

        expect(testo()).toContain('portale.rate.segnalazione_da_rivedere');
        expect(collegamento()?.textContent?.trim()).toBe('portale.rate.invia_di_nuovo');
        expect(post).not.toHaveBeenCalled();
    });
});

describe('dalla Casa alla finestra del bonifico: una voce con il suo collegamento', () => {
    test('«Ho fatto il bonifico» di una voce del server è un collegamento a «La mia posizione» con `?bonifico=<chiave>`, non un pulsante che apre una finestra', async () => {
        const casa = casaDelCaso('con_assemblea');
        const cosa = casa.da_fare[0];
        expect(cosa).toBeDefined();
        cosa.azioni = [{ etichetta: 'portale.rate.segnala', principale: true, href: '/user.posizione?condominio=6&bonifico=palazzo', promemoria: null } as never];
        montato = mount(await laCasa(), { props: casa as never, global: { mocks: { route: rotta } }, attachTo: document.body });
        await aspetta();

        const link = document.body.querySelector(`[data-da-fare="${cosa.id}"] a[data-azione-da-fare]`);
        expect(link?.getAttribute('href')).toBe('/user.posizione?condominio=6&bonifico=palazzo');
        expect(document.body.querySelector(`[data-da-fare="${cosa.id}"] button[data-azione-da-fare]`)).toBeNull();
    });
});

describe('i promemoria della Casa hanno la forma che la finestra di oggi legge', () => {
    test('ogni cosa da fare con un promemoria apre la finestra con un pulsante per segnalare', async () => {
        const visti = new Set<number>();
        for (const caso of ['in_regola', 'scaduto', 'senza_conto', 'con_assemblea']) {
            for (const { promemoria } of promemoriaDellaCasa(caso)) {
                if (visti.has(promemoria.id)) {
                    continue;
                }
                visti.add(promemoria.id);
                const finestra = mount(EventDetailsDialog, { props: { isOpen: true, evento: promemoria }, attachTo: document.body });
                await aspetta();

                expect(testo(), `il promemoria ${promemoria.id}`).toContain(promemoria.title);
                expect([...document.body.querySelectorAll('button')].some((b) => /Ho pagato|portale\.rate\.invia_di_nuovo/.test(normalizza(b.textContent))), `il promemoria ${promemoria.id}`).toBe(true);

                finestra.unmount();
                document.body.innerHTML = '';
            }
        }
        expect(visti.size).toBeGreaterThanOrEqual(6);
    }, 20000);
});
