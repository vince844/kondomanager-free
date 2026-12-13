// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1044 (1.13.0-beta.3) — il «Saldo» del piano per chi ha usato un credito.
 *
 * Rossi ha rate per € 450,00 e un credito iniziale di € 50,00: in tutto € 400,00. Usa il credito su una rata. Deve ancora € 400,00; la pagina diceva
 * «Deve € 350,00»: il credito usato contava fra il versato della rata pagata (+ € 50,00) ma la parte consumata sulla riga a credito
 * (`importo_pagato` − € 50,00) non si toglieva. «Incassato» dice solo il denaro: la parte mossa dal credito la manda il server (`credito_mosso`).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { delete: vi.fn(), post: vi.fn(), get: vi.fn(), visit: vi.fn(), reload: vi.fn() },
    usePage: () => ({ url: '/admin/gestionale/7/esercizi/1/piani-rate/5', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (percorso: string, parametri: Record<string, number> = {}) => '/admin/' + percorso.replace(/:(\w+)/g, (_, nome: string) => String(parametri[nome])),
        generateRoute: (nome: string) => nome,
        hasPermission: () => true,
        hasRole: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}?${JSON.stringify(parametri ?? {})}`;

const PianiRateShow = (await import('@/pages/gestionale/pianiRate/PianiRateShow.vue')).default;

const rataCreditoUsato = (numero: number, dati: Record<string, unknown>) => ({ numero, scadenza: '2026-02-15', emessa: true, scaduta: true, residuo: 0, dettaglio_quote: [], ...dati });
const creditoDi50 = (usato: number) => rataCreditoUsato(0, { stato: 'credito', importo: -5000, importo_pagato: usato, ...(usato === 0 ? {} : { credito_mosso: usato }) });

let pagina: VueWrapper | null = null;
afterEach(() => { pagina?.unmount(); pagina = null; });

async function montaCreditoUsato(rate: Record<string, unknown>[], scheda: 'anagrafica' | 'immobile' = 'anagrafica') {
    const voce = { anagrafica: { id: 1, nome: 'Mario Rossi', indirizzo: 'Via Verdi 1' }, immobile: { id: 3, nome: 'Interno 3' }, rate };
    pagina = mount(PianiRateShow, {
        props: {
            condominio: { id: 7, nome: 'Condominio Demo' } as never,
            esercizio: { id: 1, nome: '2026', stato: 'aperto' } as never,
            pianoRate: { id: 5, nome: 'Preventivo 2026', stato: 'approvato', tipo: 'ordinario', numero_rate: 1, totale_capitoli: 45000, budget_movements: [], capitoli: [] },
            quotePerAnagrafica: [voce], quotePerImmobile: [voce], ratePure: [{ id: 1, numero_rata: 1, is_emessa: true }],
            needsMigration: false, sources: [], destinations: [], copertura: null, fermo_del_piano: null,
        },
        global: {
            stubs: {
                GestionaleLayout: { template: '<div><slot /></div>' }, VueDatePicker: true, PianoRateSpaccatoSheet: true, ModalSpostaSpesa: true, BudgetHistoryPopover: true,
                DestinatariWarning: true, DestinatariWarningDefunto: true, ScopertoWarning: true,
            },
            mocks: { route: (n: string, p?: Record<string, unknown>) => `/${n}?${JSON.stringify(p ?? {})}` },
        },
    });
    (pagina.vm as unknown as { tab: string }).tab = scheda;
    await flushPromises();

    return pagina;
}

/** Il testo di un riquadro in alto («Incassato», «Saldo Netto»), con gli spazi senza interruzione resi normali. */
const riquadroCifra = (titolo: string) => {
    const intestazione = Array.from(pagina!.element.querySelectorAll('*')).find((e) => e.children.length === 0 && e.textContent?.trim() === titolo && /uppercase/.test(e.className));
    // Il titolo sta nell'intestazione della carta, la cifra nel contenuto accanto: la carta è due livelli sopra.
    return (intestazione?.parentElement?.parentElement?.textContent ?? '').replace(/\u00a0/g, ' ');
};
const testo = () => pagina!.text().replace(/ /g, ' ');

describe('Coda 1044 — il credito usato su una rata non è un incasso e non cambia quanto si deve', () => {
    test.each(['anagrafica', 'immobile'] as const)('credito € 50,00 usato su una rata da € 450,00, scheda %s: Deve € 400,00 e Incassato € 0,00', async (scheda) => {
        await montaCreditoUsato([
            creditoDi50(-5000),
            rataCreditoUsato(1, { stato: 'parzialmente_pagata', importo: 45000, importo_pagato: 5000, residuo: 40000, credito_mosso: 5000 }),
        ], scheda);
        const t = testo();
        expect(riquadroCifra('Saldo Netto')).toContain('€ 400,00');
        expect(riquadroCifra('Incassato')).toContain('€ 0,00');
        expect(t).toContain('Deve');
        expect(t).not.toContain('€ 350,00');
        // Riga della persona e totale in fondo: la stessa cifra.
        expect(t).toMatch(/€ 400,00\s*Deve/);
        expect(t).toContain('DEBITO TOT.');
    });

    test('credito € 50,00 usato più € 100,00 versati in contanti: Incassato € 100,00 (solo il denaro), Deve € 300,00', async () => {
        await montaCreditoUsato([
            creditoDi50(-5000),
            rataCreditoUsato(1, { stato: 'parzialmente_pagata', importo: 45000, importo_pagato: 15000, residuo: 30000, credito_mosso: 5000 }),
        ]);
        expect(riquadroCifra('Incassato')).toContain('€ 100,00');
        expect(riquadroCifra('Saldo Netto')).toContain('€ 300,00');
        expect(testo()).toMatch(/€ 300,00\s*Deve/);
    });
});

describe('Coda 1044 — i casi vicini restano giusti', () => {
    test('credito non ancora usato: Deve € 400,00 e nessun incasso', async () => {
        await montaCreditoUsato([
            creditoDi50(0),
            rataCreditoUsato(1, { stato: 'da_pagare', importo: 45000, importo_pagato: 0, residuo: 45000 }),
        ]);
        expect(riquadroCifra('Saldo Netto')).toContain('€ 400,00');
        expect(riquadroCifra('Incassato')).toContain('€ 0,00');
    });

    test('rata pagata in contanti: Incassato € 450,00 e saldo a pareggio', async () => {
        await montaCreditoUsato([rataCreditoUsato(1, { stato: 'pagata', importo: 45000, importo_pagato: 45000 })]);
        expect(riquadroCifra('Incassato')).toContain('€ 450,00');
        expect(testo()).toContain('PAREGGIO');
    });

    test('strapagamento: € 200,00 su una rata da € 100,00 sono € 100,00 di credito, e tutti i € 200,00 sono denaro', async () => {
        await montaCreditoUsato([rataCreditoUsato(1, { stato: 'pagata', importo: 10000, importo_pagato: 20000 })]);
        expect(riquadroCifra('Incassato')).toContain('€ 200,00');
        expect(testo()).toContain('CREDITO TOT.');
        expect(testo()).toMatch(/€ 100,00\s*Credito/);
    });

    test('credito di un altro piano usato qui: la rata risulta versata per € 50,00 e il piano chiede € 400,00', async () => {
        // Qui non c'è la riga a credito (sta nell'altro piano): la rata pagata col credito è già a posto, e la cifra del saldo è giusta.
        await montaCreditoUsato([rataCreditoUsato(1, { stato: 'parzialmente_pagata', importo: 45000, importo_pagato: 5000, residuo: 40000, credito_mosso: 5000 })]);
        expect(riquadroCifra('Saldo Netto')).toContain('€ 400,00');
        expect(riquadroCifra('Incassato')).toContain('€ 0,00');
    });

    test('il credito di Rossi usato in un altro piano o rimborsato non toglie dai € 100,00 versati da Bianchi', async () => {
        const rossi = { anagrafica: { id: 1, nome: 'Mario Rossi', indirizzo: 'Via Verdi 1' }, rate: [creditoDi50(-5000), rataCreditoUsato(1, { stato: 'da_pagare', importo: 45000, importo_pagato: 0, residuo: 45000 })] };
        const bianchi = { anagrafica: { id: 2, nome: 'Anna Bianchi', indirizzo: 'Via Verdi 1' }, rate: [rataCreditoUsato(1, { stato: 'parzialmente_pagata', importo: 45000, importo_pagato: 10000, residuo: 35000 })] };
        await montaCreditoUsato([]);
        await pagina!.setProps({ quotePerAnagrafica: [rossi, bianchi] as never });
        await flushPromises();
        expect(riquadroCifra('Incassato')).toContain('€ 100,00');
        // Rossi deve € 450,00 (il credito è già andato altrove), Bianchi € 350,00.
        expect(riquadroCifra('Saldo Netto')).toContain('€ 800,00');
    });

    test('due unità della stessa persona: il credito usato sulla Rata 0 mista conta nel saldo', async () => {
        await montaCreditoUsato([
            rataCreditoUsato(0, { stato: 'da_pagare', importo: 5000, importo_pagato: -5000, residuo: 10000, credito_mosso: -5000 }),
            rataCreditoUsato(1, { stato: 'parzialmente_pagata', importo: 120000, importo_pagato: 5000, residuo: 115000, credito_mosso: 5000 }),
        ]);
        expect(riquadroCifra('Saldo Netto').replace('.', '')).toContain('€ 1250,00');
        expect(riquadroCifra('Incassato')).toContain('€ 0,00');
    });
});
