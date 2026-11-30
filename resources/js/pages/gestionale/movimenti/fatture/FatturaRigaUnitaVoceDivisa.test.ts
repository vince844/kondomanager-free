// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Registrazione e modifica della fattura: sotto la riga assegnata a un'unità, quando la voce è divisa fra più ruoli (`divisa_fra_ruoli`, dal server:
 * `FatturaVoceDivisaFraRuoliTest.php`), una frase dice che dopo un passaggio chi paga lo decide il passaggio. Senza unità, o su una voce di un ruolo solo,
 * niente. Nessun menu e nessun cambio di calcolo.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { nextTick } from 'vue';

enableAutoUnmount(afterEach);

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;
(Element.prototype as any).scrollIntoView = () => undefined;

const FatturaRegisterNew = (await import('./FatturaRegisterNew.vue')).default;
const FatturaRegisterEdit = (await import('./FatturaRegisterEdit.vue')).default;

const FRASE = 'Voce divisa: dopo un passaggio, chi paga lo decide il passaggio.';
const DIVISA = { id: 55, nome: 'Balconi', tipo: 'spesa', residuo_budget: 100000, is_capiente: true, parent_nome: null, divisa_fra_ruoli: true, ultimi_movimenti: [], gia_versato_cents: 0 };
const SOLA = { ...DIVISA, id: 56, nome: 'Facciata', divisa_fra_ruoli: false };
const UNITA = { id: 5, nome: 'Interno 1', label: 'Int. 1', etichetta: 'Interno 1' };

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div><slot /></div>' }, Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' }, 'v-select': true, FatturaRegistrazioneGuide: true, WidgetDoubleLock: true, ModalImportaXml: true,
    ModalSpesaImprevista: true, ModalOverrideBudget: true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};
const comuni = {
    condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }], esercizio: { id: 41, nome: '2026', stato: 'aperto' },
    esercizi: [{ id: 41, nome: '2026', stato: 'aperto' }], gestioni: [{ id: 35, nome: 'Ordinaria', tipo: 'ordinaria', esercizio_ids: [41], esercizi: [{ id: 41 }] }],
    fornitori: [{ id: 10, ragione_sociale: 'Manutenzioni Srl', soggetto_ritenuta: false, regime_forfetario: false }],
    conti: [DIVISA, SOLA], banche: [], immobili: [UNITA], debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
};

const frasi = (w: any) => w.findAll('[data-testid="voce-divisa"]').map((e: any) => e.text());

describe('la voce divisa sulla riga di una sola unità', () => {
    test('registrazione: la frase c\'è con l\'unità e la voce divisa, e solo allora', async () => {
        const w = mount(FatturaRegisterNew, { props: comuni as never, global: { stubs, mocks: { route: (n: string) => `/${n}` } } });
        await flushPromises();
        const form = (w.vm as any).form;
        const imposta = async (conto: number, unita: number | null) => {
            Object.assign(form.righe[0], { conto_id: conto, immobile_id: unita });
            await nextTick();
        };

        await imposta(DIVISA.id, UNITA.id);
        expect(frasi(w)).toEqual([FRASE]);
        await imposta(SOLA.id, UNITA.id);
        expect(frasi(w)).toEqual([]);
        await imposta(DIVISA.id, null);
        expect(frasi(w)).toEqual([]);
    });

    test('modifica: la riga dell\'unità con la voce dell\'addebito divisa porta la frase', async () => {
        const fattura = {
            id: 91, fornitore_id: 10, fornitore: comuni.fornitori[0], esercizio_id: 41, gestione_id: 35, tipo_documento: 'fattura', is_pregresso: false, numero_documento: 'FT-1',
            numero_protocollo: 'FTP-2026-1', data_documento: '2026-01-02', data_scadenza: '2026-02-01', conto_corrente_id: null, modalita_pagamento: 'bonifico', iban_fornitore: null,
            stato_approvazione: 'approvata', importo_imponibile: 36500, importo_iva: 0, importo_ritenuta: 0, totale_documento: 36500, netto_a_pagare: 36500,
            dati_extra: { fiscal: {}, competenza: null, override_budget: null }, documenti: [], coperture: [],
            righe: [{ id: 300, descrizione: 'Balcone', conto_id: null, conto_addebito_id: DIVISA.id, immobile_id: UNITA.id, importo_imponibile: 36500, importo_iva: 0, aliquota_iva: '0.00', concorre_base_ritenuta: true }],
        };
        const w = mount(FatturaRegisterEdit, { props: { ...comuni, nota_storno_originale: null, fattura } as never, global: { stubs, mocks: { route: (n: string) => `/${n}` } } });
        await flushPromises();

        expect(frasi(w)).toEqual([FRASE]);
    });
});
