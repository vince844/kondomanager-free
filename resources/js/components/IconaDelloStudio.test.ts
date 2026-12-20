// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'icona del menu (decisione 1341): quella dello studio se c'è, con la misura e gli angoli del riquadro del «Km» su un fondo bianco; altrimenti il
 * «Km». Un'icona che il browser non apre lascia il posto al «Km».
 */
import { mount } from '@vue/test-utils';
import { describe, expect, test, vi } from 'vitest';

const stato = vi.hoisted(() => ({ icona: null as string | null }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { logo_online: { logo: null, icona: stato.icona } } }),
}));

const IconaDelloStudio = (await import('./IconaDelloStudio.vue')).default;
const RIQUADRO = 'flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900';

describe('IconaDelloStudio', () => {
    test('senza l\'icona dello studio c\'è il «Km», nel riquadro del menu', () => {
        stato.icona = null;
        const w = mount(IconaDelloStudio, { props: { classe: RIQUADRO }, attrs: { 'data-logo-sidebar': '' } });
        expect(w.find('[data-icona-km]').exists()).toBe(true);
        expect(w.find('[data-icona-km]').classes()).toEqual(expect.arrayContaining(['size-8', 'bg-slate-900']));
        expect(w.text()).toContain('Km');
        expect(w.find('[data-logo-sidebar]').exists()).toBe(true);
        expect(w.find('img').exists()).toBe(false);
    });

    test('con l\'icona dello studio: la stessa misura e gli stessi angoli, su un fondo bianco, e niente «Km»', () => {
        stato.icona = '/storage/settings/icona-online/abc.png';
        const w = mount(IconaDelloStudio, { props: { classe: RIQUADRO }, attrs: { 'data-logo-sidebar': '' } });
        const img = w.get('img[data-icona-studio]');
        expect(img.attributes('src')).toBe('/storage/settings/icona-online/abc.png');
        expect(img.attributes('alt')).toBe('');
        expect(img.classes()).toEqual(expect.arrayContaining(['size-8', 'rounded-lg', 'bg-white', 'object-contain', 'dark:bg-white']));
        expect(img.classes()).not.toContain('bg-slate-900');
        expect(img.attributes('data-logo-sidebar')).toBe('');
        expect(w.text()).not.toContain('Km');
    });

    test('un\'icona che il browser non apre lascia il posto al «Km»', async () => {
        stato.icona = '/storage/settings/icona-online/non-ce.png';
        const w = mount(IconaDelloStudio, { props: { classe: RIQUADRO } });
        await w.get('img').trigger('error');
        expect(w.find('img').exists()).toBe(false);
        expect(w.text()).toContain('Km');
    });
});
