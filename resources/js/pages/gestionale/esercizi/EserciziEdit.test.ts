// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La modifica di un esercizio (decisioni 1082, 1123): il campo «Stato» non c'è più; le date di un esercizio che non è in corso sono ferme e una frase
 * dice perché; per l'in corso, con date che lasciano fuori dal periodo delle registrazioni, il server risponde sotto `conferma_registrazioni_fuori` e la
 * pagina chiede conferma («Annulla», «Salva lo stesso», pulsanti di 30 px) come per i millesimi (1116), poi rimanda il modulo con la conferma.
 * Dalla decisione 1218 la pagina ha la grafica delle pagine vicine: la testata con le tre schede, due riquadri e «Annulla» e «Salva» nella barra in fondo.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const inviate: { url: string; dati: Record<string, unknown>; opzioni: any }[] = [];

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');

    return {
        Head: { template: '<span />' },
        Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
        usePage: () => ({ url: '/admin/gestionale/12/esercizi/7/edit', props: { flash: {} } }),
        useForm: (dati: Record<string, unknown>) => {
            const form: any = reactive({ ...dati, errors: {}, processing: false });
            let trasforma = (d: any) => d;
            form.transform = (f: any) => { trasforma = f; return form; };
            form.clearErrors = (...chiavi: string[]) => { for (const c of chiavi) delete form.errors[c]; };
            form.reset = () => undefined;
            form.put = (url: string, opzioni: any) => {
                const { errors, processing, clearErrors, reset, put, transform, ...campi } = form;
                inviate.push({ url, dati: trasforma(JSON.parse(JSON.stringify(campi))), opzioni });
            };
            return form;
        },
    };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/admin/${p}`, generateRoute: (n: string) => [n] }),
}));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Pagina = (await import('./EserciziEdit.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; inviate.length = 0; });

const passa = { template: '<div><slot /></div>' };
const monta = (stato: string) => (w = mount(Pagina, {
    props: {
        condominio: { id: 12, nome: 'Via Roma 12' },
        esercizio: { id: 7, nome: 'Esercizio 2026', descrizione: 'Ordinario', note: null, data_inizio: '2026-01-01', data_fine: '2026-12-31', stato },
    } as never,
    global: {
        stubs: {
            GestionaleLayout: passa, StoriaDellaScheda: { name: 'StoriaDellaScheda', template: '<span />' },
            'v-select': { name: 'VSelect', template: '<div class="v-select" />' },
            CampoGiorno: { props: ['modelValue', 'disabled'], template: '<input class="campo-data" :value="modelValue" :disabled="disabled" />' },
            PageHeaderGuide: { name: 'PageHeaderGuide', props: { pageTitle: String, guides: Array, storia: Object, backUrl: String, unaFila: Boolean, unaFilaSempre: Boolean, unaFilaColPercorso: Boolean }, template: '<header><StoriaDellaScheda /></header>' },
            EserciziGuide: { template: '<span />' }, CondominioDropdown: { template: '<span />' },
            AlertDialog: { props: ['open'], template: '<div v-if="open" data-testid="finestra"><slot /></div>' },
            AlertDialogContent: passa, AlertDialogHeader: passa, AlertDialogFooter: passa, AlertDialogTitle: passa, AlertDialogDescription: passa,
            AlertDialogCancel: { template: '<button type="button"><slot /></button>' },
            AlertDialogAction: { template: '<button type="button"><slot /></button>' },
        },
        mocks: { route: (nome: string) => `/${nome}` },
    },
}));
const testo = (p: VueWrapper) => p.text().replace(/\s+/g, ' ');
const frase = 'Con queste date 12 registrazioni dell\'«Esercizio 2026» restano fuori dal suo periodo: le trovi nei controlli dell\'apertura. Salva lo stesso?';

describe('la modifica dell\'esercizio senza il campo «Stato»', () => {
    test('il campo «Stato» non c\'è, e il modulo non lo manda', async () => {
        const p = monta('aperto');
        expect(p.findAll('label').map((l) => l.text())).not.toContain('Stato');
        expect(p.findComponent({ name: 'VSelect' }).exists()).toBe(false);
        await p.get('form').trigger('submit');
        expect(inviate[0].dati).not.toHaveProperty('stato');
        expect(inviate[0].dati).not.toHaveProperty('conferma_registrazioni_fuori');
    });

    test('la «Storia» della scheda resta', () => {
        expect(monta('aperto').findComponent({ name: 'StoriaDellaScheda' }).exists()).toBe(true);
    });
});

describe('le date di un esercizio che non è in corso sono ferme (1123)', () => {
    test.each(['terminato', 'approvato', 'bloccato'])('%s: le date spente, e la frase dice perché', (stato) => {
        const p = monta(stato);
        const campi = p.findAll('input.campo-data');
        expect(campi).toHaveLength(2);
        for (const c of campi) expect(c.attributes('disabled')).toBeDefined();
        expect(testo(p.get('[data-testid="date-ferme"]'))).toBe(`L'esercizio è ${stato}: le date non si cambiano più. Le registrazioni stanno `
            + 'nell\'esercizio della loro data, e cambiarle le sposterebbe da un anno all\'altro. Il nome, la descrizione e le note sì.');
    });

    test('l\'in corso: le date si cambiano, e la frase non c\'è', () => {
        const p = monta('aperto');
        for (const c of p.findAll('input.campo-data')) expect(c.attributes('disabled')).toBeUndefined();
        expect(p.find('[data-testid="date-ferme"]').exists()).toBe(false);
    });
});

describe('le registrazioni che restano fuori dal periodo: la conferma (1123)', () => {
    const rispondeConLaFrase = async (p: VueWrapper) => {
        await p.get('form').trigger('submit');
        inviate[0].opzioni.onError({ conferma_registrazioni_fuori: frase });
        await p.vm.$nextTick();
    };

    test('la prima risposta apre la finestra con la frase del server, con «Annulla» e «Salva lo stesso» di 30 px', async () => {
        const p = monta('aperto');
        expect(p.find('[data-testid="finestra"]').exists()).toBe(false);
        await rispondeConLaFrase(p);
        const finestra = p.get('[data-testid="finestra"]');
        expect(testo(finestra)).toContain(frase);
        const pulsanti = finestra.findAll('button');
        expect(pulsanti.map((b) => b.text())).toEqual(['Annulla', 'Salva lo stesso']);
        for (const b of pulsanti) expect(b.classes()).toContain('h-[30px]');
    });

    test('«Salva lo stesso» rimanda il modulo con la conferma', async () => {
        const p = monta('aperto');
        await rispondeConLaFrase(p);
        await p.get('[data-testid="finestra"]').findAll('button')[1].trigger('click');
        expect(inviate).toHaveLength(2);
        expect(inviate[1].dati).toMatchObject({ conferma_registrazioni_fuori: true, nome: 'Esercizio 2026' });
        expect(p.find('[data-testid="finestra"]').exists()).toBe(false);
    });

    test('«Annulla» chiude senza mandare; il «Salva» dopo chiede di nuovo, senza la conferma di prima', async () => {
        const p = monta('aperto');
        await rispondeConLaFrase(p);
        await p.get('[data-testid="finestra"]').findAll('button')[0].trigger('click');
        expect(inviate).toHaveLength(1);
        expect(p.find('[data-testid="finestra"]').exists()).toBe(false);
        await p.get('form').trigger('submit');
        expect(inviate[1].dati).not.toHaveProperty('conferma_registrazioni_fuori');
    });

    test('la frase non compare anche sotto i campi', async () => {
        const p = monta('aperto');
        await rispondeConLaFrase(p);
        (p.vm as any).form.errors.conferma_registrazioni_fuori = frase;
        await p.vm.$nextTick();
        expect(p.text().split(frase).length - 1).toBe(1);
    });
});

describe('la grafica delle pagine vicine (1218)', () => {
    test('la testata: il titolo con il nome, le tre schede, «Storia» dell\'esercizio e «Torna agli esercizi»', () => {
        const testa = monta('aperto').getComponent({ name: 'PageHeaderGuide' });
        expect(testa.props('pageTitle')).toBe('Modifica esercizio — Esercizio 2026');
        expect((testa.props('guides') as { title: string }[]).map((g) => g.title)).toEqual(['Le date', 'L\'ordinaria', 'Il rendiconto']);
        expect(testa.props('storia')).toEqual({ tipo: 'esercizio', id: 7 });
        expect(testa.props('backUrl')).toBe('/admin/gestionale/:condominio/esercizi');
    });

    test('il percorso e i pulsanti stanno su una fila sola, come nella pagina del piano rate (prova insieme del 09/12)', () => {
        const testa = monta('aperto').getComponent({ name: 'PageHeaderGuide' });
        expect([testa.props('unaFila'), testa.props('unaFilaSempre'), testa.props('unaFilaColPercorso')]).toEqual([true, true, true]);
    });

    test('«Annulla» e «Salva» stanno nella barra in fondo, alti 30 px; il «Salva» manda il modulo', async () => {
        const p = monta('aperto');
        const barra = p.get('[data-testid="barra-in-fondo"]');
        expect(barra.classes()).toContain('sticky');
        expect(barra.get('[data-azione="annulla"]').text()).toBe('Annulla');
        expect(barra.get('[data-azione="salva"]').text()).toBe('Salva');
        expect(barra.get('[data-azione="salva"]').classes()).toContain('h-[30px]');
        expect(barra.get('[data-azione="salva"]').attributes('type')).toBe('submit');
    });

    test('l\'in corso: la frase dice che il programma conta le registrazioni che restano fuori e che l\'ordinaria segue', () => {
        expect(testo(monta('aperto').get('[data-testid="date-in-corso"]'))).toBe('Se le date nuove lasciano fuori delle registrazioni, prima di salvare il '
            + 'programma ti dice quante sono. L\'ordinaria con le stesse date le segue.');
    });
});
