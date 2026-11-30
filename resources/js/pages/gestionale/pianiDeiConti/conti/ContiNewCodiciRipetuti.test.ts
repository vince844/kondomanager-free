// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro «Codici ripetuti» in testa al piano dei conti.
 *
 * Il codice di una voce è unico nel piano; quelli già doppi li manda il server (`codiciRipetuti`, `CodiceDellaVoce::ripetuti`, provato da
 * `Beta16CodiceUnicoNelPianoTest`). La pagina li nomina, un badge per codice e un pulsante per voce, che apre la finestra di modifica di quella voce anche
 * se è un sottoconto. Senza doppioni il riquadro non c'è.
 *
 * La pagina è quella vera: si stubbano la cornice, le finestre, l'albero e il dettaglio; la finestra di modifica rende che cosa riceve.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router: { delete: vi.fn(), post: vi.fn(), get: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const ContiNew = (await import('@/pages/gestionale/pianiDeiConti/conti/ContiNew.vue')).default;

let pagina: VueWrapper | null = null;

const conti = [
    {
        id: 10, nome: 'Capitolo spese generali', codice: 'AM', is_tecnico: false, sottoconti: [
            { id: 11, nome: 'Pulizia scale voce singola', codice: 'PU.10', sottoconti: [] },
            { id: 13, nome: 'Manutenzione giardino', codice: 'am', sottoconti: [] },
        ],
    },
    { id: 12, nome: 'Pulizia e manutenzione scale', codice: 'PU.10', is_tecnico: false, sottoconti: [] },
];

const ripetuti = [
    { codice: 'AM', voci: [{ id: 10, nome: 'Capitolo spese generali' }, { id: 13, nome: 'Manutenzione giardino' }] },
    { codice: 'PU.10', voci: [{ id: 12, nome: 'Pulizia e manutenzione scale' }, { id: 11, nome: 'Pulizia scale voce singola' }] },
];

async function monta(extra: Record<string, unknown>) {
    pagina = mount(ContiNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never, esercizio: { id: 1, nome: '2026' } as never, esercizi: [], condomini: [],
            pianoConti: { id: 1, nome: 'Piano dei conti', stato: 'bozza' } as never, conti, fornitori: [], tabelle: [],
            totalePreventivo: 0, totaleSopravvenienze: 0, totaleConsuntivo: 0, ...extra,
        } as never,
        global: {
            stubs: {
                GestionaleLayout: { template: '<div><slot /></div>' }, ModalNuovoConto: true, AlberoDeiConti: true, MovimentiVoceDialog: true,
                ModalModificaConto: { name: 'ModalModificaConto', props: ['show', 'conto'], template: '<div data-testid="finestra-modifica" :data-aperta="String(show)" :data-voce="conto ? conto.id : \'\'" />' },
                DettaglioConto: true, ConfirmDialog: true, ModalAssociaTabella: true, RipartoUsufruttoGuide: true, OperazioniContiGuide: true, GiaVersatoGuide: true,
                Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' },
            },
            mocks: { route: (n: string) => `/${n}` },
        },
    });
    await flushPromises();
}

const normalizza = (t: string | null | undefined) => (t ?? '').replace(/ /g, ' ').replace(/\s+/g, ' ').trim();
const riquadro = () => document.body.querySelector('[data-testid="codici-ripetuti"]') as HTMLElement | null;
const gruppi = () => Array.from(document.body.querySelectorAll('[data-testid="codice-ripetuto"]')) as HTMLElement[];
const pulsante = (nome: string) => Array.from(riquadro()!.querySelectorAll('button')).find((b) => normalizza(b.textContent) === `${nome} · cambia`) as HTMLButtonElement;
const finestra = () => document.body.querySelector('[data-testid="finestra-modifica"]') as HTMLElement;

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

describe('il riquadro «Codici ripetuti»', () => {
    test('dice la regola, e per ogni codice ha il badge e un pulsante «cambia» per voce, in testa al piano', async () => {
        await monta({ codiciRipetuti: ripetuti });

        const testo = normalizza(riquadro()?.textContent);
        expect(testo).toContain('Codici ripetuti');
        expect(testo).toContain('Nel piano ogni codice si usa una volta sola. Scegli quale voce cambiare.');
        expect(gruppi().map((g) => normalizza(g.querySelector('[data-testid="codice"]')?.textContent))).toEqual(['AM', 'PU.10']);
        expect(Array.from(gruppi()[1].querySelectorAll('button')).map((b) => normalizza(b.textContent))).toEqual([
            'Pulizia e manutenzione scale · cambia',
            'Pulizia scale voce singola · cambia',
        ]);

        const elenco = Array.from(document.body.querySelectorAll('h3')).find((h) => normalizza(h.textContent) === 'Elenco conti e sottoconti')!;
        expect(riquadro()!.compareDocumentPosition(elenco) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    test('«cambia» apre la finestra di modifica di quella voce, anche di un sottoconto', async () => {
        await monta({ codiciRipetuti: ripetuti });
        expect(finestra().dataset.aperta).toBe('false');

        pulsante('Pulizia scale voce singola').click();
        await flushPromises();

        expect(finestra().dataset.aperta).toBe('true');
        expect(finestra().dataset.voce).toBe('11');

        pulsante('Pulizia e manutenzione scale').click();
        await flushPromises();

        expect(finestra().dataset.voce).toBe('12');
    });

    test('senza codici ripetuti non c\'è', async () => {
        await monta({ codiciRipetuti: [] });

        expect(riquadro()).toBeNull();
        expect(normalizza(document.body.textContent)).not.toContain('Codici ripetuti');
    });
});
