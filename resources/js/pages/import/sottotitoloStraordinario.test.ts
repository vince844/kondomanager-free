// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1103, scettico della tappa: il sottotitolo dell'anteprima per uno straordinario. Uno straordinario non è un anno, quindi niente «non solare»;
 * senza un nome scritto nella testata il nome sono le date, dette una volta sola. Le props sono come le manda `AnteprimaImport::condominio()`.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { flash: {} } }),
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Anteprima = (await import('./ImportAnteprima.vue')).default;
const STUBS = { AppLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' }, ImportGuide: { template: '<div />' } };

const props = (esercizio: Record<string, unknown>) => ({
    lotto: { uuid: 'u-1', stato: 'in_corso' },
    anteprima: {
        condominio: { nome: 'Condominio Esempio', codice_fiscale: null, indirizzo: 'Via Roma 12', esercizio },
        collisioni: { totale: 0, voci: [] },
        titolarita: { totale: 0, unita_coinvolte: 0, unita_senza_titolare: [], elenco: [] },
        persone: { totale: 0, senza_codice_fiscale: 0, da_dividere: [] },
        unita: { totale: 0, elenco: [] },
        tabelle: [], saldi: null, totale_record: 0,
    },
    decisioni: {}, confermabile: true, senza_saldi: { possibile: false, motivi: [], non_entra: [] }, esercizi_aperti: null,
});

let pagina: VueWrapper | null = null;
afterEach(() => { pagina?.unmount(); pagina = null; });
const sottotitolo = (esercizio: Record<string, unknown>) => {
    pagina = mount(Anteprima, { props: props(esercizio) as never, global: { stubs: STUBS, mocks: { route: (n: string) => `/${n}` } } });

    return (pagina.vm as unknown as { sottotitoloConferma: string }).sottotitoloConferma;
};

describe('il sottotitolo dell\'anteprima', () => {
    test('uno straordinario senza nome: le date una volta, e niente «non solare»', () => {
        expect(sottotitolo({ etichetta: 'Straordinario dal 01/05/2025 al 30/09/2025', dal: '01/05/2025', al: '30/09/2025', solare: false, straordinario: true, senza_nome: true }))
            .toBe('Condominio Esempio · esercizio straordinario dal 01/05/2025 al 30/09/2025');
    });

    test('uno straordinario con il nome scritto: il nome e le date, niente «non solare»', () => {
        expect(sottotitolo({ etichetta: 'TETTO 2026', dal: '01/05/2025', al: '30/09/2025', solare: false, straordinario: true, senza_nome: false }))
            .toBe('Condominio Esempio · esercizio straordinario TETTO 2026 (01/05/2025 – 30/09/2025)');
    });

    test('un ordinario resta com\'era', () => {
        expect(sottotitolo({ etichetta: '2024/2025', dal: '01/11/2024', al: '31/10/2025', solare: false, straordinario: false, senza_nome: false }))
            .toBe('Condominio Esempio · esercizio 2024/2025 (01/11/2024 – 31/10/2025) · non solare');
    });
});
