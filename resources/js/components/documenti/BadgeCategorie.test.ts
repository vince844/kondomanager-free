// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le categorie di un documento in una card (11/12): il nome se è una, il contatore con il cassetto se sono di più.
 * Il cassetto è quello dei condomìni: «Categorie», il nome del documento, i nomi in ordine alfabetico e il campo per filtrarli.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import BadgeCategorie from './BadgeCategorie.vue';

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('BadgeCategorie', () => {
    test('una categoria: il nome con i puntini se è lungo, nessun cassetto', () => {
        w = mount(BadgeCategorie, { props: { categorie: [{ id: 1, name: 'Verbali delle assemblee straordinarie' }] } });
        const badge = w.get('[data-badge-categoria]');
        expect(badge.text()).toBe('Verbali delle assemblee straordinarie');
        expect(badge.attributes('title')).toBe('Verbali delle assemblee straordinarie');
        expect(badge.get('span').classes()).toContain('truncate');
        expect(w.find('[data-apri-categorie]').exists()).toBe(false);
    });

    test('nessuna categoria, o solo nomi vuoti: niente', () => {
        w = mount(BadgeCategorie, { props: { categorie: [] } });
        expect(w.html()).not.toContain('data-badge-categoria');
        w.unmount();
        w = mount(BadgeCategorie, { props: { categorie: null } });
        expect(w.find('[data-apri-categorie]').exists()).toBe(false);
        w.unmount();
        w = mount(BadgeCategorie, { props: { categorie: [{ id: 1, name: '  ' }] } });
        expect(w.find('[data-badge-categoria]').exists()).toBe(false);
    });

    test('due o più: il contatore apre il cassetto con «Categorie», il nome del documento e i nomi in ordine alfabetico', async () => {
        const categorie = [{ id: 3, name: 'Verbali' }, { id: 2, name: 'Bilanci' }, { id: 5, name: 'Assemblee' }];
        w = mount(BadgeCategorie, { props: { categorie, sottotitolo: 'Bilancio consuntivo 2025' }, attachTo: document.body });

        const contatore = w.get('[data-apri-categorie]');
        expect(contatore.element.tagName).toBe('BUTTON');
        expect(contatore.text()).toBe('3');
        expect(document.body.querySelector('[data-cassetto-categorie]')).toBeNull();

        await contatore.trigger('click');
        await flushPromises();
        const cassetto = document.body.querySelector('[data-cassetto-categorie]')!;
        expect(cassetto).not.toBeNull();
        expect(cassetto.textContent).toContain('Categorie');
        expect(cassetto.textContent).toContain('Bilancio consuntivo 2025');
        expect([...cassetto.querySelectorAll('[data-voce-categoria]')].map((v) => v.textContent?.trim())).toEqual(['Assemblee', 'Bilanci', 'Verbali']);
        expect(cassetto.querySelector('[data-campo="cerca-categorie"]')).not.toBeNull();
        // L'elenco che arriva dalla pagina non si riordina sul posto.
        expect(categorie.map((c) => c.name)).toEqual(['Verbali', 'Bilanci', 'Assemblee']);
    });
});
