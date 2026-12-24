// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuovo incasso» di chi non ha rate nella gestione (decisione 1311, Coda 1042): al posto di «Nessuna rata visualizzata» il riquadro «non ha rate da
 * pagare» con il badge «Acconto», e il pulsante «Registra l'acconto di € …» che parte con `acconto: true`, senza righe e con la gestione. Con una rata
 * (anche non emessa) il riquadro non c'è e il pulsante resta «Conferma incasso».
 *
 * Che cosa NON copre: il disegno (a video) e il server (`Beta3_113AccontoTest`).
 */

import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const server = vi.hoisted(() => ({ rate: [] as any[] }));

vi.mock('axios', () => ({
    default: {
        get: vi.fn(async () => ({ data: { rate: server.rate } })),
        post: vi.fn(async () => ({ data: { esito: 'ordine_scadenze', parte_in_piu: false, rata_aperta: null } })),
    },
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import IncassoRateNew from './IncassoRateNew.vue';

(globalThis as any).route = (name: string) => `/${name}`;
const mocks = { route: (name: string) => `/${name}` };
const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const BIANCHI = 7;
const ORDINARIA = { id: 4, nome: 'Gestione ordinaria 2027', tipo: 'ordinaria' };
const quota = (residuo: number) => ({ unita: 'Interno 7', anagrafica: 'Bianchi', anagrafica_id: BIANCHI, ruolo: 'P', residuo, residuo_originale: residuo, is_credito: false, componente_saldo: 0, componente_spesa: residuo });
const riga = (id: number, residuo: number) => ({
    id, rata_padre_id: id + 100, descrizione: `Rata n.${id} - Ordinaria 2027`, residuo, importo_totale: residuo, scadenza_human: '31/05/2027', scaduta: false,
    pregresso: false, ordine: id, gestione_id: 4, gestione: 'Gestione ordinaria 2027', intestatario: 'Bianchi', intestatari_full: 'Bianchi', unita: 'Interno 7', tipologia: 'Aggregato',
    is_credito: false, is_emitted: false, is_published: false, dettaglio_quote: [quota(residuo)],
});

async function apri(rate: any[], conRate: number[] = [], perAcconto: Record<string, unknown> = {}) {
    server.rate = rate;
    window.history.replaceState({}, '', `/gestionale/incassi/nuovo?prefill_anagrafica_id=${BIANCHI}`);
    const w = mount(IncassoRateNew, {
        props: { condominio: { id: 28, nome: 'Demo' }, risorse: [{ id: 2, nome: 'Banca Intesa', tipo: 'banca' }], condomini: [{ id: BIANCHI, nome: 'Bianchi Luca' }],
            persone: [{ id: BIANCHI, nome: 'Bianchi Luca', indirizzo: null, codice_fiscale: null, ha_rate: false }], immobili: [], gestioni: [ORDINARIA],
            per_acconto: { gestioni_con_rate: { [BIANCHI]: conRate }, debiti_nei_saldi: { [BIANCHI]: { 4: { importo: 20000, esercizio: 'Esercizio 2027', da: '2026' } } }, ...perAcconto } },
        global: { stubs, mocks },
    });
    await flushPromises();
    await flushPromises();
    return w;
}

const vm = (w: any) => w.vm as any;
const registra = (w: any) => w.find('[data-testid="registra-acconto"]');

describe('l\'acconto in «Nuovo incasso»', () => {
    test('senza rate: il riquadro con il debito dei saldi e il pulsante «Registra l\'acconto di € 200,00»', async () => {
        const w = await apri([]);
        vm(w).form.cassa_id = 2;
        vm(w).form.importo_totale = '200,00';
        await flushPromises();

        expect(w.find('[data-testid="acconto-senza-rate"]').exists()).toBe(true);
        expect(w.text()).toContain('Bianchi Luca non ha rate da pagare');
        expect(w.get('[data-testid="frase-acconto"]').text()).toContain('Nei saldi del 2027 deve');
        expect(registra(w).text().replace(/\s/g, ' ')).toContain('Registra l\'acconto di € 200,00');
        expect(registra(w).attributes('disabled')).toBeUndefined();
        expect(w.text()).not.toContain('Nessuna rata visualizzata');
    });

    test('senza una cifra il pulsante è spento e dice perché', async () => {
        const w = await apri([]);

        expect(registra(w).attributes('disabled')).toBeDefined();
        expect(w.get('[data-testid="motivo-senza-righe"]').text()).toBe('Scrivi quanto ha versato.');
    });

    test('con una rata nella gestione, anche non emessa, niente acconto: il pulsante resta «Conferma incasso»', async () => {
        const w = await apri([riga(1, 50000)], [4]);

        expect(w.find('[data-testid="acconto-senza-rate"]').exists()).toBe(false);
        expect(registra(w).exists()).toBe(false);
        expect(w.find('[data-testid="conferma-incasso"]').exists()).toBe(true);
    });

    test('il salvataggio parte con acconto, la gestione e nessuna riga', async () => {
        const w = await apri([]);
        vm(w).form.cassa_id = 2;
        vm(w).form.importo_totale = '200,00';
        await flushPromises();
        const inviato: any[] = [];
        const transform = vi.spyOn(vm(w).form, 'transform');
        transform.mockImplementation((fn: any) => { inviato.push(fn(vm(w).form.data())); return { post: vi.fn() } as any; });
        await registra(w).trigger('click');
        await flushPromises();

        const dati = inviato.find((x) => typeof x === 'object');
        expect(dati).toMatchObject({ acconto: true, pagante_id: BIANCHI, gestione_id: 4, importo_totale: 200, dettaglio_pagamenti: [] });
    });
});

describe('l\'acconto dove la persona non ha quote (Coda 1078, bozza 7)', () => {
    test('senza quote nella gestione: il titolo lo dice, accanto ad «Acconto» il segno «Senza quote» e la frase del versamento che resta lì', async () => {
        const w = await apri([], [], { gestioni_con_quote: { [BIANCHI]: [] } });

        expect(w.get('[data-testid="titolo-acconto"]').text()).toBe('Bianchi Luca non ha quote nella Gestione ordinaria 2027');
        expect(w.text()).not.toContain('non ha rate da pagare');
        const senza = w.get('[data-testid="badge-senza-quote"]');
        expect(senza.text()).toBe('Senza quote');
        expect(senza.classes()).toContain('rounded-md');
        expect(w.get('[data-testid="badge-acconto"]').text()).toBe('Acconto');
        expect(w.get('[data-testid="frase-acconto"]').text()).toBe('Il versamento resta un acconto nella Gestione ordinaria 2027, e nessuna rata lo scalerà. Se era per un\'altra gestione, sceglila qui sopra; se no, dopo potrai spostarlo o rimborsarlo.');
    });

    test('con quote nella gestione il riquadro è quello di prima: «non ha rate da pagare», senza il segno', async () => {
        const w = await apri([], [], { gestioni_con_quote: { [BIANCHI]: [4] } });

        expect(w.get('[data-testid="titolo-acconto"]').text()).toBe('Bianchi Luca non ha rate da pagare');
        expect(w.find('[data-testid="badge-senza-quote"]').exists()).toBe(false);
        expect(w.get('[data-testid="frase-acconto"]').text()).toContain('Il versamento si registra come acconto');
    });

    test('la frase arancio sotto la gestione: solo con una gestione scelta in cui la persona non ha quote', async () => {
        const w = await apri([], [], { gestioni_con_quote: { [BIANCHI]: [] } });
        expect(w.find('[data-testid="frase-senza-quote"]').exists()).toBe(false);

        vm(w).form.gestione_id = 4;
        await flushPromises();
        const frase = w.get('[data-testid="frase-senza-quote"]');
        expect(frase.text()).toBe('Bianchi Luca non ha quote nella Gestione ordinaria 2027.');
        expect(frase.classes().join(' ')).toContain('text-xs');
        expect(frase.classes().join(' ')).toContain('amber');
        expect(frase.classes().join(' ')).toContain('dark:');
    });

    test('con quote nella gestione scelta la frase non c\'è; senza la lista dal server non si dice niente', async () => {
        const conQuote = await apri([], [], { gestioni_con_quote: { [BIANCHI]: [4] } });
        vm(conQuote).form.gestione_id = 4;
        await flushPromises();
        expect(conQuote.find('[data-testid="frase-senza-quote"]').exists()).toBe(false);

        const senzaLista = await apri([], []);
        vm(senzaLista).form.gestione_id = 4;
        await flushPromises();
        expect(senzaLista.find('[data-testid="frase-senza-quote"]').exists()).toBe(false);
        expect(senzaLista.find('[data-testid="badge-senza-quote"]').exists()).toBe(false);
    });
});

describe('l\'acconto con «Versato da»', () => {
    const ROSSI = { id: 9, nome: 'Rossi Mario', indirizzo: null, codice_fiscale: null, ha_rate: true };

    test('chi ha versato parte con l\'acconto, la frase dice di chi è l\'acconto e non chiede dove va la parte in più', async () => {
        const w = await apri([], [], { });
        await w.setProps({ persone: [{ id: BIANCHI, nome: 'Bianchi Luca', indirizzo: null, codice_fiscale: null, ha_rate: false }, ROSSI] } as never);
        vm(w).form.cassa_id = 2;
        vm(w).form.importo_totale = '200,00';
        vm(w).form.versato_da_id = ROSSI.id;
        await flushPromises();

        expect(w.text().replace(/\s+/g, ' ')).toContain('L\'acconto è di Bianchi Luca: le note dell\'incasso e l\'estratto conto di Rossi Mario diranno chi ha versato.');
        expect(w.text()).not.toContain('Il debito resta di');
        expect(w.text()).not.toContain('La parte in più');
        expect(registra(w).attributes('disabled')).toBeUndefined();

        const inviato: any[] = [];
        vi.spyOn(vm(w).form, 'transform').mockImplementation((fn: any) => { inviato.push(fn(vm(w).form.data())); return { post: vi.fn() } as any; });
        await registra(w).trigger('click');
        await flushPromises();
        expect(inviato.find((x) => typeof x === 'object')).toMatchObject({ acconto: true, pagante_id: BIANCHI, versato_da_id: ROSSI.id, importo_totale: 200 });
    });
});
