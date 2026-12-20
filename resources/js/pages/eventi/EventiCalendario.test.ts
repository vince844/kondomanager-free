// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'agenda dello studio come calendario (Coda 1055).
 *
 * - Le frecce, «Oggi» e «Mese | Settimana | Giorno» cambiano ciò che si guarda (`useNavigaCalendario`, con le sue prove); sul telefono c'è solo il mese.
 * - La ricerca e le categorie filtrano ciò che è già arrivato.
 * - Un evento singolo si sposta subito, con «Annulla» che rimanda le date di prima; una serie chiede prima quale data.
 * - Un posto vuoto propone «Nuovo evento» con il giorno e le ore; la finestrella di un evento mostra solo ciò che si può fare.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { nextTick, ref } from 'vue';
import { router } from '@inertiajs/vue3';

vi.useFakeTimers({ toFake: ['Date'] });
vi.setSystemTime(new Date(2027, 0, 12, 10, 0, 0));

const stato = vi.hoisted(() => ({ permessi: [] as string[], flash: {} as Record<string, unknown>, telefono: false, arrivato: true, lento: false, fallito: false }));
const naviga = vi.hoisted(() => ({ guarda: vi.fn(), riprova: vi.fn(), precarica: vi.fn(), precaricaVicino: vi.fn(), tieniProntiIVicini: vi.fn(), scriviIndirizzo: vi.fn() }));
const avvisi = vi.hoisted(() => ({ toast: vi.fn(), dismiss: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/admin/eventi',
        props: {
            get flash() { return stato.flash; },
            auth: { user: { id: 1, roles: ['collaboratore'], get permissions() { return stato.permessi; } } },
        },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));
vi.mock('@/composables/useNavigaCalendario', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/composables/useNavigaCalendario')>()),
    useNavigaCalendario: () => ({ arrivato: ref(stato.arrivato), lento: ref(stato.lento), fallito: ref(stato.fallito), ...naviga }),
}));
vi.mock('@/components/ui/toast', () => ({ toast: avvisi.toast, ToastAction: { name: 'ToastAction', render: () => null }, Toaster: { render: () => null } }));
vi.mock('@vueuse/core', async (importOriginal) => ({ ...(await importOriginal<typeof import('@vueuse/core')>()), useMediaQuery: () => ref(stato.telefono) }));
// `__esModule` e gli altri due li legge il montaggio di un componente caricato a parte.
vi.mock('@/components/eventi/GrigliaCalendarioAgenda.vue', () => ({
    __esModule: true,
    __isTeleport: false,
    __isKeepAlive: false,
    default: {
        name: 'GrigliaFinta',
        props: ['eventi', 'modo', 'giorno', 'puoCreare', 'occupata'],
        emits: ['evento', 'nuovo', 'sposta', 'giorno'],
        template: '<div data-griglia />',
    },
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;
window.scrollTo = vi.fn() as never;

const EventiCalendario = (await import('./EventiCalendario.vue')).default;

const TUTTI = ['Accesso pannello amministratore', 'Visualizza scadenze in agenda', 'Crea scadenza in agenda'];

beforeEach(() => {
    stato.permessi = TUTTI;
    stato.flash = {};
    stato.telefono = false;
    Object.assign(stato, { arrivato: true, lento: false, fallito: false });
    naviga.guarda.mockClear();
    avvisi.toast.mockReset().mockReturnValue({ id: '1', dismiss: avvisi.dismiss });
    for (const metodo of ['get', 'put', 'visit', 'delete'] as const) vi.mocked(router[metodo]).mockClear();
});

const evento = (id: number, giorno: string, extra: Record<string, unknown> = {}) => ({
    id, title: `Evento ${id}`, description: null, giorno, giorno_fine: giorno, ora: '15:00', ora_fine: '16:30', occurs: `${giorno}T15:00:00.000000Z`,
    recurrence_id: null, visibility: 'public', is_approved: true, categoria: { id: 1, name: 'Manutenzione' }, condomini: [], anagrafiche: [],
    meta: null, gruppo: null, puo: { modificare: true, eliminare: true, approvare: true, spostare: true }, ...extra,
});

const passa = { template: '<div><slot /></div>' };

async function monta(props: Record<string, unknown> = {}) {
    const pagina = mount(EventiCalendario as never, {
        props: {
            eventi: [evento(1, '2027-01-14'), evento(2, '2027-01-20', { recurrence_id: 7 }), evento(3, '2026-12-29', { is_approved: false, categoria: { id: 2, name: 'Assemblea' } })],
            periodo: { da: '2026-12-28', a: '2027-01-31' },
            modo: 'mese',
            giorno: '2027-01-12',
            categorie: [{ id: 1, name: 'Manutenzione' }, { id: 2, name: 'Assemblea' }],
            filters: { vista: 'calendario' },
            ...props,
        } as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                Popover: passa, PopoverTrigger: passa, PopoverContent: passa,
                GuidaAgendaStudio: true,
                SchedaCalendarioAgenda: { name: 'SchedaFinta', props: ['open', 'contenuto', 'ancora', 'oggi'], emits: ['update:open', 'nuovo', 'modifica', 'elimina', 'approvazione'], template: '<div v-if="open" data-scheda />' },
                ConfirmDialog: { props: ['modelValue', 'title'], template: '<div v-if="modelValue" data-conferma>{{ title }}</div>' },
                FinestraSerieEvento: { name: 'SerieFinta', props: ['open', 'evento', 'azione', 'quando'], emits: ['conferma', 'update:open'], template: '<div v-if="open" data-serie :data-azione-serie="azione">{{ quando }}</div>' },
                CardEventoStudio: { props: ['evento'], template: '<div :data-card="evento.id" />' },
            },
        },
    });
    await flushPromises();
    return pagina;
}

const griglia = (pagina: ReturnType<typeof mount>) => pagina.findComponent({ name: 'GrigliaFinta' });
const ultimoPut = () => vi.mocked(router.put).mock.calls.at(-1) as unknown as [string, Record<string, unknown>, { only: string[]; optimistic: (p: Record<string, unknown>) => { eventi: Record<string, unknown>[] }; onSuccess: () => void; onError: (e: Record<string, string>) => void; onFinish: () => void }];

describe('Il periodo e la vista', () => {
    test('il titolo, le frecce, «Oggi» spento nel mese di oggi', async () => {
        const pagina = await monta();
        expect(pagina.find('[data-periodo]').text()).toBe('Gennaio 2027');
        expect(pagina.find('[data-azione="oggi"]').attributes('disabled')).toBeDefined();
        await pagina.find('[data-azione="dopo"]').trigger('click');
        expect(naviga.guarda).toHaveBeenLastCalledWith('mese', '2027-02-01');
        await pagina.find('[data-azione="prima"]').trigger('click');
        expect(naviga.guarda).toHaveBeenLastCalledWith('mese', '2026-12-01');
    });

    test('da un altro mese «Oggi» torna a oggi', async () => {
        const pagina = await monta({ giorno: '2027-05-01' });
        await pagina.find('[data-azione="oggi"]').trigger('click');
        expect(naviga.guarda).toHaveBeenLastCalledWith('mese', '2027-01-12');
    });

    test('«Settimana» tiene il giorno; «Elenco» porta con sé la ricerca e le categorie', async () => {
        const pagina = await monta();
        await pagina.find('[data-scelta="settimana"]').trigger('click');
        expect(naviga.guarda).toHaveBeenLastCalledWith('settimana', '2027-01-12');
        await pagina.find('[data-scelta="elenco"]').trigger('click');
        expect(vi.mocked(router.get).mock.calls.at(-1)!.slice(0, 2)).toEqual(['/admin.eventi.index', { vista: 'elenco' }]);
        const filtrata = await monta({ filters: { search: 'pulizia', category_id: ['2'] } });
        await filtrata.find('[data-scelta="elenco"]').trigger('click');
        expect(vi.mocked(router.get).mock.calls.at(-1)![1]).toEqual({ vista: 'elenco', search: 'pulizia', category_id: ['2'] });
    });

    test('il numero di un giorno apre quel giorno', async () => {
        const pagina = await monta();
        griglia(pagina).vm.$emit('giorno', '2027-01-20');
        expect(naviga.guarda).toHaveBeenLastCalledWith('giorno', '2027-01-20');
    });

    test('conta solo gli eventi del mese; la legenda ha le categorie che si vedono e «Da approvare»', async () => {
        const pagina = await monta();
        expect(pagina.find('[data-conteggio-eventi]').text()).toBe('2 eventi');
        expect(pagina.findAll('[data-legenda] li').map((li) => li.text())).toEqual(['Assemblea', 'Manutenzione', 'Da approvare']);
        // Nella settimana restano fuori gli altri eventi del mese, che il server ha mandato lo stesso.
        const settimana = await monta({ modo: 'settimana' });
        expect(settimana.find('[data-conteggio-eventi]').text()).toBe('1 evento');
        expect(settimana.findAll('[data-legenda] li').map((li) => li.text())).toEqual(['Manutenzione']);
        const vuota = await monta({ eventi: [] });
        expect(vuota.find('[data-conteggio-eventi]').text()).toBe('Nessun evento');
        expect(vuota.find('[data-legenda]').exists()).toBe(false);
    });

    test('la ricerca e le categorie filtrano ciò che c’è già, senza chiedere niente', async () => {
        const pagina = await monta({ eventi: [evento(1, '2027-01-14', { title: 'Pulizia scale' }), evento(2, '2027-01-20', { title: 'Verifica', categoria: { id: 2, name: 'Assemblea' } })] });
        const mostrati = () => (griglia(pagina).props('eventi') as Array<{ id: number }>).map((e) => e.id);
        await pagina.find('[data-campo="cerca-eventi"]').setValue('PULIZIA');
        expect(mostrati()).toEqual([1]);
        expect(pagina.find('[data-conteggio-eventi]').text()).toBe('1 evento');
        await pagina.find('[data-azione="azzera-ricerca"]').trigger('click');
        expect(mostrati()).toEqual([1, 2]);
        expect(router.get).not.toHaveBeenCalled();
        expect(naviga.guarda).not.toHaveBeenCalled();
    });

    test('finché gli eventi non arrivano non dice «Nessun evento»; se non arrivano si può riprovare', async () => {
        Object.assign(stato, { arrivato: false });
        expect((await monta({ eventi: [] })).find('[data-conteggio-eventi]').text()).toBe('');
        Object.assign(stato, { lento: true });
        expect((await monta({ eventi: [] })).find('[data-conteggio-eventi]').text()).toBe('Carico gli eventi…');
        Object.assign(stato, { fallito: true });
        const pagina = await monta({ eventi: [] });
        expect(pagina.find('[data-non-arrivati]').text()).toContain('Eventi non caricati');
        await pagina.find('[data-azione="riprova"]').trigger('click');
        expect(naviga.riprova).toHaveBeenCalledOnce();
    });
});

describe('Spostare', () => {
    const richiesta = (riga: Record<string, unknown>, annulla = vi.fn()) => ({ riga, momento: { inizio: '2027-01-15T09:00', fine: '2027-01-15T10:30' }, durata: false, annulla });

    test('un evento singolo va subito al server; l’avviso dice dove e «Annulla» rimanda le date di prima', async () => {
        const pagina = await monta();
        const annulla = vi.fn();
        griglia(pagina).vm.$emit('sposta', richiesta(evento(1, '2027-01-14'), annulla));
        const [indirizzo, dati, opzioni] = ultimoPut();
        expect(indirizzo).toBe('/admin.eventi.sposta/1');
        expect(dati).toEqual({ start_time: '2027-01-15T09:00', end_time: '2027-01-15T10:30' });
        expect(opzioni).toMatchObject({ only: ['eventi', 'periodo', 'flash'], preserveUrl: true, showProgress: false, invalidateCacheTags: ['agenda-calendario'] });
        // Nella pagina è già al posto nuovo, gli altri restano.
        const righe = [evento(1, '2027-01-14'), evento(2, '2027-01-20')];
        expect(opzioni.optimistic({ eventi: righe }).eventi).toEqual([{ ...righe[0], giorno: '2027-01-15', giorno_fine: '2027-01-15', ora: '09:00', ora_fine: '10:30' }, righe[1]]);
        opzioni.onSuccess();
        opzioni.onFinish();
        expect(annulla).not.toHaveBeenCalled();
        const avviso = avvisi.toast.mock.calls[0][0];
        expect(avviso).toMatchObject({ title: 'Evento spostato', description: 'Venerdì 15 gennaio, 09:00 – 10:30' });

        avviso.action.props.onClick();
        expect(ultimoPut()[1]).toEqual({ start_time: '2027-01-14T15:00', end_time: '2027-01-14T16:30' });
        expect(ultimoPut()[2].optimistic({ eventi: [{ ...righe[0], giorno: '2027-01-15', ora: '09:00' }] }).eventi[0]).toMatchObject({ giorno: '2027-01-14', ora: '15:00' });
        ultimoPut()[2].onSuccess();
        expect(avvisi.toast.mock.calls[1][0].action).toBeUndefined();
    });

    test('una serie chiede prima quale data, e manda la scelta con la data toccata', async () => {
        const pagina = await monta();
        griglia(pagina).vm.$emit('sposta', richiesta(evento(2, '2027-01-20', { recurrence_id: 7 })));
        await nextTick();
        expect(router.put).not.toHaveBeenCalled();
        const domanda = pagina.find('[data-serie]');
        expect(domanda.attributes('data-azione-serie')).toBe('sposta');
        expect(domanda.text()).toBe('Venerdì 15 gennaio, 09:00 – 10:30');
        pagina.findAllComponents({ name: 'SerieFinta' }).find((c) => c.props('open'))!.vm.$emit('conferma', 'only_this');
        expect(ultimoPut()[1]).toEqual({ start_time: '2027-01-15T09:00', end_time: '2027-01-15T10:30', mode: 'only_this', occurrence_date: '2027-01-20T15:00:00.000000Z' });
        ultimoPut()[2].onSuccess();
        expect(avvisi.toast.mock.calls[0][0].action).toBeUndefined();
    });

    test('lasciare la domanda rimette l’evento dov’era', async () => {
        const pagina = await monta();
        const annulla = vi.fn();
        griglia(pagina).vm.$emit('sposta', richiesta(evento(2, '2027-01-20', { recurrence_id: 7 }), annulla));
        await nextTick();
        pagina.findAllComponents({ name: 'SerieFinta' }).find((c) => c.props('open'))!.vm.$emit('update:open', false);
        await nextTick();
        expect(annulla).toHaveBeenCalledOnce();
        expect(pagina.find('[data-serie]').exists()).toBe(false);
        expect(router.put).not.toHaveBeenCalled();
    });

    test('confermata la serie la finestra si chiude subito, e chiuderla non rimette niente a posto', async () => {
        const pagina = await monta();
        const annulla = vi.fn();
        griglia(pagina).vm.$emit('sposta', richiesta(evento(2, '2027-01-20', { recurrence_id: 7 }), annulla));
        await nextTick();
        const finestra = pagina.findAllComponents({ name: 'SerieFinta' }).find((c) => c.props('open'))!;
        finestra.vm.$emit('conferma', 'all');
        finestra.vm.$emit('update:open', false);
        await nextTick();
        expect(pagina.find('[data-serie]').exists()).toBe(false);
        expect(annulla).not.toHaveBeenCalled();
        expect(router.put).toHaveBeenCalledOnce();
    });

    test('un no del server: il perché nell’avviso; a rimetterlo a posto pensa Inertia, non la griglia', async () => {
        const pagina = await monta();
        const annulla = vi.fn();
        griglia(pagina).vm.$emit('sposta', richiesta(evento(1, '2027-01-14'), annulla));
        ultimoPut()[2].onError({ end_time: 'La fine deve venire dopo l’inizio.' });
        ultimoPut()[2].onFinish();
        expect(avvisi.toast.mock.calls[0][0]).toMatchObject({ variant: 'destructive', description: 'La fine deve venire dopo l’inizio.' });

        griglia(pagina).vm.$emit('sposta', richiesta(evento(1, '2027-01-14'), annulla));
        stato.flash = { message: { type: 'error', message: 'Questa serie si cambia dal modulo.' } };
        ultimoPut()[2].onSuccess();
        expect(avvisi.toast).toHaveBeenCalledTimes(1);
        expect(annulla).not.toHaveBeenCalled();
    });

    test('due eventi diversi si spostano uno dopo l’altro senza aspettare; lo stesso due volte di seguito no', async () => {
        const pagina = await monta();
        const [primo, secondo, terzo] = [vi.fn(), vi.fn(), vi.fn()];
        griglia(pagina).vm.$emit('sposta', richiesta(evento(1, '2027-01-14'), primo));
        griglia(pagina).vm.$emit('sposta', richiesta(evento(3, '2027-01-20'), secondo));
        griglia(pagina).vm.$emit('sposta', richiesta(evento(1, '2027-01-14'), terzo));
        expect(router.put).toHaveBeenCalledTimes(2);
        expect(terzo).toHaveBeenCalledOnce();
    });

    test('lasciato dov’era non chiede niente', async () => {
        const pagina = await monta();
        griglia(pagina).vm.$emit('sposta', { ...richiesta(evento(1, '2027-01-14')), momento: { inizio: '2027-01-14T15:00', fine: '2027-01-14T16:30' } });
        expect(router.put).not.toHaveBeenCalled();
    });
});

describe('Approvare ed eliminare', () => {
    const scheda = async (pagina: ReturnType<typeof mount>, riga: Record<string, unknown>, azione: string) => {
        griglia(pagina).vm.$emit('evento', riga, new DOMRect());
        await nextTick();
        pagina.findComponent({ name: 'SchedaFinta' }).vm.$emit(azione, riga);
        await nextTick();
    };
    const righe = [evento(1, '2027-01-14'), evento(2, '2027-01-18', { recurrence_id: 7, is_approved: false }), evento(2, '2027-01-25', { recurrence_id: 7, is_approved: false })];

    test('si vedono subito, e l’indirizzo resta', async () => {
        const pagina = await monta({ eventi: righe });
        await scheda(pagina, righe[1], 'approvazione');
        const [indirizzo, , opzioni] = ultimoPut();
        expect(indirizzo).toBe('/admin.eventi.toggle-approval/2');
        expect(opzioni).toMatchObject({ only: ['eventi', 'periodo', 'flash'], preserveUrl: true, invalidateCacheTags: ['agenda-calendario'] });
        expect(opzioni.optimistic({ eventi: righe }).eventi.map((r) => r.is_approved)).toEqual([true, true, true]);
    });

    test('di una serie: solo quella data, o tutte', async () => {
        const pagina = await monta({ eventi: righe });
        for (const [modo, restano] of [['only_this', 2], ['all', 1]] as const) {
            await scheda(pagina, righe[1], 'elimina');
            pagina.findAllComponents({ name: 'SerieFinta' }).find((c) => c.props('open'))!.vm.$emit('conferma', modo);
            await nextTick();
            expect(pagina.find('[data-serie]').exists()).toBe(false);
            const opzioni = vi.mocked(router.delete).mock.calls.at(-1)![1] as unknown as { data: unknown; optimistic: (p: unknown) => { eventi: unknown[] } };
            expect(opzioni.data).toEqual({ mode: modo, occurrence_date: '2027-01-18T15:00:00.000000Z' });
            expect(opzioni.optimistic({ eventi: righe }).eventi).toHaveLength(restano);
        }
    });
});

describe('Nuovo evento', () => {
    test('da un posto vuoto apre il modulo con il giorno e le ore', async () => {
        const pagina = await monta();
        griglia(pagina).vm.$emit('nuovo', { inizio: '2027-01-21T11:00', fine: '2027-01-21T12:00' }, new DOMRect());
        await nextTick();
        const scheda = pagina.findComponent({ name: 'SchedaFinta' });
        expect(scheda.props('open')).toBe(true);
        scheda.vm.$emit('nuovo', { inizio: '2027-01-21T11:00', fine: '2027-01-21T12:00' });
        expect(router.visit).toHaveBeenCalledWith('/admin.eventi.create', { data: { inizio: '2027-01-21T11:00', fine: '2027-01-21T12:00' } });
    });

    test('il pulsante in alto parte da vuoto; senza il permesso non c’è e la griglia lo sa', async () => {
        const pagina = await monta();
        await pagina.find('[data-azione="nuovo-evento"]').trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/admin.eventi.create', {});
        expect(pagina.find('[data-azione="categorie"]').exists()).toBe(true);
        stato.permessi = TUTTI.slice(0, 2);
        const senza = await monta();
        expect(senza.find('[data-azione="nuovo-evento"]').exists()).toBe(false);
        expect(griglia(senza).props('puoCreare')).toBe(false);
    });
});

describe('Sul telefono', () => {
    test('il mese con i pallini e sotto gli eventi del giorno toccato; «Nuovo evento» parte da lì', async () => {
        stato.telefono = true;
        const pagina = await monta();
        expect(griglia(pagina).exists()).toBe(false);
        expect(pagina.find('[data-scelta="settimana"]').exists()).toBe(false);
        expect(pagina.find('[data-niente]').exists()).toBe(true);
        expect(pagina.find('[data-casella="2027-01-14"]').attributes('aria-label')).toBe('Giovedì 14 gennaio: 1 evento');
        await pagina.find('[data-casella="2027-01-14"]').trigger('click');
        expect(pagina.findAll('[data-card]').map((c) => c.attributes('data-card'))).toEqual(['1']);
        await pagina.find('[data-azione="nuovo-evento"]').trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/admin.eventi.create', { data: { inizio: '2027-01-14T09:00', fine: '2027-01-14T10:00' } });
    });

    test('un indirizzo con la settimana porta al mese', async () => {
        stato.telefono = true;
        await monta({ modo: 'settimana' });
        expect(naviga.guarda).toHaveBeenCalledWith('mese', '2027-01-12');
    });
});
