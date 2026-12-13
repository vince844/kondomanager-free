// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuovo incasso», l'interruttore «In anticipo, per le rate del 2027» (tappa 7, decisione 1352 (2), bozza 5). Il caso: Mario Rossi ha 9 rate del 2026 da pagare
 * (€ 1.238,99) e versa € 120,00 per la rata di gennaio 2027. Spento di partenza: il versamento va sulle rate. Acceso: «Dove va il versamento», il badge
 * «Acconto 2027», il riquadro ambra, e il pulsante «Registra l'acconto di € 120,00» che parte con `acconto_anno_dopo`.
 *
 * Che cosa NON copre: il disegno (a video) e il server (`Beta3_113AccontoAnnoDopoTest`).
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
    Switch: { name: 'Switch', props: ['modelValue'], emits: ['update:modelValue'], template: '<button data-testid="interruttore-in-anticipo" @click="$emit(\'update:modelValue\', !modelValue)" />' },
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const ROSSI = 7;
const ORDINARIA = { id: 4, nome: 'Gestione ordinaria 2026', tipo: 'ordinaria' };
const riga = (id: number, residuo: number) => ({
    id, rata_padre_id: id + 100, descrizione: `Rata n.${id} - Ordinaria 2026`, residuo, importo_totale: residuo, scadenza_human: '31/05/2026', scaduta: true,
    pregresso: false, ordine: id, gestione_id: 4, gestione: 'Gestione ordinaria 2026', intestatario: 'Mario Rossi', intestatari_full: 'Mario Rossi', unita: 'Interno 7', tipologia: 'Aggregato',
    is_credito: false, is_emitted: true, is_published: true,
    dettaglio_quote: [{ unita: 'Interno 7', anagrafica: 'Mario Rossi', anagrafica_id: ROSSI, ruolo: 'P', residuo, residuo_originale: residuo, is_credito: false, componente_saldo: 0, componente_spesa: residuo }],
});

const anticipo = (resto: any = {}) => ({
    esercizio: 'Esercizio 2026', dopo: null, anno: '2026', anno_dopo: '2027', persone_con_ordinaria: [ROSSI],
    rate_da_pagare: { [ROSSI]: { 4: { rate: 9, centesimi: 123899 } } }, ...resto,
});

async function apri(rate: any[] = [riga(1, 50000)], extra: any = {}) {
    server.rate = rate;
    window.history.replaceState({}, '', `/gestionale/incassi/nuovo?prefill_anagrafica_id=${ROSSI}`);
    const w = mount(IncassoRateNew, {
        props: { condominio: { id: 28, nome: 'Demo' }, risorse: [{ id: 2, nome: 'Conto corrente condominiale', tipo: 'banca' }], condomini: [{ id: ROSSI, nome: 'Mario Rossi' }],
            persone: [{ id: ROSSI, nome: 'Mario Rossi', indirizzo: null, codice_fiscale: null, ha_rate: true }], immobili: [], gestioni: [ORDINARIA],
            per_acconto: { gestioni_con_rate: { [ROSSI]: [4] }, debiti_nei_saldi: {} }, anticipo: anticipo(), ...extra },
        global: { stubs, mocks },
    });
    await flushPromises();
    await flushPromises();
    return w;
}

const vm = (w: any) => w.vm as any;
const interruttore = (w: any) => w.find('[data-testid="interruttore-in-anticipo"]');

describe('«In anticipo, per le rate del 2027»', () => {
    test('c\'è per chi ha un\'ordinaria ed è spento di partenza: il versamento va sulle rate', async () => {
        const w = await apri();

        expect(w.find('[data-testid="in-anticipo"]').exists()).toBe(true);
        expect(w.get('[data-testid="in-anticipo"]').text()).toContain('In anticipo, per le rate del 2027');
        expect(w.get('[data-testid="in-anticipo-frase"]').text()).toContain('Non va sulle rate del 2026: diventa un acconto di Mario Rossi sull\'ordinaria.');
        expect(w.find('[data-testid="dove-va-acconto-anticipo"]').exists()).toBe(false);
        expect(w.find('[data-testid="conferma-incasso"]').exists()).toBe(true);
    });

    test('non c\'è per chi non ha un\'ordinaria', async () => {
        const w = await apri([riga(1, 50000)], { anticipo: anticipo({ persone_con_ordinaria: [] }) });

        expect(w.find('[data-testid="in-anticipo"]').exists()).toBe(false);
    });

    test('acceso: «Dove va il versamento», il badge «Acconto 2027», il riquadro ambra con il numero e la cifra, e il pulsante', async () => {
        const w = await apri();
        vm(w).form.cassa_id = 2;
        vm(w).form.importo_totale = '120,00';
        await interruttore(w).trigger('click');
        await flushPromises();

        const testo = (id: string) => w.get(`[data-testid="${id}"]`).text().replace(/\s/g, ' ');
        expect(testo('dove-va-riga')).toBe('€ 120,00 di Mario Rossi per le rate del 2027');
        expect(w.get('[data-testid="badge-acconto-anno-dopo"]').text()).toBe('Acconto 2027');
        expect(testo('rate-da-pagare-avviso')).toContain('Mario Rossi ha ancora 9 rate del 2026 da pagare, € 1.238,99.');
        expect(w.get('[data-testid="anteprima-acconto-anticipo"]').text()).toContain('Acconto per il 2027 · Mario Rossi');
        const registra = w.get('[data-testid="registra-acconto"]');
        expect(registra.text().replace(/\s/g, ' ')).toContain('Registra l\'acconto di € 120,00');
        expect(registra.attributes('disabled')).toBeUndefined();
        expect(w.find('[data-testid="conferma-incasso"]').exists()).toBe(false);
    });

    test('senza rate del 2026 da pagare il riquadro ambra non c\'è', async () => {
        const w = await apri([riga(1, 50000)], { anticipo: anticipo({ rate_da_pagare: {} }) });
        await interruttore(w).trigger('click');
        await flushPromises();

        expect(w.find('[data-testid="dove-va-acconto-anticipo"]').exists()).toBe(true);
        expect(w.find('[data-testid="rate-da-pagare-avviso"]').exists()).toBe(false);
    });

    test('il salvataggio parte con acconto, il segno «anno dopo», l\'ordinaria e nessuna riga', async () => {
        const w = await apri();
        vm(w).form.cassa_id = 2;
        vm(w).form.importo_totale = '120,00';
        await interruttore(w).trigger('click');
        await flushPromises();
        const inviato: any[] = [];
        const transform = vi.spyOn(vm(w).form, 'transform');
        transform.mockImplementation((fn: any) => { inviato.push(fn(vm(w).form.data())); return { post: vi.fn() } as any; });
        await w.get('[data-testid="registra-acconto"]').trigger('click');
        await flushPromises();

        expect(inviato.find((x) => typeof x === 'object')).toMatchObject({ acconto: true, acconto_anno_dopo: true, pagante_id: ROSSI, gestione_id: 4, importo_totale: 120, dettaglio_pagamenti: [] });
    });

    test('spento di nuovo, il versamento torna sulle rate', async () => {
        const w = await apri();
        await interruttore(w).trigger('click');
        await interruttore(w).trigger('click');
        await flushPromises();

        expect(w.find('[data-testid="dove-va-acconto-anticipo"]').exists()).toBe(false);
        expect(w.find('[data-testid="conferma-incasso"]').exists()).toBe(true);
    });
});
