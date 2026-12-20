// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1103, scettico della tappa: l'esercizio di uno straordinario nell'anteprima. Uno straordinario non è un anno, quindi niente «non solare»;
 * senza un nome scritto nella testata il nome sono le date, dette una volta sola. Nella grafica nuova la frase sta nel riquadro «Dove entra», in due
 * righe: il nome sopra, le date sotto. Le props sono come le manda `AnteprimaImport::condominio()`; nomi e date inventati.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { conferma, rotta, STUBS } from './datiDiProva';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/importa-dati/u-1/anteprima', props: { flash: {} } }),
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), replace: vi.fn() },
}));
vi.mock('@/components/MenuFiltroSelect.vue', async () => ({ default: (await import('./datiDiProva')).MenuFinto }));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Anteprima = (await import('./ImportAnteprima.vue')).default;

let pagina: VueWrapper | null = null;
afterEach(() => { pagina?.unmount(); pagina = null; });

/** Le due righe del riquadro «Dove entra» sotto il condominio: il nome dell'esercizio e le date. */
const doveEntra = (esercizio: Record<string, unknown>) => {
    pagina = mount(Anteprima, {
        props: conferma({ condominio: { nome: 'Condominio Aurora', codice_fiscale: null, indirizzo: 'Via Roma 12', esercizio } }) as never,
        global: { stubs: STUBS, mocks: { route: rotta } },
    });
    const riquadro = pagina.find('[data-testid="dove-entra"]');
    const testo = (quale: string) => riquadro.find(`[data-testid="${quale}"]`).text().replace(/\s+/g, ' ').trim();

    return { nome: testo('nome-esercizio'), date: testo('date-esercizio'), tutto: riquadro.text() };
};

describe('l\'esercizio nel riquadro «Dove entra» dell\'anteprima', () => {
    test('uno straordinario senza nome: «Esercizio straordinario», le date una volta, e niente «non solare»', () => {
        const r = doveEntra({ etichetta: 'Straordinario dal 01/05/2025 al 30/09/2025', dal: '01/05/2025', al: '30/09/2025', solare: false, straordinario: true, senza_nome: true });

        expect(r.nome).toBe('Esercizio straordinario');
        expect(r.date).toBe('dal 01/05/2025 al 30/09/2025');
        expect(r.tutto).not.toContain('non solare');
        expect(r.tutto.match(/01\/05\/2025/g)).toHaveLength(1);
    });

    test('uno straordinario con il nome scritto: il nome e le date, niente «non solare»', () => {
        const r = doveEntra({ etichetta: 'TETTO 2026', dal: '01/05/2025', al: '30/09/2025', solare: false, straordinario: true, senza_nome: false });

        expect(r.nome).toBe('Esercizio straordinario TETTO 2026');
        expect(r.date).toBe('dal 01/05/2025 al 30/09/2025');
        expect(r.tutto).not.toContain('non solare');
    });

    test('un ordinario resta com\'era', () => {
        const r = doveEntra({ etichetta: '2024/2025', dal: '01/11/2024', al: '31/10/2025', solare: false, straordinario: false, senza_nome: false });

        expect(r.nome).toBe('Esercizio 2024/2025');
        expect(r.date).toBe('dal 01/11/2024 al 31/10/2025, non solare');
    });
});
