// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Annulla l'importazione» nomina anche le importazioni fatte dopo nello stesso condominio (decisione 1445 (1)).
 *
 * Annullando la prima importazione di Aurora sparisce il condominio, e con lui anche ciò che le importazioni dopo ci hanno messo: la finestra contava
 * solo la prima («4 saldi», e ne sparivano 5). Ora dice quante sono, il giorno, l'ora e che cosa hanno portato. Le props sono come le manda
 * `ImportController::esito()` (`AnnullamentoImportazione::importazioniDopo()`); i nomi sono inventati.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { esito, rotta, SI_ANNULLA, STUBS } from './datiDiProva';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/importa-dati/u-1/esito', props: { flash: {} } }),
    useForm: () => ({ processing: false, delete: vi.fn() }),
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), replace: vi.fn() },
}));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Esito = (await import('./ImportEsito.vue')).default;

let pagina: VueWrapper | null = null;
afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

const SECONDA = { giorno: '16/12/2026', ora: '17:35', conteggi: { saldi: 1 } };
const TERZA = { giorno: '17/12/2026', ora: '09:10', conteggi: {} };

/** La finestra, aperta con «Annulla l'importazione», letta come si legge. */
async function finestra(dopo?: unknown[]) {
    pagina = mount(Esito, {
        props: esito(undefined, { annullamento: { ...SI_ANNULLA, conteggi: { condominio: 1, esercizi: 1, saldi: 4 }, ...(dopo ? { dopo } : {}) } }) as never,
        global: { stubs: STUBS, mocks: { route: rotta } },
    });
    await pagina.findAll('button').find((b) => b.text().replace(/\s+/g, ' ').trim().startsWith('Annulla l\'importazione'))!.trigger('click');
    await flushPromises();

    // Fra un pezzo di testo e l'altro uno spazio: le righe della finestra sono blocchi uno sotto l'altro.
    const pezzi: string[] = [];
    const giro = document.createTreeWalker(document.body.querySelector('[role="alertdialog"]')!, NodeFilter.SHOW_TEXT);
    while (giro.nextNode()) pezzi.push(giro.currentNode.textContent ?? '');

    return pezzi.join(' ').replace(/\s+/g, ' ').replace(/ ,/g, ',').trim();
}

describe('la finestra «Annulla l\'importazione» con le importazioni fatte dopo', () => {
    test('due importazioni dopo: quante, il giorno, l\'ora e che cosa hanno portato', async () => {
        const testo = await finestra([SECONDA, TERZA]);

        expect(testo).toContain('Sparisce «Condominio Esempio», con: • 1 esercizio • 4 saldi di apertura');
        expect(testo).toContain('Sparisce anche ciò che hanno portato le 2 importazioni fatte dopo in questo condominio: '
            + '• il 16/12/2026 alle 17:35: 1 saldo di apertura • il 17/12/2026 alle 09:10: niente di nuovo');
        expect(testo).toContain('Non si torna indietro');
    });

    test('una sola importazione dopo', async () => {
        const testo = await finestra([{ ...SECONDA, conteggi: { esercizi: 1, capitoli: 21, saldi: 5 } }]);

        expect(testo).toContain('Sparisce anche ciò che ha portato l\'importazione fatta dopo in questo condominio: '
            + '• il 16/12/2026 alle 17:35: 1 esercizio, 21 voci di spesa, 5 saldi di apertura');
    });

    test('senza importazioni dopo la finestra è quella di prima', async () => {
        for (const dopo of [undefined, []]) {
            const testo = await finestra(dopo);

            expect(testo).toContain('Sparisce «Condominio Esempio», con:');
            expect(testo).not.toContain('fatte dopo');
            expect(testo).not.toContain('fatta dopo');
            pagina?.unmount();
            pagina = null;
            document.body.innerHTML = '';
        }
    });
});
