// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La modifica di un pagamento: il motivo scritto confermando lo scoperto (o l'eccedenza) si aggiunge alle note una volta sola.
 *
 * Se dopo la conferma il server risponde con un altro rifiuto e l'amministratore conferma di nuovo, la stessa frase non finisce due volte nelle note;
 * il motivo dei contanti già nelle note resta.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import PagamentoEdit from './PagamentoEdit.vue';

(globalThis as any).route = (nome: string) => `/${nome}`;
const mocks = { route: (nome: string) => `/${nome}` };
const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

let pagina: VueWrapper | null = null;

function apri(note: string | null) {
    pagina = mount(PagamentoEdit, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo KM' },
            condomini: [{ id: 1, nome: 'Condominio Demo KM' }],
            esercizio: { id: 4, nome: '2026', stato: 'aperto' },
            fornitori: [{ id: 3, ragione_sociale: 'Idraulica Rossi S.r.l.' }],
            banche: [{ id: 11, cassa_id: 2, nome: 'Banca Intesa', tipo: 'banca', saldo_attuale: 900_000 }],
            pagamento: {
                id: 7, fornitore: { id: 3, ragione_sociale: 'Idraulica Rossi S.r.l.' }, conto_corrente: { id: 11, nome: 'Banca Intesa', iban: 'IT60X0542811101000000123456' },
                data_pagamento: '2026-07-15', metodo_pagamento: 'bonifico', importo_commissione: 0, importo_lordo: 28_800, importo_ritenuta: 0, importo_netto: 28_800,
                bonifico_parlante: false, note_override: note,
            },
        } as never,
        global: { stubs, mocks },
    });
    const stato = pagina.vm as any;
    // L'invio non va al server: il rifiuto successivo si simula confermando di nuovo.
    stato.form.transform = () => stato.form;
    stato.form.put = vi.fn();

    return stato;
}

afterEach(() => {
    pagina?.unmount();
    pagina = null;
});

describe('PagamentoEdit — il motivo della conferma si scrive una volta', () => {
    test('lo scoperto confermato due volte: la frase è nelle note una volta, dopo il motivo dei contanti', () => {
        const stato = apri('Pagamento in contanti: Riparazione urgente di sabato');
        stato.overdraftNote = 'Il consigliere ha autorizzato lo scoperto';
        stato.confirmOverdraft();
        stato.confirmOverdraft();

        expect(stato.form.note_override).toBe('Pagamento in contanti: Riparazione urgente di sabato\nIl consigliere ha autorizzato lo scoperto');
    });

    test('l\'eccedenza confermata due volte: la frase è nelle note una volta', () => {
        const stato = apri(null);
        stato.overpaymentNote = 'Il fornitore rimborsa la differenza';
        stato.confirmOverpayment();
        stato.confirmOverpayment();

        expect(stato.form.note_override).toBe('Il fornitore rimborsa la differenza');
    });
});
