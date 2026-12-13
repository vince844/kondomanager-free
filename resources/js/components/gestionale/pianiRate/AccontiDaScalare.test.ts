// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro dello scalo dell'acconto nella finestra dell'emissione (decisione 1311, bozza 6 C): niente riquadro senza acconti o senza rate scelte; con gli
 * acconti la frase di testa, una riga per persona con la casella spuntata di serie, e le spunte che si tolgono e si rimettono.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const asse = vi.hoisted(() => ({ get: vi.fn() }));
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => asse.get(...a) } }));

import AccontiDaScalare from './AccontiDaScalare.vue';

const persona = (id: number, nome: string, acconto: number, scalato: number) => ({
    anagrafica_id: id, nome, acconto, acconto_formattato: `€ ${acconto / 100},00`, data: '2027-04-20', data_formattata: '20/04/2027', chiede: 30000, chiede_formattato: '€ 300,00',
    scalato, resta: 30000 - scalato, resta_formattato: `€ ${(30000 - scalato) / 100},00`,
});

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; asse.get.mockReset(); });

describe('il riquadro «lo scalo dalle loro rate?»', () => {
    test('senza acconti non c\'è, e senza rate scelte non chiede niente al server', async () => {
        asse.get.mockResolvedValue({ data: { persone: [] } });
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [1], modelValue: [] } });
        await flushPromises();
        expect(w.find('[data-testid="acconti-da-scalare"]').exists()).toBe(false);
        asse.get.mockClear();
        w.unmount();
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [], modelValue: [] } });
        await flushPromises();
        expect(asse.get).not.toHaveBeenCalled();
    });

    test('il totale sopra i mille euro ha il punto delle migliaia: «€ 1.200,00», non «€ 1200,00»', async () => {
        asse.get.mockResolvedValue({ data: { persone: [persona(1, 'Bianchi Luca', 70000, 30000), persona(2, 'Galli Paola', 50000, 30000)] } });
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [5], modelValue: [] } });
        await flushPromises();
        expect(w.get('[data-testid="frase-acconti"]').text()).toBe('2 persone hanno un acconto, € 1.200,00 in tutto: lo scalo dalle loro rate?');
    });

    test('con un acconto: la frase, la riga della persona, il badge giallo rounded-md e la casella spuntata di serie', async () => {
        asse.get.mockResolvedValue({ data: { persone: [persona(1, 'Bianchi Luca', 20000, 20000)] } });
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [5, 6], modelValue: [] } });
        await flushPromises();
        expect(asse.get).toHaveBeenCalledWith('/acconti', { params: { rate_ids: [5, 6] } });
        expect(w.get('[data-testid="frase-acconti"]').text()).toBe('1 persona ha un acconto, € 200,00 in tutto: lo scalo dalle sue rate?');
        const riga = w.get('[data-testid="riga-acconto"]').text();
        expect(riga).toContain('Bianchi Luca');
        expect(riga).toContain('Acconto € 200,00, versato il 20/04/2027');
        expect(riga).toContain('La rata chiede € 300,00: scalo € 200,00, restano € 100,00.');
        expect(w.emitted('update:modelValue')!.at(-1)).toEqual([[1]]);
        const badge = w.findAll('span').find((s) => s.text() === 'Acconto')!;
        expect(badge.classes()).toContain('rounded-md');
    });

    test('togliere la spunta toglie la persona, rimetterla la riporta', async () => {
        asse.get.mockResolvedValue({ data: { persone: [persona(1, 'Bianchi Luca', 20000, 20000), persona(2, 'Verdi Anna', 10000, 10000)] } });
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [5], modelValue: [1, 2] } });
        await flushPromises();
        await w.get('[data-testid="casella-acconto-2"]').trigger('click');
        expect(w.emitted('update:modelValue')!.at(-1)).toEqual([[1]]);
        await w.setProps({ modelValue: [1] });
        await w.get('[data-testid="casella-acconto-2"]').trigger('click');
        expect(w.emitted('update:modelValue')!.at(-1)).toEqual([[1, 2]]);
    });
});
