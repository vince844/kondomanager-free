// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * L'agenda del portale nella forma degli elenchi (tappa 14, bozza A): `resources/js/pages/portale/agenda/Agenda.vue`.
 *
 * - La testa: «Nel mio calendario» (il `.ics` del palazzo), «Nuova data» solo con il permesso, «Guida».
 * - Le caselle «Questo mese · Prossimi · Le mie rate · Del palazzo» con i numeri del server; si apre su «Prossimi», accesa senza la X; un clic
 *   sulla casella accesa torna a «Prossimi». La barra: la ricerca (pausa 300 ms) e l'ordine. Ogni scelta è una visita parziale.
 * - Le schede divise per mese, nessuna colonna a destra; «Ho fatto il bonifico» apre la finestra della rata; «Mostra anche i mesi dopo (N)».
 * - Il vuoto: della ricerca (con «Togli la ricerca»), della casella, e con un altro palazzo che ha delle date.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import type { PaginaAgenda, PromemoriaDellaRata } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) =>
        valori ? `${chiave} ${JSON.stringify(valori)}` : chiave,
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    getActiveLanguage: () => 'it',
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({
        props: {
            auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } },
            errors: {},
        },
        url: '/user/eventi',
    }),
}));

vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));

vi.mock('@/components/portale/agenda/GuidaDellAgenda.vue', () => ({
    default: {
        name: 'GuidaDellAgenda',
        props: ['open'],
        emits: ['update:open'],
        template: '<div data-guida-finta :data-aperta="String(open)" />',
    },
}));

vi.mock('@/components/eventi/EventDetailsDialog.vue', () => ({
    default: {
        name: 'EventDetailsDialog',
        props: { isOpen: Boolean, evento: Object, portale: Boolean },
        emits: ['close'],
        template: '<div data-finestra-rata :data-aperta="String(isOpen)" :data-evento-id="evento?.id" :data-portale="String(portale)" />',
    },
}));

vi.mock('vue-select', () => ({
    default: {
        name: 'VSelect',
        props: ['modelValue', 'options', 'label', 'reduce', 'searchable', 'clearable', 'filterable', 'placeholder', 'getOptionLabel', 'appendToBody'],
        emits: ['update:modelValue', 'option:selected'],
        template: '<div class="v-select-finto" />',
    },
}));

import Agenda from '@/pages/portale/agenda/Agenda.vue';

const PROMEMORIA: PromemoriaDellaRata = {
    id: 990604,
    titolo: 'Scadenza Rata 4',
    descrizione: 'Rata 4 gestione ordinaria 2026',
    data_inizio: '2026-12-31T00:00:00+01:00',
    data_fine: null,
    tutto_il_giorno: true,
    tipo: 'scadenza_rata',
    stato: 'da_pagare',
    colore: '#f59e0b',
    meta: {
        amount_cents: 31200,
        status: 'unpaid',
    },
};

function propsDiBase(override: Partial<PaginaAgenda> = {}): PaginaAgenda {
    return {
        palazzi: [
            {
                id: 6,
                nome: 'Condominio Via Roma 12',
                indirizzo: 'Via Roma 12',
                qualifica: 'proprietario',
                stato: 'in_scadenza',
                da_pagare: 31200,
                scaduto: 0,
                credito: 0,
                prossima_scadenza: '2026-12-31',
                unita: 2,
                dettaglio: 'Interno 4',
                in_verifica: 0,
                rifiutate: 0,
            },
        ],
        scelto: 6,
        palazzo: 'Condominio Via Roma 12',
        oggi: '2026-11-22',
        filtro: 'prossimi',
        cerca: '',
        ordine: 'vicina',
        conteggi: { mese: 1, prossimi: 3, rate: 1, palazzo: 2 },
        voci: [
            {
                id: 'ag-6-acqua',
                tipo: 'condominio',
                giorno: '2026-11-27',
                mese: '2026-11',
                giorno_numero: '27',
                mese_corto: 'NOV',
                settimana: 'ven',
                titolo: 'Chiusura dell’acqua',
                dettaglio: 'dalle 9 alle 13',
                importo: null,
                stato_rata: null,
                href: null,
                azione: null,
                promemoria: null,
                segnalabile: false,
                orario: 'dalle 9 alle 13',
                descrizione: 'Lavori sulla colonna principale.',
                unita: '',
                posizione_href: null,
                calendario_url: '/user/eventi/calendario.ics?condominio=6&voce=ag-6-acqua',
            },
            {
                id: 'ag-6-990801',
                tipo: 'assemblea',
                giorno: '2026-12-15',
                mese: '2026-12',
                giorno_numero: '15',
                mese_corto: 'DIC',
                settimana: 'mar',
                titolo: 'Assemblea ordinaria',
                dettaglio: 'seconda convocazione alle 18:30',
                importo: null,
                stato_rata: null,
                href: '/user/assemblee/990801',
                azione: 'apri_assemblea',
                promemoria: null,
                segnalabile: false,
                orario: 'alle 18:30',
                descrizione: '',
                unita: '',
                posizione_href: null,
                calendario_url: '/user/eventi/calendario.ics?condominio=6&voce=ag-6-990801',
            },
            {
                id: 'ag-6-990604',
                tipo: 'rata',
                giorno: '2026-12-31',
                mese: '2026-12',
                giorno_numero: '31',
                mese_corto: 'DIC',
                settimana: 'gio',
                titolo: 'Rata 4 · gestione ordinaria 2026',
                dettaglio: 'Interno 4, scala B e box 2',
                importo: 31200,
                stato_rata: 'da_pagare',
                href: null,
                azione: null,
                promemoria: PROMEMORIA,
                segnalabile: true,
                orario: '',
                descrizione: '',
                unita: 'Interno 4',
                posizione_href: '/user/posizione?condominio=6',
                calendario_url: '/user/eventi/calendario.ics?condominio=6&voce=ag-6-990604',
            },
        ],
        giorni_calendario: [
            { giorno: '2026-11-27', tipi: ['condominio'] },
            { giorno: '2026-12-15', tipi: ['assemblea'] },
            { giorno: '2026-12-31', tipi: ['rata'] },
        ],
        ha_mesi_dopo: true,
        mesi_dopo: 4,
        mostra_tutti_mesi: false,
        prossima_rata: {
            titolo: 'Rata 4',
            descrizione: 'Gestione ordinaria 2026',
            importo: 31200,
            scadenza: '2026-12-31',
            giorni_mancanti: 39,
            stato: 'da_pagare',
            posizione_href: '/user/posizione?condominio=6',
            promemoria: PROMEMORIA,
            segnalabile: true,
        },
        calendario_url: '/user/eventi/calendario.ics?condominio=6',
        nuova_href: null,
        conteggi_menu: { assemblee: 1, documenti: 2 },
        ...override,
    };
}

const VISITA = expect.objectContaining({ preserveScroll: true, preserveState: true, replace: true });

describe('Agenda.vue', () => {
    beforeEach(() => {
        (globalThis as Record<string, unknown>).route = (nome: string) =>
            nome === 'user.eventi.index' ? '/user/eventi' : `/${nome}`;
        vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    test('le caselle con i numeri del server, «Prossimi» accesa senza la X; i mesi; nessuna colonna a destra; il calendario del palazzo', () => {
        const wrapper = mount(Agenda, { props: propsDiBase() });

        const caselle = wrapper.findAll('[data-card-filtro]');
        expect(caselle.map((c) => c.attributes('data-card-filtro'))).toEqual(['mese', 'prossimi', 'rate', 'palazzo']);
        expect(caselle.map((c) => c.text())).toEqual([
            'portale.agenda.caselle.mese1',
            'portale.agenda.caselle.prossimi3',
            'portale.agenda.caselle.rate1',
            'portale.agenda.caselle.palazzo2',
        ]);
        expect(caselle.map((c) => c.attributes('aria-pressed'))).toEqual(['false', 'true', 'false', 'false']);
        expect(caselle[1].find('svg').exists()).toBe(false);

        expect(wrapper.findAll('[data-mese]').map((el) => el.attributes('data-mese'))).toEqual(['2026-11', '2026-12']);
        expect(wrapper.findAll('[data-voce-agenda]').map((v) => v.attributes('data-voce-agenda'))).toEqual(['ag-6-acqua', 'ag-6-990801', 'ag-6-990604']);
        expect(wrapper.find('[data-colonna="laterale"]').exists()).toBe(false);
        expect(wrapper.find('a[data-azione="esporta-calendario"]').attributes('href')).toBe('/user/eventi/calendario.ics?condominio=6');
        expect(wrapper.find('[data-azione="nuova-data"]').exists()).toBe(false);
    });

    test('tappa 16: «Modifica» nel piede, dopo «Aggiungi al calendario», solo nella voce che il server manda con modifica_href', () => {
        const base = propsDiBase();
        const voci = base.voci.map((v) => (v.id === 'ag-6-acqua' ? { ...v, modifica_href: '/user/eventi/990701/edit' } : v));
        const wrapper = mount(Agenda, { props: { ...base, voci } });

        const acqua = wrapper.find('[data-voce-agenda="ag-6-acqua"]');
        const modifica = acqua.find('[data-azione="modifica"]');
        expect(modifica.attributes('data-link')).toBeDefined();
        expect(modifica.attributes('href')).toBe('/user/eventi/990701/edit');
        expect(modifica.text()).toBe('portale.agenda.azioni.modifica');
        const calendario = acqua.find('[data-azione="aggiungi-al-calendario"]').element;
        expect(Boolean(calendario.compareDocumentPosition(modifica.element) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);
        // Le altre voci, e la rata, senza.
        expect(wrapper.findAll('[data-azione="modifica"]')).toHaveLength(1);
    });

    test('19/12: su una data che si ripete «Modifica» chiede «Solo quella di …» o «Tutta la serie», come nello studio, e apre l\'indirizzo scelto', async () => {
        const visite: string[] = [];
        vi.spyOn(router, 'visit').mockImplementation(((href: string) => {
            visite.push(href);
        }) as never);
        const base = propsDiBase();
        const soloQuella = '/user/eventi/990701/edit?mode=only_this&occurrence_date=2026-11-27T09%3A00%3A00.000000Z';
        const tutta = '/user/eventi/990701/edit?mode=all';
        const voci = base.voci.map((v) => (v.id === 'ag-6-acqua' ? { ...v, modifica_href: soloQuella, modifica_serie_href: tutta } : v));
        const wrapper = mount(Agenda, { props: { ...base, voci }, attachTo: document.body });
        const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;

        // Un pulsante, non più un collegamento: la pagina si apre dopo la scelta.
        const modifica = wrapper.find('[data-voce-agenda="ag-6-acqua"] [data-azione="modifica"]');
        expect(modifica.element.tagName).toBe('BUTTON');
        expect(modifica.attributes('data-link')).toBeUndefined();
        expect(q('[data-finestra="serie-della-voce"]')).toBeNull();

        await modifica.trigger('click');
        await flushPromises();
        const finestra = q('[data-finestra="serie-della-voce"]');
        expect(finestra?.textContent).toContain('portale.agenda.serie.testo {"titolo":"Chiusura dell’acqua"}');
        expect(q('[data-scelta-serie="solo_quella"]')?.textContent).toContain('portale.agenda.serie.solo_quella {"giorno":"venerdì 27 novembre"}');
        expect(q('[data-scelta-serie="tutta"]')?.textContent).toContain('portale.agenda.serie.tutta');
        // Parte da «Solo quella», la scelta che cambia meno.
        expect((q('[data-scelta-serie="solo_quella"] input') as HTMLInputElement).checked).toBe(true);

        // «Annulla» chiude e non apre niente.
        q('[data-azione="annulla-serie"]')?.click();
        await flushPromises();
        expect(q('[data-finestra="serie-della-voce"]')).toBeNull();
        expect(visite).toEqual([]);

        // «Continua» con «Solo quella»: il modulo su quel giorno.
        await modifica.trigger('click');
        await flushPromises();
        q('[data-azione="continua-serie"]')?.click();
        await flushPromises();
        expect(visite).toEqual([soloQuella]);

        // Riaperta riparte da «Solo quella»; con «Tutta la serie»: il modulo su tutte le date.
        await modifica.trigger('click');
        await flushPromises();
        expect((q('[data-scelta-serie="solo_quella"] input') as HTMLInputElement).checked).toBe(true);
        (q('[data-scelta-serie="tutta"] input') as HTMLInputElement).click();
        await flushPromises();
        q('[data-azione="continua-serie"]')?.click();
        await flushPromises();
        expect(visite).toEqual([soloQuella, tutta]);

        wrapper.unmount();
    });

    test('le schede: l\'orario o l\'importo nel piede, «Aggiungi al calendario» della voce; il piede chiuso al telefono', () => {
        const wrapper = mount(Agenda, { props: propsDiBase() });
        const acqua = wrapper.find('[data-voce-agenda="ag-6-acqua"]');
        expect(acqua.find('[data-campo="testo"]').text()).toBe('Lavori sulla colonna principale.');
        expect(acqua.find('[data-campo="orario"]').text()).toBe('dalle 9 alle 13');
        expect(acqua.find('[data-badge="tipo"]').text()).toBe('portale.agenda.categorie.condominio');
        expect(acqua.find('a[data-azione="aggiungi-al-calendario"]').attributes('href')).toBe('/user/eventi/calendario.ics?condominio=6&voce=ag-6-acqua');
        expect(acqua.find('[data-azione="dettagli"]').exists()).toBe(true);

        const rata = wrapper.find('[data-voce-agenda="ag-6-990604"]');
        expect(rata.find('[data-campo="importo"]').text()).toContain('Interno 4');
        expect(rata.find('[data-campo="testo"]').text()).toBe('Interno 4, scala B e box 2');
        expect(rata.find('[data-azione="segnala-bonifico"]').text()).toBe('portale.agenda.azioni.bonifico');
        expect(rata.find('[data-azione="come-pagare"]').exists()).toBe(false);
    });

    test('«Ho fatto il bonifico» apre la finestra della rata; una rata scaduta non segnalabile ha «Come pagare»', async () => {
        const wrapper = mount(Agenda, { props: propsDiBase() });
        await wrapper.find('[data-azione="segnala-bonifico"]').trigger('click');
        expect(wrapper.find('[data-finestra-rata]').attributes('data-aperta')).toBe('true');
        expect(wrapper.find('[data-finestra-rata]').attributes('data-evento-id')).toBe('990604');
        // La finestra del portale, senza viola (decisione 1515).
        expect(wrapper.find('[data-finestra-rata]').attributes('data-portale')).toBe('true');

        const base = propsDiBase();
        const scaduta = mount(Agenda, {
            props: { ...base, voci: base.voci.map((v) => (v.tipo === 'rata' ? { ...v, stato_rata: 'scaduta' as const, segnalabile: false } : v)) },
        });
        expect(scaduta.find('a[data-azione="come-pagare"]').attributes('href')).toBe('/user/posizione?condominio=6');
        expect(scaduta.find('[data-azione="segnala-bonifico"]').exists()).toBe(false);
        expect(scaduta.find('[data-voce-agenda="ag-6-990604"] [data-badge="stato"]').text()).toBe('portale.agenda.stati_rata.scaduta');
    });

    test('decisione 1538: una rata coperta dal credito ha «Dettaglio», che apre la sua finestra, al posto di «Ho fatto il bonifico»', async () => {
        const base = propsDiBase();
        const wrapper = mount(Agenda, {
            props: {
                ...base,
                voci: base.voci.map((v) => (v.tipo === 'rata' ? { ...v, stato_rata: 'scaduta' as const, segnalabile: false, coperta: true } : v)),
            },
        });
        const rata = wrapper.find('[data-voce-agenda="ag-6-990604"]');
        expect(rata.find('[data-azione="segnala-bonifico"]').exists()).toBe(false);
        expect(rata.find('[data-azione="come-pagare"]').exists()).toBe(false);
        const dettaglio = rata.find('button[data-azione="dettaglio"]');
        expect(dettaglio.text()).toBe('portale.agenda.azioni.dettaglio');
        await dettaglio.trigger('click');
        expect(wrapper.find('[data-finestra-rata]').attributes('data-aperta')).toBe('true');
        expect(wrapper.find('[data-finestra-rata]').attributes('data-evento-id')).toBe('990604');
    });

    test('con più palazzi il menu del palazzo della Casa (`MenuDelPalazzo`), non il campo di prima; il cambio visita l\'agenda del palazzo', () => {
        expect(mount(Agenda, { props: propsDiBase() }).findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(false);
        const due = mount(Agenda, {
            props: propsDiBase({
                palazzi: [
                    { id: 6, nome: 'Condominio Via Roma 12', qualifica: 'Proprietario', disponibile: true, motivo: null, riepilogo: null },
                    { id: 7, nome: 'Condominio delle Magnolie', qualifica: 'Inquilino', disponibile: true, motivo: null, riepilogo: null },
                ],
            } as never),
        });
        // Il campo di prima era un menu `vue-select`: non c'è, né un altro menu a tendina.
        expect(due.findAll('select, .v-select, [role="combobox"]')).toHaveLength(0);
        const menu = due.findComponent({ name: 'MenuDelPalazzo' });
        expect(menu.props('scelto')).toBe(6);
        menu.vm.$emit('scelto', 7);
        expect(router.get).toHaveBeenLastCalledWith('/user/eventi', { condominio: 7 }, expect.objectContaining({ preserveScroll: true }));
    });

    test('una casella, l\'ordine e i mesi dopo sono visite parziali; la casella accesa torna a «Prossimi»', async () => {
        const wrapper = mount(Agenda, { props: propsDiBase() });

        await wrapper.find('[data-card-filtro="rate"]').trigger('click');
        expect(router.get).toHaveBeenLastCalledWith('/user/eventi', { condominio: 6, filtro: 'rate' }, VISITA);

        wrapper.findAllComponents({ name: 'MenuFiltroSelect' })[0].vm.$emit('update:modelValue', 'lontana');
        expect(router.get).toHaveBeenLastCalledWith('/user/eventi', { condominio: 6, ordine: 'lontana' }, VISITA);

        const mostra = wrapper.find('[data-azione="mostra-dopo"]');
        expect(mostra.text()).toBe('portale.agenda.mostra_dopo_quante#4 {"count":4}');
        await mostra.trigger('click');
        expect(router.get).toHaveBeenLastCalledWith('/user/eventi', { condominio: 6, mesi: 'tutti' }, VISITA);

        const rate = mount(Agenda, { props: propsDiBase({ filtro: 'rate' }) });
        await rate.find('[data-card-filtro="rate"]').trigger('click');
        expect(router.get).toHaveBeenLastCalledWith('/user/eventi', { condominio: 6 }, VISITA);

        const tutti = mount(Agenda, { props: propsDiBase({ ha_mesi_dopo: false, mesi_dopo: 0, mostra_tutti_mesi: true }) });
        await tutti.find('[data-azione="mostra-meno"]').trigger('click');
        expect(router.get).toHaveBeenLastCalledWith('/user/eventi', { condominio: 6 }, VISITA);
    });

    test('la ricerca parte 300 ms dopo l\'ultima lettera e riparte dai due mesi', async () => {
        vi.useFakeTimers();
        const wrapper = mount(Agenda, { props: propsDiBase({ mostra_tutti_mesi: true }) });
        const campo = wrapper.find('input[data-campo="cerca"]');
        expect(campo.attributes('placeholder')).toBe('portale.agenda.cerca');
        await campo.setValue('acqua');
        vi.advanceTimersByTime(299);
        expect(router.get).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(router.get).toHaveBeenCalledWith('/user/eventi', { condominio: 6, cerca: 'acqua' }, VISITA);
    });

    test('il vuoto della ricerca toglie la ricerca; «Prossimi» vuoto con una rata scaduta porta a «Le mie rate»', async () => {
        const cerca = mount(Agenda, { props: propsDiBase({ voci: [], cerca: 'zzz', conteggi: { mese: 0, prossimi: 0, rate: 0, palazzo: 0 } }) });
        expect(cerca.find('[data-riga="filtri"]').exists()).toBe(true);
        expect(cerca.text()).toContain('portale.agenda.vuoti.cerca_titolo {"cerca":"zzz"}');
        await cerca.find('[data-azione="vuoto"]').trigger('click');
        expect(router.get).toHaveBeenLastCalledWith('/user/eventi', { condominio: 6 }, VISITA);

        const scaduta = mount(Agenda, { props: propsDiBase({ voci: [], conteggi: { mese: 0, prossimi: 0, rate: 1, palazzo: 0 } }) });
        expect(scaduta.text()).toContain('portale.agenda.vuoti.prossimi_titolo');
        await scaduta.find('[data-azione="vuoto"]').trigger('click');
        expect(router.get).toHaveBeenLastCalledWith('/user/eventi', { condominio: 6, filtro: 'rate' }, VISITA);
    });

    test('vuota del tutto, come le segnalazioni (1538 (8)): caselle e ricerca sempre, niente riga dell\'altro palazzo; «Nuova data» solo con il permesso; la guida', async () => {
        const wrapper = mount(Agenda, {
            props: propsDiBase({
                voci: [],
                conteggi: { mese: 0, prossimi: 0, rate: 0, palazzo: 0 },
                giorni_calendario: [],
                ha_mesi_dopo: false,
                mesi_dopo: 0,
                prossima_rata: null,
                calendario_url: null,
                nuova_href: '/user/eventi/create',
            }),
        });

        expect(wrapper.find('[data-riga="filtri"]').exists()).toBe(true);
        expect(wrapper.find('[data-vuoto]').exists()).toBe(true);
        expect(wrapper.find('a[href="/user/eventi?condominio=2"]').exists()).toBe(false);
        expect(wrapper.find('[data-azione="nuova-data"]').attributes('href')).toBe('/user/eventi/create');

        await wrapper.find('[data-azione="guida"]').trigger('click');
        expect(wrapper.find('[data-guida-finta]').attributes('data-aperta')).toBe('true');
    });
});
