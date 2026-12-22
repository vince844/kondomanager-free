// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra della rata aperta dal portale su una rata che il credito della sua gestione copre per intero (1.13.0-beta.5, decisioni 1536 e 1554 (4)):
 * niente «Ho pagato l'intera rata tramite bonifico», niente «Sì, salda la rata con il credito» né «Ho pagato la differenza». Dice «Coperta dal tuo
 * credito», come la Casa e l'agenda, con il credito della gestione e, se la persona ne ha più d'una, il suo nome. Il dato è del server
 * (`coperta` del promemoria, dalla regola di `PosizioneDelPortale::coperteDalCredito`): la finestra non lo calcola.
 *
 * I casi: Anna Rossi, rata 2 dell'ordinaria da € 100,00, € 200,00 di credito sull'ordinaria (una gestione sola); la stessa rata con € 700,00 sulla
 * gestione «Ordinaria 2026» e i lavori della facciata da pagare; la rata 1 dei lavori, non coperta, con i pulsanti di sempre. Lo studio, che apre la
 * stessa finestra dalla sua agenda, non riceve mai `coperta`: per lui non cambia niente.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const post = vi.fn();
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
(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const EventDetailsDialog = (await import('@/components/eventi/EventDetailsDialog.vue')).default;

function rataDiAnna(numero: number, altro: Record<string, unknown> = {}, meta: Record<string, unknown> = {}) {
    return {
        id: numero, title: `Scadenza rata ${numero} - Preventivo 2026`, start_time: '2027-01-05T00:00:00', visibility: 'private', description: null,
        meta: {
            type: 'scadenza_rata_condomino', is_emitted: true, numero_rata: numero, gestione: 'Ordinaria 2026', condominio_nome: 'Via Roma 1', status: 'pending',
            importo_originale: 10000, importo_pagato: 0, importo_restante: 10000, dettaglio_quote: [{ descrizione: 'Interno 1', importo: 10000, componente_spesa: 10000, componente_saldo: 0 }],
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

    return (document.body.textContent ?? '').replace(/[  ]/g, ' ').replace(/\s+/g, ' ').trim();
}
const pulsanti = () => [...document.body.querySelectorAll('button')].map((b) => (b.textContent ?? '').replace(/\s+/g, ' ').trim()).filter(Boolean);
afterEach(() => { finestra?.unmount(); finestra = null; document.body.innerHTML = ''; post.mockReset(); });

const BONIFICO = 'Ho pagato l\'intera rata tramite bonifico';

describe('la rata coperta dal credito della sua gestione', () => {
    test('una gestione sola: «Coperta dal tuo credito» con il credito, e nessun pulsante del bonifico o del credito', async () => {
        const t = await apri(rataDiAnna(2, { coperta: { credito: 20000, gestione: null } }, { credito_rata_zero: 20000 }));

        expect(document.body.querySelector('[data-coperta]')).not.toBeNull();
        expect(t).toContain('portale.rate.coperta');
        expect(t).toContain('portale.rate.coperta_testo {"importo":"€ 200,00"}');
        expect(t).not.toContain(BONIFICO);
        expect(t).not.toContain('Sì, salda la rata con il credito');
        expect(t).not.toContain('Ho pagato la differenza');
        expect(t).not.toContain('Il tuo Salvadanaio');
        expect(t).not.toContain('Totale rata corrente');
        expect(pulsanti().some((p) => /bonifico|credito|differenza/i.test(p))).toBe(false);
    });

    test('più gestioni: la frase nomina la gestione del credito', async () => {
        const t = await apri(rataDiAnna(2, { coperta: { credito: 70000, gestione: 'Ordinaria 2026' } }));

        expect(t).toContain('portale.rate.coperta_testo_gestione {"importo":"€ 700,00","gestione":"Ordinaria 2026"}');
        expect(t).not.toContain(BONIFICO);
    });

    test('una rata coperta già segnalata resta «Pagamento in verifica»', async () => {
        const t = await apri(rataDiAnna(2, { coperta: { credito: 20000, gestione: null } }, { status: 'reported' }));

        expect(t).toContain('Pagamento in verifica');
        expect(document.body.querySelector('[data-coperta]')).toBeNull();
    });
});

describe('la rata non coperta, e lo studio', () => {
    test('la rata 1 dei lavori, senza `coperta`, nel portale: il totale e il collegamento «Ho fatto il bonifico» (cifra unica), non più il pulsante dell\'invio', async () => {
        const t = await apri(rataDiAnna(1, {}, { gestione: 'Lavori facciata' }));

        expect(document.body.querySelector('[data-coperta]')).toBeNull();
        expect(t).toContain('Totale rata corrente');
        expect(document.body.querySelector('a[data-azione="ho-fatto-il-bonifico"]')?.textContent?.trim()).toBe('portale.rate.segnala');
        expect(pulsanti()).not.toContain(BONIFICO);
    });

    test('con il credito della rata 0 ma senza `coperta` del server, nel portale: nessun pulsante del credito, il credito lo toglie il server dalle rate della gestione', async () => {
        const t = await apri(rataDiAnna(2, { coperta: null }, { credito_rata_zero: 20000 }));

        expect(document.body.querySelector('[data-coperta]')).toBeNull();
        expect(t).not.toContain('Sì, salda la rata con il credito');
        expect(t).not.toContain('Il tuo Salvadanaio');
        expect(document.body.querySelector('a[data-azione="ho-fatto-il-bonifico"]')).not.toBeNull();
    });

    test('lo studio, dalla sua agenda (senza `portale`): anche con un `coperta` nel dato la finestra non cambia', async () => {
        const t = await apri(rataDiAnna(2, { coperta: { credito: 20000, gestione: null } }), false);

        expect(document.body.querySelector('[data-coperta]')).toBeNull();
        expect(t).toContain('Totale rata corrente');
    });
});
