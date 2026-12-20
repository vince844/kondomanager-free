// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il vuoto del portale (compito 4, fase 3; bozza, scena 6): `resources/js/components/portale/VuotoDelPortale.vue`.
 *
 * Props:
 * - `tono?: 'neutro' | 'positivo'` (di serie `'neutro'`): resta in `data-tono`; l'icona è grigia in tutti e due, come i vuoti
 *   delle schede dello studio (decisione 1532).
 * - `titolo: string`, `testo: string`.
 * - `azione?: { etichetta: string; href?: string | null } | null`: con `href` rende un `Link` `[data-azione="vuoto"]`,
 *   senza `href` un `button[type="button"][data-azione="vuoto"]` che emette `azione`.
 * La riga dell'altro palazzo (`altro`) non c'è più: la bacheca e l'agenda la passavano sempre vuota dalla decisione 1538 (8).
 * Slot `#icona` dentro `[data-icona]`, riquadro arrotondato (mai `rounded-full`).
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
}));

const VuotoDelPortale = (await import('./VuotoDelPortale.vue')).default;

describe('VuotoDelPortale', () => {
    test('tono neutro di serie: data-vuoto, data-tono, riquadro icona arrotondato e mai rounded-full, titolo, testo e Link', () => {
        const w = mount(VuotoDelPortale, {
            props: {
                titolo: 'Ancora nessuna comunicazione',
                testo: 'Quando lo studio pubblica un avviso, lo trovi qui.',
                azione: { etichetta: 'Scegli gli avvisi per email', href: '/user/profilo/avvisi' },
            },
            slots: {
                icona: '<svg data-icona-prova />',
            },
        });

        const radice = w.find('[data-vuoto]');
        expect(radice.exists()).toBe(true);
        expect(radice.attributes('data-tono')).toBe('neutro');

        const icona = radice.find('[data-icona]');
        expect(icona.exists()).toBe(true);
        expect(icona.find('[data-icona-prova]').exists()).toBe(true);
        expect(icona.classes()).not.toContain('rounded-full');
        expect(icona.classes().some((c) => c.startsWith('rounded-'))).toBe(true);

        expect(radice.find('[data-campo="titolo"]').text()).toBe('Ancora nessuna comunicazione');
        expect(radice.find('[data-campo="testo"]').text()).toBe('Quando lo studio pubblica un avviso, lo trovi qui.');

        const azione = radice.find('[data-azione="vuoto"]');
        expect(azione.element.tagName).toBe('A');
        expect(azione.attributes('data-link')).toBeDefined();
        expect(azione.attributes('href')).toBe('/user/profilo/avvisi');
        expect(azione.text()).toBe('Scegli gli avvisi per email');
        expect(radice.find('[data-altro-palazzo]').exists()).toBe(false);
    });

    test('tono positivo (buona notizia): il tono resta nell\'attributo, l\'icona è grigia come le altre (1532); senza href emette l\'evento', async () => {
        const w = mount(VuotoDelPortale, {
            props: {
                tono: 'positivo',
                titolo: 'Niente da confermare',
                testo: 'Hai letto tutto quello che lo studio ti ha chiesto di confermare.',
                azione: { etichetta: 'Mostra tutte' },
            },
            slots: {
                icona: '<svg data-spunta />',
            },
        });

        const radice = w.find('[data-vuoto]');
        expect(radice.attributes('data-tono')).toBe('positivo');

        // Lo stesso vuoto delle schede dello studio: la cornice bianca, il riquadro tratteggiato, l'icona nel quadrato bianco.
        const icona = radice.find('[data-icona]');
        expect(radice.classes()).toEqual(expect.arrayContaining(['rounded-xl', 'border', 'bg-card']));
        expect(radice.find('.border-dashed.bg-muted\\/20').exists()).toBe(true);
        expect(icona.classes()).toEqual(expect.arrayContaining(['size-11', 'rounded-xl', 'bg-card', 'text-muted-foreground']));
        expect(icona.classes().some((c) => c.includes('emerald'))).toBe(false);

        const pulsante = radice.find('button[data-azione="vuoto"]');
        expect(pulsante.attributes('type')).toBe('button');
        expect(pulsante.text()).toBe('Mostra tutte');
        await pulsante.trigger('click');
        expect(w.emitted('azione')).toHaveLength(1);
    });

    test('niente riga verso un altro palazzo: il componente non ha più la prop `altro` (decisione 1538 (8))', () => {
        const w = mount(VuotoDelPortale, {
            props: { titolo: 'Ancora nessuna comunicazione', testo: 'Quando lo studio pubblica un avviso, lo trovi qui.' },
        });

        expect(w.props()).not.toHaveProperty('altro');
        expect(w.find('[data-altro-palazzo]').exists()).toBe(false);
        expect(w.find('[data-azione="altro-palazzo"]').exists()).toBe(false);
    });
});
