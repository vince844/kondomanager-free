// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La nota «Nel piano … questa voce matura su …» si vede solo sulla riga comune.
 *
 * Sulla riga comune il riparto ordinario segue i giorni in cui la voce matura nel piano, e la nota lo dice. La riga di un'unità invece va nel piano da
 * fatture e segue la competenza della fattura: la serratura dell'interno 3, € 120,00, voce «Manutenzione» che nel piano matura dal 01/01 al 30/06, con
 * la competenza 01/09–30/09 la decide settembre, e la nota diceva il contrario. Le due pagine, registrazione e modifica.
 *
 * Cosa resta scoperto: il calcolo, che non cambia (`ConsuntivoPerPersona`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';

enableAutoUnmount(afterEach);

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import FatturaRegisterNew from './FatturaRegisterNew.vue';
import FatturaRegisterEdit from './FatturaRegisterEdit.vue';

(globalThis as any).route = (n: string) => `/${n}`;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    FatturaRegistrazioneGuide: true, WidgetDoubleLock: true, ModalImportaXml: true, ModalOverrideBudget: true, ModalSpesaImprevista: true,
    Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' }, 'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const MANUTENZIONE = { id: 55, nome: 'Manutenzione', tipo: 'spesa', gestione_id: 35, residuo_budget: 1_000_000, is_capiente: true,
    competenza_piano: { piano: 'Preventivo 2026', tratti: [{ dal: '2026-01-01', al: '2026-06-30' }] } };
const NOTA = 'questa voce matura su';

const basi = () => ({
    condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }],
    esercizio: { id: 41, nome: '2026', stato: 'aperto' }, esercizi: [{ id: 41, nome: '2026', stato: 'aperto' }],
    gestioni: [{ id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41] }],
    fornitori: [{ id: 10, ragione_sociale: 'Fabbro Srl', soggetto_ritenuta: false, regime_forfetario: false, giorni_scadenza: 30 }],
    conti: [MANUTENZIONE], banche: [], immobili: [{ id: 7, label: 'Int. 3 — Rossi' }],
    debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
});

async function nuova(immobileId: number | null) {
    const w = mount(FatturaRegisterNew, { props: basi(), global: { stubs, mocks: { route: (n: string) => `/${n}` } } });
    const vm = w.vm as any;
    vm.form.righe[0].conto_id = 55;
    vm.form.righe[0].immobile_id = immobileId;
    await flushPromises();

    return w;
}

function modifica(immobileId: number | null) {
    const fattura = {
        id: 91, fornitore_id: 10, fornitore: basi().fornitori[0], esercizio_id: 41, gestione_id: 35, tipo_documento: 'fattura', is_pregresso: false,
        numero_documento: 'FT-1', numero_protocollo: 'FTP-2026-00001', data_documento: '2026-09-10', data_scadenza: '2026-10-10', conto_corrente_id: null,
        modalita_pagamento: 'bonifico', iban_fornitore: null, stato_approvazione: 'approvata', importo_imponibile: 12_000, importo_iva: 0, importo_ritenuta: 0,
        totale_documento: 12_000, netto_a_pagare: 12_000, dati_extra: { fiscal: {}, override_budget: null }, documenti: [], coperture: [],
        righe: [{ id: 300, descrizione: 'Serratura', immobile_id: immobileId, conto_id: 55, importo_imponibile: 12_000, importo_iva: 0, aliquota_iva: '0.00', concorre_base_ritenuta: true }],
    };

    return mount(FatturaRegisterEdit, { props: { ...basi(), fattura, nota_storno_originale: null }, global: { stubs, mocks: { route: (n: string) => `/${n}` } } });
}

describe('la nota della maturazione della voce (Coda 164)', () => {
    test('sulla riga di un\'unità la nota non c\'è, in registrazione e in modifica', async () => {
        expect((await nuova(7)).text()).not.toContain(NOTA);
        expect(modifica(7).text()).not.toContain(NOTA);
    });

    test('controprova: sulla riga comune la nota c\'è, in registrazione e in modifica', async () => {
        expect((await nuova(null)).text()).toContain(NOTA);
        expect(modifica(null).text()).toContain(NOTA);
    });
});
