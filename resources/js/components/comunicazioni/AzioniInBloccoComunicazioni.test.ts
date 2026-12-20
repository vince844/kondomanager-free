// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I pulsanti della barra della selezione nell'elenco delle comunicazioni (decisione 946): ognuno con il permesso della sua
 * azione nella card; «Approva» se almeno una scelta è da approvare; «Metti in evidenza» diventa «Togli l'evidenza» se lo
 * sono tutte.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { roles: [], get permissions() { return chiGuarda.permessi; } } } } }),
}));

const AzioniInBloccoComunicazioni = (await import('./AzioniInBloccoComunicazioni.vue')).default;

const TUTTI = [Permission.EDIT_COMUNICAZIONI, Permission.APPROVE_COMUNICAZIONI, Permission.DELETE_COMUNICAZIONI];
const comunicazione = (id: number, campi: Record<string, unknown> = {}) => ({ id, subject: `C${id}`, is_approved: true, is_published: true, is_featured: false, ...campi });

const monta = (scelte: unknown[]) => mount(AzioniInBloccoComunicazioni, { props: { scelte: scelte as never, inCorso: false } });
const pulsanti = (w: ReturnType<typeof monta>) => w.findAll('[data-azione-blocco]').map((b) => b.attributes('data-azione-blocco'));

beforeEach(() => {
    chiGuarda.permessi = [...TUTTI];
});

describe('AzioniInBloccoComunicazioni', () => {
    test('con una da approvare: approva, evidenza, elimina', () => {
        expect(pulsanti(monta([comunicazione(1), comunicazione(2, { is_approved: false, is_published: false })]))).toEqual(['approva', 'evidenza', 'elimina']);
    });

    test('«Approva» non c\'è se sono tutte approvate, né senza il permesso', () => {
        expect(pulsanti(monta([comunicazione(1)]))).toEqual(['evidenza', 'elimina']);
        chiGuarda.permessi = [Permission.EDIT_OWN_COMUNICAZIONI];
        expect(pulsanti(monta([comunicazione(1, { is_approved: false })]))).toEqual(['evidenza']);
    });

    test('«Togli l\'evidenza» se lo sono tutte, e lo chiede', async () => {
        const w = monta([comunicazione(1, { is_featured: true }), comunicazione(2, { is_featured: true })]);
        const evidenza = w.get('[data-azione-blocco="evidenza"]');
        expect(evidenza.text()).toBe("Togli l'evidenza");
        await evidenza.trigger('click');
        expect(w.emitted('evidenza')).toEqual([[false]]);

        expect(monta([comunicazione(1, { is_featured: true }), comunicazione(2)]).get('[data-azione-blocco="evidenza"]').text()).toBe('Metti in evidenza');
    });
});
