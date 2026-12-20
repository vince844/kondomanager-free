// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    router: { visit: vi.fn() },
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generateRoute: (n: string) => `admin.${n}`,
    }),
}));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

import BuildingsDropdown from './BuildingsDropdown.vue';

const condomini = [
    { id: 1, nome: 'Condominio Via delle Acacie 12' },
    { id: 2, nome: 'Condominio Collaudo 46' },
];

describe('BuildingsDropdown — indicatore filtro attivo, reset rapido e contrasto Gestione', () => {
    test('quando un condominio è selezionato mostra pallino di stato, pulsante di reset integrato e Gestione con testo bianco in hover', async () => {
        const w = mount(BuildingsDropdown, {
            props: {
                modelValue: 2,
                items: condomini,
            },
        });

        expect(w.find('[data-indicatore-filtro]').exists()).toBe(true);
        const azzera = w.get('[data-azione="azzera-condominio"]');
        expect(azzera.attributes('aria-label')).toBe('Mostra tutti i condomini');

        const gestione = w.get('[data-azione="apri-gestionale"]');
        expect(gestione.classes()).toContain('hover:text-primary-foreground');

        await azzera.trigger('click');
        expect(w.emitted('select')).toEqual([[null]]);
    });

    test('senza condominio selezionato non mostra indicatore né pulsante di reset', () => {
        const w = mount(BuildingsDropdown, {
            props: {
                modelValue: null,
                items: condomini,
            },
        });

        expect(w.find('[data-indicatore-filtro]').exists()).toBe(false);
        expect(w.find('[data-azione="azzera-condominio"]').exists()).toBe(false);
    });
});

describe('BuildingsDropdown — alto 30 pixel, come gli altri pulsanti della pagina (decisione 1056)', () => {
    test('il menu dei condomini e «Gestione», attaccati, sono alti uguali: 30 pixel, non più 36', () => {
        const w = mount(BuildingsDropdown, { props: { modelValue: null, items: condomini } });
        const menu = w.get('[role="combobox"]');
        const gestione = w.get('[data-azione="apri-gestionale"]');

        for (const pulsante of [menu, gestione]) {
            expect(pulsante.classes()).toContain('h-[30px]');
            expect(pulsante.classes()).not.toContain('h-9');
        }
    });
});

describe('BuildingsDropdown — i nomi dei condomini partono dal bordo (decisione 1459)', () => {
    test('nella riga del condominio non c’è più la spunta, né lo spazio che le era tenuto', async () => {
        const { readFileSync } = await import('node:fs');
        const { resolve } = await import('node:path');
        const sorgente = readFileSync(resolve(__dirname, 'BuildingsDropdown.vue'), 'utf8');
        const riga = sorgente.slice(sorgente.indexOf('v-for="condominio in condomini"'), sorgente.indexOf('</CommandItem>'));
        expect(riga).toContain('data-nome-condominio');
        expect(riga).not.toMatch(/<Check\b/);
        expect(sorgente).not.toMatch(/\bCheck\b.*from 'lucide-vue-next'/);
    });
});
