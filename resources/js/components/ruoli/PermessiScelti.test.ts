// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro «Permessi scelti» dei moduli del ruolo (decisioni 949 e 950): l'accesso al pannello per primo, senza la
 * X; poi i permessi divisi per area, ognuno con la X; «Da salvare» su quelli non ancora salvati; il conto comprende
 * l'accesso al pannello.
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import PermessiScelti from './PermessiScelti.vue';

const SCELTI = [
    { id: 3, name: 'Crea utenti', description: '' },
    { id: 12, name: 'Visualizza comunicazioni', description: '' },
    { id: 13, name: 'Crea comunicazioni', description: '' },
];

function monta(props: Record<string, unknown> = {}) {
    return mount(PermessiScelti, { props: { permessi: SCELTI, pannello: true, ...props } as never });
}

describe('«Permessi scelti»', () => {
    test('l\'accesso al pannello per primo, senza la X; poi le aree nell\'ordine di sempre', () => {
        const riquadro = monta();

        expect(riquadro.get('[data-permesso-pannello]').text()).toBe('Accesso pannello amministratore');
        expect(riquadro.get('[data-permesso-pannello]').find('[data-togli-permesso]').exists()).toBe(false);
        expect(riquadro.findAll('[data-area-scelta]').map((a) => a.attributes('data-area-scelta'))).toEqual(['utenti', 'comunicazioni']);
        expect(riquadro.get('[data-area-scelta="comunicazioni"]').text()).toContain('Comunicazioni');
    });

    test('il conto comprende l\'accesso al pannello', () => {
        expect(monta().get('[data-conto-scelti]').text()).toBe('4 permessi');
        expect(monta({ pannello: false }).get('[data-conto-scelti]').text()).toBe('3 permessi');
        expect(monta({ permessi: [], pannello: true }).get('[data-conto-scelti]').text()).toBe('1 permesso');
    });

    test('«Da salvare» solo sui permessi non ancora salvati', () => {
        const riquadro = monta({ salvati: [3, 12] });

        expect(riquadro.get('[data-permesso-scelto="3"]').find('[data-da-salvare]').exists()).toBe(false);
        expect(riquadro.get('[data-permesso-scelto="12"]').find('[data-da-salvare]').exists()).toBe(false);
        expect(riquadro.get('[data-permesso-scelto="13"] [data-da-salvare]').text()).toBe('Da salvare');
    });

    test('senza salvati, tutti sono «Da salvare»', () => {
        expect(monta().findAll('[data-da-salvare]')).toHaveLength(3);
    });

    test('la X manda il permesso alla pagina; durante la revoca aspetta', async () => {
        const riquadro = monta({ inRevoca: [12] });

        await riquadro.get('[data-permesso-scelto="13"] [data-togli-permesso]').trigger('click');
        expect(riquadro.emitted('togli')).toEqual([[SCELTI[2]]]);

        expect(riquadro.get('[data-permesso-scelto="12"] [data-togli-permesso]').attributes('disabled')).toBeDefined();
    });

    test('senza niente di scelto lo dice', () => {
        const riquadro = monta({ permessi: [], pannello: false });

        expect(riquadro.get('[data-nessun-permesso-scelto]').text()).toBe('Ancora nessun permesso.');
        expect(riquadro.get('[data-conto-scelti]').text()).toBe('0 permessi');
    });
});
