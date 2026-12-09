// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Torna all'apertura del 2027» (1.13.0-beta.2, decisione 1229 (1)): una pagina aperta da un collegamento del passo 1 del wizard riceve dal server
 * `torna_all_apertura`, e l'intestazione mostra il pulsante per tornare al posto di «Indietro»; senza, il pulsante di sempre.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const pagina = { url: '/admin/gestionale/12/saldi?dall_apertura=1', props: {} as Record<string, unknown> };
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => pagina,
    router: { visit: vi.fn() },
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({
    generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => false,
}) }));
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const PageHeaderGuide = (await import('./PageHeaderGuide.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; pagina.props = {}; });
const monta = (altro: Record<string, unknown> = {}) => {
    w = mount(PageHeaderGuide, { props: { pageTitle: 'Saldi', guides: [], ...altro } as any });

    return w;
};

describe('«Torna all\'apertura» nell\'intestazione', () => {
    test('con `torna_all_apertura` il pulsante porta al wizard, con il nome dell\'esercizio, al posto di «Indietro»', () => {
        pagina.props = { torna_all_apertura: { href: '/admin/gestionale/12/esercizi/apertura', etichetta: 'Torna all\'apertura del 2027' } };
        const p = monta({ backUrl: '/admin/gestionale/12', backText: 'Indietro' });
        const torna = p.get('[data-testid="torna-all-apertura"]');
        expect(torna.attributes('href')).toBe('/admin/gestionale/12/esercizi/apertura');
        expect(torna.text()).toBe('Torna all\'apertura del 2027');
        expect(p.text()).not.toContain('Indietro');
    });

    test('senza, il pulsante di sempre; e senza `backUrl` nessun pulsante', () => {
        expect(monta({ backUrl: '/admin/gestionale/12', backText: 'Indietro' }).find('[data-testid="torna-all-apertura"]').exists()).toBe(false);
        expect(w!.text()).toContain('Indietro');
        w!.unmount();
        expect(monta().find('a[href="/admin/gestionale/12"]').exists()).toBe(false);
    });
});
