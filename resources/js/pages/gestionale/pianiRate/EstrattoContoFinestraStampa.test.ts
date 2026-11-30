// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Azioni» → «Estratto conto» apre la finestra di stampa, non il PDF. I saldi degli esercizi non a video si chiedono al server solo quando la finestra si
 * apre (visita parziale di `saldi_per_stampa`); quelli a video sono le chiusure dei blocchi della pagina. «Apri il PDF» apre in un'altra scheda la stampa
 * degli esercizi scelti. Le cifre le prova il server (`EstrattoContoSaldiPerLaStampaTest.php`), la finestra `FinestraStampaEstratto.test.ts`.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { nextTick } from 'vue';
import { shallowMount, type VueWrapper } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';
import FinestraStampaEstratto from '@/components/gestionale/pianiRate/FinestraStampaEstratto.vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ url: '/admin/gestionale/28/anagrafiche/7/estratto-conto', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
const rotta = (name: string, params: Record<string, unknown> = {}) => `/${name}?${new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)]))}`;
(globalThis as unknown as { route: unknown }).route = rotta;

const EstrattoContoAnagrafica = (await import('./EstrattoContoAnagrafica.vue')).default;

const Intestazione = { name: 'PageHeaderGuide', props: ['esercizio'], template: '<div><slot name="esercizio" /><slot name="actions" /></div>' };
const ESERCIZI = [{ id: 6, nome: 'Esercizio 2026', stato: 'aperto', anno: '2026' }, { id: 5, nome: 'Esercizio 2025', stato: 'chiuso', anno: '2025' }];
const BLOCCO_2026 = {
    esercizio: { id: 6, nome: 'Esercizio 2026', anno: '2026', stato: 'aperto', inizio: '01/01/2026', fine: '31/12/2026' }, di_oggi: true,
    apertura_raw: 1000, apertura: '€ 10,00', dai_precedenti_raw: 1000, precedente: { id: 5, anno: '2025', mostrato: false }, righe: [],
    chiusura_raw: 0, chiusura: '€ 0,00', etichetta_chiusura: 'Saldo a oggi', differenza: null,
};
const BLOCCO_2025 = {
    esercizio: { id: 5, nome: 'Esercizio 2025', anno: '2025', stato: 'chiuso', inizio: '01/01/2025', fine: '31/12/2025' }, di_oggi: false,
    apertura_raw: 0, apertura: '€ 0,00', dai_precedenti_raw: 0, precedente: null, righe: [], chiusura_raw: 1000, chiusura: '€ 10,00',
    etichetta_chiusura: 'Saldo al 31/12/2025, riportato nel 2026', differenza: null,
};
const SALDO_2025 = { id: 5, di_oggi: false, fine: '31/12/2025', chiusura_raw: 1000, chiusura: '€ 10,00' };
const unita = (id: number, interno: string | null, nome = 'Appartamento') => ({ id, nome, interno, pivot: { tipologia: 'proprietario', quota: 100 } });

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; vi.restoreAllMocks(); });

function monta(extra: Record<string, unknown> = {}) {
    w = shallowMount(EstrattoContoAnagrafica, {
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' } as never, esercizio: { id: 6, nome: 'Esercizio 2026', stato: 'aperto' } as never,
            esercizi: ESERCIZI, esercizio_aperto_id: 6, esercizio_di_oggi_id: 6, esercizi_scelti: [6], blocchi: [BLOCCO_2026],
            anagrafica: { id: 7, nome: 'Ugo Estratto Esercizi', codice_fiscale: null, immobili: [unita(3, 'A')] } as never, timeline: [],
            stats: { totale_addebiti: '€ 0,00', totale_versamenti: '€ 0,00', saldo_finale: '€ 0,00', saldo_raw: 0, saldo_iniziale: '€ 0,00', saldo_iniziale_raw: 0,
                credito_disponibile: '€ 0,00', credito_disponibile_raw: 0, credito_per_gestione: [], compensabile: '€ 0,00', compensabile_raw: 0, compensabile_frase: '', compensabile_rata_id: null },
            rimborso: { quote: [], casse: [], credito_in_saldi: 0 }, addebiti: [] as never,
            ...extra,
        },
        global: { renderStubDefaultSlot: true, stubs: { PageHeaderGuide: Intestazione }, mocks: { route: rotta } },
    });

    return w;
}
const finestra = (p: VueWrapper) => p.findComponent(FinestraStampaEstratto);
const apriDalMenu = async (p: VueWrapper) => {
    await p.get('[data-testid="stampa-estratto-conto"]').trigger('click');
    await nextTick();
};

describe('la finestra di stampa dalla pagina', () => {
    test('il menu apre la finestra, non il PDF, e solo allora chiede i saldi degli esercizi non a video', async () => {
        const ricarica = vi.spyOn(router, 'reload').mockImplementation(() => undefined as never);
        const apri = vi.spyOn(window, 'open').mockImplementation(() => null);
        const p = monta();

        expect(finestra(p).props('open')).toBe(false);
        expect(ricarica).not.toHaveBeenCalled();
        await apriDalMenu(p);

        expect(apri).not.toHaveBeenCalled();
        expect(finestra(p).props()).toMatchObject({ open: true, persona: 'Ugo Estratto Esercizi', unita: 'Int. A', esercizi: ESERCIZI, scelti: [6], caricamento: true });
        expect(ricarica).toHaveBeenCalledTimes(1);
        const opzioni = ricarica.mock.calls[0][0] as { only: string[]; onFinish: () => void };
        expect(opzioni.only).toEqual(['saldi_per_stampa']);
        // I saldi a video sono le chiusure dei blocchi della pagina.
        expect(finestra(p).props('saldi')).toEqual([{ id: 6, di_oggi: true, fine: '31/12/2026', chiusura_raw: 0, chiusura: '€ 0,00' }]);

        opzioni.onFinish();
        await p.setProps({ saldi_per_stampa: [SALDO_2025] });
        expect(finestra(p).props('caricamento')).toBe(false);
        expect(finestra(p).props('saldi')).toEqual([{ id: 6, di_oggi: true, fine: '31/12/2026', chiusura_raw: 0, chiusura: '€ 0,00' }, SALDO_2025]);
    });

    test('con tutti gli esercizi a video non chiede niente al server', async () => {
        const ricarica = vi.spyOn(router, 'reload').mockImplementation(() => undefined as never);
        const p = monta({ esercizi_scelti: [6, 5], blocchi: [BLOCCO_2026, BLOCCO_2025] });

        await apriDalMenu(p);
        expect(finestra(p).props()).toMatchObject({ open: true, scelti: [6, 5], caricamento: false });
        expect(ricarica).not.toHaveBeenCalled();
    });

    test('«Apri il PDF» apre la stampa degli esercizi scelti in un\'altra scheda e chiude la finestra', async () => {
        vi.spyOn(router, 'reload').mockImplementation(() => undefined as never);
        const apri = vi.spyOn(window, 'open').mockImplementation(() => null);
        const p = monta();

        await apriDalMenu(p);
        finestra(p).vm.$emit('stampa', [6, 5]);
        await nextTick();
        expect(apri).toHaveBeenCalledWith('/admin.gestionale.anagrafiche.estratto-conto.print?condominio=28&anagrafica=7&esercizi=6%2C5', '_blank');
        expect(finestra(p).props('open')).toBe(false);

        // Il solo esercizio di oggi: senza parametro, come prima.
        await apriDalMenu(p);
        finestra(p).vm.$emit('stampa', [6]);
        expect(apri).toHaveBeenLastCalledWith('/admin.gestionale.anagrafiche.estratto-conto.print?condominio=28&anagrafica=7', '_blank');
    });

    test('l\'unità sotto il nome: due unità si dicono tutte e due, di più si contano; la stessa unità una volta sola', () => {
        const sotto = (immobili: unknown[]) => finestra(monta({ anagrafica: { id: 7, nome: 'Ugo', codice_fiscale: null, immobili } as never })).props('unita');

        expect(sotto([unita(3, 'A'), unita(3, 'A')])).toBe('Int. A');
        w!.unmount();
        expect(sotto([unita(3, 'A'), unita(4, null, 'Box')])).toBe('Int. A e Box');
        w!.unmount();
        expect(sotto([unita(3, 'A'), unita(4, 'B'), unita(5, 'C')])).toBe('3 unità');
        w!.unmount();
        expect(sotto([])).toBeNull();
    });
});
