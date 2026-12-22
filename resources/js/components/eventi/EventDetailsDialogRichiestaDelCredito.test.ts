// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra della rata nel portale con la richiesta «Usa il credito» (1.13.0-beta.6, tappa 5, rilievi V1 e V3).
 *
 * - **V1.** Il server dice `richiesta_del_credito` sul promemoria: in verifica la finestra scrive la richiesta del credito, non «Pagamento in verifica»;
 *   rifiutata, «Lo studio non ha usato il tuo credito» con il motivo, e come rifarla, non «Se hai già fatto il bonifico». Nello studio non cambia niente.
 * - **V3.** Il server dice `paga_il_credito`: il collegamento verso «La mia posizione» dice «Chiedi allo studio di usare il credito» (stesso indirizzo,
 *   la finestra si apre sulla rata, in modo credito). Con le segnalazioni spente nessun collegamento.
 *
 * Il caso: Anna Rossi, la rata 1 dell'ordinaria (€ 100,00, 05/01/2027), promemoria 1001, palazzo 7.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post: vi.fn() },
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    getActiveLanguage: () => 'it',
    isLoaded: () => true,
}));
(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: unknown) =>
    typeof parametri === 'object' && parametri !== null
        ? `/${nome}?${Object.entries(parametri as Record<string, unknown>).map(([k, v]) => `${k}=${v}`).join('&')}`
        : parametri === undefined ? `/${nome}` : `/${nome}/${parametri}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const EventDetailsDialog = (await import('@/components/eventi/EventDetailsDialog.vue')).default;

function rata1(meta: Record<string, unknown> = {}, altro: Record<string, unknown> = {}) {
    return {
        id: 1001, title: 'Scadenza rata 1 - Preventivo 2026', start_time: '2027-01-05T00:00:00', visibility: 'private', description: null,
        condomini: [{ id: 7, nome: 'Via Roma 12' }],
        meta: {
            type: 'scadenza_rata_condomino', is_emitted: true, numero_rata: 1, gestione: 'Preventivo 2026', condominio_nome: 'Via Roma 12', status: 'pending',
            importo_originale: 10000, importo_pagato: 0, importo_restante: 10000,
            dettaglio_quote: [{ descrizione: 'Int. 8', importo: 10000, componente_spesa: 10000, componente_saldo: 0 }],
            ...meta,
        },
        ...altro,
    };
}

let finestra: VueWrapper | null = null;
async function apri(evento: unknown, portale = true): Promise<string> {
    finestra = mount(EventDetailsDialog, { props: { isOpen: true, evento, portale }, attachTo: document.body });
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\s+/g, ' ').trim();
}
const collegamento = (azione: string) => document.body.querySelector(`a[data-azione="${azione}"]`) as HTMLAnchorElement | null;
afterEach(() => { finestra?.unmount(); finestra = null; document.body.innerHTML = ''; });

const IN_VERIFICA = { status: 'reported', reported_at: '2026-12-17T10:00:00+01:00' };
const RIFIUTATA = { status: 'rejected', rejection_reason: 'Il credito lo usiamo per il conguaglio' };

describe('V1: la richiesta del credito, in verifica e rifiutata', () => {
    test('in verifica: la richiesta del credito, non «Pagamento in verifica»', async () => {
        const testo = await apri(rata1(IN_VERIFICA, { richiesta_del_credito: true }));

        const riquadro = document.body.querySelector('[data-richiesta-del-credito]');
        expect([...(riquadro?.children ?? [])].map((e) => e.textContent?.trim())).toEqual(['portale.rate.credito_in_verifica', 'portale.rate.credito_in_verifica_testo']);
        expect(testo).not.toContain('Pagamento in verifica');
        expect(testo).not.toContain('effettuato il pagamento');
    });

    test('un bonifico in verifica resta «Pagamento in verifica»', async () => {
        const testo = await apri(rata1(IN_VERIFICA, { richiesta_del_credito: false }));

        expect(testo).toContain('Pagamento in verifica');
        expect(document.body.querySelector('[data-richiesta-del-credito]')).toBeNull();
    });

    test('rifiutata: «Lo studio non ha usato il tuo credito», il motivo e come rifarla; niente «Se hai già fatto il bonifico»', async () => {
        const testo = await apri(rata1(RIFIUTATA, { richiesta_del_credito: true }));

        expect(testo).toContain('portale.rate.credito_non_usato');
        expect(testo).toContain('Il credito lo usiamo per il conguaglio');
        expect(testo).toContain('portale.rate.istruzioni_credito');
        expect(testo).not.toContain('portale.rate.segnalazione_da_rivedere');
        expect(testo).not.toContain('portale.rate.istruzioni_reinvio');
    });

    test('nello studio la finestra resta com\'era, anche con il segno', async () => {
        const testo = await apri(rata1(IN_VERIFICA, { richiesta_del_credito: true }), false);

        expect(testo).toContain('Pagamento in verifica');
    });
});

describe('V3: la rata che il credito paga tutta', () => {
    test('il collegamento dice «Chiedi allo studio di usare il credito» e porta alla finestra sulla rata', async () => {
        await apri(rata1({}, { paga_il_credito: true, scelte_del_portale: { usa_credito: true, segnalazioni: true } }));

        const a = collegamento('chiedi-il-credito');
        expect(a?.textContent?.trim()).toBe('portale.bonifico.chiedi_il_credito');
        expect(a?.getAttribute('href')).toBe('/user.posizione?condominio=7&bonifico=1001');
        expect(collegamento('ho-fatto-il-bonifico')).toBeNull();
    });

    test('rifiutata la richiesta, il collegamento chiede ancora il credito', async () => {
        await apri(rata1(RIFIUTATA, { status: 'rejected' }), true);
        expect(collegamento('ho-fatto-il-bonifico')?.textContent?.trim()).toBe('portale.rate.invia_di_nuovo');
        finestra?.unmount();
        document.body.innerHTML = '';

        await apri(rata1(RIFIUTATA, { paga_il_credito: true, richiesta_del_credito: true }));
        expect(collegamento('chiedi-il-credito')?.textContent?.trim()).toBe('portale.bonifico.chiedi_il_credito');
    });

    test('con le segnalazioni spente nessun collegamento', async () => {
        await apri(rata1({}, { paga_il_credito: true, scelte_del_portale: { usa_credito: true, segnalazioni: false } }));

        expect(collegamento('chiedi-il-credito')).toBeNull();
        expect(collegamento('ho-fatto-il-bonifico')).toBeNull();
    });

    test('senza `paga_il_credito` il collegamento è quello di prima', async () => {
        await apri(rata1());

        expect(collegamento('ho-fatto-il-bonifico')?.textContent?.trim()).toBe('portale.rate.segnala');
    });
});
