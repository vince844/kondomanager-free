// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Registra passaggio»: nella vendita, quando il condominio ha un fondo, il pannello «Cosa cambierà» (di una persona o di più insieme) dice in una frase
 * che i fondi restano al condominio. Senza fondi, o negli altri passaggi, la frase non c'è.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount, shallowMount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('axios', () => ({ default: { post: vi.fn(() => new Promise(() => {})) } }));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const PassaggioNew = (await import('./PassaggioNew.vue')).default;
const AnteprimaPassaggio = (await import('@/components/gestionale/immobili/AnteprimaPassaggio.vue')).default;
const AnteprimaGruppo = (await import('@/components/gestionale/immobili/AnteprimaGruppo.vue')).default;

const UGO = { id: 10, anagrafica: { id: 1, nome: 'Ugo', codice_fiscale: null }, tipologia: 'proprietario', quota: 100, data_inizio: '2019-01-01', data_fine: null };
const FRASE = 'I fondi restano al condominio: chi vende non riceve indietro la sua parte; fra le parti si regola nel prezzo.';

const pannello = { template: '<aside><slot name="in-fondo" /></aside>' };

function pagina(tipo: string, haFondi: boolean) {
    return shallowMount(PassaggioNew, {
        props: { condominio: { id: 1, nome: 'Condominio Demo' } as never, immobile: { id: 7, nome: 'Interno A' } as never, tipo: tipo as never, titolari: [UGO] as never, anagrafiche: [], pertinenze: [], rateEmesseCount: 0, haFondi },
        global: { renderStubDefaultSlot: true, stubs: { AnteprimaPassaggio: pannello, AnteprimaGruppo: pannello }, mocks: { route: (name: string) => `/${name}` } },
    });
}

describe('PassaggioNew — i fondi del condominio nella vendita', () => {
    test('nella vendita con un fondo la frase è nel pannello', () => {
        expect(pagina('vendita', true).get('[data-testid="frase-fondi"]').text()).toBe(FRASE);
    });

    test('senza fondi, o negli altri passaggi, niente frase', () => {
        expect(pagina('vendita', false).find('[data-testid="frase-fondi"]').exists()).toBe(false);
        expect(pagina('successione', true).find('[data-testid="frase-fondi"]').exists()).toBe(false);
        expect(pagina('inizio_locazione', true).find('[data-testid="frase-fondi"]').exists()).toBe(false);
    });

    test('i due pannelli mostrano in fondo quello che la pagina vi mette', () => {
        const slots = { 'in-fondo': '<p data-testid="in-fondo">in fondo</p>' };
        const uno = mount(AnteprimaPassaggio, { props: { dati: null, inCorso: false, errore: false, mancante: [], tipo: 'vendita' } as never, slots });
        const insieme = mount(AnteprimaGruppo, { props: { dati: null, inCorso: false, errore: false, mancante: [] } as never, slots });

        expect(uno.find('[data-testid="in-fondo"]').exists()).toBe(true);
        expect(insieme.find('[data-testid="in-fondo"]').exists()).toBe(true);
    });
});
