// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'estratto conto si legge per esercizi: la stampa legge gli stessi della pagina (il menu a caselle è provato in
 * `EstrattoContoPerEsercizi.test.ts`). Senza un esercizio aperto la riga lo dice; su un esercizio che non è l'aperto «Rimborsa»
 * non c'è, e la «i» dice perché. Nella finestra del rimborso, la riga delle entrate dell'anno che aspettano l'emissione della rata.
 *
 * Le cifre e il 404 li prova il server (`Beta16EstrattoContoEsercizioFinitoTest.php`, `Beta16RimborsoSoloAGiornaleTest.php`).
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import { nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import FinestraStampaEstratto from '@/components/gestionale/pianiRate/FinestraStampaEstratto.vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const vero = await importOriginal<typeof import('@inertiajs/vue3')>();
    return {
        ...vero,
        Head: { template: '<span />' },
        usePage: () => ({ url: '/admin/gestionale/28/anagrafiche/7/estratto-conto', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
    };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
// Come Ziggy: i parametri che la rotta non ha vanno nella query.
const rotta = (name: string, params: Record<string, unknown> = {}) => `/${name}?${new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)]))}`;
(globalThis as unknown as { route: unknown }).route = rotta;

const EstrattoContoAnagrafica = (await import('./EstrattoContoAnagrafica.vue')).default;

// L'intestazione con il posto dei pulsanti: lo stub di serie mostra solo il contenuto principale.
const Intestazione = { name: 'PageHeaderGuide', props: ['esercizio'], template: '<div><slot name="esercizio" /><slot name="actions" /></div>' };
const ESERCIZI = [{ id: 6, nome: 'Esercizio 2026', stato: 'aperto' }, { id: 5, nome: 'Esercizio 2025', stato: 'chiuso' }];
const QUOTA = { id: 11, rata: 1, piano: 'Preventivo 2026', gestione: 'Ordinaria', immobile: 'Box B', origine: 'misto', conto: 'passate_gestioni', a_giornale: false,
    credito_cents: 500, credito_formattato: '€ 5,00', credito_euro: '5,00', in_attesa_cents: 1000,
    frase_in_attesa: '€ 10,00 delle entrate dell\'anno sulla rata 1: dopo l\'emissione si rimborsano per la parte che supera quello che resta da pagare nella gestione.' };

function monta(extra: Record<string, unknown> = {}, rimborso: Record<string, unknown> = {}) {
    return shallowMount(EstrattoContoAnagrafica, {
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' } as never, esercizio: { id: 6, nome: 'Esercizio 2026', stato: 'aperto' } as never,
            esercizi: ESERCIZI, esercizio_aperto_id: 6, avviso_esercizio: null,
            anagrafica: { id: 7, nome: 'Bice', codice_fiscale: null, immobili: [] } as never, timeline: [],
            stats: { totale_addebiti: '€ 0,00', totale_versamenti: '€ 0,00', saldo_finale: '€ 0,00', saldo_raw: 0, saldo_iniziale: '€ 0,00', saldo_iniziale_raw: 0,
                credito_disponibile: '€ 15,00', credito_disponibile_raw: 1500, credito_lordo: '€ 15,00', credito_lordo_raw: 1500, credito_per_gestione: [], compensabile: '€ 0,00',
                compensabile_raw: 0, compensabile_frase: '', compensabile_rata_id: null },
            rimborso: { quote: [QUOTA], casse: [], credito_in_saldi: 0, rate_da_pagare: 0, in_attesa_cents: 12000, altro_esercizio: false, ...rimborso },
            addebiti: [] as never,
            ...extra,
        },
        global: { renderStubDefaultSlot: true, stubs: { PageHeaderGuide: Intestazione }, mocks: { route: rotta } },
    });
}

describe('la stampa e la riga senza esercizio aperto', () => {
    // La voce del menu apre la finestra con gli esercizi a video già spuntati; «Apri il PDF» passa alla pagina quelli scelti.
    const stampaDalMenu = async (w: ReturnType<typeof monta>) => {
        // La finestra chiede al server i saldi degli esercizi non a video: qui non c'è un server.
        vi.spyOn(router, 'reload').mockImplementation(() => undefined as never);
        await w.get('[data-testid="stampa-estratto-conto"]').trigger('click');
        await nextTick();
        const finestra = w.findComponent(FinestraStampaEstratto);
        finestra.vm.$emit('stampa', finestra.props('scelti'));
    };

    test('sul 2025 la stampa legge il 2025', async () => {
        const apri = vi.spyOn(window, 'open').mockImplementation(() => null);
        const w = monta({ esercizio: { id: 5, nome: 'Esercizio 2025', stato: 'chiuso' }, esercizi_scelti: [5], esercizio_di_oggi_id: 6 }, { quote: [], altro_esercizio: true });

        await stampaDalMenu(w);
        expect(apri).toHaveBeenCalledWith('/admin.gestionale.anagrafiche.estratto-conto.print?condominio=28&anagrafica=7&esercizi=5', '_blank');
        apri.mockRestore();
    });

    test('di serie la stampa non porta parametri: il solo esercizio di oggi', async () => {
        const apri = vi.spyOn(window, 'open').mockImplementation(() => null);
        const w = monta({ esercizi_scelti: [6], esercizio_di_oggi_id: 6 });

        await stampaDalMenu(w);
        expect(apri).toHaveBeenCalledWith('/admin.gestionale.anagrafiche.estratto-conto.print?condominio=28&anagrafica=7', '_blank');
        apri.mockRestore();
    });

    test('senza un esercizio aperto la riga lo dice', () => {
        const w = monta({ esercizio_aperto_id: null, avviso_esercizio: 'Il condominio non ha un esercizio aperto: stai leggendo «Esercizio 2026», chiuso.' }, { quote: [], altro_esercizio: true });

        expect(w.get('[data-testid="avviso-esercizio"]').text()).toBe('Il condominio non ha un esercizio aperto: stai leggendo «Esercizio 2026», chiuso.');
    });
});

describe('il rimborso solo di ciò che è già nei conti, e solo nell\'esercizio aperto', () => {
    test('nell\'esercizio aperto «Rimborsa» c\'è, e la finestra dice quanto della quota aspetta l\'emissione della rata', () => {
        const w = monta();

        expect(w.find('[data-testid="rimborsa"]').exists()).toBe(true);
        expect(w.get('[data-testid="quota-in-attesa"]').text()).toBe('€ 10,00 delle entrate dell\'anno sulla rata 1: dopo l\'emissione si rimborsano per la parte che supera quello che resta da pagare nella gestione.');
        expect(w.get('[data-testid="credito-in-attesa"]').text().replace(/\s+/g, ' '))
            .toBe('€ 120,00 delle entrate dell\'anno, su rate non ancora emesse: dopo l\'emissione si rimborsano per la parte che supera quello che resta da pagare nella gestione.');
    });

    test('su un altro esercizio «Rimborsa» non c\'è, e la «i» dice dove si rimborsa', () => {
        const w = monta({ esercizio: { id: 5, nome: 'Esercizio 2025', stato: 'chiuso' } }, { quote: [], altro_esercizio: true, in_attesa_cents: 0 });

        expect(w.find('[data-testid="rimborsa"]').exists()).toBe(false);
        expect(w.get('[data-testid="rimborso-esercizio-aperto"]').text()).toBe('Il credito si rimborsa dall\'esercizio aperto: qui si legge un altro esercizio.');
    });
});

describe('il rimborso entro il credito netto della gestione (decisione 880 (2))', () => {
    const LIMITATA = { ...QUOTA, credito_cents: 1452, credito_formattato: '€ 14,52', credito_euro: '14,52', in_attesa_cents: 0, frase_in_attesa: null,
        frase_limite: 'Di questo credito di € 20,00 si rimborsano € 14,52: il resto copre quello che Bice ha ancora da versare nella stessa gestione.' };

    test('la finestra dice perché la quota offre meno del suo credito, e il massimo non lo chiama «il credito della quota»', () => {
        const w = monta({}, { quote: [LIMITATA], in_attesa_cents: 0 });

        expect(w.get('[data-testid="quota-limite"]').text()).toBe(LIMITATA.frase_limite);
        expect(w.get('[data-testid="importo-massimo"]').text().replace(/\s+/g, ' ')).toBe('Al massimo € 14,52.');
    });

    test('senza limite la riga di prima resta, e la «i» dice il credito che il debito copre quando c\'è', () => {
        const w = monta({}, { quote: [QUOTA] });

        expect(w.find('[data-testid="quota-limite"]').exists()).toBe(false);
        expect(w.get('[data-testid="importo-massimo"]').text().replace(/\s+/g, ' ')).toBe('Al massimo € 5,00, il credito disponibile su questa quota.');
        expect(w.find('[data-testid="credito-coperto"]').exists()).toBe(false);

        const frase = '€ 5,48 di credito sulle quote non si rimborsano: coprono quello che Bice ha ancora da versare nella stessa gestione (rate non pagate o conguaglio di un passaggio).';
        const coperto = monta({}, { quote: [], frase_coperto: frase });
        expect(coperto.find('[data-testid="rimborsa"]').exists()).toBe(false);
        expect(coperto.get('[data-testid="credito-coperto"]').text()).toBe(frase);
    });
});

