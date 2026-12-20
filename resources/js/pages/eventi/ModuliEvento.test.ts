// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuovo evento» e «Modifica evento» dell'agenda dello studio (decisione 935), con il modulo comune `ModuloEventoStudio`.
 *
 * - Senza «Si ripete» la ripetizione non parte; con, la frase dice come si ripete e il server riceve frequenza, giorni, fine.
 * - «Chi lo vede»: «Nel portale» manda `public`, «Solo lo studio» `hidden`; un promemoria privato resta `private`; senza
 *   «Pubblica scadenze in agenda» non si sceglie e la nota dice che resta allo studio.
 * - Una serie: una data sola porta inizio e fine a quella data, senza ripetizione; tutta la serie la mostra com'è.
 * - Le persone si leggono con id e nome (Coda 408): aperta e mandata senza toccare niente, la modifica manda i dati ricevuti.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent } from 'vue';
import { router } from '@inertiajs/core';
import axios from 'axios';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    usePage: () => ({
        url: '/admin/eventi/create',
        props: { auth: { user: { id: 1, roles: ['amministratore'], get permissions() { return chiGuarda.permessi; } } } },
    }),
}));
vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [{ id: 41, nome: 'Anna Neri' }, { id: 43, nome: 'Carla Rossi' }] })) } }));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const EventiNew = (await import('./EventiNew.vue')).default;
const EventiEdit = (await import('./EventiEdit.vue')).default;
const SelettoreDataOra = (await import('@/components/SelettoreDataOra.vue')).default;
const CampoGiorno = (await import('@/components/CampoGiorno.vue')).default;

const Menu = (nome: string) =>
    defineComponent({
        name: nome,
        props: ['modelValue', 'options', 'id', 'disabled'],
        emits: ['update:modelValue'],
        template: '<div :data-menu="id" :data-valore="JSON.stringify(modelValue)" :data-opzioni="(options || []).map((o) => o.label).join(\'|\')" />',
    });

const stubs = {
    AppLayout: { template: '<div><slot /></div>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    GuidaAgendaStudio: true,
    MenuFiltroSelect: Menu('MenuFiltroSelect'),
    MenuFiltroMultiSelect: Menu('MenuFiltroMultiSelect'),
    Switch: {
        props: ['modelValue', 'id'],
        emits: ['update:modelValue'],
        template: '<button type="button" role="switch" :id="id" :aria-checked="String(Boolean(modelValue))" @click="$emit(\'update:modelValue\', !modelValue)" />',
    },
};

/** Le finestre senza il loro portale e i loro movimenti: aperte si vedono, chiuse no. */
const passa = { template: '<div><slot /></div>' };
const FINESTRA = {
    Dialog: { props: ['open'], template: '<div v-if="open"><slot /></div>' },
    DialogContent: passa, DialogHeader: passa, DialogTitle: passa, DialogDescription: passa,
};

beforeEach(() => {
    chiGuarda.permessi = ['Accesso pannello amministratore', 'Crea scadenza in agenda', 'Pubblica scadenze in agenda'];
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
    vi.mocked(router.put).mockClear();
    vi.mocked(axios.get).mockClear();
});

const CONDOMINI = [{ value: 3, label: 'Aurora' }, { value: 5, label: 'Via roma' }];
const CATEGORIE = [{ id: 1, name: 'Manutenzione' }, { id: 2, name: 'Assemblea' }];

function nuovo() {
    return mount(EventiNew as never, { props: { condomini: CONDOMINI, categorie: CATEGORIE, anagrafiche: [] } as never, global: { stubs, mocks: { route } } });
}

function evento(campi: Record<string, unknown> = {}) {
    return {
        id: 21, title: "Assemblea dell'Aurora — «ordinaria» & <straordinaria>", description: 'Prima riga\nseconda riga',
        note: "Portare l'elenco\ndelle deleghe", visibility: 'public', category_id: 2, recurrence_id: null,
        start_time: '2026-11-20T18:30', end_time: '2026-11-20T20:00', condomini_ids: [3, 5], recurrence: null,
        anagrafiche: [{ id: 41, nome: 'Anna Neri' }, { id: 42, nome: "Bruno D'Angelo" }],
        ...campi,
    };
}

const SERIE = {
    title: 'Pulizia delle scale', recurrence_id: 7, start_time: '2026-11-02T09:00', end_time: '2026-11-02T10:30', anagrafiche: [], condomini_ids: [5],
    recurrence: { frequency: 'weekly', interval: 2, by_day: ['MO'], until: null },
};

function modifica(campi: Record<string, unknown> = {}, altro: Record<string, unknown> = {}) {
    return mount(EventiEdit as never, {
        props: { evento: evento(campi), condomini: CONDOMINI, categorie: CATEGORIE, anagrafiche: [], ...altro } as never,
        global: { stubs, mocks: { route } },
    });
}

const mandato = (metodo: 'post' | 'put') => vi.mocked(router[metodo]).mock.calls.at(-1)!;

describe('Nuovo evento', () => {
    test('le sezioni della bozza; «Salva» e «Annulla» solo in basso', () => {
        const pagina = nuovo();
        expect(pagina.findAll('h2').map((h) => h.text())).toEqual(['L’evento', 'Quando', 'Destinatari', 'Impostazioni']);
        expect(pagina.find('[data-azione="torna-agenda"]').attributes('href')).toBe('/admin.eventi.index');
        expect(pagina.find('[data-avviso-serie]').exists()).toBe(false);
        expect(pagina.find('[data-menu="category_id"]').attributes('data-opzioni')).toBe('Manutenzione|Assemblea');
    });

    test('«+ Nuova» aggiunge una categoria senza perdere ciò che si è scritto, e la sceglie; solo con «Crea scadenza in agenda»', async () => {
        const pagina = mount(EventiNew as never, {
            props: { condomini: CONDOMINI, categorie: CATEGORIE, anagrafiche: [] } as never,
            global: { stubs: { ...stubs, ...FINESTRA }, mocks: { route } },
        });
        await pagina.find('#title').setValue('Potatura');
        await pagina.find('[data-azione="nuova-categoria"]').trigger('click');
        await pagina.find('[data-campo="nome-categoria"]').setValue('  Giardino  e siepi ');
        await pagina.find('[data-finestra-categoria] form').trigger('submit');

        // Qui la finestra è dentro il modulo (nella pagina sta fuori, in fondo al documento): si guarda la sua richiesta, la prima.
        const [indirizzo, dati, opzioni] = vi.mocked(router.post).mock.calls[0] as unknown as [string, Record<string, unknown>, Record<string, any>];
        expect(indirizzo).toBe('/admin.eventi.categorie.store');
        expect(dati).toEqual({ name: 'Giardino e siepi', description: '', colore: 'rosso' });
        expect(opzioni).toMatchObject({ only: ['categorie', 'errors'], errorBag: 'categoriaEvento', preserveState: true });

        await pagina.setProps({ categorie: [...CATEGORIE, { id: 9, name: 'Giardino e siepi', colore: 'rosso' }] } as never);
        await opzioni.onSuccess({ props: {} });
        await flushPromises();
        expect(pagina.find('[data-menu="category_id"]').attributes('data-valore')).toBe('"9"');
        expect((pagina.find('#title').element as HTMLInputElement).value).toBe('Potatura');
        expect(pagina.find('[data-finestra-categoria]').exists()).toBe(false);

        chiGuarda.permessi = ['Accesso pannello amministratore', 'Modifica scadenza in agenda'];
        expect(modifica().find('[data-azione="nuova-categoria"]').exists()).toBe(false);
    });

    test('dal calendario (Coda 1055) il giorno e le ore sono già scritti', async () => {
        const pagina = mount(EventiNew as never, {
            props: { condomini: CONDOMINI, categorie: CATEGORIE, anagrafiche: [], inizio: '2027-01-21T11:00', fine: '2027-01-21T12:30' } as never,
            global: { stubs, mocks: { route } },
        });
        await pagina.find('form').trigger('submit');
        expect(mandato('post')[1]).toMatchObject({ start_time: '2027-01-21T11:00', end_time: '2027-01-21T12:30' });
    });

    test('senza «Si ripete» la ripetizione non parte, e «Nel portale» manda `public`', async () => {
        const pagina = nuovo();
        await pagina.find('#title').setValue('Verifica dell’ascensore');
        await pagina.find('form').trigger('submit');
        const [indirizzo, dati] = mandato('post');
        expect(indirizzo).toBe('/admin.eventi.store');
        expect(dati).toEqual({
            title: 'Verifica dell’ascensore', description: '', note: '', start_time: '', end_time: '', category_id: null, condomini_ids: [],
            anagrafiche: [], visibility: 'public', recurrence_frequency: null, recurrence_interval: 1, recurrence_by_day: [], recurrence_until: '',
        });
    });

    test('«Si ripete»: ogni 2 settimane, il lunedì e il giovedì; la frase lo dice e il server lo riceve', async () => {
        const pagina = nuovo();
        expect(pagina.find('[data-ricorrenza]').exists()).toBe(false);
        await pagina.find('#ripete').trigger('click');
        await pagina.find('#recurrence_interval').setValue('2');
        // Il campo numerico con «−» e «+» scrive il valore uscendo dal campo (decisione 1462 (1)).
        await pagina.find('#recurrence_interval').trigger('blur');
        expect(pagina.find('[data-menu="recurrence_frequency"]').attributes('data-opzioni')).toBe('giorni|settimane|mesi|anni');
        await pagina.find('[data-giorno-settimana="TH"]').trigger('click');
        await pagina.find('[data-giorno-settimana="MO"]').trigger('click');
        expect(pagina.find('[data-giorno-settimana="MO"]').attributes('aria-pressed')).toBe('true');
        expect(pagina.find('[data-frase-ricorrenza]').text()).toBe('Si ripete ogni 2 settimane, il lunedì e il giovedì, senza una fine.');
        pagina.findComponent(CampoGiorno).vm.$emit('update:modelValue', '2027-03-31');
        await pagina.vm.$nextTick();
        expect(pagina.find('[data-frase-ricorrenza]').text()).toBe('Si ripete ogni 2 settimane, il lunedì e il giovedì, fino al 31/03/2027.');

        await pagina.find('form').trigger('submit');
        // «Fino al» vale fino a fine giornata: alla mezzanotte la regola lascerebbe fuori il 31/03.
        expect(mandato('post')[1]).toMatchObject({ recurrence_frequency: 'weekly', recurrence_interval: 2, recurrence_by_day: ['MO', 'TH'], recurrence_until: '2027-03-31T23:59' });
    });

    test('inizio e fine hanno il campo della comunicazione programmata, e «Fino al» quello del giorno: niente campi del browser', async () => {
        const pagina = nuovo();
        await pagina.find('#ripete').trigger('click');
        expect(pagina.findAllComponents(SelettoreDataOra).map((c) => c.props('id'))).toEqual(['start_time', 'end_time']);
        expect(pagina.findComponent(CampoGiorno).props('id')).toBe('recurrence_until');
        expect(pagina.find('input[type="datetime-local"], input[type="date"]').exists()).toBe(false);
    });

    test('la fine parte dall’inizio: un’ora dopo, mai prima, e resta vuota finché non si sceglie; il server riceve i due momenti', async () => {
        const pagina = nuovo();
        const [inizio, fine] = pagina.findAllComponents(SelettoreDataOra);
        expect(fine.props('min')).toBeUndefined();
        expect(fine.props('proposta')).toBeUndefined();

        inizio.vm.$emit('update:modelValue', '2027-03-20T23:30');
        await pagina.vm.$nextTick();
        expect(fine.props()).toMatchObject({ modelValue: '', min: '2027-03-20T23:35', proposta: '2027-03-21T00:30' });

        await pagina.find('#ripete').trigger('click');
        expect(pagina.findComponent(CampoGiorno).props('min')).toBe('2027-03-20');
        pagina.findComponent(CampoGiorno).vm.$emit('update:modelValue', '2027-06-30');
        fine.vm.$emit('update:modelValue', '2027-03-21T01:00');
        await pagina.find('form').trigger('submit');
        expect(mandato('post')[1]).toMatchObject({ start_time: '2027-03-20T23:30', end_time: '2027-03-21T01:00', recurrence_until: '2027-06-30T23:59' });
    });

    test('i giorni contano solo per le settimane', async () => {
        const pagina = nuovo();
        await pagina.find('#ripete').trigger('click');
        await pagina.find('[data-giorno-settimana="MO"]').trigger('click');
        pagina.findComponent('[data-menu="recurrence_frequency"]').vm.$emit('update:modelValue', 'monthly');
        await pagina.vm.$nextTick();
        expect(pagina.find('[data-giorno-settimana="MO"]').exists()).toBe(false);
        expect(pagina.find('[data-frase-ricorrenza]').text()).toBe('Si ripete ogni mese, senza una fine.');
        await pagina.find('form').trigger('submit');
        expect(mandato('post')[1]).toMatchObject({ recurrence_frequency: 'monthly', recurrence_by_day: [] });
    });

    test('«Solo lo studio» manda `hidden`, e la nota lo dice', async () => {
        const pagina = nuovo();
        expect(pagina.find('[data-nota-chi-lo-vede]').text()).toBe('Nel portale lo vedono i condòmini dei condomini scelti; se scegli delle persone, solo loro.');
        pagina.findComponent('[data-menu="visibility"]').vm.$emit('update:modelValue', 'studio');
        await pagina.vm.$nextTick();
        expect(pagina.find('[data-nota-chi-lo-vede]').text()).toBe('Resta nell’agenda dello studio: nel portale non si vede.');
        await pagina.find('form').trigger('submit');
        expect(mandato('post')[1]).toMatchObject({ visibility: 'hidden' });
    });

    test('senza «Pubblica scadenze in agenda» non si sceglie: resta allo studio', () => {
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Crea scadenza in agenda'];
        const pagina = nuovo();
        expect(pagina.find('[data-menu="visibility"]').exists()).toBe(false);
        expect(pagina.find('[data-nota-chi-lo-vede]').text()).toBe('Resta nell’agenda dello studio: nel portale lo mette chi può pubblicare.');
    });

    test('le persone si leggono dopo i condomini, e cambiando i condomini la scelta si azzera', async () => {
        const pagina = nuovo();
        expect(pagina.findComponent('[data-menu="anagrafiche"]').props('disabled')).toBe(true);
        pagina.findComponent('[data-menu="condomini_ids"]').vm.$emit('update:modelValue', [5]);
        await flushPromises();
        expect(axios.get).toHaveBeenLastCalledWith('/admin/fetch-anagrafiche', { params: { condomini_ids: [5] } });
        expect(pagina.find('[data-menu="anagrafiche"]').attributes('data-opzioni')).toBe('Anna Neri|Carla Rossi');
        pagina.findComponent('[data-menu="anagrafiche"]').vm.$emit('update:modelValue', [43]);
        await pagina.vm.$nextTick();
        expect(pagina.find('[data-nota-chi-lo-vede]').text()).toBe('Nel portale lo vedono solo le persone scelte.');
        pagina.findComponent('[data-menu="condomini_ids"]').vm.$emit('update:modelValue', [3, 5]);
        await flushPromises();
        expect(pagina.find('[data-menu="anagrafiche"]').attributes('data-valore')).toBe('[]');
    });
});

describe('Modifica evento', () => {
    test('aperta e mandata senza toccare niente, manda i dati ricevuti, con le persone come id (Coda 408)', async () => {
        const pagina = modifica();
        await flushPromises();
        expect(pagina.find('[data-menu="anagrafiche"]').attributes('data-opzioni')).toBe("Anna Neri|Carla Rossi|Bruno D'Angelo");
        await pagina.find('form').trigger('submit');
        const [indirizzo, dati] = mandato('put');
        expect(indirizzo).toBe('/admin.eventi.update/21');
        expect(dati).toEqual({
            title: "Assemblea dell'Aurora — «ordinaria» & <straordinaria>", description: 'Prima riga\nseconda riga', condomini_ids: [3, 5],
            category_id: 2, note: "Portare l'elenco\ndelle deleghe", visibility: 'public', start_time: '2026-11-20T18:30',
            end_time: '2026-11-20T20:00', recurrence_frequency: null, recurrence_interval: 1, recurrence_by_day: [],
            recurrence_until: '', anagrafiche: [41, 42], mode: 'only_this', occurrence_date: null,
        });
    });

    test('un evento solo per lo studio si apre su «Solo lo studio»; un promemoria privato resta privato', async () => {
        expect(modifica({ visibility: 'hidden' }).find('[data-menu="visibility"]').attributes('data-valore')).toBe('"studio"');
        const privato = modifica({ visibility: 'private', anagrafiche: [] , condomini_ids: [] });
        expect(privato.find('[data-nota-chi-lo-vede]').text()).toBe('Nel portale lo vede solo chi scegli fra le persone.');
        await privato.find('form').trigger('submit');
        expect(mandato('put')[1]).toMatchObject({ visibility: 'private' });
    });

    test('senza «Pubblica scadenze in agenda» la modifica non sceglie: resta com’è', () => {
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Crea scadenza in agenda'];
        expect(modifica().find('[data-nota-chi-lo-vede]').text()).toBe('Resta «Nel portale»: lo cambia chi può pubblicare.');
        expect(modifica({ visibility: 'hidden' }).find('[data-nota-chi-lo-vede]').text()).toBe('Resta «Solo lo studio»: lo cambia chi può pubblicare.');
    });

    test('una data sola di una serie: l’avviso, inizio e fine di quella data, niente ripetizione', async () => {
        const pagina = modifica(SERIE, { mode: 'only_this', occurrenceDate: '2026-12-21T09:00:00.000000Z' });
        expect(pagina.find('[data-avviso-serie]').text()).toBe('Stai cambiando solo la data di lunedì 21 dicembre: le altre date della serie restano come sono.');
        expect(pagina.find('#start_time').text()).toBe('Lun 21 dic 2026 · 09:00');
        expect(pagina.find('#end_time').text()).toBe('Lun 21 dic 2026 · 10:30');
        expect(pagina.find('#ripete').exists()).toBe(false);
        await pagina.find('form').trigger('submit');
        expect(mandato('put')[1]).toMatchObject({
            mode: 'only_this', occurrence_date: '2026-12-21T09:00:00.000000Z', start_time: '2026-12-21T09:00', recurrence_frequency: null,
        });
    });

    test('tutta la serie: l’avviso dice come si ripete e da quando, e la ripetizione si vede com’è', async () => {
        const pagina = modifica(SERIE, { mode: 'all', occurrenceDate: '2026-12-21T09:00:00.000000Z' });
        expect(pagina.find('[data-avviso-serie]').text()).toBe('Stai cambiando tutta la serie: ogni 2 settimane, il lunedì, dal 02/11/2026.');
        expect(pagina.find('#ripete').attributes('aria-checked')).toBe('true');
        expect(pagina.find('[data-frase-ricorrenza]').text()).toBe('Si ripete ogni 2 settimane, il lunedì, senza una fine.');
        await pagina.find('form').trigger('submit');
        expect(mandato('put')[1]).toMatchObject({ mode: 'all', start_time: '2026-11-02T09:00', recurrence_frequency: 'weekly', recurrence_interval: 2, recurrence_by_day: ['MO'] });
    });

    test('una serie aperta senza la data si cambia tutta', async () => {
        const pagina = modifica(SERIE);
        expect(pagina.find('[data-avviso-serie] strong').text()).toBe('tutta la serie');
        await pagina.find('form').trigger('submit');
        expect(mandato('put')[1]).toMatchObject({ mode: 'all' });
    });
});
