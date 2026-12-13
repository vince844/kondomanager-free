// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I saldi che non sono entrati perché la posizione aveva già una cifra diversa non «erano già a posto» (1.13.0-beta.3, Coda 1040).
 *
 * Il secondo straordinario importato da Danea finiva nella gestione del primo: i suoi saldi trovavano ogni posto occupato, e la riga «Saldi di
 * apertura» dell'esito diceva «era già a posto» (zero creati, cinque saltati). Ora il livello porta l'avviso con le due cifre, e la riga dice
 * «cifre diverse, da controllare». Le props sono come le manda `ImportController::esito()`; i nomi sono inventati.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { flash: null } }),
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Esito = (await import('./ImportEsito.vue')).default;

const STUBS = { AppLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' }, ImportGuide: { template: '<div />' } };
const MOCKS = { route: (nome: string) => `/${nome}` };

let pagina: VueWrapper | null = null;
afterEach(() => {
    pagina?.unmount();
    pagina = null;
});

const avviso = (codice: string) => ({
    codice,
    messaggio: '5 posizioni hanno già un saldo con una cifra diversa nella gestione «Facciata» dell\'esercizio 2025, e il saldo del file non è entrato.',
    rimedio: null,
    riga: null,
});

function monta(saldi: Record<string, unknown>) {
    const livello = { livello: 'saldi', etichetta: 'Saldi di apertura', creati: 0, uniti: 0, saltati: 5, riuscito: true, gia_a_posto: true, saltato: false,
        prerequisiti_mancanti: [], rilievi: [], avvisi: [], ...saldi };
    pagina = mount(Esito, {
        props: {
            lotto: { uuid: 'u-1', stato: 'completato', condominio: 'Condominio Esempio', condominio_id: 1, url_condominio: '/c/1', url_controlli: null, url_rapporto: null,
                url_piano_conti: null, riferimento: 'X', completato_at: '2026-12-12' },
            rapporto: { livelli: [livello], saldi: null },
            creati: 0,
            annullamento: { possibile: false, motivo: null, aiuto: null, impedimenti: {}, conteggi: {}, condominio: null },
        } as never,
        global: { stubs: STUBS, mocks: MOCKS },
    });

    return pagina;
}

describe('la riga dei saldi con le cifre diverse', () => {
    test('nell\'anno importato non dice «era già a posto»', () => {
        const p = monta({ avvisi: [avviso('saldi.posto_gia_occupato')] });

        expect(p.text()).toContain('cifre diverse, da controllare');
        expect(p.text()).not.toContain('era già a posto');
    });

    test('nemmeno nell\'esercizio in corso', () => {
        const p = monta({ avvisi: [avviso('saldi.posto_occupato_nell_in_corso')] });

        expect(p.text()).toContain('cifre diverse, da controllare');
    });

    test('con le stesse cifre era già a posto davvero', () => {
        const p = monta({});

        expect(p.text()).toContain('era già a posto');
        expect(p.text()).not.toContain('cifre diverse');
    });

    test('con alcuni saldi entrati e altri no non dice «completo»', () => {
        const p = monta({ creati: 3, saltati: 2, gia_a_posto: false, avvisi: [avviso('saldi.posto_gia_occupato')] });

        expect(p.text()).toContain('cifre diverse, da controllare');
        expect(p.text()).not.toContain('completo');
    });
});
