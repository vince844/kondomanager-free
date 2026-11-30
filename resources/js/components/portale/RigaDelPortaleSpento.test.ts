// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La riga del portale dei condòmini spento: la frase del server (o quella passata), «Accendi il portale» verso l'interruttore per chi gestisce le
 * impostazioni, chi lo accende per gli altri; col portale acceso non c'è.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const permessi = vi.hoisted(() => ({ ha: true }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ hasPermission: () => permessi.ha }) }));

const Riga = (await import('./RigaDelPortaleSpento.vue')).default;
const SPENTO = { acceso: false, riga: 'Il portale dei condòmini è spento: gli inviti non partono.', url_interruttore: '/impostazioni/generali' };

describe('RigaDelPortaleSpento', () => {
    test('dice la frase del server e porta all\'interruttore', () => {
        permessi.ha = true;
        const w = mount(Riga, { props: { portale: SPENTO } });

        expect(w.text()).toContain('Il portale dei condòmini è spento: gli inviti non partono.');
        expect(w.find('[data-testid="accendi-il-portale"]').attributes('href')).toBe('/impostazioni/generali#portale-condomini');
        expect(w.find('[data-testid="accendi-il-portale"]').text()).toBe('Accendi il portale');
    });

    test('a chi non gestisce le impostazioni dice chi lo accende, senza il pulsante', () => {
        permessi.ha = false;
        const w = mount(Riga, { props: { portale: SPENTO } });

        expect(w.find('[data-testid="accendi-il-portale"]').exists()).toBe(false);
        expect(w.find('[data-testid="chi-accende-il-portale"]').text()).toBe('Lo accende chi gestisce le impostazioni dello studio.');
    });

    test('il testo passato vince sulla riga; col portale acceso non c\'è niente', () => {
        permessi.ha = true;
        expect(mount(Riga, { props: { portale: SPENTO, testo: 'Salvando non parte nessuna email.' } }).text()).toContain('Salvando non parte nessuna email.');
        expect(mount(Riga, { props: { portale: { ...SPENTO, acceso: true, riga: null } } }).find('[data-testid="portale-spento"]').exists()).toBe(false);
    });
});
