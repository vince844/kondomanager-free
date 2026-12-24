// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda delle pertinenze in «Registra passaggio»: le caselle partono senza spunta, e la nota lo sa.
 *
 * Nella successione e nel legato diceva «Togli la spunta solo se…», ma la casella del box era vuota: chi si fidava salvava, e il box restava intestato a
 * chi non c'è più.
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import PassaggioPertinenzeCard from './PassaggioPertinenzeCard.vue';

const pertinenze = [{ id: 7, nome: 'Box 12', etichetta: 'Box 12', titolari: [{ nome: 'Rossi Mario', tipologia: 'proprietario' }] }] as never;
const nota = (altro: Record<string, unknown>) => {
    const w = mount(PassaggioPertinenzeCard, { props: { pertinenze, modelValue: [], ...altro } });

    return { casella: w.find('input[type="checkbox"]').element as HTMLInputElement, testo: w.text().replace(/\s+/g, ' ') };
};

describe('la nota delle pertinenze', () => {
    test.each([
        ['nella successione', { successione: true }, 'passano agli eredi insieme all\'unità: spuntale.'],
        ['nel legato', { successione: true, legato: true }, 'passano a chi riceve l\'unità insieme all\'unità: spuntale.'],
        ['nella vendita', {}, 'Spunta solo ciò che il titolo che hai in mano comprende'],
        ['nella locazione', { locazione: true }, 'Spunta le pertinenze che il contratto di locazione comprende'],
    ])('%s la casella è vuota e la nota dice di spuntare', (_caso, altro, frase) => {
        const { casella, testo } = nota(altro as Record<string, unknown>);

        expect(casella.checked).toBe(false);
        expect(testo).toContain(frase);
        expect(testo).not.toContain('Togli la spunta');
    });
});
