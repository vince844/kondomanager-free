// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco degli esercizi, la porta dell'apertura (decisioni 1094, 1110, 1145): il pulsante nero «Apri il 2027» dalla prop `apertura` del server
 * (`{ etichetta, si_apre_dal, attiva, href }`, `null` senza un esercizio in corso); prima del giorno dopo la fine dell'in corso è spento e dice da quando.
 * Il sottotitolo e la scheda «Fine anno» non dicono più di non usare «Chiuso» né di tenere aperto l'esercizio in corso: dicono l'apertura.
 *
 * Coda 989 (decisione 1194): tre schede brevi in alto, il resto nella guida a cassetto «Guida: gli esercizi»; niente barra verde dopo il clic, e
 * «Crea il piano rate del 2027» nella fila dei pulsanti, solo subito dopo il clic; «Dispense dei sei mesi» è un pulsante chiaro, a sinistra.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const pagina = vi.hoisted(() => ({ props: { flash: {} as Record<string, unknown> } }));
vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href', 'prefetch'], template: '<a :href="href" :data-prefetch="prefetch === \'\' || prefetch ? \'si\' : \'no\'"><slot /></a>' },
    usePage: () => pagina,
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generatePath: (p: string) => `/admin/${p}` }) }));

const Pagina = (await import('./EserciziList.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; pagina.props.flash = {}; });

const monta = (apertura: unknown) => (w = mount(Pagina, {
    props: {
        condominio: { id: 12, nome: 'Via Roma 12' }, condomini: [], esercizi: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
        apertura,
    } as never,
    global: {
        stubs: {
            GestionaleLayout: { template: '<div><slot /></div>' }, DataTable: true, Alert: true,
            PageHeaderGuide: { name: 'PageHeaderGuide', props: { pageTitle: String, pageSubtitle: String, guides: Array, hasTextGuide: Boolean, textGuideTitle: String }, emits: ['open-text-guide'],
                template: '<header :data-sottotitolo="pageSubtitle"><button v-if="hasTextGuide" data-testid="apri-guida" @click="$emit(\'open-text-guide\')">{{ textGuideTitle }}</button><slot name="actions" /></header>' },
            EserciziGuide: { name: 'EserciziGuide', props: ['open', 'anno'], template: '<aside />' },
        },
    },
}));

describe('l\'elenco degli esercizi: «Apri il 2027»', () => {
    test('dal giorno dopo la fine dell\'in corso il pulsante nero porta all\'apertura', () => {
        const p = monta({ etichetta: '2027', si_apre_dal: '2027-01-01', attiva: true, href: '/admin/gestionale/12/esercizi/apertura' });
        const pulsante = p.get('[data-testid="apri-esercizio"]');
        expect(pulsante.element.tagName).toBe('A');
        expect(pulsante.text()).toBe('Apri il 2027');
        expect(pulsante.attributes('href')).toBe('/admin/gestionale/12/esercizi/apertura');
        expect(pulsante.attributes('data-prefetch')).toBe('si');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-neutral-950']));
    });

    test('prima è spento e dice da quando (decisione 1094)', () => {
        const pulsante = monta({ etichetta: '2027', si_apre_dal: '2027-01-01', attiva: false, href: '/admin/gestionale/12/esercizi/apertura' })
            .get('[data-testid="apri-esercizio"]');
        expect(pulsante.element.tagName).toBe('BUTTON');
        expect(pulsante.attributes('disabled')).toBeDefined();
        expect(pulsante.text()).toBe('Apri il 2027 dal 01/01/2027');
    });

    test('senza un esercizio in corso il pulsante non c\'è', () => {
        expect(monta(null).find('[data-testid="apri-esercizio"]').exists()).toBe(false);
    });
});

describe('l\'elenco degli esercizi: le frasi', () => {
    test('il sottotitolo è la frase sola della bozza della 1194, senza «Chiuso» né «tieni aperto»', () => {
        const sottotitolo = monta(null).get('header').attributes('data-sottotitolo')!;
        // La bozza approvata della 1194: la frase sola. La seconda ripeteva la scheda «Fine anno» (prova a video, 08/12).
        expect(sottotitolo).toBe('Gli anni contabili del condominio.');
    });

    test('la scheda «Fine anno» è breve e dice l\'anno del pulsante (in un anno a cavallo «2026/2027»), senza «Chiuso» né «tieni aperto» (1194)', () => {
        const scheda = (apertura: unknown) => (monta(apertura).findComponent({ name: 'PageHeaderGuide' }).props('guides') as Array<{ title: string; description: string }>)
            .find((g) => g.title === 'Fine anno')!.description;
        expect(scheda({ etichetta: '2026/2027', si_apre_dal: '2026-11-01', attiva: true, href: '/x', finisce: 'l\'«Esercizio 2025/2026»' }))
            .toBe('Finito l\'anno, «Apri il 2026/2027» apre il nuovo in cinque passi. Il vecchio resta terminato finché l\'assemblea non approva il rendiconto: poi «Approva l\'«Esercizio 2025/2026»».');
        w?.unmount();
        expect(scheda({ etichetta: '2027', si_apre_dal: '2027-01-01', attiva: true, href: '/x', finisce: 'il 2026' }))
            .toBe('Finito l\'anno, «Apri il 2027» apre il nuovo in cinque passi. Il vecchio resta terminato finché l\'assemblea non approva il rendiconto: poi «Approva il 2026».');
        w?.unmount();
        // Senza un esercizio in corso il pulsante non c'è, e la frase non dice un anno.
        const senza = scheda(null);
        expect(senza).toContain('il pulsante dell\'apertura apre il nuovo in cinque passi');
        expect(senza).not.toMatch(/Apri il \d/);
    });

    test('le tre schede in alto: «Ciclo contabile» senza «master», «Transizione fluida» com\'era (1194 (1))', () => {
        const guide = monta(null).findComponent({ name: 'PageHeaderGuide' }).props('guides') as Array<{ title: string; description: string }>;
        expect(guide.map((g) => g.title)).toEqual(['Ciclo contabile', 'Transizione fluida', 'Fine anno']);
        expect(guide[0].description).toBe('L\'esercizio è l\'anno contabile (es. 2024): raggruppa le gestioni ordinarie e straordinarie del periodo.');
        expect(guide[1].description).toBe('Il sistema ti permette di gestire i mesi a cavallo d\'anno senza interruzioni operative sui pagamenti e sulle fatture.');
    });

    test('nessuna scheda dice «Chiuso» o «tieni aperto»', () => {
        const guide = monta(null).findComponent({ name: 'PageHeaderGuide' }).props('guides') as Array<{ title: string; description: string }>;
        const fine = guide.find((g) => g.title === 'Fine anno')!;
        expect(fine.description).not.toContain('Chiuso');
        expect(fine.description).not.toContain('tieni aperto');
        for (const g of guide) expect(g.description).not.toMatch(/«Chiuso»|tieni aperto/);
    });
});

describe('l\'elenco degli esercizi: la guida a cassetto (decisione 1194 (2))', () => {
    test('«Guida» nell\'intestazione apre «Guida: gli esercizi», con l\'anno vero del pulsante dell\'apertura', async () => {
        const p = monta({ etichetta: '2026/2027', si_apre_dal: '2026-10-01', attiva: true, href: '/x' });
        const guida = p.findComponent({ name: 'EserciziGuide' });
        expect(guida.props('open')).toBe(false);
        expect(guida.props('anno')).toBe('2026/2027');
        expect(p.get('[data-testid="apri-guida"]').text()).toBe('Guida');
        await p.get('[data-testid="apri-guida"]').trigger('click');
        expect(p.findComponent({ name: 'EserciziGuide' }).props('open')).toBe(true);
    });

    test('senza un esercizio in corso la guida riceve l\'anno vuoto', () => {
        expect(monta(null).findComponent({ name: 'EserciziGuide' }).props('anno')).toBeNull();
    });
});

describe('l\'elenco degli esercizi: subito dopo il clic (decisioni 1154, 1170, 1194 (3))', () => {
    const flash = (extra: Record<string, unknown> = {}) => {
        pagina.props.flash = { esercizio_aperto: { aperto: 'Esercizio 2027', terminato: 'Esercizio 2026', riepilogo: '/admin/gestionale/12/esercizi/31/riepilogo-apertura',
            piano_rate: '/admin/gestionale/12/esercizi/31/piani-rate/create?gestione_id=5', anni: '2027', ...extra } };
    };

    test('niente barra verde: «Crea il piano rate del 2027» è nella fila dei pulsanti, nero da 30 px, prima di «Apri il …»', () => {
        flash();
        const p = monta({ etichetta: '2028', si_apre_dal: '2028-01-01', attiva: false, href: '/x' });
        expect(p.find('[data-testid="riepilogo-appena-aperto"]').exists()).toBe(false);
        expect(p.find('[data-testid="scarica-riepilogo"]').exists()).toBe(false);
        const pulsante = p.get('[data-testid="crea-piano-rate"]');
        expect(pulsante.element.tagName).toBe('A');
        expect(pulsante.text()).toBe('Crea il piano rate del 2027');
        expect(pulsante.attributes('href')).toBe('/admin/gestionale/12/esercizi/31/piani-rate/create?gestione_id=5');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-neutral-950']));
        // Nella stessa fila di «Apri il 2028», e prima.
        const fila = pulsante.element.parentElement!;
        const figli = Array.from(fila.children);
        expect(figli.indexOf(pulsante.element)).toBeLessThan(figli.indexOf(p.get('[data-testid="apri-esercizio"]').element));
    });

    test('in un anno a cavallo il nome dice i due anni; senza un anno dice «del nuovo esercizio»', () => {
        flash({ anni: '2026/2027' });
        expect(monta(null).get('[data-testid="crea-piano-rate"]').text()).toBe('Crea il piano rate del 2026/2027');
        w?.unmount();
        flash({ anni: null });
        expect(monta(null).get('[data-testid="crea-piano-rate"]').text()).toBe('Crea il piano rate del nuovo esercizio');
    });

    test('in una visita dopo, senza il flash, il pulsante non c\'è; senza l\'indirizzo nel flash neanche', () => {
        expect(monta(null).find('[data-testid="crea-piano-rate"]').exists()).toBe(false);
        w?.unmount();
        flash({ piano_rate: null });
        expect(monta(null).find('[data-testid="crea-piano-rate"]').exists()).toBe(false);
    });

    test('le colonne ricevono gli indirizzi dei riepiloghi della pagina: il riepilogo resta sotto il nome del nuovo', () => {
        const riepiloghi = { 31: '/admin/gestionale/12/esercizi/31/riepilogo-apertura' };
        const tabella = mount(Pagina, {
            props: { condominio: { id: 12, nome: 'Via Roma 12' }, condomini: [], esercizi: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
                apertura: null, riepiloghi } as never,
            global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, Alert: true, PageHeaderGuide: true, EserciziGuide: true,
                DataTable: { name: 'DataTable', props: ['columns'], template: '<div />' } } },
        });
        const colonne = tabella.findComponent({ name: 'DataTable' }).props('columns') as Array<{ accessorKey?: string; cell?: (c: unknown) => unknown }>;
        const nome = colonne.find((c) => c.accessorKey === 'nome')!;
        const Cella = defineComponent({ render: () => h('div', [nome.cell!({ row: { original: { id: 31 }, getValue: () => 'Esercizio 2027' } }) as never]) });
        expect(mount(Cella).get('[data-riepilogo]').attributes('href')).toBe('/admin/gestionale/12/esercizi/31/riepilogo-apertura');
        tabella.unmount();
    });

    test('il pulsante non crea niente: è un collegamento, e il passo «Conferma» del wizard resta com\'è', () => {
        const wizard = readFileSync(resolve(process.cwd(), 'resources/js/pages/gestionale/esercizi/AperturaEsercizio.vue'), 'utf8');
        expect(wizard).toContain('Il piano rate del');
        expect(wizard).toContain('lo crei dopo, dal preventivo');
    });
});

describe('l\'elenco degli esercizi: dopo «Approva il …»', () => {
    const approvato = { esercizio_id: 5, nome: 'Esercizio 2025', anno: '2025', frase: 'Il 2025 è approvato e il conguaglio è nel nuovo esercizio.', rinviato: false };
    const conRiga = (flash: string) => {
        pagina.props.flash = { message: { message: flash, type: 'success' } };
        return (w = mount(Pagina, {
            props: { condominio: { id: 12, nome: 'Via Roma 12' }, condomini: [], esercizi: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 }, apertura: null, esercizio_approvato: approvato } as never,
            global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, DataTable: true, Alert: { name: 'Alert', props: ['message', 'type'], template: '<p data-testid="fascia">{{ message }}</p>' }, PageHeaderGuide: true, EserciziGuide: true } },
        }));
    };

    test('la frase si legge una volta sola: la riga verde resta, la fascia con la stessa frase non c\'è', () => {
        const p = conRiga(approvato.frase);
        expect(p.get('[data-testid="riga-esercizio-approvato"]').text()).toBe(approvato.frase);
        expect(p.find('[data-testid="fascia"]').exists()).toBe(false);
    });

    test('un altro messaggio nella stessa visita si legge nella fascia', () => {
        expect(conRiga('Altro').get('[data-testid="fascia"]').text()).toBe('Altro');
    });
});

describe('l\'elenco degli esercizi: «Dispense dei sei mesi» (decisione 1194 (4))', () => {
    test('è un pulsante chiaro da 30 px con il martelletto, il primo a sinistra della fila', () => {
        const p = monta({ etichetta: '2027', si_apre_dal: '2027-01-01', attiva: true, href: '/x' });
        const dispense = p.get('[data-testid="dispense-sei-mesi"]');
        expect(dispense.text()).toBe('Dispense dei sei mesi');
        expect(dispense.attributes('href')).toBe('/admin/gestionale/:condominio/dispense-sei-mesi');
        expect(dispense.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'border-neutral-300']));
        expect(dispense.classes()).not.toContain('underline');
        expect(dispense.find('svg').exists()).toBe(true);
        const fila = dispense.element.parentElement!;
        expect(fila.firstElementChild).toBe(dispense.element);
        expect(fila.classList.contains('justify-between')).toBe(true);
    });
});
