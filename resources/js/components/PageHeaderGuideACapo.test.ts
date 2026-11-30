// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 339: a 1024 px, nelle pagine senza `una-fila` con molti pulsanti (l'estratto conto di una persona), l'ultimo pulsante usciva dallo schermo. La colonna
 * dei pulsanti non si stringeva mai, quindi i pulsanti, che pure potevano andare a capo, restavano in fila. Ora la colonna non è mai più larga della riga.
 *
 * Con `una-fila` la colonna resta com'era: quelle pagine scelgono da sé quando andare a capo (si provano in `PageHeaderGuideUnaFila.test.ts`).
 *
 * Che cosa non copre: le larghezze vere, che jsdom non calcola (si guardano a video a 1024 e a 1280 px).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/admin/gestionale/7', props: {} }),
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n }) }));

const PageHeaderGuide = (await import('./PageHeaderGuide.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });

const monta = (altro: Record<string, unknown> = {}) => mount(PageHeaderGuide, {
    props: { pageTitle: 'Estratto conto', guides: [], condominio: { id: 7, nome: 'Condominio Aurora' }, condomini: [], backUrl: '/lista', ...altro } as any,
    slots: { actions: '<button>Un pulsante lungo della pagina</button>' },
});
const colonna = () => w!.get('[data-testid="pulsanti-intestazione"]').element.parentElement!;

describe('i pulsanti vanno a capo dentro la pagina', () => {
    test('senza una-fila la colonna dei pulsanti non è mai più larga della riga', () => {
        w = monta();
        expect([...colonna().classList]).toEqual(expect.arrayContaining(['md:max-w-full', 'min-w-0']));
        expect(w.get('[data-testid="pulsanti-intestazione"]').classes()).toContain('flex-wrap');
    });

    test.each([
        ['con una-fila', { unaFila: true }],
        ['la dashboard del condominio', { unaFila: true, unaFilaSempre: true }],
    ])('%s la colonna resta com\'era', (_chi, suoi) => {
        w = monta(suoi);
        expect([...colonna().classList]).not.toContain('md:max-w-full');
        expect([...colonna().classList]).not.toContain('min-w-0');
    });
});
