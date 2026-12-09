// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il passaggio con un atto dopo la fine dell'esercizio in corso (decisione 1125): il server rifiuta la registrazione con la frase sotto
 * `esercizio_da_aprire`. Il modulo «Registra passaggio» la mostra una volta, nel riquadro comune con il pulsante «Apri il 2027»; il riepilogo
 * degli errori in testa non la ripete. Un altro errore resta nel riepilogo, come sempre.
 *
 * Si monta la pagina con `shallowMount`, come in `PassaggioNewVoceDiEntrata.test.ts`, lasciando veri il riquadro e il riepilogo; il pannello del
 * server è finto e la registrazione passa dal `router` di Inertia, che qui si ferma: il test risponde con l'errore che il server dà.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, shallowMount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/core';
import VueDatePicker from '@vuepic/vue-datepicker';
import vSelect from 'vue-select';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ url: '/gestionale/1/immobili/7/passaggi/create', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('axios', () => ({ default: { post: vi.fn() } }));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const PassaggioNew = (await import('./PassaggioNew.vue')).default;

const post = vi.mocked(axios.post);

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    post.mockReset();
});
afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
});

type Pagina = VueWrapper<InstanceType<typeof PassaggioNew>>;

const FRASE = 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.';
const UGO = { id: 10, anagrafica: { id: 1, nome: 'Ugo', codice_fiscale: null }, tipologia: 'proprietario', quota: 100, data_inizio: '2019-01-01', data_fine: null };
const ELSA = { id: 4, nome: 'Elsa', codice_fiscale: null, indirizzo: 'Via Roma 1' };

/** Il pannello come lo manda il server per una vendita senza rate. */
const PANNELLO = {
    nudi: null, riferimento: { uscente_fino_al: null, entrante_dal: '', frase: '' }, anagrafica: { frasi: [], pertinenze: [] },
    rate: { stato: 'senza_rate', emesse: [], piani_distinti: 0, totale_emesso: 0, totale_emesso_formattato: '€ 0,00', altre: { quote: 0, intestatari: [] }, morosita: null,
        conguaglio: null, piano_da_ricalcolare: null, frasi: [], frasi_del_conguaglio: [], scelta_del_conguaglio: false, fermata_coinquilino: [] },
    obbligati: { frasi: [], copia_autentica_mancante: false }, invarianti: { frasi: [] },
    cancello: { richiesto: false, motivi: [], informazioni: [], avvisi: [] },
    ordinaria: null,
};

async function compilata(): Promise<Pagina> {
    post.mockImplementation(() => Promise.resolve({ data: structuredClone(PANNELLO) }));
    const w = shallowMount(PassaggioNew, {
        props: { condominio: { id: 1, nome: 'Condominio Demo' } as never, immobile: { id: 7, nome: 'Interno A' } as never, tipo: 'vendita', rigaPreselezionata: 10, titolari: [UGO], anagrafiche: [ELSA], pertinenze: [], rateEmesseCount: 0 },
        global: { renderStubDefaultSlot: true, mocks: { route: (name: string) => `/${name}` }, stubs: { RifiutoEsercizioDaAprire: false, FormErrorSummary: false } },
    }) as Pagina;
    w.findAllComponents(vSelect).find((s) => s.attributes('id') === 'anagrafica_entrante_id')!.vm.$emit('update:modelValue', 4);
    w.findAllComponents(VueDatePicker)[0].vm.$emit('update:modelValue', '2027-01-04');
    await nextTick();
    for (let i = 0; i < 2; i++) {
        await vi.advanceTimersByTimeAsync(350);
        await flushPromises();
    }

    return w;
}

/** Registra e risponde con gli errori che il server dà. */
async function registraERifiuta(w: Pagina, errori: Record<string, string>) {
    const opzioni: Record<string, any>[] = [];
    vi.spyOn(router, 'post').mockImplementation(((_url: string, _corpo: unknown, o: Record<string, any>) => { opzioni.push(o); }) as never);
    await w.find('form').trigger('submit');
    expect(opzioni.length).toBe(1);
    opzioni[0].onError(errori);
    await flushPromises();
}

const volte = (w: Pagina, frase: string) => w.text().split(frase).length - 1;

describe('PassaggioNew — il rifiuto «apri il 2027»', () => {
    test('la frase sta nel riquadro, una volta sola: il riepilogo degli errori non la ripete', async () => {
        const w = await compilata();
        await registraERifiuta(w, { esercizio_da_aprire: FRASE });

        const riquadro = w.find('[data-testid="rifiuto-esercizio-da-aprire"]');
        expect(riquadro.exists()).toBe(true);
        expect(riquadro.find('[data-testid="frase-del-rifiuto"]').text()).toBe(FRASE);
        expect(volte(w, FRASE)).toBe(1);
        expect(w.text()).not.toContain('La registrazione è stata rifiutata');
    });

    test('controprova — un altro errore insieme al rifiuto resta nel riepilogo, e la frase non ci entra', async () => {
        const w = await compilata();
        await registraERifiuta(w, { esercizio_da_aprire: FRASE, sottotipo: 'Scegli il tipo di vendita.' });

        expect(w.find('[data-testid="rifiuto-esercizio-da-aprire"]').exists()).toBe(true);
        expect(w.text()).toContain('La registrazione è stata rifiutata');
        expect(w.text()).toContain('1 campo da correggere');
        expect(volte(w, FRASE)).toBe(1);
    });
});
