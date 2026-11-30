// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le ultime segnalazioni della dashboard comprendono anche le proprie non ancora uscite: portano lo stesso segno degli elenchi, «Bozza»
 * o «Da approvare». Quelle uscite non portano niente. Le traduzioni non sono caricate: si legge la chiave.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { template: '<a><slot /></a>' },
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n }) }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const SegnalazioniList = (await import('./SegnalazioniList.vue')).default;

function monta(is_published: unknown, is_approved: unknown) {
    return mount(SegnalazioniList, {
        props: {
            segnalazioni: [{
                id: 1, subject: 'Perdita in garage', description: 'Acqua sotto la serranda', priority: 'media',
                created_at: 'oggi', created_by: { user: { name: 'Mario' } }, is_published, is_approved,
            }] as never,
            routeName: 'segnalazioni.show',
        },
        global: { mocks: { route: (n: string) => `/${n}` } },
    });
}

describe('la dashboard dice che la segnalazione non è ancora uscita', () => {
    test('in attesa di approvazione: «Da approvare»', () => {
        expect(monta(true, false).get('[data-stato-non-uscita]').text()).toBe('segnalazioni.publication.pending');
        expect(monta(1, 0).get('[data-stato-non-uscita]').text()).toBe('segnalazioni.publication.pending');
    });

    test('in bozza: «Bozza»', () => {
        expect(monta(false, true).get('[data-stato-non-uscita]').text()).toBe('segnalazioni.publication.draft');
    });

    test('uscita: nessun segno', () => {
        expect(monta(true, true).find('[data-stato-non-uscita]').exists()).toBe(false);
    });
});
