// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I campi obbligatori del condominio hanno l'asterisco nel nome del campo (Coda 189), quelli che il server chiede davvero:
 * in creazione denominazione, codice fiscale e indirizzo (`CreateCondominioRequest`); in modifica denominazione e codice
 * fiscale (`UpdateCondominioRequest`).
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import { defineComponent, h, reactive } from 'vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    useForm: (dati: Record<string, unknown>) => reactive({ ...dati, errors: {}, processing: false, post: vi.fn(), put: vi.fn() }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Label = (await import('@/components/ui/label/Label.vue')).default;
const BuildingsNew = (await import('./BuildingsNew.vue')).default;
const BuildingsEdit = (await import('./BuildingsEdit.vue')).default;

const Passante = defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) });

/** Le etichette della pagina, per campo, che finiscono con un asterisco. */
function conAsterisco(pagina: unknown, props: Record<string, unknown> = {}): string[] {
    const w = shallowMount(pagina as never, {
        props: props as never,
        global: {
            renderStubDefaultSlot: true,
            stubs: { AppLayout: Passante, Card: Passante, CardContent: Passante, CardHeader: Passante, CardTitle: Passante, CardDescription: Passante, Label: false },
            mocks: { route: (nome: string) => `/${nome}` },
        },
    });

    return w.findAllComponents(Label).filter((l) => l.text().trim().endsWith('*')).map((l) => l.attributes('for') as string).sort();
}

describe('i campi obbligatori del condominio', () => {
    test('in creazione: denominazione, codice fiscale e indirizzo', () => {
        expect(conAsterisco(BuildingsNew)).toEqual(['codice_fiscale', 'indirizzo', 'nome']);
    });

    test('in modifica: denominazione e codice fiscale', () => {
        expect(conAsterisco(BuildingsEdit, { building: { id: 1, nome: 'Via Roma', codice_fiscale: '00000000000' } })).toEqual(['codice_fiscale', 'nome']);
    });
});
