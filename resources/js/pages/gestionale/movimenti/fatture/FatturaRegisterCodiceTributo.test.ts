// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La conferma «Codice tributo indeterminabile» si chiede solo dove il codice dipende dalla natura del percipiente: l'appalto (1019 o 1020).
 *
 * Issue 60 (segnalata da eurrag): il professionista al 20 % senza natura in anagrafica faceva comparire la casella, ma il suo codice è 1040 in ogni caso.
 * Le due pagine, registrazione e modifica, seguono la regola del server.
 *
 * Cosa resta scoperto: il server (`RitenutaSezione8Test`).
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

const fornitore = (tipo: string, perc: number) => ({ id: 10, ragione_sociale: 'Studio Bianchi', soggetto_ritenuta: true, regime_forfetario: false,
    tipo_ritenuta: tipo, perc_ritenuta: perc, natura_percipiente: null, codice_tributo: null, giorni_scadenza: 30 });

const basi = (f: Record<string, unknown>) => ({
    condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }],
    esercizio: { id: 41, nome: '2026', stato: 'aperto' }, esercizi: [{ id: 41, nome: '2026', stato: 'aperto' }],
    gestioni: [{ id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41] }], fornitori: [f], conti: [], banche: [], immobili: [],
    debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
});

async function nuova(f: Record<string, unknown>) {
    const w = mount(FatturaRegisterNew, { props: basi(f), global: { stubs, mocks: { route: (n: string) => `/${n}` } } });
    (w.vm as any).form.fornitore_id = 10;
    await flushPromises();

    return w;
}

function modifica(f: Record<string, unknown>) {
    const fattura = {
        id: 91, fornitore_id: 10, fornitore: f, esercizio_id: 41, gestione_id: 35, tipo_documento: 'fattura', is_pregresso: false, numero_documento: 'FT-1',
        numero_protocollo: 'FTP-2026-00001', data_documento: '2026-03-10', data_scadenza: '2026-04-10', conto_corrente_id: null, modalita_pagamento: 'bonifico',
        iban_fornitore: null, stato_approvazione: 'approvata', importo_imponibile: 100_000, importo_iva: 22_000, importo_ritenuta: 20_000, totale_documento: 122_000,
        netto_a_pagare: 102_000, dati_extra: { fiscal: {}, override_budget: null }, documenti: [], coperture: [],
        righe: [{ id: 300, descrizione: 'Parcella', immobile_id: null, conto_id: null, importo_imponibile: 100_000, importo_iva: 22_000, aliquota_iva: '22.00', concorre_base_ritenuta: true }],
    };

    return mount(FatturaRegisterEdit, { props: { ...basi(f), fattura, nota_storno_originale: null }, global: { stubs, mocks: { route: (n: string) => `/${n}` } } });
}

describe('la casella del codice tributo indeterminabile (issue 60)', () => {
    test('il professionista al 20 % senza natura: nessuna casella, in registrazione e in modifica', async () => {
        const f = fornitore('lavoro_autonomo_20', 20);
        expect((await nuova(f)).text()).not.toContain('Codice tributo indeterminabile');
        expect(modifica(f).text()).not.toContain('Codice tributo indeterminabile');
    });

    test('controprova: l\'appalto al 4 % senza natura chiede ancora la conferma, in registrazione e in modifica', async () => {
        const f = fornitore('appalto_4', 4);
        expect((await nuova(f)).text()).toContain('Codice tributo indeterminabile');
        expect(modifica(f).text()).toContain('Codice tributo indeterminabile');
    });
});
