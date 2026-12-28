// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Riaprire un punto dell'ordine del giorno non gli cambia la tabella (Coda 1395): in sala i millesimi si contano con la tabella salvata nel punto, quindi un
 * punto aperto per correggere una parola deve salvarsi con la tabella che aveva. In Via Roma 12:
 *
 * - il punto 2 è «Solo la scala B», il punto 3 è di tutto il condominio con la tabella «Box»: aperto il 2, chiuso, aperto il 3 e salvato, il 3 tiene «Box»;
 * - un punto della scala B con «Proprietà» scelta a mano, invece di «Scala B» che ha tutte e sole le sue unità: aperto e salvato, tiene «Proprietà»;
 * - un punto della scala B ancora senza tabella resta senza, e la finestra continua a dire «Scegli la tabella»;
 * - cambiare «Per chi» a mano propone ancora la tabella della scala, e tornando a «Tutto il condominio» quella dell'assemblea.
 *
 * La finestra resta montata fra un punto e l'altro, come nella pagina: il difetto passava da lì. Che cosa non copre: il conto dei voti in sala, che legge la
 * tabella del punto (`FotografiaDellaSeduta`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n, hasPermission: () => true }) }));
const inertia = vi.hoisted(() => ({ post: vi.fn(), patch: vi.fn() }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({ ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post: inertia.post, patch: inertia.patch, put: inertia.patch, delete: vi.fn(), reload: vi.fn() } }));
vi.mock('vue-select', () => ({ default: { name: 'VSelect', props: ['modelValue', 'options'], emits: ['update:modelValue'], template: '<div class="v-select-finto" />' } }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Finestra = (await import('./FinestraDelPunto.vue')).default;
const controllo = (conQuota: number, unita: number) => ({ frase: `${conQuota} unità su ${unita}`, copre: conQuota === unita, esatta: conQuota === unita, con_quota: conQuota, unita });
const scelte = { tipi: [], perimetri: [], modalita: [], materie: [{ valore: 'lavori', nome: 'Lavori' }], maggioranze: [], esiti: [], a_chi: [], unita: 26,
    palazzine: [], scale: [{ id: 2, nome: 'B', palazzina_id: null, unita: 10 }],
    tabelle: [
        { id: 5, nome: 'Box', unita: 8, controlli: { condominio: controllo(8, 26), 'scala:2': controllo(3, 10) } },
        { id: 6, nome: 'Proprietà', unita: 26, controlli: { condominio: controllo(26, 26), 'scala:2': { ...controllo(10, 10), esatta: false } } },
        { id: 7, nome: 'Scala B', unita: 10, controlli: { condominio: controllo(10, 26), 'scala:2': controllo(10, 10) } },
    ],
    maggioranze_proposte: {} };
const punto = (extra: Record<string, unknown>) => ({
    id: 9, numero: 3, testo: 'Pavimentazione dei box', testo_pubblico: null, materia: 'lavori', materia_parola: 'Lavori', maggioranza: 'ordinaria', maggioranza_parola: null,
    maggioranza_libera: null, avviso: null, amministrazione: 'ordinaria', conduttore: null, conduttore_parola: null, ambito: 'condominio', palazzina_id: null, scala_id: null,
    perimetro_parola: null, tabella_id: null, tabella_nome: null, tabella_controllo: null, esercizio_id: null, importo: null, dati: null, fonte: 'a_mano', chiave_fonte: null,
    da_memo: false, delibere: [], ...extra,
});
const dellaScalaB = punto({ id: 8, numero: 2, testo: 'Tinteggiatura della scala B', ambito: 'scala', scala_id: 2, tabella_id: 7, tabella_nome: 'Scala B' });
const deiBox = punto({ tabella_id: 5, tabella_nome: 'Box' });

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; inertia.post.mockReset(); inertia.patch.mockReset(); document.body.innerHTML = ''; });
/** La finestra montata chiusa, come nella pagina dell'assemblea. */
async function montata() {
    w = mount(Finestra, { attachTo: document.body, props: { open: false, condominioId: 3, condominioNome: 'Via Roma 12', assembleaId: 7,
        assembleaNome: 'Assemblea ordinaria del 15/12/2026', tabellaDellAssemblea: 'Proprietà', punto: null, scelte } as never });
    await flushPromises();
}
async function apri(p: Record<string, unknown>) {
    await w!.setProps({ punto: p, open: true } as never);
    await flushPromises();
}
async function chiudi() {
    await w!.setProps({ open: false } as never);
    await flushPromises();
}
const adesso = () => (document.body.querySelector('[data-testid="adesso-punto"]')?.textContent ?? '').replace(/\s+/g, ' ').trim();
/** Un menu della finestra, che cambia come con un clic. */
const menu = (testid: string) => w!.findAllComponents({ name: 'VSelect' }).find((m) => m.attributes('data-testid') === testid)!;
const tabella = () => menu('con-quale-tabella').props('modelValue');
/** Ciò che parte con «Salva». */
async function salvata() {
    const pulsante = [...document.body.querySelectorAll('button')].find((b) => /^Salva/.test((b.textContent ?? '').trim())) as HTMLButtonElement;
    pulsante.click();
    await flushPromises();
    const chiamate = [...inertia.patch.mock.calls, ...inertia.post.mock.calls];
    expect(chiamate).toHaveLength(1);

    return chiamate[0][1].tabella_id;
}

describe('riaprire un punto non gli cambia la tabella (Coda 1395)', () => {
    test('aperto il punto della scala B e chiuso, il punto dei box riaperto e salvato tiene «Box»', async () => {
        await montata();
        await apri(dellaScalaB);
        await chiudi();
        await apri(deiBox);
        expect(tabella()).toBe('5');
        expect(adesso()).toBe('Adesso: il punto è di tutto il condominio, con la tabella «Box».');
        expect(await salvata()).toBe(5);
    });

    test('il punto della scala B con «Proprietà» scelta a mano, aperto e salvato, tiene «Proprietà»', async () => {
        await montata();
        await apri(punto({ ...dellaScalaB, tabella_id: 6, tabella_nome: 'Proprietà' }));
        expect(tabella()).toBe('6');
        expect(await salvata()).toBe(6);
    });

    test('il punto della scala B senza tabella resta senza: la sceglie l\'amministratore', async () => {
        await montata();
        await apri(punto({ ...dellaScalaB, tabella_id: null, tabella_nome: null }));
        expect(tabella()).toBeNull();
        expect(await salvata()).toBeNull();
    });

    test('cambiare «Per chi» a mano propone ancora la tabella della scala, e tornando indietro quella dell\'assemblea', async () => {
        await montata();
        await apri(deiBox);
        menu('per-chi').vm.$emit('update:modelValue', 'scala:2');
        await flushPromises();
        expect(tabella()).toBe('7');
        menu('per-chi').vm.$emit('update:modelValue', 'condominio');
        await flushPromises();
        expect(tabella()).toBeNull();
    });
});
