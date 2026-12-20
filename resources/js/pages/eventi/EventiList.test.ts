// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'agenda dello studio (decisione 935).
 *
 * - «Nuovo evento» con «Crea scadenza in agenda», «Guida» ultima.
 * - Le 4 card con i numeri del server; un clic filtra, un secondo clic torna a «Prossimi 60 giorni».
 * - L'elenco per giorno, con quanto manca e il suo colore.
 * - Il periodo: le scelte veloci mandano `date_from` e `date_to`; l'etichetta e il filtro acceso lo dicono.
 * - Un evento che si ripete chiede quale data prima di modificare o eliminare, e manda `mode` e `occurrence_date`.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick, ref } from 'vue';
import { router } from '@inertiajs/vue3';

vi.useFakeTimers({ toFake: ['Date'] });
vi.setSystemTime(new Date(2026, 11, 3, 10, 0, 0));

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));
const tabella = vi.hoisted(() => ({ filtra: vi.fn(), vai: vi.fn(), suPaginazione: vi.fn(), precaricaFiltro: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/admin/eventi',
        props: { flash: {}, auth: { user: { id: 1, roles: ['collaboratore'], get permissions() { return chiGuarda.permessi; } } } },
    }),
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
        ...tabella,
    }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const EventiList = (await import('./EventiList.vue')).default;
const FinestraSerieEvento = (await import('@/components/eventi/FinestraSerieEvento.vue')).default;

beforeEach(() => {
    chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza scadenze in agenda', 'Crea scadenza in agenda'];
    tabella.filtra.mockClear();
    vi.mocked(router.visit).mockClear();
    vi.mocked(router.delete).mockClear();
});

const passa = { template: '<div><slot /></div>' };

const evento = (id: number, giorno: string, extra: Record<string, unknown> = {}) => ({
    id, title: `Evento ${id}`, description: null, giorno, ora: '09:00', ora_fine: '10:00', occurs: `${giorno}T09:00:00.000000Z`,
    recurrence_id: null, visibility: 'public', is_approved: true, categoria: { id: 1, name: 'Manutenzione' }, condomini: [], anagrafiche: [],
    meta: null, gruppo: null, puo: { modificare: true, eliminare: true, approvare: true }, ...extra,
});

function monta(props: Record<string, unknown> = {}) {
    return mount(EventiList as never, {
        props: {
            eventi: [evento(1, '2026-12-01'), evento(2, '2026-12-04'), evento(3, '2026-12-04'), evento(4, '2026-12-21', { recurrence_id: 7 })],
            meta: { current_page: 1, per_page: 25, last_page: 1, total: 4 },
            categorie: [{ id: 1, name: 'Manutenzione' }],
            conteggi_card: { tutti: 11, scaduti: 1, sette: 7, trenta: 8 },
            conteggi_categorie: { 1: 3 },
            filters: { card: 'tutti' },
            ...props,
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
                ConfirmDialog: { props: ['modelValue', 'title'], template: '<div v-if="modelValue" data-conferma>{{ title }}</div>' },
                FinestraSerieEvento: { props: ['open', 'evento', 'azione'], emits: ['conferma'], template: '<div v-if="open" data-serie :data-azione-serie="azione" />' },
                CardEventoStudio: {
                    props: ['evento'],
                    emits: ['modifica', 'elimina', 'approvazione'],
                    template: '<div :data-card="evento.id"><button data-modifica @click="$emit(\'modifica\', evento)" /><button data-elimina @click="$emit(\'elimina\', evento)" /></div>',
                },
            },
        },
    });
}

describe('Agenda dello studio — le linguette, la barra e le card', () => {
    test('«Nuovo evento» con il permesso, «Guida» ultima; senza permesso niente «Nuovo evento»', () => {
        const pagina = monta();
        expect(pagina.find('[data-azione="nuovo-evento"]').attributes('href')).toBe('/admin.eventi.create');
        expect(pagina.find('[data-azione="categorie"]').attributes('href')).toBe('/admin.eventi.categorie.index');
        expect(pagina.findAll('[data-azione="nuovo-evento"], [data-azione="guida"]').at(-1)?.attributes('data-azione')).toBe('guida');
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza scadenze in agenda'];
        expect(monta().find('[data-azione="nuovo-evento"]').exists()).toBe(false);
    });

    test('«Calendario» (Coda 1055): la ricerca e le categorie restano, linguetta e periodo no; «Elenco» è già acceso', async () => {
        const pagina = monta();
        expect(pagina.find('[data-scelta="elenco"]').attributes('aria-pressed')).toBe('true');
        await pagina.find('[data-scelta="elenco"]').trigger('click');
        expect(router.get).not.toHaveBeenCalled();
        await pagina.find('[data-scelta="calendario"]').trigger('click');
        const [indirizzo, dati, opzioni] = vi.mocked(router.get).mock.calls.at(-1) as unknown as [string, unknown, { component: string; pageProps: (a: unknown, c: unknown) => Record<string, unknown> }];
        expect([indirizzo, dati]).toEqual(['/admin.eventi.index', { vista: 'calendario' }]);
        // La pagina si apre al clic, sul mese, ancora senza eventi e con ciò che è di tutte le pagine.
        expect(opzioni.component).toBe('eventi/EventiCalendario');
        expect(opzioni.pageProps({ meta: 1 }, { auth: 2, flash: { message: 'vecchio' } })).toMatchObject({ auth: 2, flash: {}, eventi: [], periodo: null, modo: 'mese', giorno: '2026-12-03' });
    });

    test('le linguette (decisione 971) hanno i numeri del server; «Scaduti» dopo una riga, in giallo; «Prossimi 60 giorni» toglie la scelta', async () => {
        const pagina = monta();
        const linguette = pagina.findAll('[data-nav-stati] [data-stato]');
        expect(linguette.map((l) => l.findAll('span:not([data-corta])').map((x) => x.text()).join(' '))).toEqual([
            'Prossimi 60 giorni 11',
            'Entro 7 giorni 7',
            'Entro 30 giorni 8',
            'Scaduti negli ultimi 7 giorni 1',
        ]);
        // Sul telefono la barra è una riga sola: le etichette vi stanno nella forma corta.
        expect(linguette.map((l) => l.get('[data-corta]').text())).toEqual(['60 giorni', '7 giorni', '30 giorni', 'Scaduti']);
        expect(pagina.findAll('[data-separatore-stati]')).toHaveLength(1);
        expect(pagina.find('[data-stato="scaduti"] span:last-child').classes()).toContain('bg-amber-50');
        await pagina.find('[data-stato="scaduti"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ card: 'scaduti' });
        const scelta = monta({ filters: { card: 'scaduti' } });
        expect(scelta.find('[data-stato="scaduti"]').attributes('aria-pressed')).toBe('true');
        await scelta.find('[data-stato="tutti"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ card: null });
    });

    test('le card sono le categorie con più eventi: un clic sceglie la categoria da sola, un secondo la toglie', async () => {
        const pagina = monta({
            categorie: [
                { id: 1, name: 'Manutenzione' },
                { id: 2, name: 'Assemblee' },
                { id: 3, name: 'Pulizie' },
                { id: 4, name: 'Vuota' },
                { id: 5, name: 'Ascensore' },
            ],
            conteggi_categorie: { 1: 3, 2: 5, 3: 1, 5: 3 },
        });
        expect(pagina.findAll('[data-card-filtro]').map((c) => c.text())).toEqual(['Assemblee5', 'Ascensore3', 'Manutenzione3']);
        await pagina.find('[data-card-filtro="5"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ category_id: ['5'] });

        const scelta = monta({ filters: { category_id: ['1'] } });
        expect(scelta.find('[data-card-filtro="1"]').attributes('aria-pressed')).toBe('true');
        await scelta.find('[data-card-filtro="1"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ category_id: null });

        // Nessuna categoria con eventi: la card c'è lo stesso, con «0» (decisione 1451); senza categorie non c'è.
        expect(monta({ conteggi_categorie: {} }).findAll('[data-card-filtro]').map((c) => c.text())).toEqual(['Manutenzione0']);
        expect(monta({ categorie: [], conteggi_categorie: {} }).find('[data-card-riepilogo]').exists()).toBe(false);
    });

    describe('le card sono sempre tre (decisione 1451)', () => {
        // L'ordine in cui le manda il server: per nome.
        const CATEGORIE = [
            { id: 5, name: 'Ascensore' },
            { id: 2, name: 'Assemblee' },
            { id: 1, name: 'Manutenzione' },
            { id: 3, name: 'Pulizie' },
            { id: 4, name: 'Scadenze amministrative' },
            { id: 6, name: 'Scadenze rate' },
        ];

        test('con due categorie piene, la terza card è la prima categoria vuota nell\'ordine del server, con «0» e senza clic', async () => {
            const pagina = monta({ categorie: CATEGORIE, conteggi_categorie: { 6: 6, 4: 1 } });
            const riepilogo = pagina.get('[data-card-riepilogo]');
            expect(riepilogo.findAll('[data-card-filtro]').map((c) => c.text())).toEqual(['Scadenze rate6', 'Scadenze amministrative1', 'Ascensore0']);
            expect(riepilogo.classes()).toEqual(expect.arrayContaining(['grid-cols-2', 'sm:grid-cols-3']));

            const vuota = pagina.get('[data-card-filtro="5"]');
            expect(vuota.attributes()).toHaveProperty('disabled');
            expect(pagina.get('[data-card-filtro="6"]').attributes()).not.toHaveProperty('disabled');
            tabella.precaricaFiltro.mockClear();
            await vuota.trigger('pointerenter');
            await vuota.trigger('focus');
            await vuota.trigger('click');
            expect(tabella.precaricaFiltro).not.toHaveBeenCalled();
            expect(tabella.filtra).not.toHaveBeenCalled();
        });

        test('nessuna categoria piena: le prime tre, tutte a «0» e senza clic', () => {
            const card = monta({ categorie: CATEGORIE, conteggi_categorie: {} }).findAll('[data-card-filtro]');
            expect(card.map((c) => c.text())).toEqual(['Ascensore0', 'Assemblee0', 'Manutenzione0']);
            expect(card.every((c) => c.attributes('disabled') !== undefined)).toBe(true);
        });

        test('con meno di tre categorie in tutto, le card sono quante sono', () => {
            const card = monta({ categorie: [{ id: 6, name: 'Scadenze rate' }, { id: 4, name: 'Scadenze amministrative' }], conteggi_categorie: { 6: 6 } })
                .findAll('[data-card-filtro]');
            expect(card.map((c) => c.text())).toEqual(['Scadenze rate6', 'Scadenze amministrative0']);
        });

        test('una categoria vuota scelta dal menu resta cliccabile, per toglierla', async () => {
            const pagina = monta({ categorie: CATEGORIE, conteggi_categorie: { 6: 6, 4: 1 }, filters: { category_id: ['5'] } });
            const scelta = pagina.get('[data-card-filtro="5"]');
            expect(scelta.attributes('aria-pressed')).toBe('true');
            expect(scelta.attributes()).not.toHaveProperty('disabled');
            await scelta.trigger('click');
            expect(tabella.filtra).toHaveBeenLastCalledWith({ category_id: null });
        });
    });
});

describe('Agenda dello studio — l’elenco per giorno', () => {
    test('un titolo per giorno, con quanto manca e il colore', () => {
        const giorni = monta().findAll('section[data-giorno]');
        expect(giorni.map((g) => g.find('h2').text())).toEqual(['Martedì 1 dicembre', 'Venerdì 4 dicembre', 'Lunedì 21 dicembre']);
        expect(giorni.map((g) => g.find('[data-quanto-manca]').text())).toEqual(['2 giorni fa', 'domani', 'fra 18 giorni']);
        expect(giorni[0].find('[data-quanto-manca]').classes()).toContain('text-red-600');
        expect(giorni[1].find('[data-quanto-manca]').classes()).toContain('text-amber-700');
        expect(giorni[2].find('[data-quanto-manca]').classes()).toContain('text-muted-foreground');
        expect(giorni[1].findAll('[data-card]')).toHaveLength(2);
    });

    test('senza eventi e senza filtri: «Niente in agenda nei prossimi 60 giorni»; con un filtro: «Nessun evento trovato»', () => {
        expect(monta({ eventi: [] }).find('[data-stato-vuoto] h2').text()).toBe('Niente in agenda nei prossimi 60 giorni');
        expect(monta({ eventi: [], filters: { card: 'sette' } }).find('[data-stato-vuoto] h2').text()).toBe('Nessun evento trovato con questa ricerca');
    });
});

describe('Agenda dello studio — il periodo', () => {
    test('«Dicembre» manda il mese intero; con il periodo acceso l’etichetta e il filtro lo dicono', async () => {
        await monta().find('[data-periodo="questo-mese"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ date_from: '2026-12-01', date_to: '2026-12-31' });
        await monta().find('[data-periodo="sette"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ date_from: '2026-12-03', date_to: '2026-12-10' });

        const acceso = monta({ filters: { card: 'tutti', date_from: '2027-01-01', date_to: '2027-01-31' } });
        expect(acceso.find('[data-filtro-periodo]').text()).toBe('Gennaio 2027');
        expect(acceso.find('[data-chip-periodo]').text()).toBe('Gennaio 2027');
        const libero = monta({ filters: { card: 'tutti', date_from: '2026-12-07', date_to: '2026-12-11' } });
        expect(libero.find('[data-chip-periodo]').text()).toBe('07/12/2026 – 11/12/2026');
    });
});

describe('Agenda dello studio — modifica ed elimina', () => {
    test('un evento singolo: «Modifica» apre la pagina, «Elimina» chiede conferma', async () => {
        const pagina = monta();
        await pagina.find('[data-card="2"] [data-modifica]').trigger('click');
        expect(router.visit).toHaveBeenLastCalledWith('/admin.eventi.edit/2');
        await pagina.find('[data-card="2"] [data-elimina]').trigger('click');
        expect(pagina.find('[data-conferma]').text()).toBe('Eliminare «Evento 2»?');
    });

    test('un evento che si ripete: prima la domanda, poi `mode` e `occurrence_date`', async () => {
        const pagina = monta();
        await pagina.find('[data-card="4"] [data-modifica]').trigger('click');
        expect(router.visit).not.toHaveBeenCalled();
        expect(pagina.find('[data-serie]').attributes('data-azione-serie')).toBe('modifica');
        pagina.findComponent(FinestraSerieEvento).vm.$emit('conferma', 'only_this');
        await nextTick();
        expect(router.visit).toHaveBeenLastCalledWith('/admin.eventi.edit/4', { data: { mode: 'only_this', occurrence_date: '2026-12-21T09:00:00.000000Z' } });

        await pagina.find('[data-card="4"] [data-elimina]').trigger('click');
        expect(pagina.find('[data-serie]').attributes('data-azione-serie')).toBe('elimina');
        pagina.findComponent(FinestraSerieEvento).vm.$emit('conferma', 'this_and_future');
        await nextTick();
        const [indirizzo, opzioni] = vi.mocked(router.delete).mock.calls.at(-1)!;
        expect(indirizzo).toBe('/admin.eventi.destroy/4');
        expect((opzioni as { data: unknown }).data).toEqual({ mode: 'this_and_future', occurrence_date: '2026-12-21T09:00:00.000000Z' });
    });
});

describe('Agenda dello studio — più eventi insieme (decisione 946)', () => {
    const cardConCasella = {
        props: ['evento', 'sceglibile', 'scelto'],
        emits: ['scegli', 'modifica', 'elimina', 'approvazione'],
        template:
            '<div :data-card="evento.id" :data-sceglibile="String(Boolean(sceglibile))"><button v-if="sceglibile" data-scegli @click="$emit(\'scegli\', evento)" /></div>',
    };
    const soloLettura = { modificare: false, eliminare: false, approvare: false };

    function montaConCasella() {
        const pagina = mount(EventiList as never, {
            props: {
                eventi: [
                    evento(1, '2026-12-04'),
                    evento(2, '2026-12-04', { gruppo: { persone: [], totale: 0, numero_rata: 1, piano_url: null }, meta: { type: 'scadenza_rata_condomino' } }),
                    evento(3, '2026-12-05', { recurrence_id: 7 }),
                    evento(4, '2026-12-06', { puo: soloLettura, apri: { etichetta: 'Apri l’assemblea', url: '/a' } }),
                    evento(5, '2026-12-07', { meta: { type: 'scadenza_rata_condomino' } }),
                    evento(6, '2026-12-08', { is_approved: false }),
                ],
                meta: { current_page: 1, per_page: 25, last_page: 1, total: 6 },
                categorie: [],
                conteggi_card: { tutti: 6, scaduti: 0, sette: 6, trenta: 6 },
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
                    ConfirmDialog: { props: ['modelValue', 'title'], emits: ['confirm'], template: '<div v-if="modelValue" data-conferma>{{ title }}<button data-conferma-ok @click="$emit(\'confirm\')" /></div>' },
                    FinestraSerieEvento: true,
                    CardEventoStudio: cardConCasella,
                },
            },
        });
        return pagina;
    }

    test('la casella solo sugli eventi singoli: non sulle rate, le serie, le sedute delle assemblee', () => {
        const pagina = montaConCasella();
        expect(pagina.findAll('[data-card]').map((c) => [c.attributes('data-card'), c.attributes('data-sceglibile')])).toEqual([
            ['1', 'true'],
            ['2', 'false'],
            ['3', 'false'],
            ['4', 'false'],
            ['5', 'false'],
            ['6', 'true'],
        ]);
    });

    test('«Seleziona tutti» prende i due singoli; «Approva» li manda, «Elimina» chiede conferma e poi li manda', async () => {
        vi.mocked(router.post).mockClear();
        const pagina = montaConCasella();

        await pagina.get('[data-scegli-tutti]').trigger('click');
        expect(pagina.get('[data-quanti-scelti]').text()).toBe('2 selezionati');
        expect(pagina.find('[data-campo="cerca-eventi"]').exists()).toBe(false);

        await pagina.get('[data-azione-blocco="approva"]').trigger('click');
        expect(vi.mocked(router.post).mock.calls[0][0]).toBe('/admin.eventi.approva-in-blocco');
        expect(vi.mocked(router.post).mock.calls[0][1]).toEqual({ ids: [1, 6] });
        (vi.mocked(router.post).mock.calls[0][2] as { onFinish: () => void }).onFinish();
        await nextTick();

        await pagina.get('[data-azione-blocco="elimina"]').trigger('click');
        expect(pagina.get('[data-conferma]').text()).toContain('Eliminare 2 eventi?');
        await pagina.get('[data-conferma-ok]').trigger('click');
        expect(vi.mocked(router.post).mock.calls[1][0]).toBe('/admin.eventi.elimina-in-blocco');
        expect(vi.mocked(router.post).mock.calls[1][2]).toMatchObject({ only: expect.arrayContaining(['eventi', 'flash']) });
    });
});
