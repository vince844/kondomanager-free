// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuova fattura» da un XML, con il fornitore scelto o creato dopo la lettura: la scadenza e l'IBAN restano quelli del file (Coda 1378).
 *
 * Il caso: fattura del 10/03 con scadenza 20/03, di un fornitore che non è in anagrafica. Scrivere la data del documento consumava la protezione dei campi
 * del file quando il fornitore non c'era ancora; creandolo dalla pagina la scadenza diventava 09/04, «data più 30 giorni». Con due schede possibili
 * si perdeva anche l'IBAN del file.
 *
 * Cosa resta scoperto: un XML senza IBAN riletto sullo stesso fornitore lascia il campo vuoto (Coda 1382).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';

enableAutoUnmount(afterEach);

vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [] })), post: vi.fn() } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import FatturaRegisterNew from './FatturaRegisterNew.vue';

(globalThis as any).route = (n: string) => `/${n}`;
(Element.prototype as any).scrollIntoView = () => undefined;

const ROSSI = { id: 12, ragione_sociale: 'Rossi impianti', soggetto_ritenuta: false, regime_forfetario: false, posizione_ritenuta_mai_decisa: true, giorni_scadenza: 30 };

const monta = (fornitori: unknown[] = [ROSSI]) => mount(FatturaRegisterNew, {
    props: {
        condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }],
        esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' },
        esercizi: [{ id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' }],
        gestioni: [{ id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41] }],
        fornitori, conti: [{ id: 55, nome: 'Manutenzioni', tipo: 'spesa', gestione_id: 35, residuo_budget: 1_000_000, is_capiente: true }], banche: [], immobili: [],
        debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
    } as any,
    global: {
        stubs: {
            GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div><slot /></div>' }, Link: { template: '<a><slot /></a>' },
            FatturaRegistrazioneGuide: true, WidgetDoubleLock: true, ModalImportaXml: true, ModalOverrideBudget: true, ModalSpesaImprevista: true,
        },
        mocks: { route: (n: string) => `/${n}` },
    },
});

const LETTO = (esito: string, candidati: { id: number; ragione_sociale: string }[]) => ({
    documento: { tipo_documento: 'fattura', numero_documento: 'F1', data_documento: '2026-03-10', data_scadenza: '2026-03-20', iban_fornitore: 'IT60X0542811101000000123456', modalita_pagamento: null },
    fornitore: { esito, letto_da_xml: { denominazione: 'Nuovo Srl', partita_iva: '01234567890' }, candidati },
    righe: [{ descrizione: 'Prestazione', importo_imponibile: 1000, aliquota_iva: 0 }], avvisi: {},
});
const CON_IBAN = { ...ROSSI, iban_principale: 'IT28W8000000292100645211151' };

describe('la scadenza e l\'IBAN del file', () => {
    test('con un fornitore nuovo, creato dalla pagina, la scadenza resta quella del file: 20/03, non 09/04', async () => {
        const w = monta([]);
        const vm = w.vm as any;
        vm.precompilaDaXml(LETTO('non_trovato', []));
        await flushPromises();
        vm.gestisciFornitoreCreato({ id: 99, ragione_sociale: 'Nuovo Srl' });
        await flushPromises();
        expect(vm.form.data_scadenza).toBe('2026-03-20');
        expect(vm.form.iban_fornitore).toBe('IT60X0542811101000000123456');
    });
    test('scelta una delle due schede possibili, scadenza e IBAN restano quelli del file', async () => {
        const w = monta([CON_IBAN]);
        const vm = w.vm as any;
        vm.precompilaDaXml(LETTO('ambiguo', [{ id: 12, ragione_sociale: 'Rossi impianti' }]));
        await flushPromises();
        vm.scegliFornitoreXml(12);
        await flushPromises();
        expect(vm.form.data_scadenza).toBe('2026-03-20');
        expect(vm.form.iban_fornitore).toBe('IT60X0542811101000000123456');
    });
    test('il fornitore cambiato a mano dopo porta i suoi giorni e il suo IBAN, come prima', async () => {
        const w = monta([ROSSI, { ...CON_IBAN, id: 13, giorni_scadenza: 60 }]);
        const vm = w.vm as any;
        vm.precompilaDaXml(LETTO('trovato', [{ id: 12, ragione_sociale: 'Rossi impianti' }]));
        await flushPromises();
        expect(vm.form.data_scadenza).toBe('2026-03-20');
        vm.form.fornitore_id = 13;
        await flushPromises();
        expect(vm.form.data_scadenza).toBe('2026-05-09');
    });
});
