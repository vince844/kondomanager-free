// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La griglia del calendario dell'agenda con la libreria vera (Coda 1055): gli eventi al loro posto e con l'ora com'è scritta, qualunque sia il fuso del
 * browser; il bordo tratteggiato di chi è da approvare; i nomi dei giorni e «+N altri» in italiano; il clic su un evento dice quale.
 */

import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.useFakeTimers({ toFake: ['Date'] });
vi.setSystemTime(new Date(2027, 0, 12, 10, 0, 0));

globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} } as never;

const GrigliaCalendarioAgenda = (await import('./GrigliaCalendarioAgenda.vue')).default;

const evento = (id: number, giorno: string, extra: Record<string, unknown> = {}) => ({
    id, title: `Evento ${id}`, giorno, giorno_fine: giorno, ora: '15:00', ora_fine: '16:30', recurrence_id: null, is_approved: true,
    categoria: { id: 1, name: 'Manutenzione', colore: 'arancione' }, puo: { modificare: true, eliminare: true, approvare: true, spostare: true }, ...extra,
});

async function monta(props: Record<string, unknown> = {}) {
    const vista = mount(GrigliaCalendarioAgenda as never, {
        attachTo: document.body,
        props: {
            eventi: [evento(1, '2027-01-14'), evento(2, '2027-01-20', { is_approved: false, ora: '00:00', ora_fine: null, categoria: { id: 2, name: 'Assemblea', colore: 'viola' } })],
            modo: 'mese', giorno: '2027-01-12', puoCreare: true, occupata: false, ...props,
        } as never,
    });
    await flushPromises();
    return vista;
}

const casella = (vista: Awaited<ReturnType<typeof monta>>, testo: string) => vista.findAll('.group').find((e) => e.text().includes(testo))!;

describe('Il mese', () => {
    test('dal lunedì, in italiano, con l’ora scritta nell’agenda', async () => {
        const vista = await monta();
        const testo = vista.text();
        expect(testo.indexOf('lun')).toBeGreaterThanOrEqual(0);
        expect(testo.indexOf('lun')).toBeLessThan(testo.indexOf('dom'));
        expect(casella(vista, 'Evento 1').text()).toContain('15:00');
        expect(casella(vista, 'Evento 2').text()).not.toContain('00:00');
        vista.unmount();
    });

    test('il colore della categoria; tratteggiato solo chi è da approvare', async () => {
        const vista = await monta();
        expect(casella(vista, 'Evento 1').classes()).toEqual(expect.arrayContaining(['bg-orange-100', 'border-transparent']));
        expect(casella(vista, 'Evento 2').classes()).toEqual(expect.arrayContaining(['bg-violet-100', 'border-dashed']));
        vista.unmount();
    });

    test('il clic su un evento dice quale', async () => {
        const vista = await monta();
        await casella(vista, 'Evento 1').trigger('click');
        expect(vista.emitted('evento')?.[0]?.[0]).toMatchObject({ id: 1 });
        vista.unmount();
    });
});

describe('La settimana', () => {
    test('il numero di oggi nel quadrato nero, «Tutto il giorno» e l’ora di inizio e di fine', async () => {
        const vista = await monta({ modo: 'settimana' });
        expect(vista.text()).toContain('Tutto il giorno');
        expect(vista.findAll('.bg-neutral-950').map((e) => e.text())).toEqual(['12']);
        expect(casella(vista, 'Evento 1').text()).toMatch(/15:00\s*–\s*16:30/);
        await vista.setProps({ modo: 'giorno', giorno: '2027-01-14' } as never);
        await flushPromises();
        expect(casella(vista, 'Evento 1').exists()).toBe(true);
        vista.unmount();
    });
});
