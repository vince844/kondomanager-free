// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le date del modulo dell'evento nel portale, nuovo e in modifica (decisione 1297): lo stesso calendario dello studio e della comunicazione
 * programmata, mai i campi del browser, e ciò che arriva al server.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    usePage: () => ({ url: '/user/eventi/create', props: { auth: { user: { id: 91, roles: ['collaboratore'], permissions: ['Crea scadenza in agenda'] } } } }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const EventiNew = (await import('./EventiNew.vue')).default;
const EventiEdit = (await import('./EventiEdit.vue')).default;
const SelettoreDataOra = (await import('@/components/SelettoreDataOra.vue')).default;
const CampoGiorno = (await import('@/components/CampoGiorno.vue')).default;

const passa = { template: '<div><slot /></div>' };
const global = {
    mocks: { route },
    // La casella resta quella vera: i giorni sono rimasti scollegati perché la pagina la chiamava con i nomi di una versione vecchia (Coda 1041).
    stubs: { AppLayout: passa, Link: { props: ['href'], template: '<a :href="href"><slot /></a>' }, 'v-select': true, HoverCard: true },
};

const SERIE = { frequency: 'weekly', interval: 1, by_day: ['MO'], until: '2027-06-28T10:00' };

const nuovo = () => mount(EventiNew as never, { props: { condomini: [], categorie: [] } as never, global });
const modifica = (campi: Record<string, unknown> = {}) =>
    mount(EventiEdit as never, {
        props: {
            evento: {
                id: 21, title: 'Letture', description: '', note: '', visibility: 'public', category_id: 2, condomini_ids: [3], recurrence: null,
                start_time: '2027-03-01T09:00', end_time: '2027-03-01T10:30', ...campi,
            },
            condomini: [], categorie: [], mode: 'all',
        } as never,
        global,
    });

const mandato = (metodo: 'post' | 'put') => vi.mocked(router[metodo]).mock.calls.at(-1)![1];

beforeEach(() => {
    vi.spyOn(router, 'post').mockReset().mockImplementation(() => undefined as never);
    vi.spyOn(router, 'put').mockReset().mockImplementation(() => undefined as never);
});

describe('le date del modulo dell’evento nel portale', () => {
    test.each([['nuovo', () => nuovo()], ['modifica', () => modifica({ recurrence: SERIE })]])('%s: il calendario dello studio, niente campi del browser', async (quale, apri) => {
        const pagina = apri();
        if (quale === 'nuovo') await pagina.find('#recurrenceToggle').trigger('click');
        expect(pagina.findAllComponents(SelettoreDataOra).map((c) => c.props('id'))).toEqual(['start_time', 'end_time']);
        expect(pagina.findComponent(CampoGiorno).props('id')).toBe('recurrence_until');
        expect(pagina.find('input[type="datetime-local"], input[type="date"]').exists()).toBe(false);
    });

    test('nuovo: la fine parte dall’inizio e resta vuota finché non si sceglie; «Ripeti fino al» comprende il giorno', async () => {
        const pagina = nuovo();
        const [inizio, fine] = pagina.findAllComponents(SelettoreDataOra);
        expect([fine.props('min'), fine.props('proposta')]).toEqual([undefined, undefined]);

        inizio.vm.$emit('update:modelValue', '2027-03-20T18:30');
        await pagina.vm.$nextTick();
        expect(fine.props()).toMatchObject({ modelValue: '', min: '2027-03-20T18:35', proposta: '2027-03-20T19:30' });

        fine.vm.$emit('update:modelValue', '2027-03-20T20:00');
        await pagina.find('#recurrenceToggle').trigger('click');
        expect(pagina.findComponent(CampoGiorno).props('min')).toBe('2027-03-20');
        pagina.findComponent(CampoGiorno).vm.$emit('update:modelValue', '2027-06-30');
        await pagina.find('form').trigger('submit');
        expect(mandato('post')).toMatchObject({ start_time: '2027-03-20T18:30', end_time: '2027-03-20T20:00', recurrence_until: '2027-06-30T23:59' });
    });

    test('nuovo senza ripetizione: «Ripeti fino al» parte vuoto', async () => {
        const pagina = nuovo();
        await pagina.find('form').trigger('submit');
        expect(mandato('post')).toMatchObject({ start_time: '', end_time: '', recurrence_frequency: null, recurrence_until: '' });
    });

    test('modifica: si apre sulle date dell’evento, e salvata senza toccare niente le rimanda uguali, anche l’ora di «Ripeti fino al»', async () => {
        const pagina = modifica({ recurrence: SERIE });
        expect(pagina.find('#start_time').text()).toBe('Lun 1 mar 2027 · 09:00');
        expect(pagina.find('#end_time').text()).toBe('Lun 1 mar 2027 · 10:30');
        expect(pagina.findComponent(CampoGiorno).props('modelValue')).toBe('2027-06-28');
        await pagina.find('form').trigger('submit');
        expect(mandato('put')).toMatchObject({ start_time: '2027-03-01T09:00', end_time: '2027-03-01T10:30', recurrence_until: '2027-06-28T10:00' });
    });

    test('19/12: una data della serie aperta con «Solo quella» non ha «Si ripete», lo dice in testa e al server arriva quella data sola', async () => {
        const pagina = mount(EventiEdit as never, {
            props: {
                evento: {
                    id: 21, title: 'Turno del cortile', description: '', note: '', visibility: 'public', category_id: 2, condomini_ids: [3],
                    recurrence_id: 7, recurrence: SERIE, start_time: '2027-01-22T08:00', end_time: '2027-01-22T09:00',
                },
                condomini: [], categorie: [], mode: 'only_this', occurrenceDate: '2027-01-22T08:00:00.000000Z',
            } as never,
            global,
        });
        expect(pagina.find('[data-avviso-serie]').attributes('data-serie')).toBe('solo_questa');
        expect(pagina.find('#recurrenceToggle').exists()).toBe(false);
        expect(pagina.find('[data-ricorrenza]').exists()).toBe(false);
        await pagina.find('form').trigger('submit');
        expect(mandato('put')).toMatchObject({
            mode: 'only_this', occurrence_date: '2027-01-22T08:00:00.000000Z', start_time: '2027-01-22T08:00',
            recurrence_frequency: null, recurrence_by_day: [], recurrence_until: '',
        });
    });

    test('19/12: con «Tutta la serie» «Si ripete» resta, acceso, e la riga in testa dice che cambia tutta la serie; una data sola non ha la riga', async () => {
        const serie = modifica({ recurrence_id: 7, recurrence: SERIE });
        expect(serie.find('[data-avviso-serie]').attributes('data-serie')).toBe('tutta');
        expect(serie.find('#recurrenceToggle').exists()).toBe(true);
        expect(serie.find('[data-ricorrenza]').exists()).toBe(true);
        await serie.find('form').trigger('submit');
        expect(mandato('put')).toMatchObject({ mode: 'all', recurrence_frequency: 'weekly' });

        expect(modifica().find('[data-avviso-serie]').exists()).toBe(false);
    });

    test('modifica: un altro «Ripeti fino al» comprende il giorno; svuotato, la serie non ha una fine', async () => {
        const pagina = modifica({ recurrence: SERIE });
        pagina.findComponent(CampoGiorno).vm.$emit('update:modelValue', '2027-07-05');
        await pagina.find('form').trigger('submit');
        expect(mandato('put')).toMatchObject({ recurrence_until: '2027-07-05T23:59' });

        pagina.findComponent(CampoGiorno).vm.$emit('update:modelValue', '');
        await pagina.find('form').trigger('submit');
        expect(mandato('put')).toMatchObject({ recurrence_until: '' });
    });
});

describe('le caselle dei giorni nel portale (Coda 1041)', () => {
    // Dal 19/12/2026 (decisione 1547 (3)) i giorni sono i pulsanti del modulo dello studio, nel nuovo e in modifica: acceso è `aria-pressed`.
    const accesi = (pagina: ReturnType<typeof nuovo>) =>
        ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'].filter((giorno) => pagina.find(`#${giorno}`).attributes('aria-pressed') === 'true');

    test('modifica: la serie si apre con i suoi giorni; un giorno aggiunto e uno tolto arrivano al server', async () => {
        const pagina = modifica({ recurrence: { ...SERIE, by_day: ['MO', 'TH'] } });
        expect(accesi(pagina)).toEqual(['MO', 'TH']);

        await pagina.find('#FR').trigger('click');
        expect(accesi(pagina)).toEqual(['MO', 'TH', 'FR']);
        await pagina.find('#MO').trigger('click');
        expect(accesi(pagina)).toEqual(['TH', 'FR']);

        await pagina.find('form').trigger('submit');
        expect(mandato('put')).toMatchObject({ recurrence_by_day: ['TH', 'FR'] });
    });

    test('modifica: salvata senza toccare i giorni li rimanda uguali, e i dati della pagina non cambiano sotto mano', async () => {
        const giorni = ['MO'];
        const pagina = modifica({ recurrence: { ...SERIE, by_day: giorni } });
        await pagina.find('form').trigger('submit');
        expect(mandato('put')).toMatchObject({ recurrence_by_day: ['MO'] });

        await pagina.find('#TU').trigger('click');
        expect(giorni).toEqual(['MO']);
    });

    test('modifica: una serie senza giorni si apre vuota e ne accetta uno', async () => {
        const pagina = modifica({ recurrence: { ...SERIE, by_day: null } });
        expect(accesi(pagina)).toEqual([]);
        await pagina.find('#WE').trigger('click');
        await pagina.find('form').trigger('submit');
        expect(mandato('put')).toMatchObject({ recurrence_by_day: ['WE'] });
    });

    test('nuovo: i giorni spuntati arrivano al server', async () => {
        const pagina = nuovo();
        await pagina.find('#recurrenceToggle').trigger('click');
        await pagina.find('#TU').trigger('click');
        await pagina.find('#SA').trigger('click');
        await pagina.find('#TU').trigger('click');
        expect(accesi(pagina)).toEqual(['SA']);
        await pagina.find('form').trigger('submit');
        expect(mandato('post')).toMatchObject({ recurrence_by_day: ['SA'] });
    });
});
