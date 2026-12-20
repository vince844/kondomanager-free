// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le categorie dell'archivio a card (decisioni 927 e 933).
 *
 * - «Nuova categoria» chiede «Crea documenti archivio»; «Modifica» ed «Elimina» i loro permessi, come la policy.
 * - Il nome e «N documenti» aprono l'archivio filtrato su quella categoria; «Nessun documento» non porta da nessuna parte.
 * - «Elimina» chiede conferma solo se niente usa la categoria; altrimenti la finestra dice chi la usa: i documenti
 *   dell'archivio per nome, gli allegati con il loro numero, «Fatture» con la sua ragione.
 *
 * Le regole vere sono nel server (`CategorieArchivioPermessiEConteggiTest.php`): qui si guarda che cosa la pagina mostra.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick, ref } from 'vue';
import { router } from '@inertiajs/vue3';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));
const tabella = vi.hoisted(() => ({ filtra: vi.fn(), vai: vi.fn(), suPaginazione: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/admin/categorie',
        props: {
            flash: {},
            auth: { user: { id: 1, get roles() { return chiGuarda.ruoli; }, get permissions() { return chiGuarda.permessi; } } },
        },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, n: number, sostituzioni: Record<string, string>) => `${chiave}|${n}|${sostituzioni?.nome ?? ''}`,
}));
vi.mock('@/composables/useTabellaServer', () => ({
    useTabellaServer: () => ({ inCorso: ref(false), filtriAttivi: () => ({}), righePerPagina: () => 25, ...tabella }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}${parametri ? `?${Object.entries(parametri).map(([k, v]) => `${k}=${Array.isArray(v) ? v.join(',') : v}`).join('&')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const CategorieList = (await import('./CategorieList.vue')).default;

const TUTTI = ['Accesso pannello amministratore', 'Visualizza documenti archivio', 'Crea documenti archivio', 'Modifica documenti archivio',
    'Elimina documenti archvio'];
const LETTURA = ['Accesso pannello amministratore', 'Visualizza documenti archivio'];

function come(permessi: string[]) {
    chiGuarda.ruoli = ['collaboratore'];
    chiGuarda.permessi = permessi;
}

beforeEach(() => {
    come(TUTTI);
    tabella.filtra.mockClear();
    tabella.vai.mockClear();
    vi.mocked(router.delete).mockClear();
});

const passa = { template: '<div><slot /></div>' };
const finestra = { props: ['open'], template: '<div v-if="open"><slot /></div>' };

const categoria = (id: number, name: string, extra: Record<string, unknown> = {}) => ({
    id, name, description: `Per la prova di ${name}`, documenti_count: 0, allegati_count: 0, del_programma: false, documenti: [], ...extra,
});

function monta(props: Record<string, unknown> = {}) {
    return mount(CategorieList as never, {
        props: {
            categorie: [
                categoria(3, 'Verbali', { documenti_count: 2, documenti: [{ id: 201, name: 'Verbale di ottobre' }, { id: 202, name: 'Verbale di novembre' }] }),
                categoria(5, 'Regolamenti'),
                categoria(8, 'Fatture', { allegati_count: 38, del_programma: true }),
                categoria(9, 'Contratti', { allegati_count: 1 }),
            ],
            tutte_le_categorie: [
                { id: 9, name: 'Contratti' }, { id: 8, name: 'Fatture' }, { id: 5, name: 'Regolamenti' }, { id: 3, name: 'Verbali' },
                { id: 11, name: 'Bilanci' }, { id: 12, name: 'Assicurazioni' },
            ],
            meta: { current_page: 1, per_page: 25, last_page: 1, total: 4 },
            filters: {},
            sort: null,
            direction: null,
            ...props,
        } as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                MenuFiltroSelect: { props: ['modelValue', 'options'], template: '<div data-ordine :data-valore="modelValue" />' },
                BarraPaginazioneElenco: true,
                GuidaDocumentiStudio: true,
                StoriaDellaScheda: { template: '<button data-testid="pulsante-storia">Storia</button>' },
                FinestraCategoriaDocumento: { props: ['open', 'categoria'], template: '<div v-if="open" data-finestra-categoria>{{ categoria ? categoria.name : "nuova" }}</div>' },
                Dialog: finestra,
                DialogContent: passa, DialogHeader: passa, DialogTitle: passa, DialogDescription: passa,
                ConfirmDialog: {
                    props: ['modelValue', 'title', 'description', 'cancelText'],
                    template: '<div v-if="modelValue" data-conferma :data-descrizione="description" :data-annulla="cancelText">{{ title }}</div>',
                },
                // La finestra ha le sue prove (`FinestraCategoriaBloccata.test.ts`): qui conta che cosa le passa la pagina e che cosa fa dopo.
                FinestraCategoriaBloccata: {
                    props: ['open', 'categoria', 'categorie', 'puoSpostare'],
                    emits: ['spostati', 'update:open'],
                    template:
                        '<div v-if="open" data-finestra-bloccata :data-categoria="categoria?.name" :data-documenti="categoria?.documenti_count" :data-tutte="categorie.length" :data-puo-spostare="String(puoSpostare)"><button data-finti-spostati @click="$emit(\'spostati\')" /></div>',
                },
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuTrigger: passa,
                DropdownMenuContent: passa,
                DropdownMenuSeparator: true,
                DropdownMenuItem: { template: '<div class="voce" @click="$emit(\'click\')"><slot /></div>' },
            },
        },
    });
}

const card = (pagina: ReturnType<typeof monta>, id: number) => pagina.find(`[data-categoria-card="${id}"]`);

describe('Categorie dell\'archivio — la barra in alto', () => {
    test('«‹ Documenti», «Nuova categoria», «Storia» e «Guida», ultima', () => {
        const pagina = monta();
        expect(pagina.find('[data-azione="torna-documenti"]').attributes('href')).toBe('/admin.documenti.index');
        const azioni = pagina.findAll('[data-testid="pulsante-storia"], [data-azione="nuova-categoria"], [data-azione="guida"]');
        expect(azioni.map((a) => a.attributes('data-testid') ?? a.attributes('data-azione'))).toEqual(['nuova-categoria', 'pulsante-storia', 'guida']);
    });

    test('in sola lettura niente «Nuova categoria» e niente menu «…»', () => {
        come(LETTURA);
        const pagina = monta();
        expect(pagina.find('[data-azione="nuova-categoria"]').exists()).toBe(false);
        expect(pagina.find('[data-azione="menu-categoria"]').exists()).toBe(false);
    });

    test('«Nuova categoria» apre la finestra vuota', async () => {
        const pagina = monta();
        await pagina.find('[data-azione="nuova-categoria"]').trigger('click');
        expect(pagina.find('[data-finestra-categoria]').text()).toBe('nuova');
    });
});

describe('Categorie dell\'archivio — una categoria', () => {
    test('il nome e «2 documenti» aprono l\'archivio filtrato; «Nessun documento» non è un collegamento', () => {
        const pagina = monta();
        expect(card(pagina, 3).find('[data-nome-categoria]').attributes('href')).toBe('/admin.documenti.index?category_id=3');
        const conteggio = card(pagina, 3).find('[data-conteggio-documenti-categoria] a');
        expect(conteggio.text()).toBe('2 documenti');
        expect(conteggio.attributes('href')).toBe('/admin.documenti.index?category_id=3');
        expect(card(pagina, 5).find('[data-conteggio-documenti-categoria] a').exists()).toBe(false);
        expect(card(pagina, 5).find('[data-conteggio-documenti-categoria]').text()).toBe('Nessun documento');
    });

    test('il menu: «Modifica» apre la finestra con la categoria; con il solo «Elimina» c\'è solo «Elimina»', async () => {
        const pagina = monta();
        expect(card(pagina, 5).findAll('.voce').map((v) => v.text())).toEqual(['Modifica', 'Elimina']);
        await card(pagina, 5).find('[data-azione-menu="modifica"]').trigger('click');
        expect(pagina.find('[data-finestra-categoria]').text()).toBe('Regolamenti');

        come([...LETTURA, 'Elimina documenti archvio']);
        expect(card(monta(), 5).findAll('.voce').map((v) => v.text())).toEqual(['Elimina']);
    });
});

describe('Categorie dell\'archivio — Elimina', () => {
    test('una categoria che nessuno usa: la conferma con il nome, poi la richiesta', async () => {
        const pagina = monta();
        await card(pagina, 5).find('[data-azione-menu="elimina"]').trigger('click');
        await nextTick();
        expect(pagina.find('[data-conferma]').text()).toBe('Eliminare la categoria «Regolamenti»?');
        expect(pagina.find('[data-finestra-bloccata]').exists()).toBe(false);
    });

    test('una categoria con documenti: niente conferma, la finestra con la categoria e tutte le categorie per «Sposta in»', async () => {
        const pagina = monta();
        await card(pagina, 3).find('[data-azione-menu="elimina"]').trigger('click');
        await nextTick();
        expect(pagina.find('[data-conferma]').exists()).toBe(false);
        const bloccata = pagina.find('[data-finestra-bloccata]');
        expect(bloccata.attributes('data-categoria')).toBe('Verbali');
        expect(bloccata.attributes('data-tutte')).toBe('6');
        expect(bloccata.attributes('data-puo-spostare')).toBe('true');
    });

    test('una categoria usata solo da un allegato, e «Fatture»: la stessa finestra', async () => {
        const pagina = monta();
        await card(pagina, 9).find('[data-azione-menu="elimina"]').trigger('click');
        await nextTick();
        expect(pagina.find('[data-finestra-bloccata]').attributes('data-categoria')).toBe('Contratti');
        expect(pagina.find('[data-conferma]').exists()).toBe(false);
    });

    test('con il solo «Elimina» la finestra non sposta: dice chi la usa', async () => {
        come([...LETTURA, 'Elimina documenti archvio']);
        const pagina = monta();
        await card(pagina, 3).find('[data-azione-menu="elimina"]').trigger('click');
        await nextTick();
        expect(pagina.find('[data-finestra-bloccata]').attributes('data-puo-spostare')).toBe('false');
    });

    test('spostato qualcosa ma non tutto: la finestra resta, con i numeri nuovi, e niente conferma', async () => {
        const pagina = monta();
        await card(pagina, 3).find('[data-azione-menu="elimina"]').trigger('click');
        await nextTick();
        await pagina.setProps({ categorie: [categoria(3, 'Verbali', { documenti_count: 1, documenti: [{ id: 202, name: 'Verbale di novembre' }] })] } as never);
        await pagina.find('[data-finti-spostati]').trigger('click');
        await nextTick();
        expect(pagina.find('[data-finestra-bloccata]').attributes('data-documenti')).toBe('1');
        expect(pagina.find('[data-conferma]').exists()).toBe(false);
    });

    test('spostato tutto: la finestra lascia il posto alla conferma, «ora nessuno la usa», con «Tienila»; poi la richiesta', async () => {
        const pagina = monta();
        await card(pagina, 3).find('[data-azione-menu="elimina"]').trigger('click');
        await nextTick();
        await pagina.setProps({ categorie: [categoria(3, 'Verbali'), categoria(5, 'Regolamenti')] } as never);
        await pagina.find('[data-finti-spostati]').trigger('click');
        await nextTick();
        expect(pagina.find('[data-finestra-bloccata]').exists()).toBe(false);
        const conferma = pagina.find('[data-conferma]');
        expect(conferma.text()).toBe('Eliminare la categoria «Verbali»?');
        expect(conferma.attributes('data-descrizione')).toContain('Ora nessun documento la usa');
        expect(conferma.attributes('data-annulla')).toBe('Tienila');
    });

    test('la conferma di sempre dice «Annulla»', async () => {
        const pagina = monta();
        await card(pagina, 5).find('[data-azione-menu="elimina"]').trigger('click');
        await nextTick();
        expect(pagina.find('[data-conferma]').attributes('data-annulla')).toBe('Annulla');
        expect(pagina.find('[data-conferma]').attributes('data-descrizione')).toContain('Nessun documento la usa');
    });
});

describe('Categorie dell\'archivio — ricerca e ordine', () => {
    test('la casella rilegge il nome che il server rimanda; l\'ordine di serie è per nome, dalla A', () => {
        const pagina = monta({ filters: { name: 'verb' } });
        expect((pagina.find('[data-campo="cerca-categorie"]').element as HTMLInputElement).value).toBe('verb');
        expect(pagina.find('[data-ordine]').attributes('data-valore')).toBe('name:asc');
        expect(monta({ sort: 'description', direction: 'desc' }).find('[data-ordine]').attributes('data-valore')).toBe('description:desc');
    });

    test('senza categorie, con una ricerca: «Nessuna categoria con questo nome»', () => {
        const pagina = monta({ categorie: [], meta: { current_page: 1, per_page: 25, last_page: 1, total: 0 }, filters: { name: 'zzz' } });
        expect(pagina.find('[data-stato-vuoto]').text()).toContain('Nessuna categoria con questo nome');
    });
});
