// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'incasso su una rata non ancora emessa resta permesso, con un avviso sotto le righe: il piano non si ricalcola più, una vendita o una
 * successione dopo lasciano la rata a chi l'ha pagata, e finché non la emetti l'estratto conto lo dice. L'avviso c'è solo quando fra le righe che
 * ricevono denaro (o credito) ce n'è una non emessa, e non spegne «Conferma incasso».
 *
 * Il caso: Ugo versa € 100,00 sulla rata 1 del piano «Ordinaria 2026», ancora in bozza.
 *
 * Anche il credito preso da una rata non emessa e usato su un'altra porta l'avviso (Coda 861).
 *
 * Che cosa NON copre: la frase «versato su una rata non ancora emessa» dell'estratto conto (la scrive l'estratto); il disegno e il tema scuro (a
 * video).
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

import PercheNonEmessa from '@/components/gestionale/incassi/PercheNonEmessa.vue';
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
const quota = (residuo: number) => ({ unita: 'Interno 1B', anagrafica: 'Ugo', anagrafica_id: UGO, ruolo: 'P', residuo, residuo_originale: residuo, is_credito: residuo < 0, componente_saldo: 0, componente_spesa: residuo });
const riga = (id: number, descrizione: string, emessa: boolean, extra: Record<string, unknown> = {}) => ({
    id, rata_padre_id: id + 100, descrizione, residuo: 100, importo_totale: 100, scadenza_human: '31/01/2026', scaduta: false, pregresso: false,
    ordine: id, gestione_id: 4, gestione: 'Ordinaria 2026', intestatario: 'Ugo', intestatari_full: 'Ugo', unita: 'Interno 1B', tipologia: 'Aggregato',
    is_credito: false, is_emitted: emessa, is_published: true, dettaglio_quote: [quota(100)], ...extra,
});

async function apri(rate: any[]) {
    server.rate = rate;
    window.history.replaceState({}, '', `/gestionale/incassi/nuovo?prefill_anagrafica_id=${UGO}`);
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
/** La 1230 (1): sotto ogni rata non emessa che l'incasso tocca, la riga «Non ancora emessa … · Perché?»; i punti stanno nel suggerimento di «Perché?». */
const righe = (w: any) => w.findAll('[data-testid="riga-non-emessa"]');
const punti = (w: any) => w.findComponent(PercheNonEmessa).props('punti') as string[];
const titolo = (w: any) => vm(w).avvisoNonEmessa?.titolo;

/** Spunta a mano le righe date (per posizione) con € 100,00 ciascuna. */
async function spunta(w: any, posizioni: number[]) {
    vm(w).mode = 'manual';
    vm(w).rateList.forEach((r: any, i: number) => { r.selezionata = posizioni.includes(i); r.da_pagare = posizioni.includes(i) ? 100 : 0; });
    vm(w).form.importo_totale = posizioni.length * 100;
    vm(w).syncForm();
    await flushPromises();
    await vm(w).verificaOrdine();
    await flushPromises();
}

const PIANO = 'Ordinaria 2026';
const UNA = [riga(1, `Rata n.1 - ${PIANO}`, false), riga(2, `Rata n.2 - ${PIANO}`, true)];

describe('l\'avviso sulla rata non ancora emessa', () => {
    test('spuntata la rata 1 in bozza: il titolo e i tre punti; l\'incasso resta permesso', async () => {
        const w = await apri(UNA);
        await spunta(w, [0]);

        expect(titolo(w)).toBe('La rata 1 non è ancora emessa');
        expect(righe(w)).toHaveLength(1);
        expect(righe(w)[0].text().replace(/\s+/g, ' ')).toBe('Non ancora emessa: dopo l\'incasso il piano non si ricalcola più · Perché?');
        expect(w.find('[data-testid="avviso-rata-non-emessa"]').exists()).toBe(false);
        expect(punti(w)).toEqual([
            'Dopo questo incasso il piano non si ricalcola più: si emette com\'è.',
            'Se poi registri una vendita o una successione, la rata resta di chi l\'ha pagata e i giorni si pareggiano nel conguaglio.',
            'Finché non la emetti, l\'estratto conto mostra il versamento e dice «versato su una rata non ancora emessa».',
        ]);
        expect(conferma(w).attributes('disabled')).toBeUndefined();
    });

    test('con l\'automatico, che paga la prima rata, l\'avviso compare da sé', async () => {
        const w = await apri(UNA);
        vm(w).form.importo_totale = '100,00';
        await flushPromises();
        await flushPromises();

        expect(righe(w)).toHaveLength(1);
    });

    test('solo la rata emessa, o niente spuntato: nessun avviso', async () => {
        const w = await apri(UNA);
        expect(righe(w)).toHaveLength(0);

        await spunta(w, [1]);
        expect(righe(w)).toHaveLength(0);
    });

    test('due rate in bozza: il plurale', async () => {
        const w = await apri([riga(1, `Rata n.1 - ${PIANO}`, false), riga(2, `Rata n.2 - ${PIANO}`, false)]);
        await spunta(w, [0, 1]);

        expect(titolo(w)).toBe('Le rate 1 e 2 non sono ancora emesse');
        expect(righe(w)).toHaveLength(2);
        expect(punti(w)).toEqual([
            'Dopo questo incasso il piano non si ricalcola più: si emette com\'è.',
            'Se poi registri una vendita o una successione, le rate restano di chi le ha pagate e i giorni si pareggiano nel conguaglio.',
            'Finché non le emetti, l\'estratto conto mostra il versamento e dice «versato su una rata non ancora emessa».',
        ]);
    });

    test('due piani: «i piani non si ricalcolano più»; lo stesso numero in due piani non si ripete', async () => {
        const w = await apri([riga(1, `Rata n.1 - ${PIANO}`, false), riga(2, 'Rata n.1 - Lavori del tetto', false)]);
        await spunta(w, [0, 1]);

        expect(titolo(w)).toBe('2 delle rate scelte non sono ancora emesse');
        expect(punti(w)[0]).toBe('Dopo questo incasso i piani non si ricalcolano più: si emettono come sono.');
    });

    test('il saldo pregresso in bozza si chiama con il suo nome', async () => {
        const w = await apri([riga(1, `Saldo Pregresso - ${PIANO}`, false, { pregresso: true })]);
        await spunta(w, [0]);

        expect(titolo(w)).toBe('La rata del saldo pregresso non è ancora emessa');
    });

    test('il credito prelevato da una rata in bozza e usato sulla rata emessa: l\'avviso dice da dove viene', async () => {
        const w = await apri([riga(3, `Rata n.3 - ${PIANO}`, false, { is_credito: true, residuo: -50, dettaglio_quote: [quota(-50)] }), riga(2, `Rata n.2 - ${PIANO}`, true)]);
        vm(w).form.dettaglio_pagamenti = [{ rata_id: 3, importo: -50 }, { rata_id: 2, importo: 100 }];
        await flushPromises();

        expect(titolo(w)).toBe('Il credito viene dalla rata 3, non ancora emessa');
        expect(punti(w)).toEqual([
            'Dopo questo incasso il piano non si ricalcola più: si emette com\'è.',
            'Quando emetti la rata, il credito preso qui resta usato: non torna disponibile.',
        ]);
    });
});
