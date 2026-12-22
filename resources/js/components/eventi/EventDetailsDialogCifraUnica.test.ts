// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra della rata e la cifra unica del portale (1.13.0-beta.6, Coda 1054, decisioni 1316, 1318 e 1611).
 *
 * **Nel portale** (`portale`) i pulsanti del bonifico («Ho pagato l'intera rata tramite bonifico») e del credito («Sì, salda la rata con il credito»,
 * «Ho pagato la differenza») non ci sono più: c'è un collegamento «Ho fatto il bonifico» a «La mia posizione» del palazzo con la finestra del bonifico
 * aperta su quella rata (`?condominio=…&bonifico=<id del promemoria>`), e niente parte verso `user.eventi.report_payment`. Il credito lo toglie il server
 * dalle rate della sua gestione.
 *
 * **Nello studio** (senza `portale`, la sua agenda) non cambia niente: i pulsanti di prima, la rotta di prima.
 *
 * Il caso: Mario Rossi, la rata F2 dei lavori (€ 250,00, 15/02/2027), promemoria 1003, palazzo 7.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post },
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    getActiveLanguage: () => 'it',
    isLoaded: () => true,
}));
// La rotta come la scrive Ziggy: il nome e, per un parametro nominato, la stringa della richiesta.
(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: unknown) =>
    typeof parametri === 'object' && parametri !== null
        ? `/${nome}?${Object.entries(parametri as Record<string, unknown>).map(([k, v]) => `${k}=${v}`).join('&')}`
        : parametri === undefined ? `/${nome}` : `/${nome}/${parametri}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const EventDetailsDialog = (await import('@/components/eventi/EventDetailsDialog.vue')).default;

function rataF2(meta: Record<string, unknown> = {}, altro: Record<string, unknown> = {}) {
    return {
        id: 1003, title: 'Scadenza rata F2 - Lavori facciata 2026', start_time: '2027-02-15T00:00:00', visibility: 'private', description: null,
        condomini: [{ id: 7, nome: 'Via Roma 12' }],
        meta: {
            type: 'scadenza_rata_condomino', is_emitted: true, numero_rata: 2, gestione: 'Lavori facciata 2026', condominio_nome: 'Via Roma 12', status: 'pending',
            importo_originale: 25000, importo_pagato: 0, importo_restante: 25000,
            dettaglio_quote: [{ descrizione: 'Int. 8', importo: 25000, componente_spesa: 25000, componente_saldo: 0 }],
            ...meta,
        },
        ...altro,
    };
}

let finestra: VueWrapper | null = null;
async function apri(evento: unknown, portale: boolean): Promise<string> {
    finestra = mount(EventDetailsDialog, { props: { isOpen: true, evento, portale }, attachTo: document.body });
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\s+/g, ' ').trim();
}
const collegamento = () => document.body.querySelector('a[data-azione="ho-fatto-il-bonifico"]') as HTMLAnchorElement | null;
const pulsanti = () => [...document.body.querySelectorAll('button')].map((b) => (b.textContent ?? '').replace(/\s+/g, ' ').trim()).filter(Boolean);
afterEach(() => { finestra?.unmount(); finestra = null; document.body.innerHTML = ''; post.mockReset(); });

const BONIFICO = 'Ho pagato l\'intera rata tramite bonifico';

describe('nel portale: il collegamento a «La mia posizione»', () => {
    test('«Ho fatto il bonifico» porta al palazzo della rata con `?bonifico=<id del promemoria>`, e nessun pulsante di invio', async () => {
        await apri(rataF2(), true);

        expect(collegamento()?.textContent?.trim()).toBe('portale.rate.segnala');
        expect(collegamento()!.getAttribute('href')).toBe('/user.posizione?condominio=7&bonifico=1003');
        expect(pulsanti()).not.toContain(BONIFICO);
        expect(pulsanti().some((p) => /bonifico|credito|differenza/i.test(p))).toBe(false);
    });

    test('il collegamento è un `<a>` verso la pagina, non un pulsante: la finestra non manda niente a `report_payment`', async () => {
        await apri(rataF2(), true);

        expect(collegamento()!.tagName).toBe('A');
        expect(post).not.toHaveBeenCalled();
    });

    test('con un credito della rata 0 la finestra non offre di usarlo: nessun «Salvadanaio», nessun pulsante del credito', async () => {
        const t = await apri(rataF2({ credito_rata_zero: 6000 }), true);

        expect(t).not.toContain('Il tuo Salvadanaio');
        expect(t).not.toContain('Sì, salda la rata con il credito');
        expect(t).not.toContain('Ho pagato la differenza');
        expect(collegamento()).not.toBeNull();
    });

    test('una segnalazione non accolta: il collegamento dice «Segnala di nuovo» (`invia_di_nuovo`), scuro, e il motivo dello studio resta', async () => {
        const t = await apri(rataF2({ status: 'rejected', rejection_reason: 'Il bonifico non risulta sul conto.' }), true);

        expect(collegamento()?.textContent?.trim()).toBe('portale.rate.invia_di_nuovo');
        expect(collegamento()!.className).toContain('bg-slate-900');
        expect(t).toContain('Il bonifico non risulta sul conto.');
    });

    test('un promemoria senza i condomini (un dato di prima): il collegamento ha solo `bonifico`', async () => {
        await apri(rataF2({}, { condomini: undefined }), true);

        expect(collegamento()!.getAttribute('href')).toBe('/user.posizione?bonifico=1003');
    });

    test('rata non ancora emessa, in verifica o pagata: nessun collegamento', async () => {
        await apri(rataF2({ is_emitted: false }), true);
        expect(collegamento()).toBeNull();
        finestra?.unmount();
        document.body.innerHTML = '';

        await apri(rataF2({ status: 'reported' }), true);
        expect(collegamento()).toBeNull();
        finestra?.unmount();
        document.body.innerHTML = '';

        await apri(rataF2({ status: 'paid', importo_pagato: 25000, importo_restante: 0 }), true);
        expect(collegamento()).toBeNull();
    });

    test('niente viola, indaco o porpora (decisione 1515)', async () => {
        await apri(rataF2(), true);

        expect(document.body.innerHTML).not.toMatch(/\b(?:[a-z0-9]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-\d/);
    });
});

describe('nello studio, dalla sua agenda: come prima', () => {
    test('i pulsanti di prima e la rotta di prima, senza collegamento', async () => {
        await apri(rataF2(), false);

        expect(collegamento()).toBeNull();
        expect(pulsanti()).toContain(BONIFICO);
        const pulsante = [...document.body.querySelectorAll('button')].find((b) => (b.textContent ?? '').includes(BONIFICO)) as HTMLButtonElement;
        pulsante.click();
        await flushPromises();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/user.eventi.report_payment/1003');
        expect(post.mock.calls[0][1]).toEqual({});
    });

    test('con un credito della rata 0 anche il pulsante del credito è quello di prima', async () => {
        const t = await apri(rataF2({ credito_rata_zero: 6000 }), false);

        expect(t).toContain('Il tuo Salvadanaio');
        const pulsante = [...document.body.querySelectorAll('button')].find((b) => (b.textContent ?? '').includes('Ho pagato la differenza')) as HTMLButtonElement;
        pulsante.click();
        await flushPromises();

        expect(post.mock.calls[0][0]).toBe('/user.eventi.report_payment/1003');
        expect(post.mock.calls[0][1]).toEqual({ intent_usa_credito: true, credito_richiesto: 6000 });
    });
});
