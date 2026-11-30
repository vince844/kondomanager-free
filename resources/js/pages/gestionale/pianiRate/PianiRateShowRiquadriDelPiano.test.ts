// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I tre riquadri in testa alla pagina del piano che dicono una cifra che nessun piano chiede, o una strada da seguire prima di un movimento: il capitolo
 * chiesto più di quanto vale, il già versato tolto due volte (con «Ricalcola» solo in bozza), il passaggio di proprietà da seguire. Il server li manda
 * (`IntegrativoDopoSforoTest`, `TettoDopoOgniScritturaTest`, `AnnullaPassaggioTest`); la pagina li mostra con le cifre del caso.
 *
 * Cosa resta scoperto: le larghezze e il modo scuro (si guardano a video).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const router = vi.hoisted(() => ({
    delete: vi.fn(),
    put: vi.fn(),
    post: vi.fn(),
    get: vi.fn(),
    reload: vi.fn((opzioni?: { onFinish?: () => void }) => opzioni?.onFinish?.()),
}));
const flash = vi.hoisted(() => ({ message: undefined as undefined | { type: string; message: string } }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router,
    usePage: () => ({ props: { flash, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}?${JSON.stringify(parametri ?? {})}`;

const PianiRateShow = (await import('@/pages/gestionale/pianiRate/PianiRateShow.vue')).default;

let pagina: VueWrapper | null = null;

async function monta(extra: Record<string, unknown> = {}) {
    pagina = mount(PianiRateShow, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never, esercizio: { id: 1, nome: '2026' } as never,
            pianoRate: { id: 5, nome: 'Integrativo 2026', stato: 'bozza', tipo: 'ordinario', numero_rate: 12, totale_capitoli: 490000, budget_movements: [],
                capitoli: [{ id: 2, nome: 'Spese generali', importo: 490000, importo_originale: 610000, is_parent: false }] },
            quotePerAnagrafica: [], quotePerImmobile: [], ratePure: [], needsMigration: false, sources: [], destinations: [], copertura: null, fermo_del_piano: null,
            ...extra,
        },
        global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, VueDatePicker: true, PianoRateSpaccatoSheet: true, ModalSpostaSpesa: true, BudgetHistoryPopover: true, DestinatariWarning: true, DestinatariWarningDefunto: true, ScopertoWarning: true, Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' } }, mocks: { route: (n: string, p?: Record<string, unknown>) => `/${n}?${JSON.stringify(p ?? {})}` } },
    });
    await flushPromises();
}

const testoDi = (sel: string) => (document.body.querySelector(sel)?.textContent ?? '').replace(/\s+/g, ' ').trim();

const TOLTO = {
    stato: 'bozza',
    voci: [{ voce: 'Spese generali', totale: 24098, persone: [{ nome: 'Ugo', importo: 24098 }], piani: [
        { id: 4, nome: 'Preventivo 2026', tolto: 30000, dopo: 30000, questo: false },
        { id: 5, nome: 'Integrativo 2026', tolto: 24098, dopo: 0, questo: true },
    ] }],
};

beforeEach(() => {
    router.post.mockClear();
    flash.message = undefined;
});

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

describe('il già versato tolto due volte', () => {
    test('dice chi ha la cifra che nessun piano chiede, i due piani con il tolto e quello dopo il ricalcolo, e «Ricalcola» in bozza', async () => {
        await monta({ gia_versato_tolto_piu_volte: TOLTO });

        const testo = testoDi('[data-testid="gia-versato-tolto-due-volte"]');
        expect(testo).toContain('Il già versato è stato tolto due volte');
        expect(testo).toContain('«Spese generali»: € 240,98 di Ugo non li chiede nessun piano. Ricalcola il piano in bozza; se le rate sono emesse, prima annulla le emissioni.');
        expect(testo).toContain('Preventivo 2026€ 300,00€ 300,00');
        expect(testo).toContain('Integrativo 2026 (questo piano)€ 240,98€ 0,00');
        expect(document.body.querySelector('[data-testid="ricalcola-gia-versato"]')).not.toBeNull();
    });

    test('con le rate emesse non c\'è «Ricalcola», e la frase dice di annullare prima le emissioni', async () => {
        await monta({ gia_versato_tolto_piu_volte: { ...TOLTO, stato: 'emesso' } });

        expect(document.body.querySelector('[data-testid="ricalcola-gia-versato"]')).toBeNull();
        expect(testoDi('[data-testid="gia-versato-tolto-due-volte"]')).toContain('Le rate sono emesse: prima annulla le emissioni, poi ricalcola il piano.');
    });

    test('controprova — senza il dato il riquadro non c\'è', async () => {
        await monta({ gia_versato_tolto_piu_volte: null });

        expect(document.body.querySelector('[data-testid="gia-versato-tolto-due-volte"]')).toBeNull();
    });
});

describe('il capitolo chiesto più di quanto vale', () => {
    test('dice quanto vale, quanto chiedono i piani, e ogni piano con il suo stato', async () => {
        await monta({ capitoli_oltre_il_valore: [{ capitolo: 'Manutenzione', vale: 130000, chiesto: 260000, piani: [
            { nome: 'Integrativo 2026', stato: 'Bozza', chiede: 130000, questo: true },
            { nome: 'Manutenzione, secondo giro', stato: 'Approvato', chiede: 130000, questo: false },
        ] }] });

        const testo = testoDi('[data-testid="capitolo-oltre-il-valore"]');
        expect(testo).toContain('Il capitolo «Manutenzione» è chiesto più di quanto vale');
        expect(testo).toContain('Vale € 1.300,00: i piani di questo esercizio ne chiedono € 2.600,00. Il programma non cambia niente: correggi tu il piano che serve.');
        expect(testo).toContain('Manutenzione, secondo giroApprovato€ 1.300,00');
        expect(document.body.querySelector('[data-testid="capitolo-oltre-il-valore"] button')).toBeNull();
    });

    test('un piano solo che lo chiede oltre il suo valore: la frase parla di questo piano', async () => {
        await monta({ capitoli_oltre_il_valore: [{ capitolo: 'Manutenzione', vale: 130000, chiesto: 500000, piani: [
            { nome: 'Solo', stato: 'Bozza', chiede: 500000, questo: true },
        ] }] });

        expect(testoDi('[data-testid="capitolo-oltre-il-valore"]')).toContain('Vale € 1.300,00: questo piano ne chiede € 5.000,00. Il programma non cambia niente: correggi tu il piano che serve.');
    });
});

describe('il passaggio da seguire', () => {
    test('dice la frase del server e porta allo storico dell\'unità', async () => {
        const frase = 'Ricalcola prima il piano «Integrativo 2026»: le sue quote sono state calcolate con la titolarità di Interno 4, che poi è stato annullato, e un movimento su una sua quota lo fermerebbe prima che torni alla titolarità di prima. Dopo il ricalcolo registra il movimento.';
        await monta({ passaggio_da_seguire: { frase, unita: [{ id: 9, nome: 'Interno 4' }] } });

        const testo = testoDi('[data-testid="passaggio-da-seguire"]');
        expect(testo).toContain(frase);
        expect(testo).toContain('Storico di Interno 4');
    });
});

describe('il riquadro «Stato Bozza»', () => {
    // Coda 284 (2): la frase dopo «a giornale.» restava attaccata («a giornale.Controlla»); lo spazio è nel modello, e questa prova lo tiene.
    test('fra «a giornale.» e «Controlla i dati» c\'è uno spazio', async () => {
        await monta();

        // Gli spazi si leggono come li mostra il browser: più spazi di fila sono uno solo.
        expect((document.body.textContent ?? '').replace(/\s+/g, ' ')).toContain('a giornale. Controlla i dati');
    });
});
