// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra della rata nel portale con le due scelte dello studio (1.13.0-beta.6, decisioni 1614 e 1615; Coda 1054).
 *
 * - **Il credito delle rate di prima** («Hai un credito disponibile»): il portale non offre più il credito sulla rata (`credito_rata_zero`). Acceso, la
 *   frase dice che è già tolto dalla cifra da versare di «La mia posizione»; spento, che come usarlo lo decide lo studio. Nello studio la frase di prima.
 * - **Le segnalazioni spente:** niente «Ho fatto il bonifico» verso «La mia posizione»; accese (o senza la scelta, i dati di prima) il collegamento resta.
 *
 * Il caso: Mario Rossi, la rata F2 dei lavori (€ 250,00, 15/02/2027), promemoria 1003, palazzo 7, € 150,00 di credito dalle rate di prima.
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

const frase = () => (document.body.querySelector('[data-campo="credito-disponibile"]')?.textContent ?? '').trim();
const CREDITO = { storico_crediti: 15000 };

describe('nel portale: il credito delle rate di prima', () => {
    test('acceso (di serie): il credito è già tolto dalla cifra di «La mia posizione», e nessun pulsante del credito', async () => {
        await apri(rataF2(CREDITO, { scelte_del_portale: { usa_credito: true, segnalazioni: true } }), true);

        expect(frase()).toBe('portale.rate.credito_gia_tolto');
        expect(pulsanti().some((p) => /credito|differenza/i.test(p))).toBe(false);
    });

    test('senza la scelta (dati di prima) vale acceso', async () => {
        await apri(rataF2(CREDITO), true);

        expect(frase()).toBe('portale.rate.credito_gia_tolto');
    });

    test('spento: come usarlo lo decide lo studio; anche con il valore scritto all\'approvazione nel `meta`, niente «Salvadanaio»', async () => {
        await apri(rataF2({ ...CREDITO, credito_rata_zero: 15000 }, { scelte_del_portale: { usa_credito: false, segnalazioni: true } }), true);

        expect(frase()).toBe('portale.rate.credito_lo_usa_lo_studio');
        expect(pulsanti().some((p) => /credito|differenza/i.test(p))).toBe(false);
    });

    test('nello studio la frase è quella di prima', async () => {
        await apri(rataF2(CREDITO), false);

        expect(frase()).toBe('L\'amministratore può usarlo per compensare una tua rata da pagare.');
    });
});

describe('nel portale: le segnalazioni', () => {
    test('spente: niente «Ho fatto il bonifico», niente pulsanti di invio', async () => {
        await apri(rataF2({}, { scelte_del_portale: { usa_credito: true, segnalazioni: false } }), true);

        expect(collegamento()).toBeNull();
        expect(document.body.querySelector('[data-bonifico-nel-portale]')).toBeNull();
        expect(pulsanti().some((p) => /bonifico/i.test(p))).toBe(false);
        expect(post).not.toHaveBeenCalled();
    });

    test('accese: il collegamento a «La mia posizione» con la spiegazione che dice dove porta', async () => {
        await apri(rataF2({}, { scelte_del_portale: { usa_credito: true, segnalazioni: true } }), true);

        expect(collegamento()!.getAttribute('href')).toBe('/user.posizione?condominio=7&bonifico=1003');
        expect(document.body.querySelector('[data-bonifico-nel-portale]')?.textContent).toContain('portale.bonifico.spiegazione_del_link');
    });
});
