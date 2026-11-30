// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro dei capitoli di entrata con voci di spesa sotto, in testa al piano dei conti.
 *
 * Un capitolo così dice «Entrata» ma le sue voci si chiedono come spese. La modifica rifiuta di farne di nuovi (`UpdateContoRequest`,
 * `Beta15CapitoloMistoTest`); quelli già così la pagina li nomina e apre la loro finestra. Un capitolo di spesa con voci di entrata sotto non entra:
 * il riepilogo lo legge a parte.
 *
 * La pagina è quella vera: si stubbano la cornice, le finestre, l'albero e il dettaglio; la finestra di modifica rende che cosa riceve.
 *
 * Cosa resta scoperto: il server; la finestra (`ModalModificaContoCapitoloTipo.test.ts`); la prova a video.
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

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

const voce = (id: number, nome: string, tipo: string, sottoconti: unknown[] = [], extra: Record<string, unknown> = {}) =>
    ({ id, nome, tipo, codice: null, is_tecnico: false, sottoconti, ...extra });

async function monta(conti: unknown[]) {
    pagina = mount(ContiNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never, esercizio: { id: 1, nome: '2026' } as never, esercizi: [], condomini: [],
            pianoConti: { id: 1, nome: 'Piano dei conti', stato: 'bozza' } as never, conti: conti as never, fornitori: [], tabelle: [],
            totalePreventivo: 0, totaleSopravvenienze: 0, totaleConsuntivo: 0,
        } as never,
        global: {
            stubs: {
                GestionaleLayout: { template: '<div><slot /></div>' }, ModalNuovoConto: true, AlberoDeiConti: true, MovimentiVoceDialog: true,
                ModalModificaConto: { name: 'ModalModificaConto', props: ['show', 'conto'], template: '<div data-testid="finestra-modifica" :data-aperta="String(show)" :data-voce="conto ? conto.id : \'\'" />' },
                DettaglioConto: true, ConfirmDialog: true, ModalAssociaTabella: true, RipartoUsufruttoGuide: true, OperazioniContiGuide: true, GiaVersatoGuide: true,
                PageHeaderGuide: { template: '<div />' }, Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' },
            },
            mocks: { route: (n: string) => `/${n}` },
        },
    });
    await flushPromises();
}

const normalizza = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
const riquadro = () => document.body.querySelector('[data-testid="capitoli-al-contrario"]') as HTMLElement | null;
const finestra = () => document.body.querySelector('[data-testid="finestra-modifica"]') as HTMLElement;

const manutenzione = voce(10, 'Manutenzione', 'entrata', [voce(11, 'Ascensore', 'spesa'), voce(12, 'Caldaia', 'spesa')]);

describe('il riquadro dei capitoli al contrario', () => {
    test('nomina il capitolo di entrata con le sue voci di spesa, e il pulsante apre la sua finestra', async () => {
        await monta([manutenzione]);

        const t = normalizza(riquadro()!.textContent);
        expect(t).toContain('Capitolo di entrata con voci di spesa: correggi il tipo');
        expect(t).toContain('Voci di spesa sotto: Ascensore, Caldaia.');

        (riquadro()!.querySelector('button') as HTMLButtonElement).click();
        await flushPromises();

        expect(finestra().getAttribute('data-aperta')).toBe('true');
        expect(finestra().getAttribute('data-voce')).toBe('10');
    });

    test('più capitoli al plurale; anche uno sotto un sottoconto; con le voci di entrata e con un piano approvato la frase dice la strada', async () => {
        await monta([
            manutenzione,
            voce(20, 'Misto', 'entrata', [voce(21, 'Antenna', 'entrata'), voce(22, 'Pulizia', 'spesa')]),
            voce(30, 'Radice', 'spesa', [voce(31, 'Annidato', 'entrata', [voce(32, 'Luce', 'spesa')])]),
            voce(40, 'Bloccato', 'entrata', [voce(41, 'Acqua', 'spesa')], { blocco: { piani: [{ id: 1, nome: 'Preventivo' }], frase: 'Bloccato.' } }),
        ]);

        const t = normalizza(riquadro()!.textContent);
        expect(t).toContain('Capitoli di entrata con voci di spesa: correggi il tipo');
        const righe = [...riquadro()!.querySelectorAll('[data-testid="capitolo-al-contrario"]')].map((r) => normalizza(r.textContent));
        expect(righe).toHaveLength(4);
        expect(righe[1]).toContain('Misto · correggi');
        expect(righe[1]).toContain('Ha anche voci di entrata: sposta fuori dal capitolo le voci di spesa.');
        expect(righe[2]).toContain('Annidato · correggi');
        expect(righe[3]).toContain('Un piano approvato lo tiene: prima riportalo in bozza.');
    });

    test('controprova — un capitolo di spesa con voci di entrata, e i capitoli in ordine, non fanno comparire il riquadro', async () => {
        await monta([
            voce(1, 'Servizi', 'spesa', [voce(2, 'Antenna', 'entrata')]),
            voce(3, 'Proventi', 'entrata', [voce(4, 'Affitto', 'entrata')]),
            voce(5, 'Spese', 'spesa', [voce(6, 'Pulizie', 'spesa')]),
        ]);

        expect(riquadro()).toBeNull();
    });
});

describe('la guida', () => {
    test('spiega il tipo del capitolo e il riquadro', async () => {
        const Guida = (await import('@/components/guides/OperazioniContiGuide.vue')).default;
        const conSlot = { template: '<div><slot /></div>' };
        pagina = mount(Guida, { attachTo: document.body, props: { open: true },
            global: { stubs: { Sheet: conSlot, SheetContent: conSlot, SheetHeader: conSlot, SheetTitle: conSlot, SheetDescription: conSlot } } });
        await flushPromises();
        const t = normalizza(document.body.querySelector('[data-testid="guida-tipo-del-capitolo"]')!.textContent);

        expect(t).toContain('Il tipo del capitolo');
        expect(t).toContain('La regola: un capitolo non cambia tipo finché ha sotto voci del suo tipo; spostale prima fuori dal capitolo.');
        expect(t).toContain('Già al contrario: il piano dei conti li nomina in un riquadro; «correggi» apre il capitolo, si sceglie «Spesa (uscita)» e si salva.');
        expect(t).toContain('Con un piano approvato che lo tiene, prima il piano torna in bozza.');
    });
});
