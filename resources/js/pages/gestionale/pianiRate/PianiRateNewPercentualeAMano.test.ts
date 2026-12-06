// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Distribuzione delle rate» del nuovo piano rate, con «Rate uguali»: chi scrive in una percentuale passa a «Percentuali» al primo tasto. Nella prova a
 * video della 1.13.0-beta.1 (05/12/2026, Condominio Demo KM) «20» è diventato «2» e «15» è diventato «1»: il primo tasto cambiava il campo (due campi
 * diversi per i due modi), il cursore usciva e il resto di ciò che si scriveva andava perso. Qui, sulla pagina vera: il campo che riceve il primo tasto è
 * lo stesso che riceve il secondo, ha ancora il cursore, e il modulo legge la percentuale intera.
 *
 * Che cosa NON copre: la tastiera vera di un browser (qui si scrive nel campo e si manda l'evento `input`, come fa un tasto); il calcolo degli importi, che
 * ha le sue prove.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import '@/lib/vSelectChiusoDopoLaScelta';

const axios = vi.hoisted(() => ({
    get: vi.fn(async () => ({ data: [] })),
    post: vi.fn(async () => ({ data: { date: ['2026-01-05', '2026-02-05', '2026-03-05'], preventivo_cents: 300000 } })),
}));
vi.mock('axios', () => ({ default: axios }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router: { get: vi.fn(), post: vi.fn(), reload: vi.fn(), flushAll: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const PianiRateNew = (await import('@/pages/gestionale/pianiRate/PianiRateNew.vue')).default;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    PianoRateGuide: true,
    ScopertoWarning: true,
    DestinatariWarning: true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
};

let pagina: VueWrapper | null = null;
afterEach(() => { pagina?.unmount(); pagina = null; document.body.innerHTML = ''; });

async function montaConLeScadenze() {
    pagina = mount(PianiRateNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' } as never, esercizio: { id: 41, nome: '2026' } as never,
            gestioni: [{ id: 35, nome: 'Gestione ordinaria 2026', tipo: 'ordinaria', data_inizio: '2026-01-01' }] as never,
            saldoInfo: { saldo: 0, applicabile: false, has_movimenti: false, is_primo_anno: false, motivo: '' }, anagraficheDisponibili: [], hasPianoEsistente: false,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    (pagina.vm as any).form.gestione_id = 35;
    await flushPromises();
    // L'anteprima delle scadenze parte 250 ms dopo l'ultimo cambio.
    await new Promise((fatto) => setTimeout(fatto, 300));
    await flushPromises();
}

const campoDellaRata = (n: number) =>
    document.body.querySelector(`input[aria-label="Percentuale rata ${n}"], input[aria-label="Percentuale indicativa rata ${n}"]`) as HTMLInputElement | null;

async function scriviUnTasto(campo: HTMLInputElement, testo: string) {
    campo.value = testo;
    campo.dispatchEvent(new Event('input', { bubbles: true }));
    await flushPromises();
}

describe('«Rate uguali»: si scrive una percentuale intera, non solo la prima cifra', () => {
    test('«20» nella rata 1: il primo tasto passa a «Percentuali», il secondo arriva nello stesso campo', async () => {
        await montaConLeScadenze();
        const form = (pagina!.vm as any).form;
        expect(form.distribuzione_rate ?? '').toBe('');

        const campo = campoDellaRata(1)!;
        expect(campo).not.toBeNull();
        campo.focus();
        campo.select();

        await scriviUnTasto(campo, '2');
        expect(form.distribuzione_rate).toBe('percentuali');
        // Lo stesso campo, ancora nella pagina e con il cursore: prima della correzione era un campo nuovo e il cursore era uscito.
        expect(campo.isConnected).toBe(true);
        expect(document.activeElement).toBe(campo);
        expect(campoDellaRata(1)).toBe(campo);

        await scriviUnTasto(campo, '20');
        expect(campo.value).toBe('20');
        expect((pagina!.vm as any).valoriRate[0]).toBe('20');
        // Le altre rate restano quelle uguali di prima, ora scritte come percentuali.
        expect((pagina!.vm as any).valoriRate.slice(1)).toEqual(['33,33', '33,33']);
    });

    test('controllo: già in «Percentuali», il campo riceve le cifre una dopo l\'altra', async () => {
        await montaConLeScadenze();
        const form = (pagina!.vm as any).form;
        form.distribuzione_rate = 'percentuali';
        (pagina!.vm as any).valoriRate = ['33,34', '33,33', '33,33'];
        await flushPromises();

        const campo = campoDellaRata(2)!;
        campo.focus();
        await scriviUnTasto(campo, '1');
        await scriviUnTasto(campo, '15');
        expect(document.activeElement).toBe(campo);
        expect((pagina!.vm as any).valoriRate[1]).toBe('15');
    });
});
