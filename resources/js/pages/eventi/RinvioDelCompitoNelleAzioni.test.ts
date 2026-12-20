// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1027 nelle azioni dell'agenda (la card dell'elenco, la finestrella del calendario, la barra in blocco): «Elimina» su un compito rimandato con
 * «Ricordamelo» toglie solo il rinvio e il compito torna nell'Action inbox.
 *
 * - La finestra lo dice con le parole dell'elenco di prima (`DataTableRowActions.vue`), con il giorno a cui il compito torna.
 * - La richiesta porta `solo_rinvio`: se intanto il rinvio non c'è più, il server non elimina il compito.
 * - La riga non sparisce subito: lo dice la rilettura. Sparisce subito solo un evento eliminato davvero.
 * - Dopo un'eliminazione si rilegge anche `inbox_count`, il numero dell'Action inbox nella barra.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { nextTick, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { confermaEliminaInBlocco } from '@/composables/useAzioniEvento';
import type { RigaAgendaStudio } from '@/types/eventi';

vi.useFakeTimers({ toFake: ['Date'] });
vi.setSystemTime(new Date(2027, 0, 12, 10, 0, 0));

const permessi = ['Accesso pannello amministratore', 'Visualizza scadenze in agenda', 'Crea scadenza in agenda'];

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({ url: '/admin/eventi', props: { flash: {}, auth: { user: { id: 1, roles: ['collaboratore'], permissions: permessi } } } }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));
vi.mock('@/composables/useTabellaServer', () => ({
    useTabellaServer: () => ({
        inCorso: ref(false),
        caricamentoVisibile: ref(false),
        filtriAttivi: () => ({}),
        righePerPagina: () => 25,
        filtroMostrato: (_chiave: string, dalServer: unknown) => dalServer,
        precaricaFiltro: vi.fn(),
        filtra: vi.fn(),
        vai: vi.fn(),
        suPaginazione: vi.fn(),
    }),
}));
vi.mock('@/composables/useNavigaCalendario', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/composables/useNavigaCalendario')>()),
    useNavigaCalendario: () => ({
        arrivato: ref(true), lento: ref(false), fallito: ref(false),
        guarda: vi.fn(), riprova: vi.fn(), precarica: vi.fn(), precaricaVicino: vi.fn(), tieniProntiIVicini: vi.fn(), scriviIndirizzo: vi.fn(),
    }),
}));
vi.mock('@/components/ui/toast', () => ({ toast: vi.fn(() => ({ id: '1', dismiss: vi.fn() })), ToastAction: { render: () => null }, Toaster: { render: () => null } }));
vi.mock('@vueuse/core', async (importOriginal) => ({ ...(await importOriginal<typeof import('@vueuse/core')>()), useMediaQuery: () => ref(false) }));
vi.mock('@/components/eventi/GrigliaCalendarioAgenda.vue', () => ({
    __esModule: true,
    __isTeleport: false,
    __isKeepAlive: false,
    default: { name: 'GrigliaFinta', props: ['eventi', 'modo', 'giorno', 'puoCreare', 'occupata'], emits: ['evento', 'nuovo', 'sposta', 'giorno'], template: '<div data-griglia />' },
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;
window.scrollTo = vi.fn() as never;

const EventiList = (await import('./EventiList.vue')).default;
const EventiCalendario = (await import('./EventiCalendario.vue')).default;

beforeEach(() => {
    vi.mocked(router.delete).mockClear();
    vi.mocked(router.post).mockClear();
});

const evento = (id: number, giorno: string, extra: Record<string, unknown> = {}) => ({
    id, title: `Evento ${id}`, description: null, giorno, giorno_fine: giorno, ora: '09:00', ora_fine: '10:00', occurs: `${giorno}T09:00:00.000000Z`,
    recurrence_id: null, visibility: 'public', is_approved: true, categoria: { id: 1, name: 'Manutenzione' }, condomini: [], anagrafiche: [],
    meta: null, gruppo: null, rinvio_del_compito: null, puo: { modificare: true, eliminare: true, approvare: true, spostare: true }, ...extra,
});
// Il compito «Pagare» rimandato al 20/01: torna nell'Action inbox al 14/01, il giorno che aveva prima del rinvio.
const compito = (extra: Record<string, unknown> = {}) =>
    evento(9, '2027-01-20', { title: 'Pagare la fattura 12', visibility: 'hidden', meta: { type: 'pagare_fattura', requires_action: true }, rinvio_del_compito: { torna_il: '14/01/2027', cambiato: false }, ...extra });

const passa = { template: '<div><slot /></div>' };
const Conferma = {
    props: ['modelValue', 'title', 'description', 'confirmText', 'variant'],
    emits: ['confirm', 'update:modelValue'],
    template: '<div v-if="modelValue" data-conferma :data-variante="variant"><b data-titolo>{{ title }}</b><p data-testo>{{ description }}</p><button data-ok @click="$emit(\'confirm\')">{{ confirmText }}</button></div>',
};
type OpzioniDelete = { data?: Record<string, unknown>; only: string[]; optimistic?: (p: Record<string, unknown>) => { eventi: { id: number }[] }; onFinish?: () => void };
const ultimoDelete = () => vi.mocked(router.delete).mock.calls.at(-1) as unknown as [string, OpzioniDelete];

function montaElenco(eventi: unknown[]) {
    return mount(EventiList as never, {
        props: {
            eventi,
            meta: { current_page: 1, per_page: 25, last_page: 1, total: eventi.length },
            categorie: [],
            conteggi_card: { tutti: eventi.length, scaduti: 0, sette: eventi.length, trenta: eventi.length },
            conteggi_categorie: {},
            filters: { card: 'tutti' },
        } as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                Popover: passa, PopoverTrigger: passa, PopoverContent: passa,
                RangeCalendar: true,
                BarraPaginazioneElenco: true,
                GuidaAgendaStudio: true,
                FinestraSerieEvento: true,
                CassettoPersoneRata: true,
                ConfirmDialog: Conferma,
                CardEventoStudio: {
                    props: ['evento', 'sceglibile', 'scelto'],
                    emits: ['scegli', 'modifica', 'elimina', 'approvazione'],
                    template: '<div :data-card="evento.id"><button data-elimina @click="$emit(\'elimina\', evento)" /><button v-if="sceglibile" data-scegli @click="$emit(\'scegli\', evento)" /></div>',
                },
            },
        },
    });
}

async function montaCalendario(eventi: unknown[]) {
    const pagina = mount(EventiCalendario as never, {
        props: { eventi, periodo: { da: '2026-12-28', a: '2027-01-31' }, modo: 'mese', giorno: '2027-01-12', categorie: [], filters: { vista: 'calendario' } } as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                Popover: passa, PopoverTrigger: passa, PopoverContent: passa,
                GuidaAgendaStudio: true,
                FinestraSerieEvento: true,
                CassettoPersoneRata: true,
                SchedaCalendarioAgenda: { name: 'SchedaFinta', props: ['open', 'contenuto', 'ancora', 'oggi'], emits: ['update:open', 'nuovo', 'modifica', 'elimina', 'approvazione'], template: '<div v-if="open" data-scheda />' },
                ConfirmDialog: Conferma,
                CardEventoStudio: { props: ['evento'], template: '<div />' },
            },
        },
    });
    await flushPromises();
    return pagina;
}

async function eliminaDalCalendario(pagina: ReturnType<typeof mount>, riga: Record<string, unknown>) {
    pagina.findComponent({ name: 'GrigliaFinta' }).vm.$emit('evento', riga, new DOMRect());
    await nextTick();
    pagina.findComponent({ name: 'SchedaFinta' }).vm.$emit('elimina', riga);
    await nextTick();
}

/** La finestra aperta: titolo, testo, pulsante e colore. */
const finestra = (pagina: ReturnType<typeof mount>) => {
    const f = pagina.find('[data-conferma]');
    return { titolo: f.find('[data-titolo]').text(), testo: f.find('[data-testo]').text(), pulsante: f.find('[data-ok]').text(), variante: f.attributes('data-variante') };
};

describe('La card dell\'elenco', () => {
    test('un compito rimandato: la finestra «Togli il rinvio», `solo_rinvio`, la riga resta e si rilegge `inbox_count`', async () => {
        const pagina = montaElenco([evento(1, '2027-01-14'), compito()]);
        await pagina.find('[data-card="9"] [data-elimina]').trigger('click');
        expect(finestra(pagina)).toEqual({
            titolo: 'Togliere il rinvio di questo compito?',
            testo: 'Questo è un compito rimandato con «Ricordamelo». Eliminarlo toglie solo il rinvio: il compito torna in «Da fare», al 14/01/2027.',
            pulsante: 'Togli il rinvio',
            variante: 'default',
        });

        await pagina.find('[data-ok]').trigger('click');
        const [indirizzo, opzioni] = ultimoDelete();
        expect(indirizzo).toBe('/admin.eventi.destroy/9');
        expect(opzioni.data).toEqual({ solo_rinvio: 1 });
        expect(opzioni.only).toEqual(expect.arrayContaining(['eventi', 'flash', 'inbox_count']));
        expect(opzioni.optimistic).toBeUndefined();
    });

    test('il giorno cambiato dopo il rinvio: il compito resta a quel giorno', async () => {
        const pagina = montaElenco([compito({ rinvio_del_compito: { torna_il: '25/01/2027', cambiato: true } })]);
        await pagina.find('[data-card="9"] [data-elimina]').trigger('click');
        expect(finestra(pagina).testo).toBe(
            'Questo è un compito rimandato con «Ricordamelo». Eliminarlo toglie solo il rinvio: il giorno del compito l\'hai cambiato dopo, e il compito resta in «Da fare» al 25/01/2027.',
        );
    });

    test('un evento qualsiasi: le parole di sempre, niente `solo_rinvio`, la riga sparisce subito e si rilegge `inbox_count`', async () => {
        const righe = [evento(1, '2027-01-14'), compito()];
        const pagina = montaElenco(righe);
        await pagina.find('[data-card="1"] [data-elimina]').trigger('click');
        expect(finestra(pagina)).toEqual({
            titolo: 'Eliminare «Evento 1»?',
            testo: 'L’evento sparisce dall’agenda e dal portale. Non si può annullare.',
            pulsante: 'Elimina',
            variante: 'destructive',
        });

        await pagina.find('[data-ok]').trigger('click');
        const [indirizzo, opzioni] = ultimoDelete();
        expect(indirizzo).toBe('/admin.eventi.destroy/1');
        expect(opzioni.data).toBeUndefined();
        expect(opzioni.only).toEqual(expect.arrayContaining(['eventi', 'flash', 'inbox_count']));
        expect(opzioni.optimistic!({ eventi: righe }).eventi.map((r) => r.id)).toEqual([9]);
    });
});

describe('La finestrella del calendario', () => {
    test('un compito rimandato: la stessa finestra e la stessa richiesta della card', async () => {
        const riga = compito();
        const pagina = await montaCalendario([evento(1, '2027-01-14'), riga]);
        await eliminaDalCalendario(pagina, riga);
        expect(finestra(pagina)).toMatchObject({ titolo: 'Togliere il rinvio di questo compito?', pulsante: 'Togli il rinvio', variante: 'default' });
        expect(finestra(pagina).testo).toContain('il compito torna in «Da fare», al 14/01/2027.');

        await pagina.find('[data-ok]').trigger('click');
        const [indirizzo, opzioni] = ultimoDelete();
        expect(indirizzo).toBe('/admin.eventi.destroy/9');
        expect(opzioni.data).toEqual({ solo_rinvio: 1 });
        expect(opzioni.only).toEqual(['eventi', 'periodo', 'flash', 'inbox_count']);
        expect(opzioni.optimistic).toBeUndefined();
    });

    test('un evento qualsiasi: sparisce subito, e si rilegge `inbox_count`', async () => {
        const righe = [evento(1, '2027-01-14'), compito()];
        const pagina = await montaCalendario(righe);
        await eliminaDalCalendario(pagina, righe[0]);
        expect(finestra(pagina).titolo).toBe('Eliminare «Evento 1»?');
        await pagina.find('[data-ok]').trigger('click');
        const [, opzioni] = ultimoDelete();
        expect(opzioni.data).toBeUndefined();
        expect(opzioni.only).toEqual(['eventi', 'periodo', 'flash', 'inbox_count']);
        expect(opzioni.optimistic!({ eventi: righe }).eventi.map((r) => r.id)).toEqual([9]);
    });
});

describe('La barra in blocco', () => {
    test('un evento e un compito rimandato: la finestra lo dice; dopo si rilegge `inbox_count`', async () => {
        const pagina = montaElenco([evento(1, '2027-01-14'), compito()]);
        await pagina.get('[data-scegli-tutti]').trigger('click');
        await pagina.get('[data-azione-blocco="elimina"]').trigger('click');
        expect(finestra(pagina)).toEqual({
            titolo: 'Eliminare 2 eventi?',
            testo: '1 evento sparisce dall’agenda e dal portale. Non si annulla. Per 1 compito rimandato con «Ricordamelo» si toglie solo il rinvio: torna in «Da fare».',
            pulsante: 'Elimina 2',
            variante: 'destructive',
        });

        await pagina.get('[data-ok]').trigger('click');
        const [indirizzo, dati, opzioni] = vi.mocked(router.post).mock.calls.at(-1) as unknown as [string, unknown, { only: string[]; optimistic?: unknown }];
        expect(indirizzo).toBe('/admin.eventi.elimina-in-blocco');
        expect(dati).toEqual({ ids: [1, 9] });
        expect(opzioni.only).toEqual(expect.arrayContaining(['eventi', 'flash', 'inbox_count']));
        // Nessuna riga sparisce prima della risposta: la rilettura dice che cosa è stato eliminato e che cosa è tornato nell'Inbox.
        expect(opzioni.optimistic).toBeUndefined();
    });

    test('le parole della finestra, caso per caso', () => {
        const righe = (n: number, r: number) =>
            [...Array.from({ length: n - r }, (_, i) => evento(i + 1, '2027-01-14')), ...Array.from({ length: r }, (_, i) => compito({ id: 20 + i }))] as unknown as RigaAgendaStudio[];

        expect(confermaEliminaInBlocco(righe(1, 0))).toEqual({ titolo: 'Eliminare 1 evento?', testo: 'Sparisce dall’agenda e dal portale. Non si annulla.', pulsante: 'Elimina 1', variante: 'destructive' });
        expect(confermaEliminaInBlocco(righe(3, 0))).toMatchObject({ titolo: 'Eliminare 3 eventi?', testo: 'Spariscono dall’agenda e dal portale. Non si annulla.' });
        expect(confermaEliminaInBlocco(righe(1, 1))).toEqual({
            titolo: 'Togliere il rinvio di questo compito?',
            testo: 'Questo è un compito rimandato con «Ricordamelo». Eliminarlo toglie solo il rinvio: il compito torna in «Da fare», al 14/01/2027.',
            pulsante: 'Togli il rinvio',
            variante: 'default',
        });
        expect(confermaEliminaInBlocco(righe(2, 2))).toEqual({
            titolo: 'Togliere il rinvio di 2 compiti?',
            testo: 'Sono compiti rimandati con «Ricordamelo». Eliminarli toglie solo il rinvio: i compiti tornano in «Da fare».',
            pulsante: 'Togli il rinvio',
            variante: 'default',
        });
        expect(confermaEliminaInBlocco(righe(5, 2)).testo).toBe(
            '3 eventi spariscono dall’agenda e dal portale. Non si annulla. Per 2 compiti rimandati con «Ricordamelo» si toglie solo il rinvio: tornano in «Da fare».',
        );
    });
});
