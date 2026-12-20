// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra di una categoria che non si può eliminare (decisione 1356): chi può modificare i documenti li sposta da qui,
 * tutti insieme o ognuno dove serve, e gli allegati delle schede in una riga sola; chi non può vede chi la usa.
 */
import { describe, expect, test, vi, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import { router } from '@inertiajs/vue3';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post: vi.fn() },
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, n: number, sostituzioni: Record<string, string>) => `${chiave}|${n}|${sostituzioni?.nome ?? ''}`,
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generateRoute: (nome: string) => `admin.${nome}` }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}${parametri ? `?${Object.entries(parametri).map(([k, v]) => `${k}=${v}`).join('&')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const Finestra = (await import('./FinestraCategoriaBloccata.vue')).default;

const passa = { template: '<div><slot /></div>' };
const TUTTE = [
    { id: 3, name: 'Bilanci' },
    { id: 9, name: 'Contratti' },
    { id: 4, name: 'Verbali' },
];

const categoria = (extra: Record<string, unknown> = {}) => ({
    id: 3,
    name: 'Bilanci',
    documenti_count: 2,
    allegati_count: 0,
    del_programma: false,
    documenti: [
        { id: 201, name: 'Rendiconto 2025' },
        { id: 202, name: 'Verbale che approva il bilancio' },
    ],
    ...extra,
});

function monta(props: Record<string, unknown> = {}) {
    return mount(Finestra as never, {
        props: { open: true, categoria: categoria(), categorie: TUTTE, puoSpostare: true, ...props } as never,
        global: {
            mocks: { route },
            stubs: {
                Dialog: { props: ['open'], template: '<div v-if="open"><slot /></div>' },
                DialogContent: { template: '<div data-finestra-bloccata><slot /></div>' },
                DialogHeader: passa,
                DialogTitle: passa,
                DialogDescription: { template: '<p data-descrizione><slot /></p>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                DropdownMenu: { template: '<div class="menu-riga"><slot /></div>' },
                DropdownMenuTrigger: passa,
                DropdownMenuContent: passa,
                DropdownMenuLabel: passa,
                DropdownMenuItem: { template: '<button class="voce" @click="$emit(\'select\')"><slot /></button>' },
                MenuFiltroSelect: {
                    props: ['modelValue', 'options'],
                    emits: ['update:modelValue'],
                    template:
                        '<div data-menu-destinazione :data-opzioni="options.map(o => o.label).join(\',\')"><button v-for="o in options" :key="o.value" :data-scegli-destinazione="o.value" @click="$emit(\'update:modelValue\', o.value)" /></div>',
                },
            },
        },
    });
}

beforeEach(() => {
    vi.mocked(router.post).mockClear();
});

const ultimaRichiesta = () => vi.mocked(router.post).mock.calls.at(-1)!;

describe('La finestra della categoria bloccata — chi può spostare', () => {
    test('dice che cosa fare, elenca i documenti tutti scelti, e senza una categoria «Sposta» è spento', () => {
        const finestra = monta();
        expect(finestra.find('[data-descrizione]').text()).toBe(
            'Ci sono 2 documenti che usano «Bilanci». Spostali in un’altra categoria, tutti insieme o ognuno dove serve: quando non la usa più nessuno, si elimina.',
        );
        expect(finestra.findAll('[data-riga-documento] a').map((a) => a.text())).toEqual(['Rendiconto 2025', 'Verbale che approva il bilancio']);
        expect(finestra.findAll('[data-riga-documento] [data-scegli]').map((c) => c.attributes('aria-pressed'))).toEqual(['true', 'true']);
        expect(finestra.find('[data-riepilogo-spostamento]').text()).toBe('2 documenti: scegli dove');
        expect(finestra.find('[data-azione="sposta-scelti"]').attributes('disabled')).toBeDefined();
        // Il menu comune non offre la categoria da cui si sposta.
        expect(finestra.find('[data-menu-destinazione]').attributes('data-opzioni')).toBe('Contratti,Verbali');
    });

    test('tutti insieme: la categoria scelta, «Sposta», e la richiesta con i documenti scelti', async () => {
        const finestra = monta();
        await finestra.find('[data-scegli-destinazione="9"]').trigger('click');
        expect(finestra.find('[data-riepilogo-spostamento]').text()).toBe('2 documenti in «Contratti»');
        await finestra.find('[data-azione="sposta-scelti"]').trigger('click');

        const [url, dati, opzioni] = ultimaRichiesta();
        expect(url).toBe('/admin.categorie.sposta?categoria=3');
        expect(dati).toEqual({ a: 9, ids: [201, 202], allegati: false });
        expect(opzioni).toMatchObject({ preserveScroll: true, preserveState: true, only: ['categorie', 'meta', 'flash'] });
    });

    test('una casella tolta: si sposta solo l\'altro; «Togli la selezione» e «Seleziona tutti»', async () => {
        const finestra = monta();
        await finestra.findAll('[data-riga-documento] [data-scegli]')[0].trigger('click');
        expect(finestra.find('[data-riepilogo-spostamento]').text()).toBe('1 documento: scegli dove');
        await finestra.find('[data-scegli-tutte-le-righe]').trigger('click');
        expect(finestra.find('[data-riepilogo-spostamento]').text()).toBe('Nessuno scelto');
        await finestra.find('[data-scegli-tutte-le-righe]').trigger('click');
        expect(finestra.find('[data-riepilogo-spostamento]').text()).toBe('2 documenti: scegli dove');

        await finestra.findAll('[data-riga-documento] [data-scegli]')[0].trigger('click');
        await finestra.find('[data-scegli-destinazione="4"]').trigger('click');
        await finestra.find('[data-azione="sposta-scelti"]').trigger('click');
        expect(ultimaRichiesta()[1]).toEqual({ a: 4, ids: [202], allegati: false });
    });

    test('ognuno dove serve: il menu della riga sposta subito solo quel documento, e non offre la categoria da cui si sposta', async () => {
        const finestra = monta();
        const riga = finestra.find('[data-riga-documento="202"]');
        expect(riga.findAll('.voce').map((v) => v.text())).toEqual(['Contratti', 'Verbali']);
        await riga.findAll('.voce')[1].trigger('click');
        expect(ultimaRichiesta()[1]).toEqual({ a: 4, ids: [202], allegati: false });
    });

    test('riuscito lo spostamento, la finestra lo dice alla pagina; le righe spostate se ne vanno e le scelte restano sulle altre', async () => {
        const finestra = monta();
        await finestra.find('[data-riga-documento="201"] .voce').trigger('click');
        (ultimaRichiesta()[2] as { onSuccess: () => void }).onSuccess();
        expect(finestra.emitted('spostati')).toHaveLength(1);

        await finestra.setProps({ categoria: categoria({ documenti_count: 1, documenti: [{ id: 202, name: 'Verbale che approva il bilancio' }] }) } as never);
        await nextTick();
        expect(finestra.findAll('[data-riga-documento]')).toHaveLength(1);
        expect(finestra.find('[data-riepilogo-spostamento]').text()).toBe('1 documento: scegli dove');
        expect(finestra.find('[data-scegli-tutte-le-righe]').exists()).toBe(false);
    });

    test('gli allegati delle schede: una riga sola, scelta con gli altri, che si sposta insieme o dal suo menu', async () => {
        const finestra = monta({ categoria: categoria({ allegati_count: 3 }) });
        expect(finestra.find('[data-riga-allegati]').text()).toContain('3 allegati nelle schede di fatture, persone o fornitori');
        expect(finestra.find('[data-riepilogo-spostamento]').text()).toBe('2 documenti e 3 allegati: scegli dove');

        await finestra.find('[data-scegli-destinazione="9"]').trigger('click');
        await finestra.find('[data-azione="sposta-scelti"]').trigger('click');
        expect(ultimaRichiesta()[1]).toEqual({ a: 9, ids: [201, 202], allegati: true });

        // Finché uno spostamento è in corso non ne parte un altro.
        await finestra.find('[data-riga-allegati] .voce').trigger('click');
        expect(router.post).toHaveBeenCalledTimes(1);
        (ultimaRichiesta()[2] as { onFinish: () => void }).onFinish();
        await finestra.find('[data-riga-allegati] .voce').trigger('click');
        expect(ultimaRichiesta()[1]).toEqual({ a: 9, ids: [], allegati: true });
    });

    test('solo allegati: la frase li conta e dice di spostarli', () => {
        const finestra = monta({ categoria: categoria({ documenti_count: 0, documenti: [], allegati_count: 1 }) });
        expect(finestra.find('[data-descrizione]').text()).toBe(
            'C’è un allegato che usa «Bilanci», nella scheda di una fattura, di una persona o di un fornitore. Spostalo in un’altra categoria: quando non la usa più nessuno, si elimina.',
        );
        expect(finestra.find('[data-riga-allegati]').exists()).toBe(true);
    });
});

describe('La finestra della categoria bloccata — chi non può spostare, e «Fatture»', () => {
    test('senza il permesso di modificare: chi la usa, con i nomi che aprono l\'archivio, e come si risolve', () => {
        const finestra = monta({ puoSpostare: false, categoria: categoria({ allegati_count: 2 }) });
        expect(finestra.find('[data-descrizione]').text()).toBe('documenti.categoria_bloccata.intro|2|Bilanci');
        const nomi = finestra.findAll('[data-documenti-che-la-usano] a');
        expect(nomi.map((n) => n.text())).toEqual(['Rendiconto 2025', 'Verbale che approva il bilancio']);
        expect(nomi[0].attributes('href')).toBe('/admin.documenti.index?name=Rendiconto 2025');
        expect(finestra.find('[data-allegati-che-la-usano]').text()).toContain('si cambiano da lì');
        expect(finestra.text()).toContain('documenti.categoria_bloccata.come');
        expect(finestra.find('[data-scegli]').exists()).toBe(false);
        expect(finestra.find('[data-azione="sposta-scelti"]').exists()).toBe(false);
    });

    test('«Fatture»: la usa il programma, si rinomina e basta, senza niente da spostare', () => {
        const finestra = monta({ categoria: categoria({ name: 'Fatture', del_programma: true, documenti_count: 0, documenti: [], allegati_count: 38 }) });
        expect(finestra.find('[data-descrizione]').text()).toBe('documenti.categoria_bloccata.del_programma');
        expect(finestra.find('[data-righe-da-spostare]').exists()).toBe(false);
        expect(finestra.text()).not.toContain('allegati');
    });
});
