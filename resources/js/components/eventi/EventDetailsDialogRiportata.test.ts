// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra di una rata che la chiusura dell'esercizio ha portato nel nuovo: ciò che è stato riportato ha la sua riga («Riportato nel 2026»), non è un
 * credito di un'altra quota né un versamento, e la colonna torna. Il componente e il `Dialog` sono quelli veri, montati nel documento.
 *
 * Cosa resta scoperto: il disegno al telefono e il tema scuro (si guardano a video).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({ ...(await importOriginal<typeof import('@inertiajs/vue3')>()), router: { post: vi.fn() } }));
(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const EventDetailsDialog = (await import('@/components/eventi/EventDetailsDialog.vue')).default;

let finestra: VueWrapper | null = null;
async function testoDi(meta: Record<string, unknown>) {
    finestra = mount(EventDetailsDialog, {
        props: {
            isOpen: true,
            evento: {
                id: 1, title: 'Scadenza rata 4 - Rate ordinarie', start_time: '2025-12-01T00:00:00', visibility: 'private', description: 'Gentile Mario Rossi.',
                meta: { type: 'scadenza_rata_condomino', is_emitted: true, numero_rata: 4, gestione: 'Ordinaria', condominio_nome: 'Condominio di prova', status: 'paid', importo_restante: 0, da_compensare: 0,
                    dettaglio_quote: [{ descrizione: 'Int. 1', importo: meta.importo_originale, componente_spesa: meta.importo_originale, componente_saldo: 0 }], ...meta },
            },
        } as never,
        attachTo: document.body,
    });
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ');
}

afterEach(() => { finestra?.unmount(); finestra = null; document.body.innerHTML = ''; });

describe('La rata riportata nel nuovo esercizio', () => {
    test('mai pagata: la riga dice «Riportato nel 2026», non un credito di un\'altra quota', async () => {
        const testo = await testoDi({ importo_originale: 12500, importo_pagato: 12500, importo_versato: 0, importo_riportato: 12500, riportata_nel: '2026' });

        expect(testo).toMatch(/Riportato nel 2026\s*- € 125,00/);
        expect(testo).toContain('Rata riportata nel 2026');
        expect(testo).not.toContain('Credito applicato');
        expect(testo).not.toContain('Già versato');
    });

    test('pagata in parte: il versato e il riportato hanno ognuno la sua riga', async () => {
        const testo = await testoDi({ importo_originale: 30000, importo_pagato: 30000, importo_versato: 10000, importo_riportato: 20000, riportata_nel: '2026' });

        expect(testo).toMatch(/Già versato\s*- € 100,00/);
        expect(testo).toMatch(/Riportato nel 2026\s*- € 200,00/);
        expect(testo).not.toContain('Credito applicato');
        expect(testo).not.toContain('Credito usato altrove');
    });

    test('a credito: il credito è riportato, non «usato o restituito»', async () => {
        const testo = await testoDi({ importo_originale: -8000, importo_pagato: -8000, importo_versato: 0, importo_riportato: -8000, riportata_nel: '2026' });

        expect(testo).toMatch(/Riportato nel 2026\s*\+ € 80,00/);
        expect(testo).toContain("Il credito di questa rata è stato riportato nel 2026 con la chiusura dell'esercizio");
        expect(testo).not.toContain('usato o restituito');
    });

    test('non riportata: nessuna riga in più, e un credito di un\'altra quota resta un credito', async () => {
        const testo = await testoDi({ importo_originale: 12500, importo_pagato: 12500, importo_versato: 4500 });

        expect(testo).not.toContain('Riportat');
        expect(testo).toMatch(/Credito applicato da un'altra quota\s*- € 80,00/);
    });
});
