// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La riga «Non salvato» della barra in basso dei moduli (decisione 924): c'è solo con gli errori, e la legge il lettore
 * di schermo appena compare. Che stia nelle due barre dei dieci moduli lo prova `pages/ScorrimentoErroreModuliStudio.test.ts`.
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import AvvisoNonSalvato from './AvvisoNonSalvato.vue';

describe('la riga «Non salvato»', () => {
    test('con errori dice che il salvataggio non è avvenuto e che cosa fare', () => {
        const w = mount(AvvisoNonSalvato, { props: { visibile: true } });
        const riga = w.find('[data-avviso-non-salvato]');
        expect(riga.text()).toBe('Non salvato: correggi i campi segnati.');
        expect(riga.attributes('role')).toBe('alert');
        expect(riga.classes()).toContain('text-red-600');
        expect(riga.classes()).toContain('dark:text-red-500');
    });

    test('senza errori non c\'è', () => {
        const w = mount(AvvisoNonSalvato, { props: { visibile: false } });
        expect(w.find('[data-avviso-non-salvato]').exists()).toBe(false);
    });
});
