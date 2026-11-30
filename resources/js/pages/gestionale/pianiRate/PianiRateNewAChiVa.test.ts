// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «A chi va» nel carrello del nuovo piano da fatture: sotto la fattura con una riga di un'unità e la data fuori dal periodo del piano, il menu con «Sui
 * giorni di quest'anno» già scelto, le cifre per persona di ogni scelta (quelle del server, che le prende dal motore), il secondo menu con «Chi indico io…»
 * e «Come scelgo?» che apre la guida sulla scheda «A chi va». La scelta parte con il piano (`scelte_spese`). La fattura senza menu non ha il riquadro.
 *
 * Caso: la fattura del fabbro del 15/11/2025, € 300,00 sull'unità U2, passata da Bianchi a Rossi il 01/07/2026 (le cifre di `AChiVaLaSpesaVecchiaTest`).
 *
 * Cosa resta scoperto: il disegno a 375 px e il tema scuro, a video; il menu aperto con il mouse (lo prova `PianiRateNewMetodoDistribuzione.test.ts`).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const axios = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router: { get: (_u: string, _d: unknown, o: any) => o.onSuccess({ props: { saldoInfo: { applicabile: false } } }), post: vi.fn(), reload: vi.fn(), flushAll: vi.fn() },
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
    PianoRateGuide: { name: 'PianoRateGuide', props: ['open', 'scheda'], template: '<div data-testid="guida" :data-open="open" :data-scheda="scheda" />' },
    ScopertoWarning: true,
    DestinatariWarning: true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
};

const A_CHI_VA = {
    riga_fattura_id: 401, immobile_id: 2, unita: 'U2', importo: 300, giorno: '15/11/2025', quando: 'prima', scelta: 'giorni_del_piano', anagrafica_id: null,
    passaggio: 'l\'unità è passata da Bianchi a Rossi il 01/07/2026',
    divisioni: {
        giorni_del_piano: [
            { anagrafica_id: 2, nome: 'Bianchi', importo: 148.77, perche: '181 giorni su 365, dal 01/01 al 30/06/2026' },
            { anagrafica_id: 3, nome: 'Rossi', importo: 151.23, perche: '184 giorni su 365, dal 01/07 al 31/12/2026' },
        ],
        giorno_della_fattura: [{ anagrafica_id: 2, nome: 'Bianchi', importo: 300, perche: 'Titolare il 15/11/2025' }],
    },
    persone: [{ id: 2, nome: 'Bianchi', dal: '2025-11-15', al: '2026-06-30', importo: 300 }, { id: 3, nome: 'Rossi', dal: '2026-07-01', al: '2026-12-31', importo: 300 }],
};
const FATTURA = { id: 335, fornitore: 'Idraulica Verdi', numero_documento: '12/2025', data_documento: '15/11/2025', totale_straordinario: 300, gia_finanziato: 0,
    residuo_da_finanziare: 300, importo_suggerito: 300, totale_netto: 300, note_collegate: [], selezionata: true, ha_competenza: false, is_pregresso: false,
    senza_periodo: false, spesa_vecchia: true, periodo_nell_esercizio: false, competenza: null };

let pagina: VueWrapper | null = null;
afterEach(() => { pagina?.unmount(); pagina = null; document.body.innerHTML = ''; });

async function monta(carrello: unknown[]) {
    axios.get.mockReset();
    axios.get.mockImplementation(async (url?: string) => ({
        data: url?.includes('fetch-fatture-straordinarie') ? carrello.map((f) => JSON.parse(JSON.stringify(f))) : [],
    }));
    pagina = mount(PianiRateNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 16, nome: 'Via Verdi' } as never, esercizio: { id: 41, nome: '2026' } as never,
            gestioni: [{ id: 35, nome: 'Ordinaria 2026', tipo: 'ordinaria', data_inizio: '2026-01-01' }] as never,
            saldoInfo: { saldo: 0, applicabile: false, motivo: '' }, anagraficheDisponibili: [], hasPianoEsistente: true,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
    form().tipo = 'straordinario';
    form().gestione_id = 35;
    await flushPromises();
    (pagina!.vm as any).fattureStraordinarie[0].selezionata = true;
    await flushPromises();
}

const form = () => (pagina!.vm as any).form;
const riquadro = () => document.body.querySelector('[data-testid="a-chi-va"]');
const testo = (el: Element | null) => (el?.textContent ?? '').replace(/\s+/g, ' ').trim();
const righe = () => [...document.body.querySelectorAll('[data-testid="a-chi-va-riga"]')].map((tr) => [...tr.querySelectorAll('td')].map((td) => testo(td)));
const riga = () => (pagina!.vm as any).fattureStraordinarie[0].a_chi_va[0];

describe('«A chi va» nel carrello', () => {
    test('il riquadro con il passaggio, il menu su «Sui giorni di quest\'anno» e le cifre per giorni', async () => {
        await monta([{ ...FATTURA, a_chi_va: [A_CHI_VA] }]);

        expect(testo(riquadro())).toContain('A chi va la spesa dell\'unità U2');
        expect(testo(riquadro())).toContain('Fattura di prima dell\'esercizio: l\'unità è passata da Bianchi a Rossi il 01/07/2026.');
        expect(testo(riquadro()!.querySelector('[data-testid="a-chi-va-scelta"] .vs__selected'))).toBe('Sui giorni di quest\'anno');
        expect(righe()).toEqual([
            ['Bianchi', '181 giorni su 365, dal 01/01 al 30/06/2026', '€ 148,77'],
            ['Rossi', '184 giorni su 365, dal 01/07 al 31/12/2026', '€ 151,23'],
        ]);
        // La frase che mandava a scrivere il periodo sulla fattura non c'è più.
        expect(testo(document.body)).not.toContain('scrivi il periodo sulla fattura');
    });

    test('«A chi era titolare il 15/11/2025»: Bianchi € 300,00; «Chi indico io…» con Rossi: il secondo menu e Rossi € 300,00; la scelta parte con il piano', async () => {
        await monta([{ ...FATTURA, a_chi_va: [A_CHI_VA] }]);

        riga().scelta = 'giorno_della_fattura';
        await flushPromises();
        expect(righe()).toEqual([['Bianchi', 'Titolare il 15/11/2025', '€ 300,00']]);

        riga().scelta = 'persona';
        await flushPromises();
        expect(document.body.querySelector('[data-testid="a-chi-va-persona"]')).not.toBeNull();
        riga().anagrafica_id = 3;
        await flushPromises();
        expect(righe()).toEqual([['Rossi', 'Indicato da te', '€ 300,00']]);

        // L'invio non parte: conta il modulo.
        const invia = vi.fn();
        form().post = invia;
        (pagina!.vm as any).submit();
        expect(invia).toHaveBeenCalled();
        expect(form().scelte_spese).toEqual([{ riga_fattura_id: 401, scelta: 'persona', anagrafica_id: 3 }]);
    });

    test('«Come scelgo?» apre la guida sulla scheda «A chi va»', async () => {
        await monta([{ ...FATTURA, a_chi_va: [A_CHI_VA] }]);

        (document.body.querySelector('[data-testid="come-scelgo"]') as HTMLButtonElement).click();
        await flushPromises();
        const guida = document.body.querySelector('[data-testid="guida"]')!;
        expect(guida.getAttribute('data-open')).toBe('true');
        expect(guida.getAttribute('data-scheda')).toBe('a-chi-va');
    });

    test('la fattura senza menu non ha il riquadro, e la frase del carrello resta', async () => {
        await monta([{ ...FATTURA, a_chi_va: [] }]);

        expect(riquadro()).toBeNull();
        expect(testo(document.body)).toContain('scrivi il periodo sulla fattura');
    });

    test('con il riquadro la spunta e «Da finanziare» stanno in alto, e con due riquadri l\'elenco si alza', async () => {
        const seconda = { ...FATTURA, id: 336, numero_documento: '13/2025', a_chi_va: [{ ...A_CHI_VA, riga_fattura_id: 402 }] };
        await monta([{ ...FATTURA, a_chi_va: [A_CHI_VA] }, seconda]);

        const fila = document.body.querySelector('[data-testid="fila-fattura-335"]')!;
        expect(fila.className).toContain('sm:items-start');
        expect(fila.className).not.toContain('sm:items-center');
        expect(fila.querySelector('[data-testid="fila-fattura-testo"]')!.className).toContain('sm:items-start');
        const elenco = document.body.querySelector('[data-testid="elenco-fatture"]')!;
        expect(elenco.className).toContain('max-h-[760px]');
        expect(elenco.className).not.toContain('max-h-[350px]');
    });

    test('senza riquadri la fila resta centrata e l\'elenco alto come prima', async () => {
        await monta([{ ...FATTURA, a_chi_va: [] }]);

        expect(document.body.querySelector('[data-testid="fila-fattura-335"]')!.className).toContain('sm:items-center');
        expect(document.body.querySelector('[data-testid="elenco-fatture"]')!.className).toContain('max-h-[350px]');
    });
});
