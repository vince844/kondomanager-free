// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Cercando per immobile, l'incasso dice al server quale unità è stata cercata: chi ha due unità con la stessa rata paga quella, e non l'altra. Cercando per
 * persona non c'è un'unità sola, e la richiesta non ne dice nessuna.
 *
 * Cosa NON copre: come il server divide l'importo fra le unità (`Beta7_113IncassoPerUnitaTest.php`).
 */

import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: { rate: [] } })), post: vi.fn(async () => ({ data: {} })) } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import IncassoRateNew from './IncassoRateNew.vue';

(globalThis as any).route = (name: string) => `/${name}`;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const BIANCA = 21;
const BOX = 7;

async function apri() {
    const w = mount(IncassoRateNew, {
        props: {
            condominio: { id: 16, nome: 'Via Roma' },
            risorse: [{ id: 2, nome: 'Banca', tipo: 'banca' }],
            condomini: [{ id: BIANCA, nome: 'Bianca Rossi' }],
            persone: [{ id: BIANCA, nome: 'Bianca Rossi', indirizzo: null, codice_fiscale: null, ha_rate: true }],
            immobili: [{ id: BOX, nome: 'Box 7' }],
            gestioni: [{ id: 4, nome: 'Ordinaria 2026', tipo: 'ordinaria' }],
            debiti_ereditati: {},
            successioni_dei_defunti: {},
        } as never,
        global: { stubs, mocks: { route: (name: string) => `/${name}` } },
    });
    await flushPromises();

    return w;
}

/** Il corpo della richiesta come parte: `transform` è quello vero del modulo, `post` si ferma qui. */
function corpo(vm: any): Record<string, unknown> {
    let spedito: Record<string, unknown> = {};
    const trasforma = vi.spyOn(vm.form, 'transform').mockImplementation((fn: any) => ({ post: () => { spedito = fn({ ...vm.form.data() }); } }));
    vm.inviaIncasso(false);
    trasforma.mockRestore();

    return spedito;
}

describe('l\'unità cercata nell\'incasso', () => {
    test('per immobile parte l\'unità scelta; tornando per persona non parte più', async () => {
        const vm = (await apri()).vm as any;
        vm.toggleSearchMode('immobile');
        vm.selectedImmobileId = BOX;
        vm.form.pagante_id = BIANCA;
        await flushPromises();
        expect(corpo(vm)).toMatchObject({ pagante_id: BIANCA, unita_cercata_id: BOX });

        vm.toggleSearchMode('persona');
        vm.form.pagante_id = BIANCA;
        await flushPromises();
        expect(corpo(vm)).toMatchObject({ pagante_id: BIANCA, unita_cercata_id: null });
    });

    test('per persona non parte nessuna unità', async () => {
        const vm = (await apri()).vm as any;
        vm.form.pagante_id = BIANCA;
        await flushPromises();
        expect(corpo(vm)).toMatchObject({ pagante_id: BIANCA, unita_cercata_id: null });
    });
});
