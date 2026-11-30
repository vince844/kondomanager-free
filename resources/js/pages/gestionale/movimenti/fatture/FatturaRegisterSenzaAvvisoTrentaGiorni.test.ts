// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'avviso «Art. 1130 c.c.» non c'è più sulla fattura (decisione 791).
 *
 * I trenta giorni dell'art. 1130 n. 7 c.c. contano dal movimento di denaro, non dalla data della fattura: la fattura dell'idraulico del 15/08 caricata a
 * fine novembre non è un ritardo, il pagamento non c'è ancora. L'avviso resta sui pagamenti, dove la data è quella del denaro.
 *
 * Cosa resta scoperto: i pagamenti, che hanno le loro prove.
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
const AVVISO = 'Art. 1130';
const quarantaGiorniFa = () => { const d = new Date(); d.setDate(d.getDate() - 40); return d.toISOString().substring(0, 10); };

const basi = () => ({
    condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }],
    esercizio: { id: 41, nome: '2026', stato: 'aperto' }, esercizi: [{ id: 41, nome: '2026', stato: 'aperto' }],
    gestioni: [{ id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41] }],
    fornitori: [{ id: 10, ragione_sociale: 'Fabbro Srl', soggetto_ritenuta: false, regime_forfetario: false, giorni_scadenza: 30 }],
    conti: [MANUTENZIONE], banche: [], immobili: [{ id: 7, label: 'Int. 3 — Rossi' }],
    debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
});

describe('nessun avviso dei trenta giorni sulla fattura (Coda 118)', () => {
    test('registrazione: una fattura di 40 giorni fa non porta l\'avviso', async () => {
        const w = mount(FatturaRegisterNew, { props: basi(), global: { stubs, mocks: { route: (n: string) => `/${n}` } } });
        (w.vm as any).form.data_documento = quarantaGiorniFa();
        await flushPromises();

        expect(w.text()).not.toContain(AVVISO);
    });

    test('modifica: una fattura di 40 giorni fa non porta l\'avviso', async () => {
        const fattura = {
            id: 91, fornitore_id: 10, fornitore: basi().fornitori[0], esercizio_id: 41, gestione_id: 35, tipo_documento: 'fattura', is_pregresso: false,
            numero_documento: 'FT-1', numero_protocollo: 'FTP-2026-00001', data_documento: quarantaGiorniFa(), data_scadenza: quarantaGiorniFa(), conto_corrente_id: null,
            modalita_pagamento: 'bonifico', iban_fornitore: null, stato_approvazione: 'approvata', importo_imponibile: 12_000, importo_iva: 0, importo_ritenuta: 0,
            totale_documento: 12_000, netto_a_pagare: 12_000, dati_extra: { fiscal: {}, override_budget: null }, documenti: [], coperture: [],
            righe: [{ id: 300, descrizione: 'Riparazione', immobile_id: null, conto_id: 55, importo_imponibile: 12_000, importo_iva: 0, aliquota_iva: '0.00', concorre_base_ritenuta: true }],
        };
        const w = mount(FatturaRegisterEdit, { props: { ...basi(), fattura, nota_storno_originale: null }, global: { stubs, mocks: { route: (n: string) => `/${n}` } } });

        expect(w.text()).not.toContain(AVVISO);
    });
});
