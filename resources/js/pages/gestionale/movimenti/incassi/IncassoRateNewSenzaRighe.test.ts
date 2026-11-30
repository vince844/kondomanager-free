// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Conferma incasso» si accende solo con almeno una rata spuntata (anche a credito) o con il debito ereditato; senza, resta spento e sotto dice
 * perché, con la stessa frase del server (`StoreIncassoRateRequest`). Il caso: ricerca per unità, nessuna unità scelta, intestatario e cassa
 * scelti, € 150,00 scritti: il pulsante era verde sopra un elenco vuoto e il server rifiutava.
 *
 * Che cosa NON copre: il debito ereditato senza rate (`IncassoRateNewTotaleConEreditato.test.ts`), le altre scelte mancanti (la loro riga resta
 * sopra il pulsante) e il disegno (a video).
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

const UGO = 5;
const FRASE = 'Scegli almeno una rata da pagare, o il debito ereditato da coprire.';
const quota = (residuo: number) => ({ unita: 'Interno 3', anagrafica: 'Ugo', anagrafica_id: UGO, ruolo: 'P', residuo, residuo_originale: residuo, is_credito: residuo < 0, componente_saldo: 0, componente_spesa: residuo });
const riga = (id: number, residuo: number) => ({
    id, rata_padre_id: id + 100, descrizione: `Rata n.${id} - Ordinaria 2026`, residuo, importo_totale: residuo, scadenza_human: '05/01/2026', scaduta: true, pregresso: false,
    ordine: residuo > 0 ? id : null, gestione_id: 4, gestione: 'Ordinaria 2026', intestatario: 'Ugo', intestatari_full: 'Ugo', unita: 'Interno 3', tipologia: 'Aggregato',
    is_credito: residuo < 0, is_emitted: true, is_published: true, dettaglio_quote: [quota(residuo)],
});

async function apri(rate: any[], query = '') {
    server.rate = rate;
    window.history.replaceState({}, '', `/gestionale/incassi/nuovo${query}`);
    const w = mount(IncassoRateNew, {
        props: { condominio: { id: 28, nome: 'Demo' }, risorse: [{ id: 2, nome: 'Banca', tipo: 'banca' }], condomini: [{ id: UGO, nome: 'Ugo' }],
            persone: [{ id: UGO, nome: 'Ugo', indirizzo: null, codice_fiscale: null, ha_rate: true }], immobili: [], gestioni: [{ id: 4, nome: 'Ordinaria 2026', tipo: 'ordinaria' }] },
        global: { stubs, mocks },
    });
    await flushPromises();
    await flushPromises();
    return w;
}

const vm = (w: any) => w.vm as any;
const conferma = (w: any) => w.findAll('button').find((b: any) => b.text().includes('Conferma incasso'));
const motivo = (w: any) => w.find('[data-testid="motivo-senza-righe"]');

describe('«Conferma incasso» senza una rata', () => {
    test('ricerca per unità senza unità, € 150,00 scritti: spento, e sotto il pulsante il perché', async () => {
        const w = await apri([]);
        vm(w).searchMode = 'immobile';
        await flushPromises();
        vm(w).form.pagante_id = UGO;
        vm(w).form.cassa_id = 2;
        vm(w).form.importo_totale = '150,00';
        await flushPromises();

        expect(conferma(w).attributes('disabled')).toBeDefined();
        expect(motivo(w).text()).toBe(FRASE);
        // Sotto il pulsante, non sopra.
        expect(conferma(w).element.compareDocumentPosition(motivo(w).element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    test('a pagina appena aperta, niente scelto: spento e con il perché', async () => {
        const w = await apri([]);

        expect(conferma(w).attributes('disabled')).toBeDefined();
        expect(motivo(w).text()).toBe(FRASE);
    });

    test('rate in elenco ma nessuna spuntata: spento; spuntata una, acceso e il motivo sparisce', async () => {
        const w = await apri([riga(1, 100), riga(2, 100)], `?prefill_anagrafica_id=${UGO}`);
        vm(w).mode = 'manual';
        vm(w).rateList.forEach((r: any) => { r.da_pagare = 0; r.selezionata = false; });
        vm(w).form.cassa_id = 2;
        vm(w).form.importo_totale = '150,00';
        vm(w).syncForm();
        await flushPromises();

        expect(vm(w).form.dettaglio_pagamenti).toEqual([]);
        expect(conferma(w).attributes('disabled')).toBeDefined();
        expect(motivo(w).text()).toBe(FRASE);

        vm(w).rateList[0].da_pagare = 100;
        vm(w).rateList[0].selezionata = true;
        vm(w).form.importo_totale = 100;
        vm(w).syncForm();
        await flushPromises();
        await vm(w).verificaOrdine();
        await flushPromises();

        expect(conferma(w).attributes('disabled')).toBeUndefined();
        expect(motivo(w).exists()).toBe(false);
    });

    test('una sola riga a credito spuntata vale: il motivo non c\'è', async () => {
        const w = await apri([riga(1, -50)], `?prefill_anagrafica_id=${UGO}`);
        vm(w).mode = 'manual';
        vm(w).rateList[0].da_pagare = -50;
        vm(w).rateList[0].selezionata = true;
        vm(w).syncForm();
        await flushPromises();
        await vm(w).verificaOrdine();
        await flushPromises();

        expect(vm(w).form.dettaglio_pagamenti).toEqual([{ rata_id: 1, importo: -50 }]);
        expect(conferma(w).attributes('disabled')).toBeUndefined();
        expect(motivo(w).exists()).toBe(false);
    });
});
