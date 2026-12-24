// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Manuale» in «Nuovo incasso», con la casella vera degli importi e un tasto alla volta: di «267,64» restava € 0,02, perché la casella era rifatta a ogni cifra
 * e perdeva il cursore, e «Conferma incasso» era acceso. Le altre prove della pagina hanno una casella finta, e non lo vedevano.
 *
 * Cosa NON copre: come il server divide l'importo (`StoreIncassoRateAction`).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const server = vi.hoisted(() => ({ rate: [] as any[] }));

vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: { rate: server.rate } })), post: vi.fn(async () => ({ data: {} })) } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import IncassoRateNew from './IncassoRateNew.vue';

(globalThis as any).route = (name: string) => `/${name}`;

const MARIO = 5;

const riga = (id: number, padre: number, descrizione: string, residuo: number, scadenza: string) => ({
    id, rata_padre_id: padre, descrizione, residuo, importo_totale: residuo, scadenza_human: scadenza.split('-').reverse().join('/'), scaduta: true, pregresso: false,
    gestione_id: 4, gestione: 'Ordinaria 2026', gestione_tipo: 'ordinaria', scadenza_giorno: scadenza, intestatario: 'Mario Rossi', intestatari_full: 'Mario Rossi',
    unita: 'Interno 1B', tipologia: 'Appartamento', is_credito: false, is_emitted: true, is_published: true,
    dettaglio_quote: [{ unita: 'Interno 1B', anagrafica: 'Mario Rossi', anagrafica_id: MARIO, ruolo: 'P', residuo, residuo_originale: residuo, is_credito: false,
        componente_saldo: 0, componente_spesa: residuo }],
});

let aperta: VueWrapper | null = null;
afterEach(() => { aperta?.unmount(); aperta = null; });

/** La pagina nel documento: senza, il cursore non si vede. */
async function apri(query = `?prefill_anagrafica_id=${MARIO}`) {
    server.rate = [riga(601, 91, 'Rata n.1', 267.64, '2026-01-05'), riga(602, 92, 'Rata n.2', 1267.63, '2026-02-05')];
    window.history.replaceState({}, '', `/gestionale/incassi/nuovo${query}`);
    aperta = mount(IncassoRateNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 28, nome: 'Condominio Demo' },
            risorse: [{ id: 2, nome: 'Banca', tipo: 'banca' }],
            condomini: [{ id: MARIO, nome: 'Mario Rossi' }],
            persone: [{ id: MARIO, nome: 'Mario Rossi', indirizzo: null, codice_fiscale: null, ha_rate: true }],
            immobili: [],
            gestioni: [{ id: 4, nome: 'Ordinaria 2026', tipo: 'ordinaria' }],
        } as never,
        global: {
            stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' }, Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' }, 'v-select': true },
            mocks: { route: (name: string) => `/${name}` },
        },
    });
    await flushPromises();
    await flushPromises();

    return aperta;
}

const casella = (id: number) => document.getElementById(`rata_${id}`) as HTMLInputElement;
const modo = async (w: VueWrapper, nome: 'Automatico' | 'Manuale') => {
    await w.findAll('div').find((d) => d.classes().includes('cursor-pointer') && d.text() === nome)!.trigger('click');
    await flushPromises();
};

/** Un tasto alla volta nell'elemento che ha il cursore, come fa una tastiera: se il cursore è perso, il tasto non scrive niente. */
async function scrivi(testo: string, daCapo = true) {
    for (const [i, tasto] of [...testo].entries()) {
        const el = document.activeElement;
        if (! (el instanceof HTMLInputElement)) return;
        el.value = i === 0 && daCapo ? tasto : el.value + tasto;
        el.setSelectionRange(el.value.length, el.value.length);
        el.dispatchEvent(new Event('input', { bubbles: true }));
        await flushPromises();
    }
}

const form = (w: VueWrapper) => (w.vm as any).form;

describe('scrivere una riga in «Manuale»', () => {
    test('«267,64» scritto un tasto alla volta è € 267,64, nella casella, nell\'importo versato e nell\'incasso', async () => {
        const w = await apri();
        await modo(w, 'Manuale');
        const prima = casella(601);
        prima.focus();
        await scrivi('267,64');

        expect(casella(601)).toBe(prima);
        expect(document.activeElement).toBe(prima);
        expect(prima.value).toBe('€ 267,64');
        expect(form(w).importo_totale).toBe(267.64);
        expect(form(w).dettaglio_pagamenti).toEqual([{ rata_id: 601, importo: 267.64 }]);
    });

    test('scritto più del dovuto, la casella mostra il dovuto, che è la cifra dell\'incasso, anche continuando a scrivere', async () => {
        const w = await apri();
        await modo(w, 'Manuale');
        casella(601).focus();
        await scrivi('500,00');
        expect(casella(601).value).toBe('€ 267,64');
        await scrivi('0', false);
        await scrivi('0', false);

        expect(casella(601).value).toBe('€ 267,64');
        expect(form(w).importo_totale).toBe(267.64);
    });

    test('due righe si sommano, con le migliaia, e una riga si riscrive da capo', async () => {
        const w = await apri();
        await modo(w, 'Manuale');
        casella(601).focus();
        await scrivi('100,00');
        casella(602).focus();
        await scrivi('1200,50');
        expect(casella(602).value).toBe('€ 1.200,50');
        expect(form(w).importo_totale).toBe(1300.5);

        casella(601).focus();
        await scrivi('50,00');
        expect(form(w).dettaglio_pagamenti).toEqual([{ rata_id: 601, importo: 50 }, { rata_id: 602, importo: 1200.5 }]);
        expect(form(w).importo_totale).toBe(1250.5);
    });
});

describe('la casella segue la distribuzione', () => {
    test('in automatico mostra la cifra assegnata, e l\'incasso la porta', async () => {
        const w = await apri(`?prefill_anagrafica_id=${MARIO}&prefill_importo=300`);
        expect(casella(601).disabled).toBe(true);
        expect([casella(601).value, casella(602).value]).toEqual(['€ 267,64', '€ 32,36']);

        form(w).importo_totale = 200;
        await flushPromises();
        await flushPromises();
        expect([casella(601).value, casella(602).value]).toEqual(['€ 200,00', '€ 0,00']);
        expect(form(w).dettaglio_pagamenti).toEqual([{ rata_id: 601, importo: 200 }]);
    });

    test('«Paga tutto» e «Resetta» si vedono nelle caselle', async () => {
        const w = await apri();
        const premi = async (testo: string) => { await w.findAll('button').find((b) => b.text().includes(testo))!.trigger('click'); await flushPromises(); };
        await premi('Paga tutto');
        expect([casella(601).value, casella(602).value]).toEqual(['€ 267,64', '€ 1.267,63']);
        expect(form(w).importo_totale).toBe(1535.27);
        await premi('Resetta');
        expect([casella(601).value, casella(602).value]).toEqual(['€ 0,00', '€ 0,00']);
        expect(form(w).dettaglio_pagamenti).toEqual([]);
    });

    test('ogni metà dell\'interruttore porta al suo modo: «Manuale» premuto due volte resta manuale, con le righe scritte', async () => {
        const w = await apri();
        await modo(w, 'Manuale');
        casella(601).focus();
        await scrivi('100,00');
        await modo(w, 'Manuale');
        expect(casella(601).disabled).toBe(false);
        expect(casella(601).value).toBe('€ 100,00');

        await modo(w, 'Automatico');
        expect(casella(601).disabled).toBe(true);
        await modo(w, 'Automatico');
        expect(casella(601).disabled).toBe(true);
    });
});
