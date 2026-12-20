// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Il mio profilo» aperto da chi ha il pannello dello studio (decisione 1483): le due richieste allo studio sono solo dei condòmini. Il server manda
 * `eliminazione` e `correzione` a `null`: «I tuoi dati» con «Elimina l'account» non si mostra, e nel piede di «Come ti raggiunge lo studio» non c'è
 * «Chiedi una correzione». Il condòmino li ha tutti e due.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { profiloDelCaso } from '@/lib/portale/casiDiProva';
import type { PaginaProfilo } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head />' },
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Paola Studio', email: 'paola@example.com' } }, errors: {} }, url: '/user/profilo' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));

const Profilo = (await import('./Profilo.vue')).default;

/** Il profilo di un caso, con le due richieste come le manda il server: chiuse per il condòmino, `null` per chi ha il pannello. */
function profilo(conIlPannello: boolean): PaginaProfilo {
    const p = profiloDelCaso('con_assemblea');
    p.raggiunge.correzione_href = null;
    p.correzione = conIlPannello ? null : { manda_url: '/user/profilo/correzione', aperta: null, simulazione: false };
    p.eliminazione = conIlPannello ? null : { manda_url: '/user/profilo/eliminazione', chiesta_il: null, annulla_url: null };

    return p;
}

describe('le richieste allo studio nel profilo (decisione 1483)', () => {
    test('chi ha il pannello: niente «I tuoi dati», niente «Elimina l\'account», niente «Chiedi una correzione»', () => {
        const w = mount(Profilo, { props: profilo(true) as never });

        expect(w.find('[data-riquadro="dati"]').exists()).toBe(false);
        expect(w.find('[data-azione="elimina-account"]').exists()).toBe(false);
        expect(w.find('[data-riquadro="raggiunge"] [data-azione="correzione"]').exists()).toBe(false);
        // Il resto del profilo c'è.
        expect(w.find('[data-riquadro="raggiunge"]').exists()).toBe(true);
    });

    test('il condòmino: «Elimina l\'account» e «Chiedi una correzione» ci sono', () => {
        const w = mount(Profilo, { props: profilo(false) as never });

        expect(w.find('[data-riquadro="dati"] [data-azione="elimina-account"]').text()).toBe('portale.persona.dati.elimina');
        expect(w.find('[data-riquadro="raggiunge"] [data-piede] [data-azione="correzione"]').text()).toBe('portale.persona.raggiunge.correzione');
    });
});
