// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La data come in un calendario, nella forma C della bozza (`portale_icona_data_varianti.html`, «senza riquadro»): compito
 * 1, fase 3, `resources/js/components/portale/casa/DataDelCalendario.vue`.
 *
 * Riceve `giorno`, `mese`, `settimana` (già scritti dal server: «15», «DIC», «mar»). Radice `[data-data]`: il mese in
 * ardesia (le classi di `classiDelMeseDelCalendario()`; nel portale niente viola, decisione 1515, D15 della tappa 14), 12 px
 * (`text-xs`), maiuscolo; il giorno grande, 30 px (`text-[30px]`); la settimana 12 px (`text-xs`); una riga sottile a
 * destra (`border-r`). Niente riquadro: né bordo intorno, né angoli tondi, né sfondo.
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

const DataDelCalendario = (await import('./DataDelCalendario.vue')).default;
const { classiDelMeseDelCalendario } = await import('@/lib/portale/casa');

const monta = () => mount(DataDelCalendario, { props: { giorno: '15', mese: 'DIC', settimana: 'mar' } as never });
const conTesto = (w: ReturnType<typeof monta>, testo: string) => w.findAll('[data-data] *').filter((e) => e.text() === testo).at(-1)!;

describe('DataDelCalendario', () => {
    test('il mese, il giorno e la settimana, in quest\'ordine', () => {
        const w = monta();
        const html = w.find('[data-data]').html();

        expect(w.find('[data-data]').text().replace(/\s+/g, '')).toBe('DIC15mar');
        expect(html.indexOf('DIC')).toBeLessThan(html.indexOf('15'));
        expect(html.indexOf('15')).toBeLessThan(html.indexOf('mar'));
    });

    test('il mese in ardesia e piccolo (arriva già maiuscolo), mai viola (decisione 1515); nel tema scuro grigio neutro (decisione 1547)', () => {
        const mese = conTesto(monta(), 'DIC');
        const ardesia = classiDelMeseDelCalendario().split(/\s+/).filter(Boolean);

        expect(mese.classes()).toEqual(expect.arrayContaining(['text-xs', ...ardesia]));
        expect(ardesia.every((c) => /^(text-slate|dark:text-neutral)-\d{3}$/.test(c))).toBe(true);
        expect(monta().html()).not.toMatch(/violet|indigo|purple|fuchsia/);
    });

    test('il giorno grande, 30 pixel', () => {
        expect(conTesto(monta(), '15').classes()).toContain('text-[30px]');
    });

    test('la settimana piccola, 12 pixel', () => {
        expect(conTesto(monta(), 'mar').classes()).toContain('text-xs');
    });

    test('una riga sottile a destra, e nessun riquadro', () => {
        const radice = monta().find('[data-data]');
        const classi = radice.classes();

        expect(classi).toContain('border-r');
        expect(classi).not.toContain('border');
        expect(classi.some((c) => c.startsWith('rounded'))).toBe(false);
        expect(classi.some((c) => c.startsWith('bg-'))).toBe(false);
    });
});
