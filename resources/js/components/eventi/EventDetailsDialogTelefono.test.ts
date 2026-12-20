// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra della rata al telefono (decisione 1443 (3)).
 *
 * Le due colonne, una sopra l'altra, avevano ognuna `max-h-[80vh]` e il loro scorrimento, dentro una finestra che non scorreva: con una rata «da rivedere»
 * la finestra era alta 1.052 px su 844, e la crocetta «Chiudi» e la parte di sopra restavano fuori dallo schermo. Ora, sotto `md`, scorre il contenuto
 * della finestra intera, alto al massimo lo schermo meno un margine; la finestra non scorre, e la crocetta, che sta nella finestra e non nel contenuto, resta
 * in vista. Da `md` in su le due colonne restano com'erano: affiancate, ognuna con il suo scorrimento e `max-h-[80vh]`.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post: vi.fn() },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));
(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const EventDetailsDialog = (await import('@/components/eventi/EventDetailsDialog.vue')).default;

const rataDaRivedere = {
    id: 3, title: 'Scadenza rata 3 - Preventivo 2026', start_time: '2026-03-05T00:00:00', visibility: 'private', description: 'La rata 3.',
    meta: {
        type: 'scadenza_rata_condomino', status: 'rejected', rejection_reason: 'Il versamento non risulta sul conto del condominio.', is_emitted: true,
        numero_rata: 3, gestione: 'Ordinaria', condominio_nome: 'Condominio di prova', importo_originale: 10000, importo_pagato: 0, importo_restante: 10000,
        dettaglio_quote: [{ descrizione: 'Int. A', importo: 10000, componente_spesa: 10000, componente_saldo: 0 }],
    },
};

let finestra: VueWrapper | null = null;
afterEach(() => { finestra?.unmount(); finestra = null; document.body.innerHTML = ''; });

async function monta(): Promise<HTMLElement> {
    finestra = mount(EventDetailsDialog, { props: { isOpen: true, evento: rataDaRivedere }, attachTo: document.body });
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();

    return document.body.querySelector('[role="dialog"]') as HTMLElement;
}
const classi = (el: Element | null | undefined): string[] => (el?.getAttribute('class') ?? '').split(/\s+/).filter(Boolean);

describe('la finestra della rata al telefono', () => {
    test('sotto md scorre il contenuto della finestra intera, alto al massimo lo schermo; la finestra no', async () => {
        const dialogo = await monta();
        const contenuto = dialogo.firstElementChild;

        expect(classi(dialogo)).toContain('overflow-hidden');
        expect(classi(dialogo)).not.toContain('overflow-y-auto');
        expect(classi(contenuto)).toEqual(expect.arrayContaining(['max-md:max-h-[calc(100dvh-2rem)]', 'max-md:overflow-y-auto', 'md:flex-row']));
    });

    test('le due colonne scorrono e hanno max-h-[80vh] solo da md in su', async () => {
        const dialogo = await monta();
        const colonne = Array.from(dialogo.firstElementChild?.children ?? []);

        expect(colonne).toHaveLength(2);
        for (const colonna of colonne) {
            expect(classi(colonna)).toEqual(expect.arrayContaining(['md:overflow-y-auto', 'md:max-h-[80vh]']));
            expect(classi(colonna)).not.toContain('overflow-y-auto');
            expect(classi(colonna)).not.toContain('max-h-[80vh]');
        }
    });

    test('la crocetta «Chiudi» sta nella finestra, fuori dal contenuto che scorre: resta in vista', async () => {
        const dialogo = await monta();
        const crocetta = dialogo.querySelector('[data-slot="dialog-close"]');

        expect(crocetta).not.toBeNull();
        expect(crocetta?.parentElement).toBe(dialogo);
        expect(dialogo.firstElementChild?.contains(crocetta as Node)).toBe(false);
        // Il pulsante della segnalazione è nel contenuto che scorre: si raggiunge scorrendo.
        const pulsante = Array.from(dialogo.querySelectorAll('button')).find((b) => b.textContent?.includes('portale.rate.invia_di_nuovo'));
        expect(pulsante && dialogo.firstElementChild?.contains(pulsante)).toBe(true);
    });
});
