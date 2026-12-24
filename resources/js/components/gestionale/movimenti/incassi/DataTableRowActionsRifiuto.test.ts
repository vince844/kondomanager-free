// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Lo storno rifiutato dice perché, nella finestra vera (`ConfirmDialog`, non uno stub).
 *
 * Il pulsante della conferma chiude la finestra al clic, prima della risposta, e il motivo si scriveva lì dentro: con l'esercizio approvato e nessun
 * esercizio in corso «Sì, annulla l'incasso» chiudeva tutto e non diceva niente. Ora la finestra si riapre con il motivo e con la scelta già fatta.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const axiosGet = vi.fn();
const routerPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a) } }));
vi.mock('@inertiajs/vue3', () => ({ router: { post: (...a: unknown[]) => routerPost(...a), visit: vi.fn() } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as any).route = (nome: string) => `/${nome}`;

const DataTableRowActions = (await import('./DataTableRowActions.vue')).default;

const passa = { template: '<div><slot /></div>' };
const stubs = {
    DropdownMenu: passa, DropdownMenuTrigger: passa, DropdownMenuContent: passa, DropdownMenuItem: passa, DropdownMenuLabel: passa, DropdownMenuSeparator: { template: '<hr />' },
    RicevutaDialog: true,
    RifiutoEsercizioDaAprire: { props: ['errore', 'condominioId'], template: '<div v-if="errore" data-rifiuto-da-aprire>{{ errore }}</div>' },
};
const SENZA_IN_CORSO = 'Il condominio non ha un esercizio in corso: non c\'è un esercizio dove registrare.';

let w: VueWrapper | null = null;
const finestra = () => document.body.querySelector<HTMLElement>('[role="alertdialog"]');
const pulsante = () => document.body.querySelector<HTMLButtonElement>('[data-azione="conferma"]')!;

/** Apre lo storno, sceglie «registrazione sbagliata» e conferma; dà le opzioni della richiesta, con la finestra come la lascia il clic. */
async function conferma(): Promise<any> {
    w = mount(DataTableRowActions, {
        attachTo: document.body,
        props: { incasso: { id: 7, numero_protocollo: 'INC-2026-00007', stato: 'registrata', importo_totale_cents: 30000 }, condominioId: 3 },
        global: { stubs },
    }) as unknown as VueWrapper;
    (w.vm as any).handleStorno();
    await flushPromises();
    const scelta = document.body.querySelector<HTMLInputElement>('input[value="errore_registrazione"]')!;
    scelta.checked = true;
    scelta.dispatchEvent(new Event('change', { bubbles: true }));
    await flushPromises();
    pulsante().click();
    await flushPromises();
    expect(routerPost).toHaveBeenCalledTimes(1);

    return routerPost.mock.calls[0][2];
}

beforeEach(() => {
    routerPost.mockReset();
    axiosGet.mockResolvedValue({ data: { voci: [], frase: null, ricevuta: null, natura: { errore_registrazione: { vale_dal: '2026-12-10', esercizio_chiuso: false }, versamento_tornato: { vale_dal: '2027-01-15' } } } });
});
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

describe('lo storno rifiutato', () => {
    test('il clic chiude la finestra; il rifiuto la riapre con il motivo, e si può riprovare', async () => {
        const richiesta = await conferma();
        expect(finestra()).toBeNull();

        richiesta.onError({ esercizio_in_corso_mancante: SENZA_IN_CORSO });
        richiesta.onFinish();
        await flushPromises();

        expect(finestra()!.textContent).toContain(SENZA_IN_CORSO);
        expect(pulsante().disabled).toBe(false);
    });

    test('«apri il 2027»: la finestra si riapre con il riquadro comune', async () => {
        const richiesta = await conferma();
        richiesta.onError({ esercizio_da_aprire: 'Apri il 2027 e registra di nuovo.' });
        richiesta.onFinish();
        await flushPromises();

        expect(finestra()!.querySelector('[data-rifiuto-da-aprire]')!.textContent).toBe('Apri il 2027 e registra di nuovo.');
    });

    test('il rifiuto che arriva come messaggio della pagina si legge anche nella finestra', async () => {
        const richiesta = await conferma();
        const frase = 'Nel frattempo i versamenti di Rossi Mario sono cambiati: rileggi che cosa si rimette in ordine e riprova.';
        richiesta.onSuccess({ props: { flash: { message: { type: 'error', message: frase } } } });
        richiesta.onFinish();
        await flushPromises();

        expect(finestra()!.textContent).toContain(frase);
    });

    test('lo storno riuscito lascia la finestra chiusa', async () => {
        const richiesta = await conferma();
        richiesta.onSuccess({ props: { flash: { message: { type: 'success', message: 'Storno completato e scadenziario utenti aggiornato.' } } } });
        richiesta.onFinish();
        await flushPromises();

        expect(finestra()).toBeNull();
    });
});
