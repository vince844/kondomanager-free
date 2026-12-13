// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1051 (1.13.0-beta.3) — nel portale lo stesso credito non si offre due volte.
 *
 * Anna Bianchi ha € 300,00 a credito e due rate da € 550,00: deve € 800,00. Rata 1: credito € 300,00, nuovo totale € 250,00. Rata 2: arretrati € 250,00
 * già al netto del credito, nessun credito da usare, da versare € 550,00. Le cifre le dà il server (`credito_rata_zero`, `storico_arretrati`,
 * `storico_credito_tolto`): la finestra le scrive e basta. Qui si legge che cosa dice la finestra con le cifre di quel caso, e i segni degli importi.
 *
 * Cosa resta scoperto: il disegno e il tema scuro (si guardano a video; il portale si rifà con il secondo strumento).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const post = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post },
}));
(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const EventDetailsDialog = (await import('@/components/eventi/EventDetailsDialog.vue')).default;

function rataDiAnna(numero: number, meta: Record<string, unknown>) {
    return {
        id: numero, title: `Scadenza rata ${numero} - Preventivo`, start_time: '2026-03-01T00:00:00', visibility: 'private', description: 'Gentile Anna, ti ricordiamo la scadenza della rata.',
        meta: {
            type: 'scadenza_rata_condomino', is_emitted: true, numero_rata: numero, gestione: 'Ordinaria', condominio_nome: 'Condominio di prova', status: 'pending',
            importo_originale: 55000, importo_pagato: 0, importo_restante: 55000, dettaglio_quote: [{ descrizione: 'Int. 1', importo: 55000, componente_spesa: 55000, componente_saldo: 0 }], ...meta,
        },
    };
}

let finestra: VueWrapper | null = null;
async function testoDi(e: unknown): Promise<string> {
    finestra = mount(EventDetailsDialog, { props: { isOpen: true, evento: e }, attachTo: document.body });
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();

    return (document.body.textContent ?? '').replace(/[  ]/g, ' ').replace(/\s+/g, ' ').trim();
}
afterEach(() => { finestra?.unmount(); finestra = null; document.body.innerHTML = ''; });

describe('Coda 1051 — il credito di € 300,00 sulle due rate da € 550,00', () => {
    test('rata 1: il credito si offre, con il nuovo totale € 250,00 e il segno «− € 300,00»', async () => {
        const t = await testoDi(rataDiAnna(1, { credito_rata_zero: 30000, storico_crediti: 30000, storico_arretrati: 0 }));

        expect(t).toContain('Hai un credito disponibile di € 300,00');
        expect(t).toMatch(/Credito applicato:\s*− € 300,00/);
        expect(t).toMatch(/Nuovo totale:\s*€ 250,00/);
        expect(t).not.toContain('-€');
    });

    test('rata 2: arretrati € 250,00 già al netto del credito, nessun credito da usare, da versare € 550,00', async () => {
        const t = await testoDi(rataDiAnna(2, { credito_rata_zero: 0, storico_crediti: 0, storico_arretrati: 25000, storico_credito_tolto: 30000 }));

        expect(t).toMatch(/arretrati non saldati per un totale di € 250,00, già al netto del tuo credito di € 300,00/);
        expect(t).not.toContain('Hai un credito disponibile');
        expect(t).not.toContain('Il tuo Salvadanaio');
        expect(t).not.toContain('Nuovo totale');
        expect(t).toMatch(/Totale da versare\s*€ 550,00/);
    });

    test('arretrati senza credito di mezzo: la frase non dice «già al netto»', async () => {
        const t = await testoDi(rataDiAnna(2, { credito_rata_zero: 0, storico_crediti: 0, storico_arretrati: 55000 }));

        expect(t).toContain('arretrati non saldati per un totale di € 550,00');
        expect(t).not.toContain('già al netto');
    });
});

describe('Coda 1051 — «Hai un credito disponibile» dice il vero', () => {
    test('con il credito offerto su questa rata: «Puoi usarlo per compensare questa rata»', async () => {
        const t = await testoDi(rataDiAnna(1, { credito_rata_zero: 30000, storico_crediti: 30000, storico_arretrati: 0 }));

        expect(t).toContain('risulta un credito non utilizzato di € 300,00. Puoi usarlo per compensare questa rata.');
    });

    test('senza il pulsante per usarlo non dice «puoi usarlo»: lo può fare l\'amministratore', async () => {
        const t = await testoDi(rataDiAnna(2, { credito_rata_zero: 0, storico_crediti: 20000, storico_arretrati: 0 }));

        expect(t).toContain('risulta un credito non utilizzato di € 200,00. L\'amministratore può usarlo per compensare una tua rata da pagare.');
        expect(t).not.toContain('Puoi usarlo');
        expect(t).not.toContain('Il tuo Salvadanaio');
    });
});

describe('Coda 1051 — i segni nel dettaglio della rata', () => {
    test('un debito pregresso integrato si scrive «€ 325,00», non «€ +325,00»', async () => {
        const t = await testoDi(rataDiAnna(2, { dettaglio_quote: [{ descrizione: 'Int. 1', importo: 55000, componente_spesa: 22500, componente_saldo: 32500 }] }));

        expect(t).toMatch(/Debito pregresso integrato:\s*€ 325,00/);
        expect(t).not.toContain('€ +');
    });

    test('un credito pregresso si scrive «− € 300,00», non «€ -300,00»', async () => {
        const t = await testoDi(rataDiAnna(1, { dettaglio_quote: [{ descrizione: 'Int. 1', importo: 25000, componente_spesa: 55000, componente_saldo: -30000 }] }));

        expect(t).toMatch(/Credito pregresso applicato:\s*− € 300,00/);
        expect(t).not.toContain('€ -300,00');
    });
});
