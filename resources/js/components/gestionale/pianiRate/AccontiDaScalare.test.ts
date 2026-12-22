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
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [5, 6], modelValue: [1] } });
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

// Coda 1193 (decisione 1603 (2)): sotto la casella tolta, la rata resta intera. Il caso: Rossi ha € 100,00 di acconto, la 3ª gli chiede € 250,00 e lo
// scadenziario «Solo quanto resta» del 20/05 gli diceva € 150,00; tolta la spunta, la 3ª resta € 250,00.
const rossi = (rate: number[], chiede: number, rataDopo: boolean) => ({
    anagrafica_id: 7, nome: 'Mario Rossi', acconto: 10000, acconto_formattato: '€ 100,00', data: '2026-03-12', data_formattata: '12/03/2026',
    chiede, chiede_formattato: `€ ${chiede / 100},00`, scalato: 10000, resta: chiede - 10000, resta_formattato: `€ ${(chiede - 10000) / 100},00`,
    rate, pagato: 0, rata_dopo: rataDopo,
});

describe('la casella dell\'acconto tolta: la rata resta intera (Coda 1193)', () => {
    const scadenziario = 'Se lo scadenziario «Solo quanto resta» che hai dato toglieva l\'acconto';

    test('con la casella spuntata la riga dice lo scalo e la frase non c\'è; tolta la spunta la riga di sopra dice solo «La rata chiede € 250,00.» e sotto compare la frase', async () => {
        asse.get.mockResolvedValue({ data: { persone: [rossi([3], 25000, true), { ...persona(8, 'Verdi Anna', 5000, 5000), rate: [3], pagato: 0, rata_dopo: true }] } });
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [3], modelValue: [7, 8] } });
        await flushPromises();
        const rigaDi = (nome: string) => w!.findAll('[data-testid="riga-acconto"]').find((r) => r.text().includes(nome))!;
        // Spuntata: la riga intera è quella di prima, senza la frase nuova.
        expect(rigaDi('Mario Rossi').text()).toContain('La rata chiede € 250,00: scalo € 100,00, restano € 150,00.');
        expect(w.find('[data-testid="rata-intera-7"]').exists()).toBe(false);

        await w.setProps({ modelValue: [8] });
        const riga = rigaDi('Mario Rossi');
        // Tolta: la riga intera non dice più lo scalo, né le due cifre in conflitto.
        expect(riga.text()).toContain('La rata chiede € 250,00.');
        expect(riga.text()).not.toContain('scalo € 100,00');
        expect(riga.text()).not.toContain('restano € 150,00');
        expect(riga.get('[data-testid="rata-intera-7"]').text()).toBe(`La 3ª di Mario Rossi resta € 250,00. ${scadenziario} da questa rata, quella cifra non vale più. `
            + 'L\'acconto resta per la sua prossima rata.');
        // Solo sotto la riga tolta: Verdi ha la casella spuntata, e la sua riga non cambia.
        expect(w.find('[data-testid="rata-intera-8"]').exists()).toBe(false);
        expect(rigaDi('Verdi Anna').text()).toContain('scalo € 50,00');
        // In piccolo come le righe vicine: dentro l'etichetta da text-xs, senza un corpo suo.
        expect(riga.get('label').classes()).toContain('text-xs');
        expect(riga.get('[data-testid="rata-intera-7"]').classes()).not.toContain('text-sm');

        // Rimessa la spunta, la riga torna com'era.
        await w.setProps({ modelValue: [7, 8] });
        expect(rigaDi('Mario Rossi').text()).toContain('La rata chiede € 250,00: scalo € 100,00, restano € 150,00.');
        expect(w.find('[data-testid="rata-intera-7"]').exists()).toBe(false);
    });

    test('con due rate scelte la cifra è di tutte e due; senza una rata dopo l\'acconto resta a suo credito', async () => {
        asse.get.mockResolvedValue({ data: { persone: [rossi([3, 4], 50000, false)] } });
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [3, 4], modelValue: [] } });
        await flushPromises();
        expect(w.get('[data-testid="rata-intera-7"]').text()).toBe(`La 3ª e la 4ª di Mario Rossi restano € 500,00 in tutto. ${scadenziario} da queste rate, quelle cifre non valgono più. `
            + 'L\'acconto resta a suo credito: non c\'è un\'altra rata da emettere da cui toglierlo.');
    });
});

describe('con molte persone l\'elenco scorre dentro il riquadro', () => {
    test('25 condòmini con l\'acconto: tutte le righe ci sono, e l\'elenco ha un\'altezza massima e scorre, così la finestra resta nello schermo', async () => {
        asse.get.mockResolvedValue({ data: { persone: Array.from({ length: 25 }, (_, i) => persona(i + 1, `Condòmino ${i + 1}`, 20000, 20000)) } });
        w = mount(AccontiDaScalare, { props: { indirizzo: '/acconti', rateIds: [1], modelValue: [] } });
        await flushPromises();
        expect(w.findAll('[data-testid="riga-acconto"]')).toHaveLength(25);
        const elenco = w.get('[data-testid="elenco-acconti"]');
        expect(elenco.classes()).toContain('max-h-64');
        expect(elenco.classes()).toContain('overflow-y-auto');
    });
});
